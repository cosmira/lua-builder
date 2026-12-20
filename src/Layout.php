<?php

declare(strict_types=1);

namespace Cosmira\Lua;

/** @internal */
final class Layout
{
    /**
     * Surround a fragment without changing its internal lines.
     *
     * @param non-empty-list<string> $lines
     *
     * @return non-empty-list<string>
     */
    public static function wrap(string $before, array $lines, string $after): array
    {
        $lines[0] = $before.$lines[0];
        $lines[array_key_last($lines)] .= $after;

        return $lines;
    }

    /**
     * Join the end of one fragment to the start of the next.
     *
     * @param non-empty-list<string> $left
     * @param non-empty-list<string> $right
     *
     * @return non-empty-list<string>
     */
    public static function join(array $left, string $separator, array $right): array
    {
        $left[array_key_last($left)] .= $separator.array_shift($right);

        return [...$left, ...$right];
    }

    /**
     * Only indent builder lines. Newlines inside raw Lua stay inside their entry.
     *
     * @param list<string> $lines
     *
     * @return list<string>
     */
    public static function indent(array $lines): array
    {
        return array_map(static fn (string $line) => $line === '' ? '' : '    '.$line, $lines);
    }

    /**
     * Align operators when a chain spans multiple lines.
     *
     * @param non-empty-list<string>                             $first
     * @param non-empty-array<array-key, non-empty-list<string>> $rest
     *
     * @return non-empty-list<string>
     */
    public static function infix(array $first, string $operator, array $rest): array
    {
        $inline = self::inline([$first, ...$rest], ' '.$operator.' ');

        if ($inline !== null) {
            return ['('.$inline.')'];
        }

        $lines = [];
        foreach ($rest as $operand) {
            $operand[0] = $operator.' '.$operand[0];
            array_push($lines, ...$operand);
        }

        return self::wrap('(', [...$first, ...self::indent($lines)], ')');
    }

    /**
     * Keep values together when possible, otherwise put each on its own line.
     *
     * @param array<array-key, non-empty-list<string>> $items
     *
     * @return non-empty-list<string>
     */
    public static function sequence(array $items): array
    {
        $inline = self::inline($items, ', ');

        return $inline === null ? ['', ...self::commaLines($items), ''] : [$inline];
    }

    /**
     * Separate values without adding a trailing comma.
     *
     * @param array<array-key, non-empty-list<string>> $items
     *
     * @return list<string>
     */
    public static function commaLines(array $items): array
    {
        $lines = [];
        foreach ($items as $key => $item) {
            if ($key !== array_key_last($items)) {
                $item[array_key_last($item)] .= ',';
            }
            array_push($lines, ...$item);
        }

        return self::indent($lines);
    }

    /**
     * A raw fragment may itself contain a newline.
     *
     * @param array<array-key, non-empty-list<string>> $items
     */
    public static function inline(array $items, string $separator): ?string
    {
        $parts = [];
        foreach ($items as $item) {
            if (count($item) > 1 || str_contains($item[0], "\n")) {
                return null;
            }
            $parts[] = $item[0];
        }

        $source = implode($separator, $parts);

        return strlen($source) <= 80 ? $source : null;
    }
}
