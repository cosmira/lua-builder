<?php

declare(strict_types=1);

namespace Cosmira\Lua;

use InvalidArgumentException;

/** @internal */
final class Literal
{
    /**
     * Encode a value at its current nesting depth, preserving embedded expressions.
     */
    public static function encode(mixed $value, int $depth = 0): string
    {
        if ($depth > 64) {
            throw new InvalidArgumentException('Lua values cannot exceed 64 levels of nesting.');
        }

        if ($value instanceof Expression) {
            return $value->toLua();
        }

        if (is_array($value)) {
            return self::table($value, $depth);
        }

        return self::scalar($value);
    }

    /**
     * Render scalar literals and nil, rejecting unsupported PHP types.
     */
    private static function scalar(mixed $value): string
    {
        return match (true) {
            $value === null              => 'nil',
            is_bool($value)              => $value ? 'true' : 'false',
            is_int($value)               => (string) $value,
            is_float($value)             => self::number($value),
            is_string($value)            => self::quote($value),
            default                      => throw new InvalidArgumentException(
                'Unsupported Lua value: '.get_debug_type($value),
            ),
        };
    }

    /**
     * Keep enough digits for a round trip and mark whole floats with a decimal point.
     */
    private static function number(float $value): string
    {
        if (! is_finite($value)) {
            throw new InvalidArgumentException('Lua numeric literals must be finite.');
        }

        $number = sprintf('%.17h', $value);

        return strpbrk($number, '.e') === false ? $number.'.0' : $number;
    }

    /**
     * Escape arbitrary bytes with fixed-width digits so adjacent numbers stay separate.
     */
    private static function quote(string $value): string
    {
        $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $value);
        $escaped = preg_replace_callback(
            '/[\x00-\x1f\x7f-\xff]/',
            static fn (array $match): string => sprintf('\\%03d', ord($match[0])),
            $escaped,
        );

        return '"'.$escaped.'"';
    }

    /**
     * Use implicit one-based indices for lists and preserve explicit keys otherwise.
     *
     * @param array<array-key, mixed> $value
     */
    private static function table(array $value, int $depth): string
    {
        $list = array_is_list($value);
        $entries = [];

        foreach ($value as $key => $item) {
            $encoded = self::encode($item, $depth + 1);
            $entries[] = $list ? $encoded : '['.self::encode($key).'] = '.$encoded;
        }

        return '{'.Layout::sequence($entries).'}';
    }
}
