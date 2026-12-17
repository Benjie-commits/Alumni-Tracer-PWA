<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Normalizer;

/**
 * The few SQL expressions that differ between PostgreSQL (Supabase) and MySQL, in one place.
 *
 * MySQL's utf8mb4 collation ignores case and accents by itself; PostgreSQL compares text exactly, so
 * there the stored text and the typed text are both folded (accents removed, lower-cased) first.
 *
 * Column names passed in are written into the SQL: they must come from code, never from a request.
 */
final class Sql
{
    public static function isPostgres(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }

    /** An SQL text expression, made ready to compare with foldText(). */
    public static function fold(string $expression): string
    {
        return self::isPostgres()
            ? "lower(regexp_replace(normalize({$expression}, NFD), '[\\u0300-\\u036f]', '', 'g'))"
            : $expression;
    }

    /** The same folding for a value that was typed in. */
    public static function foldText(string $value): string
    {
        if (! self::isPostgres()) {
            return $value;
        }

        $decomposed = Normalizer::normalize($value, Normalizer::FORM_D);

        return mb_strtolower((string) preg_replace('/[\x{0300}-\x{036f}]/u', '', $decomposed === false ? $value : $decomposed));
    }

    /** A LIKE pattern matching text that contains $term, with % and _ taken literally. */
    public static function contains(string $term): string
    {
        return '%'.addcslashes(self::foldText($term), '%_\\').'%';
    }

    /** The last nine digits of a phone column, however it was typed ("0700 123-456" and "+256700123456" agree). */
    public static function lastNineDigits(string $column): string
    {
        $flag = self::isPostgres() ? ", 'g'" : ''; // MySQL replaces every match already

        return "RIGHT(REGEXP_REPLACE(COALESCE({$column}, ''), '[^0-9]', ''{$flag}), 9)";
    }

    /** A row id from a URL or form. Anything that is not one matches nothing, instead of being a database error. */
    public static function id(mixed $value): int
    {
        return is_scalar($value) && ctype_digit((string) $value) ? (int) $value : 0;
    }

    /** A year from a URL or form, kept inside what the column can hold. */
    public static function year(mixed $value): int
    {
        return min(self::id($value), 9999);
    }
}
