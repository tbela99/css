<?php
// The arena, its iterators and the value functions

declare(strict_types=1);

namespace TBela\CSS\Tests;

use Error;
use PHPUnit\Framework\TestCase;
use TBela\CSS\AstArena;
use TBela\CSS\ColorType;
use TBela\CSS\EnumToken;
use TBela\CSS\PropertyList;
use TBela\CSS\Walker;
use TBela\CSS\WalkerOptionEnum;

use function TBela\CSS\convertColor;
use function TBela\CSS\okLabDistance;
use function TBela\CSS\parse;
use function TBela\CSS\parseDeclarations;
use function TBela\CSS\parseString;
use function TBela\CSS\renderValue;

final class ArenaTest extends TestCase
{
    public function testWalk(): void
    {
        $result = parse('a { color: blue } b { margin: 0 }');
        $arena = $result->arena;
        $types = [];

        $walker = $arena->walk($result->ast);
        $this->assertInstanceOf(Walker::class, $walker);

        foreach ($walker as $i => $id) {
            $types[] = [$i, $id, $arena->getType($id)];
        }

        $this->assertSame([[0, 1, 3], [1, 4, 5], [2, 9, 6], [3, 5, 5], [4, 13, 6]], $types);

        // a filter: the declarations are ignored
        $types = [];
        $filter = fn (AstArena $arena, int $node) => $arena->getType($node) === EnumToken::DeclarationNodeType ? WalkerOptionEnum::Ignore : null;

        foreach ($arena->walk($result->ast, $filter) as $id) {
            $types[] = $arena->getType($id);
        }

        $this->assertSame([EnumToken::StyleSheetNodeType, EnumToken::RuleNodeType, EnumToken::RuleNodeType], $types);
    }

    public function testTheArenaMethods(): void
    {
        $arena = new AstArena();
        $id = $arena->createToken(EnumToken::LengthTokenType, 3, 'px');

        $this->assertSame(EnumToken::LengthTokenType, $arena->getType($id));
        $this->assertSame(3, $arena->getNumericValue($id));

        $arena->setNumericValue($id, 4.5);

        $this->assertSame(4.5, $arena->getNumericValue($id));
        $this->assertSame('4.5px', renderValue($arena, $id));
        $this->assertSame(1, $arena->root);
        $this->assertIsArray($arena->dataTypes);
        $this->assertSame(EnumToken::LengthTokenType, $arena->dataTypes[$id]);
        $this->assertSame('dataTypes', AstArena::columns()[0]);

        try {
            $arena->notAMethod();
            $this->fail('the method was called');
        } catch (Error $e) {
            $this->assertStringContainsString('notAMethod', $e->getMessage());
        }
    }

    public function testParseDeclarationsAndPropertyList(): void
    {
        $declarations = parseDeclarations('margin-top: 1px; margin-left: 1px; margin-right: 1px; margin-bottom: 1px');
        $list = new PropertyList($declarations['arena']);

        foreach ($declarations['nodes'] as $node) {
            $this->assertSame($list, $list->addDeclaration($node));
        }

        $values = [];

        foreach ($list as $declaration) {
            $values[] = renderValue($declarations['arena'], $declaration);
        }

        $this->assertSame(['margin-top:1px', 'margin-left:1px', 'margin-right:1px', 'margin-bottom:1px'], $values);
    }

    public function testColors(): void
    {
        $arena = new AstArena();
        $ids = parseString($arena, 'red blue');

        $this->assertSame([2, 3, 4], $ids);
        $this->assertSame('red', renderValue($arena, convertColor($arena, $ids[0], ColorType::HSL)));
        $this->assertSame(0.53709, round(okLabDistance($arena, $ids[0], $ids[2]), 5));
    }
}
