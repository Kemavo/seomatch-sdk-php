<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Tests\Fixtures;

/**
 * Request bodies exactly as SeoMatch sends them: JSON written by .NET's System.Text.Json with its default options
 * (property names as declared, HTML-sensitive and non-ASCII characters escaped as \uXXXX).
 *
 * The GUIDs are placeholders.
 */
final class SeoMatchCalls
{
    /** The API key; it has a letter so that upper-case variants differ. */
    public const KEY = '00000000-0000-4000-8000-00000000000a';

    public const ORGANIZATION_ID = '00000000-0000-4000-8000-000000000001';

    public const USER_ID = '00000000-0000-4000-8000-000000000002';

    public const PROJECT_ID = '00000000-0000-4000-8000-000000000003';

    public const IMAGE_NAME = '00000000-0000-4000-8000-000000000004';

    /** Create: the organization, user and project the article belongs to */
    public const CREATE = '{"organizationId":"00000000-0000-4000-8000-000000000001","userId":"00000000-0000-4000-8000-000000000002","projectId":"00000000-0000-4000-8000-000000000003"}';

    /** Culture: SeoMatch sends it lower-cased */
    public const CULTURE = '"pl-pl"';

    // "\x5C" is a backslash: these strings hold System.Text.Json's \uXXXX escapes literally.

    public const TITLE = "\"Jak wybra\x5Cu0107 najlepszy ekspres do kawy?\"";

    public const TITLE_TEXT = 'Jak wybrać najlepszy ekspres do kawy?';

    public const DESCRIPTION = "\"Por\x5Cu00F3wnanie ekspres\x5Cu00F3w przelewowych i kolbowych.\"";

    public const DESCRIPTION_TEXT = 'Porównanie ekspresów przelewowych i kolbowych.';

    /** Draft content: PascalCase property names */
    public const DRAFT = "{\"Content\":\"\x5Cu003Ch2\x5Cu003EWst\x5Cu0119p\x5Cu003C/h2\x5Cu003E\x5Cu003Cp\x5Cu003EKawa \x5Cu0026 ekspres \x5Cu2013 \x5Cu0022przewodnik\x5Cu0022.\x5Cu003C/p\x5Cu003E\",\"UserId\":\"00000000-0000-4000-8000-000000000002\"}";

    /** The same without a user, as SeoMatch sends it when the author did not change */
    public const DRAFT_WITHOUT_USER = "{\"Content\":\"\x5Cu003Cp\x5Cu003EDruga wersja.\x5Cu003C/p\x5Cu003E\",\"UserId\":null}";

    public const CONTENT_HTML = '<h2>Wstęp</h2><p>Kawa & ekspres – "przewodnik".</p>';

    /** Flags: an array of names */
    public const FLAGS = '["Ai"]';

    public const STATUS_SHOW = '"Show"';

    /** A UTC date with seven fractional digits */
    public const PUBLISHED_DATE = '"2026-12-07T09:30:00.1234567Z"';

    /** Publish with the content in the body (current SeoMatch versions) */
    public const PUBLISH_WITH_CONTENT = "{\"content\":\"\x5Cu003Cp\x5Cu003ETre\x5Cu015B\x5Cu0107 z publikacji.\x5Cu003C/p\x5Cu003E\"}";

    public const PUBLISHED_HTML = '<p>Treść z publikacji.</p>';

    /** A 1x1 PNG. */
    public static function png(): string
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
        if ($png === false) {
            throw new \LogicException('Bad PNG fixture.');
        }

        return $png;
    }
}
