<?php

declare(strict_types=1);

namespace Cosmira\Lua;

final class Lua
{
    /**
     * Start a chain from PHP data or reuse an existing Lua expression.
     */
    public static function value(mixed $value): Expression
    {
        return Expression::value($value);
    }

    /**
     * Read a Lua variable or a dotted path such as context.date.
     */
    public static function var(string $name): Expression
    {
        return Expression::name($name);
    }

    /**
     * Use the result of a named Lua function in another expression.
     */
    public static function call(string $name, mixed ...$arguments): Expression
    {
        return self::var($name)->call(...$arguments);
    }

    /**
     * Start an empty script with its own statement list.
     */
    public static function script(): Script
    {
        return new Script;
    }

    /**
     * Capture the callback body as an anonymous Lua function.
     *
     * @param list<string>            $parameters
     * @param callable(Script): mixed $body
     */
    public static function function(array $parameters, callable $body): Expression
    {
        $script = new Script;
        $body($script);

        return Expression::function($parameters, $script->toBlock());
    }
}
