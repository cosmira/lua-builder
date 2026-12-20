<?php

declare(strict_types=1);

namespace Cosmira\Lua\Tests\Unit;

use Cosmira\Lua\Expression;
use Cosmira\Lua\Lua;
use Cosmira\Lua\Script;
use PHPUnit\Framework\TestCase;

final class FormattingTest extends TestCase
{
    public function testNestedConfigurationKeepsShortListsTogether(): void
    {
        $script = Lua::script()
            ->local('enabled', true)
            ->comment('Runtime configuration')
            ->function('GetConfig', [], fn (Script $lua) => $lua->return([
                'mail' => [
                    'enabled'    => Lua::var('enabled'),
                    'ports'      => [25, 465, 587],
                    'recipients' => ['a@example.test', 'b@example.test'],
                ],
            ]));

        self::assertSame(<<<'LUA'
            local enabled = true;

            -- Runtime configuration
            function GetConfig()
                return {
                    ["mail"] = {
                        ["enabled"] = enabled,
                        ["ports"] = {25, 465, 587},
                        ["recipients"] = {"a@example.test", "b@example.test"}
                    }
                };
            end

            LUA, $script->toLua());
    }

    public function testCallsAndReturnsWrapBetweenValuesOnly(): void
    {
        $first = str_repeat('a', 40);
        $second = str_repeat('b', 35);

        $script = Lua::script()
            ->call('notify', $first, $second)
            ->return($first, $second);

        self::assertSame(<<<LUA
            notify(
                "$first",
                "$second"
            );

            return
                "$first",
                "$second";

            LUA, $script->toLua());
    }

    public function testListsStayInlineThroughEightyColumns(): void
    {
        $first = str_repeat('a', 40);
        $second = str_repeat('b', 34);

        $script = Lua::script()->call('send', $first, $second);

        self::assertSame("send(\"$first\", \"$second\");\n", $script->toLua());
    }

    public function testLongConditionsKeepTheirGrouping(): void
    {
        $condition = Lua::var('context.department')->equals('engineering')
            ->and(Lua::var('context.attachment.extension')->equals('pdf'));

        $script = Lua::script()->if($condition, fn (Script $lua) => $lua->call('apply'));

        self::assertSame(<<<'LUA'
            if ((context.department == "engineering")
                and (context.attachment.extension == "pdf")) then
                apply();
            end

            LUA, $script->toLua());
    }

    public function testMultilineAssignmentsStaySeparateFromFollowingCalls(): void
    {
        $script = Lua::script()
            ->local('run', Lua::function([], fn (Script $lua) => $lua->return(true)))
            ->call('run')
            ->call('finish');

        self::assertSame(<<<'LUA'
            local run = function ()
                return true;
            end;

            run();
            finish();

            LUA, $script->toLua());
    }

    public function testShortMultilineFragmentsPreserveLongStringContents(): void
    {
        $script = Lua::script()->return([Expression::raw("[=[one\ntwo]=]"), 'three']);

        self::assertSame("return {\n    [=[one\ntwo]=],\n    \"three\"\n};\n", $script->toLua());
    }

    public function testSingleTableArgumentStaysAttachedToTheCall(): void
    {
        $argument = ['first' => '[[', 'second' => str_repeat('x', 64), 'last' => ']]'];

        $source = Lua::script()->call('configure', $argument)->toLua();

        self::assertSame(<<<LUA
            configure({
                ["first"] = "[[",
                ["second"] = "{$argument['second']}",
                ["last"] = "]]"
            });

            LUA, $source);
    }

    public function testIndentationCannotDiscardValuesWhenTheRegexLimitIsReached(): void
    {
        $literal = '[=['.str_repeat('x', 200).']=]';
        $previous = ini_set('pcre.backtrack_limit', '32');

        try {
            $source = Lua::script()->return([Expression::raw($literal)])->toLua();
        } finally {
            ini_set('pcre.backtrack_limit', $previous);
        }

        self::assertSame("return {\n    $literal\n};\n", $source);
    }

    public function testOnlyTheFirstLineOfRawSourceReceivesTheOuterIndent(): void
    {
        $raw = "first()\n  second()\n\n-- third\r\nlast()";
        $script = Lua::script()->scope(fn (Script $lua) => $lua
            ->raw($raw)
            ->call('finish'));

        self::assertSame("do\n    $raw\n\n    finish();\nend\n", $script->toLua());
    }

    public function testAFunctionInAReturnedTableKeepsItsOwnLayout(): void
    {
        $payload = Expression::raw("[==[one\n  two\nthree]==]");
        $read = Lua::function([], fn (Script $lua) => $lua->return($payload));

        $script = Lua::script()->return(['read' => $read]);

        self::assertSame(<<<LUA
            return {
                ["read"] = function ()
                    return $payload;
                end
            };

            LUA, $script->toLua());
    }

    public function testCommentTextDoesNotChangeTheIndentationOfLaterStatements(): void
    {
        $script = Lua::script()->scope(fn (Script $lua) => $lua
            ->comment("Don't read [[ as a string")
            ->call('start')
            ->comment("Don't stop at ]]")
            ->call('finish'));

        self::assertSame(<<<'LUA'
            do
                -- Don't read [[ as a string
                start();

                -- Don't stop at ]]
                finish();
            end

            LUA, $script->toLua());
    }

    public function testConditionListsPreserveOrderAndGroupAlternatives(): void
    {
        $ready = Lua::var('ready');
        $allowed = Lua::any(Lua::var('owner'), Lua::var('admin'));

        self::assertSame('true', (string) Lua::all());
        self::assertSame('false', (string) Lua::any());
        self::assertSame($ready, Lua::all($ready));
        self::assertSame($ready, Lua::any($ready));
        self::assertSame('(ready and (owner or admin) and active)', (string) Lua::all($ready, $allowed, Lua::var('active')));
    }

    public function testLongConditionsAlignWithoutNestingEachPair(): void
    {
        $name = str_repeat('a', 80);

        self::assertSame("($name\n    or b\n    or c)", (string) Lua::any(Lua::var($name), Lua::var('b'), Lua::var('c')));
    }

    public function testCarriageReturnEndsACommentBeforeALongString(): void
    {
        $raw = "-- note\rlocal name = [[first\nsecond]]";

        $script = Lua::script()->scope(fn (Script $lua) => $lua->raw($raw));

        self::assertSame("do\n    $raw\nend\n", $script->toLua());
    }

    public function testCallingAMultilineFunctionKeepsItsBodyAndFollowingConditions(): void
    {
        $ready = Lua::function([], fn (Script $lua) => $lua->return(true))->call();
        $checks = ['ready' => $ready, 'active' => Lua::var('active')];

        $script = Lua::script()->if(Lua::all(...$checks), fn (Script $lua) => $lua->call('run'));

        self::assertSame(<<<'LUA'
            if ((function ()
                return true;
            end)()
                and active) then
                run();
            end

            LUA, $script->toLua());
    }
}
