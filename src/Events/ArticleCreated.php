<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Events;

/**
 * SeoMatch created a new article. It is empty: the title, content and the rest follow as separate events.
 *
 * Create a record for it (hidden until a {@see StatusChanged} says otherwise) and return its id and public URL.
 * The ids are lower-case GUIDs, or null when SeoMatch does not send them.
 */
final class ArticleCreated
{
    public function __construct(
        public readonly ?string $organizationId,
        public readonly ?string $projectId,
        public readonly ?string $userId,
    ) {
    }
}
