<?php

declare(strict_types=1);

namespace Cosmira\Lua;

use Stringable;

/** @internal */
final readonly class Layout implements Stringable
{
    /**
     * Only the builder creates lines. A raw fragment stays in one entry, even with newlines.
     *
     * @param list<string> $lines
     */
    public function __construct(private array $lines) {}

    /**
     * Join fragments on the current line without flattening nested layouts.
     */
    public static function line(string|self|Expression ...$parts): string|self
    {
        $lines = [''];

        foreach ($parts as $part) {
            $source = $part instanceof Expression ? $part->layout() : $part;
            $last = array_key_last($lines);

            if (is_string($source)) {
                $lines[$last] .= $source;

                continue;
            }

            $rows = $source->lines;
            $lines[$last] .= array_shift($rows);
            array_push($lines, ...$rows);
        }

        return count($lines) === 1 ? $lines[0] : new self($lines);
    }

    /**
     * Place each fragment on a new line.
     */
    public static function stack(string|self|Expression ...$parts): self
    {
        $lines = [];
        foreach ($parts as $part) {
            array_push($lines, ...self::rows($part));
        }

        return new self($lines);
    }

    /**
     * Keep literal strings opaque at every nesting depth.
     *
     * @return list<string>
     */
    private static function rows(string|self|Expression $part): array
    {
        $source = $part instanceof Expression ? $part->layout() : $part;

        return $source instanceof self ? $source->lines : [$source];
    }

    /**
     * Indent only the lines we own, leaving blank separators empty.
     */
    public function indent(): self
    {
        return new self(array_map(
            static fn (string $line): string => $line === '' ? '' : '    '.$line,
            $this->lines,
        ));
    }

    /**
     * Keep short fragments together unless a child spans several lines.
     */
    public static function fits(string $source): bool
    {
        return strlen($source) <= 80 && ! str_contains($source, "\n");
    }

    /**
     * Align operators when a chain spans multiple lines.
     *
     * @param array<array-key, Expression> $rest
     */
    public static function infix(
        string|self|Expression $first,
        string $operator,
        array $rest,
    ): string|self {
        $inline = $first.' '.$operator.' '.implode(' '.$operator.' ', $rest);

        if (self::fits($inline)) {
            return '('.$inline.')';
        }

        $lines = array_map(fn (Expression $item) => self::line($operator.' ', $item), $rest);

        return self::stack(
            self::line('(', $first),
            self::line(self::stack(...$lines)->indent(), ')'),
        );
    }

    /**
     * Wrap only between complete values.
     *
     * @param array<array-key, string|self|Expression> $items
     */
    public static function sequence(array $items): string|self
    {
        $inline = implode(', ', $items);

        if (self::fits($inline)) {
            return $inline;
        }

        return self::stack('', self::commaLines($items), '');
    }

    /**
     * Preserve the last call's return count by avoiding extra parentheses.
     *
     * @param array<array-key, string|self|Expression> $items
     */
    public static function commaLines(array $items): self
    {
        $lines = [];
        foreach ($items as $key => $item) {
            $lines[] = $key === array_key_last($items) ? $item : self::line($item, ',');
        }

        return self::stack(...$lines)->indent();
    }

    /**
     * Flatten the layout only when emitting Lua.
     */
    public function __toString(): string
    {
        return implode("\n", $this->lines);
    }
}
