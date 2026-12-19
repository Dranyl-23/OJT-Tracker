<?php

namespace App\Support;

final class SqlLike
{
    public const ESCAPE_CHAR = '!';

    /**
     * Build a wildcard-safe LIKE pattern matching substring queries with ESCAPE '!'.
     */
    public static function contains(string $query): string
    {
        $escaped = str_replace(
            [self::ESCAPE_CHAR, '%', '_'],
            [self::ESCAPE_CHAR.self::ESCAPE_CHAR, self::ESCAPE_CHAR.'%', self::ESCAPE_CHAR.'_'],
            trim($query),
        );

        return "%{$escaped}%";
    }
}
