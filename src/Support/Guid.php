<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Support;

/**
 * GUIDs as .NET writes and reads them.
 */
final class Guid
{
    public const NIL = '00000000-0000-0000-0000-000000000000';

    /**
     * Returns the GUID in its canonical lowercase "8-4-4-4-12" form, or null when $value is not a GUID.
     * Accepts the formats .NET's Guid.TryParse accepts: D (with hyphens), N (32 digits), B ({...}) and P ((...)).
     */
    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        $length = strlen($value);
        if ($length >= 2 && (($value[0] === '{' && $value[$length - 1] === '}') || ($value[0] === '(' && $value[$length - 1] === ')'))) {
            $value = substr($value, 1, -1);
        }

        if (preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $value) === 1) {
            return strtolower($value);
        }

        if (preg_match('/^[0-9a-fA-F]{32}$/', $value) === 1) {
            return self::format(strtolower($value));
        }

        return null;
    }

    public static function isValid(?string $value): bool
    {
        return self::normalize($value) !== null;
    }

    /**
     * A random (version 4) GUID.
     */
    public static function v4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return self::format(bin2hex($bytes));
    }

    private static function format(string $hex): string
    {
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-'
            . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
    }
}
