<?php

declare(strict_types=1);

namespace Cosmira\Lua;

use InvalidArgumentException;

/** @internal */
final class Identifier
{
    /**
     * Keywords reserved across the supported Lua versions.
     */
    private const RESERVED = [
        'and', 'break', 'do', 'else', 'elseif', 'end', 'false', 'for',
        'function', 'goto', 'if', 'in', 'local', 'nil', 'not', 'or', 'repeat',
        'return', 'then', 'true', 'until', 'while',
    ];

    /**
     * Reject keywords and names outside the portable Lua identifier syntax.
     */
    public static function validate(string $name): string
    {
        $valid = preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $name) === 1;

        if (! $valid || in_array($name, self::RESERVED, true)) {
            throw new InvalidArgumentException('Invalid Lua identifier: '.$name);
        }

        return $name;
    }

    /**
     * Validate distinct names and join them in declaration order.
     *
     * @param array<array-key, string> $names
     */
    public static function parameters(array $names): string
    {
        if (! array_is_list($names) || count(array_unique($names)) !== count($names)) {
            throw new InvalidArgumentException('Parameters must be a list of unique identifiers.');
        }

        return implode(', ', array_map(self::validate(...), $names));
    }
}
