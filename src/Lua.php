<?php

declare(strict_types=1);

namespace Cosmira\Lua;

final class Lua
{
    /**
     * Require every condition in order. An empty list passes.
     */
    public static function all(Expression ...$conditions): Expression
    {
        return $conditions === [] ? self::value(true) : self::combine('and', $conditions);
    }

    /**
     * Accept the first truthy condition. An empty list fails.
     */
    public static function any(Expression ...$conditions): Expression
    {
        return $conditions === [] ? self::value(false) : self::combine('or', $conditions);
    }

    /**
     * Keep a single expression intact and avoid nested pairs for longer lists.
     *
     * @param non-empty-array<array-key, Expression> $conditions
     */
    private static function combine(string $operator, array $conditions): Expression
    {
        $first = array_shift($conditions);

        if ($conditions === []) {
            return $first;
        }

        return Expression::raw(Layout::infix($first, $operator, $conditions));
    }

    /**
     * Start a chain from PHP data or reuse an existing Lua expression.
     */
    public static function value(mixed $value): Expression
    {
        return Expression::value($value);
    }

    /**
     * Quote UTF-8 text without escaping non-ASCII characters.
     */
    public static function text(string $value): Expression
    {
        return Expression::raw(Literal::text($value));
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
        return Expression::function($parameters, Block::capture($body));
    }
}
