<?php
// The functions of the extension. The expected values are the results of the javascript bindings for the same calls.

declare(strict_types=1);

namespace TBela\CSS\Tests;

use Error;
use TBela\CSS\AstArena;
use TBela\CSS\AstArenaNode;
use TBela\CSS\EnumToken;
use TBela\CSS\ParseResult;
use TBela\CSS\RenderResult;
use TBela\CSS\SourceMap;
use TBela\CSS\TransformResult;

use function TBela\CSS\dirname;
use function TBela\CSS\parse;
use function TBela\CSS\parseSyntax;
use function TBela\CSS\render;
use function TBela\CSS\resolve;
use function TBela\CSS\transform;

final class ApiTest extends TestCase
{
    public function testVersion(): void
    {
        $package = json_decode(file_get_contents(\dirname(__DIR__, 2) . '/package.json'), true);

        $this->assertSame($package['version'], \TBela\CSS\VERSION);
        $this->assertSame($package['version'], phpversion('css_parser'));
    }

    public function testTransform(): void
    {
        $result = transform('.a { color: #ff0000; width: calc(1px + 2px) } .b { color: red }');

        $this->assertInstanceOf(TransformResult::class, $result);
        $this->assertSame('.a{color:red;width:3px}.b{color:red}', $result->code);
        $this->assertSame([], $result->errors);
        // the times are numbers of milliseconds
        $this->assertIsFloat($result->stats['total']);
        $this->assertIsInt($result->ast);
        $this->assertInstanceOf(AstArena::class, $result->arena);
    }

    public function testTransformOptions(): void
    {
        $this->assertSame(".a {\n color: red\n}", transform('.a { color: #ff0000; }', ['minify' => false, 'beautify' => true])->code);
        $this->assertSame('.a{color:red}', transform(['input' => '.a { color: #ff0000; }'])->code);
    }

    public function testPreserveDeclarations(): void
    {
        $css = '.a{width:1px;width:calc(1px + 1vw);color:red;color:blue}';

        $this->assertSame('.a{width:calc(1px + 1vw);color:blue}', transform($css)->code);
        $this->assertSame('.a{width:1px;width:calc(1px + 1vw);color:blue}', transform($css, ['preserveDeclarations' => 'width'])->code);
        $this->assertSame('.a{width:1px;width:calc(1px + 1vw);color:blue}', transform($css, ['preserveDeclarations' => ['width']])->code);
        // merged with the string and array forms of removeDuplicateDeclarations
        $this->assertSame('.a{width:1px;width:calc(1px + 1vw);color:red;color:blue}', transform($css, ['preserveDeclarations' => ['width'], 'removeDuplicateDeclarations' => 'color'])->code);
        $this->assertSame([], transform($css, ['preserveDeclarations' => ['width']])->errors);

        try {
            transform($css, ['preserveDeclarations' => 5]);
            $this->fail('a number was accepted');
        } catch (\TypeError $e) {
            $this->assertStringContainsString('preserveDeclarations', $e->getMessage());
        }
    }

    public function testTheSyncFunctionsAreAliases(): void
    {
        $this->assertSame(transform('.a { color: #ff0000; }')->code, \TBela\CSS\transformSync('.a { color: #ff0000; }')->code);
        $this->assertInstanceOf(TransformResult::class, \TBela\CSS\transformSync(['input' => '.a{color:red}']));
        $this->assertInstanceOf(ParseResult::class, \TBela\CSS\parseSync('a { color: blue }'));
    }

    public function testTheResultsAreReadOnly(): void
    {
        $result = transform('.a{color:red}');

        try {
            $result->code = '';
            $this->fail('the property was modified');
        } catch (Error $e) {
            $this->assertStringContainsString('readonly', $e->getMessage());
        }

        $this->assertSame('.a{color:red}', $result->toArray()['code']);
        $this->assertSame('.a{color:red}', json_decode(json_encode($result), true)['code']);
    }

    public function testParseAndTheNodeViews(): void
    {
        $result = parse('a { color: blue } b { margin: 0 }');
        $this->assertInstanceOf(ParseResult::class, $result);

        $arena = $result->arena;
        $ast = $arena->toObject($result->ast);

        $this->assertInstanceOf(AstArenaNode::class, $ast);
        $this->assertSame(EnumToken::StyleSheetNodeType, $ast->typ);
        $this->assertCount(2, $ast->chi);
        $this->assertSame('a', $ast->chi[0]->sel);
        $this->assertSame($arena, $ast->getArena());
        $this->assertSame($arena, $result->arena);
        $this->assertSame($result->ast, $ast->getId());

        $rule = $ast->chi[0];
        $rule->sel = 'a, .x';
        $this->assertSame('a, .x{color:blue}b{margin:0}', render($arena, $result->ast)->code);

        $json = json_decode(json_encode($ast->chi[1]), true);
        $this->assertSame(EnumToken::RuleNodeType, $json['typ']);
        $this->assertSame('b', $json['sel']);
        $this->assertSame('margin', $json['chi'][0]['nam']);
        $this->assertSame(['sta' => 18, 'end' => 33], array_intersect_key($json['loc'], ['sta' => 0, 'end' => 0]));
        $this->assertTrue(isset($rule->sel));
        $this->assertFalse(isset($rule->unknown));
    }

    public function testRender(): void
    {
        $result = parse('a { color: blue } b { margin: 0 }');
        $render = render($result->arena, $result->ast, ['beautify' => true]);

        $this->assertInstanceOf(RenderResult::class, $render);
        $this->assertSame("a {\n color: blue\n}\nb {\n margin: 0\n}", $render->code);
    }

    public function testParseSyntaxResolveDirname(): void
    {
        $this->assertSame('[{"typ":28,"chi":[[{"typ":2,"val":"length"}],[{"typ":1,"val":"auto"}]]}]', json_encode(parseSyntax('<length> | auto')));
        $this->assertSame(['absolute' => '/x/a.css', 'relative' => '../../a.css'], resolve('../a.css', '/x/y/'));
        $this->assertSame('/a/b', dirname('/a/b/c.css'));
    }

    public function testSourceMaps(): void
    {
        $result = transform('.a { color: rgb(255 0 0 / 50%) }', ['sourcemap' => true, 'src' => 'a.css']);

        $this->assertSame('.a{color:#ff000080}', $result->code);
        $this->assertInstanceOf(SourceMap::class, $result->map);
        $this->assertSame('{"version":3,"sources":["a.css"],"sourcesContent":[".a { color: rgb(255 0 0 / 50%) }"],"mappings":"AAAA"}', json_encode($result->map, JSON_UNESCAPED_SLASHES));
        $this->assertStringStartsWith('data:application/json;charset=utf-8;base64,eyJ2ZXJzaW9uIjozL', $result->map->toUrl());

        $map = new SourceMap((string) $result->map);
        $this->assertSame($result->map->toJson(), $map->toJson());
    }
}
