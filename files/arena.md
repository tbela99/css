---
title: Arena Memory
---

# Arena memory

The ast nodes and the value tokens are allocated in an arena (`TBela\CSS\AstArena`) and referenced by their id (see
[What is an arena](./ast.md#what-is-an-arena)). This page describes how the arena uses memory, when it grows and how the
memory is reclaimed.

Apart from the statement tokens recycled by the parser, the library **never frees memory by itself**: the nodes that are
detached from the tree, and the tokens allocated while minifying or rendering, stay allocated until the arena is
compacted. This keeps the node ids stable: an id obtained from a visitor, `$arena->walk()` or `$arena->find()` remains
valid for the lifetime of the arena. The object views returned by `$arena->toObject()` only hold the arena and the node
id: they do not copy the node data.

## What the arena stores

| storage                                     | size                                                          |
|---------------------------------------------|---------------------------------------------------------------|
| node columns, one entry per node of capacity | 62 bytes per node, see the table below                        |
| interned strings (`$arena->getStringCount()`) | one entry per distinct selector, name, identifier, string ... |
| errors (`$arena->getErrors($id)`)           | a map entry per node that has validation errors               |
| minifier caches                             | parsed / optimized selectors of the rules                     |

The columns are allocated for the **capacity** of the arena (`$arena->getCapacity()`), not for the number of allocated
nodes (`$arena->getLastId()`, the last allocated id):

| column                                                                                       | type        | bytes per node |
|----------------------------------------------------------------------------------------------|-------------|---------------:|
| `dataTypes`, `colorType`                                                                     | `u8`        | 1 + 1          |
| `parents`, `nextSibling`, `previousSibling`, `firstToken`, `lastToken`, `firstChild`, `lastChild` | `u32`  | 7 × 4          |
| `name`, `stringValue`, `unit`, `flags`                                                       | `u32`       | 4 × 4          |
| `numericValue`                                                                               | `f64`       | 8              |
| `spans` (source location)                                                                    | `u64`       | 8              |
| **total**                                                                                    |             | **62**         |

The columns are allocated by the extension, outside of the PHP heap: they are not counted by `memory_get_usage()` and
not limited by `memory_limit`.

```php // skip
use function TBela\CSS\transform;

$arena = transform($css)->arena;

echo $arena->getCapacity();      // capacity: number of nodes the columns can hold
echo $arena->getLastId();        // last allocated node id
echo $arena->getStringCount();   // number of interned strings
echo $arena->getCapacity() * 62; // approximate size of the columns in bytes
```

## String interning

The strings (selectors, names, identifiers, strings, units, ...) are interned: the nodes store a string id,
`$arena->resolveString($id)` returns the string.

- the string table is a hash table keyed by the content: the same string has the same id (`$arena->internString($str)`,
  `$arena->stringId($str)`)
- the tokenizer does not create strings: the values of the tokens are ranges of the source, interned without copying
  them. A value with escape sequences is decoded and copied once
- a string is created the first time it is read (`$arena->resolveString($id)`, `$arena->getName($id)`), once per id
- the code units are read without creating the string: `$arena->stringLength($id)`,
  `$arena->stringEquals($id, $str)`, `$arena->stringEqualsIgnoreCase($id, $str)`, `$arena->stringStartsWith($id, $str)`.
  `$arena->lowerStringId($id)` is the id of the lowercase string, `$arena->normalizeNameId($id)` the id of a name whose
  escape sequences are decoded (`c\6flor` is `color`, the case is kept) and `$arena->atRuleNameId($id)` the id of the
  canonical name of an at-rule, without `@` (`MEDIA` and `m\65 dia` are `media`)

## Capacity and growth

- the initial capacity is computed from the input length: one node for every 4 bytes of css plus 1024 nodes (at most
  2<sup>25</sup> nodes)
- parsing recycles the statement tokens that are not attached to the tree (`;`, `:`, `{`, `}`, whitespace, ...): a parse
  and a minification allocate 0.07 to 0.22 node per byte, the initial capacity is seldom exceeded
- when the capacity is exceeded, the columns are reallocated with twice the capacity and copied
- the capacity never shrinks, except when the arena is compacted

## What allocates nodes

| operation                                                 | allocated nodes                                                                 |
|-----------------------------------------------------------|---------------------------------------------------------------------------------|
| `parse()`                                                 | the nodes and the tokens of the tree. statement tokens are recycled            |
| minification                                              | the rules created when rules are merged or split, the shorthand declarations. the replaced nodes are detached, not freed |
| `render()`                                                | the tokens created by the color conversion and the gradient minification. identical colors and values are rendered once per render: a render allocates few nodes |
| `render()` with `withParents` or `Features::EXPAND_NESTING_RULES` | a copy of the rendered node (and of its parents), under a temporary stylesheet node that is detached after the render |
| visitors, `$arena->create*()`, `$arena->clone()`          | the created nodes                                                               |
| `$arena->detach()`, `$arena->replaceChild()`, ...         | nothing: the detached node keeps its memory                                    |

## Reclaiming memory

| method                            | effect                                                                                                      | ids      |
|-----------------------------------|-------------------------------------------------------------------------------------------------------------|----------|
| `$arena->mark(...$ids)`           | mark nodes to be released later (`EnumAstNodeStatus::Marked`)                                               | kept     |
| `$arena->release($id, $deep)`     | detach a node (and its descendants with `$deep`) and drop its data: string references, errors, minifier caches. without argument, every marked node is released with its descendants. the column memory is not reclaimed | kept     |
| `$arena->compact($errors)`        | drop the nodes that are not reachable from the root, renumber the remaining nodes in document order, shrink the columns to the remaining nodes (plus 3% and at least 64 nodes), drop the unused strings and the minifier caches. the `node` of the errors passed as argument (a variable, by reference) is remapped | **changed** |
| `$arena->trim($errors)`           | `$arena->release()` (the marked nodes) followed by `$arena->compact($errors)`                               | **changed** |
| `$arena->compactStrings()`        | drop the interned strings that are no longer referenced by any node. the nodes are not renumbered           | kept     |
| `$arena->recycle($id)`            | reuse the id of a detached leaf node (no parent, no tokens, no children) for the next allocation. the node must no longer be referenced anywhere | reused   |

`compact()` and `trim()` return the mapping of the old ids to the new ids (`0` when the node has been dropped): the ids
stored before the call must be updated. The root stylesheet keeps the id `1`.

```php
use TBela\CSS\EnumToken;
use function TBela\CSS\{render, transform};

$result = transform('/* a */ .a { color: red } /* b */ .b { margin: 0 }', ['minify' => false, 'removeComments' => false]);
$arena = $result->arena;

// a node id stored before the compaction
$node = $arena->getLastChild($result->ast);

// mark the comments of the stylesheet
for ($child = $arena->getFirstChild($result->ast); $child != 0; $child = $arena->getNextSibling($child)) {
    if ($arena->getType($child) == EnumToken::CommentNodeType) {
        $arena->mark($child);
    }
}

// release the marked nodes and compact the arena. the errors refer to nodes: they are remapped. they are passed by
// reference: the properties of a result are read-only, copy them to a variable
$errors = $result->errors;
$mapping = $arena->trim($errors);

// update the ids obtained before the call
$node = $mapping[$node]; // 0 if the node has been dropped

echo $arena->getSelector($node), PHP_EOL;
echo render($arena, $result->ast)->code;
```

Output:

```text
.b
.a{color:red}.b{margin:0}
```

### When to compact

- a long lived arena that is rendered many times with `withParents` or `Features::EXPAND_NESTING_RULES`: every render
  allocates a copy of the rendered nodes
- after removing a large part of the tree
- when the arena is kept in memory after the css has been rendered (a cache, a long running worker): the capacity is
  computed for the parse and the minification, the columns of the compacted arena are 2 to 8 times smaller for the
  stylesheets of the [benchmark](./performance.md)

An arena that is not used anymore does not need to be compacted.

### Releasing an arena

The memory of an arena is released as soon as the last PHP value that references it is released: the arena, the
result of `parse()` or `transform()` that holds it, and the object views of its nodes (`AstArenaNode`). There is no
garbage collection delay: PHP frees the arena when its reference count drops to zero. The freed memory is reused by the next
arenas: the memory of the process does not shrink, but it does not grow either when the results are released.

```php // skip
$result = transform($css);
$code = $result->code;

unset($result); // the arena is freed here, unless another variable references it
```

In a long running process (a worker, a queue consumer, a server), do not keep the results in a static cache when only
the code is needed: keep the code.

### Example

tailwind.css (2.4 MB), `transform()` with the default settings, PHP 8.6:

| step                                                       | `getCapacity()` | `getLastId()` | `getStringCount()` | columns |
|------------------------------------------------------------|----------------:|--------------:|-------------------:|--------:|
| after `transform()`                                        |         595,169 |       288,750 |             35,873 | 35.2 MB |
| after 10 more `render()`                                   |         595,169 |       288,750 |             35,873 | 35.2 MB |
| after a `render()` with `Features::EXPAND_NESTING_RULES`   |         595,169 |       519,355 |             36,866 | 35.2 MB |
| after `$arena->compact()`                                  |         225,552 |       218,717 |             27,555 | 13.3 MB |

## Caches and compaction

- the validation results of the declaration values are cached for the string table of the arena: `compact()` and
  `compactStrings()` replace the string table when the string ids change, the cached results are not reused with the
  new ids
- the minifier caches of the rules (parsed and optimized selectors) are dropped by `compact()` and by `release()`
- the values memoized while rendering (identical declarations, colors, functions, ... are rendered once) only live for
  the duration of a `render()` call: the rendered strings are not retained
