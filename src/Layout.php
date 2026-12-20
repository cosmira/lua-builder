<?php

declare(strict_types=1);

namespace Cosmira\Lua;

/** @internal */
final class Layout
{
    /**
     * Leave room for the enclosing statement and its indentation.
     */
    private const WIDTH = 80;

    /**
     * Keep short fragments together unless a child already spans several lines.
     */
    public static function fits(string $source): bool
    {
        return strlen($source) <= self::WIDTH && ! str_contains($source, "\n");
    }

    /**
     * Indent nonempty lines, skipping the contents of Lua long-bracket strings.
     */
    public static function indent(string $source): string
    {
        $pattern = <<<'REGEX'
            ~
                --(?!\[=*\[)[^\n]*+ (*SKIP)(*F)
              | "(?:[^"\\]++|\\.)*+" (*SKIP)(*F)
              | '(?:[^'\\]++|\\.)*+' (*SKIP)(*F)
              | \[(=*)\[.*?\]\1\] (*SKIP)(*F)
              | \n(?=[^\n])
            ~sx
            REGEX;

        $lines = "\n".$source;

        return substr(preg_replace($pattern, "\n    ", $lines) ?? $lines, 1);
    }

    /**
     * Align operators when a chain spans multiple lines.
     *
     * @param array<array-key, Expression> $rest
     */
    public static function infix(string $first, string $operator, array $rest): string
    {
        $separator = $operator.' ';
        $inline = $first.' '.$separator.implode(' '.$separator, $rest);

        if (self::fits($inline)) {
            return '('.$inline.')';
        }

        return '('.$first."\n".self::indent($separator.implode("\n".$separator, $rest)).')';
    }

    /**
     * Wrap only between complete values, preserving the final call's return count.
     *
     * @param array<array-key, string|Expression> $items
     */
    public static function sequence(array $items): string
    {
        $inline = implode(', ', $items);

        if (self::fits($inline)) {
            return $inline;
        }

        return "\n".self::indent(implode(",\n", $items))."\n";
    }
}
