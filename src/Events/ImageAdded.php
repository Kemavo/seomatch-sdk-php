<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Events;

use Kemavo\SeoMatch\ImageType;

/**
 * SeoMatch sent an image for the article. An image of type {@see ImageType::Header} is the cover image.
 *
 * The bytes were checked: they are a PNG, JPEG, GIF, WebP or AVIF image, whatever the request claimed. Sending an
 * image again under the same name replaces it.
 */
final class ImageAdded extends ArticleEvent
{
    /**
     * @param string   $name      The image name, a lower-case GUID (safe to use in file names)
     * @param string   $bytes     The image file
     * @param string   $mimeType  The MIME type read from the bytes, for example "image/png"
     * @param string   $extension The matching file extension without a dot: png, jpg, gif, webp or avif
     * @param int|null $width     Width in pixels, when it could be read
     * @param int|null $height    Height in pixels, when it could be read
     */
    public function __construct(
        string $articleId,
        public readonly string $name,
        public readonly ImageType $type,
        public readonly string $bytes,
        public readonly string $mimeType,
        public readonly string $extension,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
    ) {
        parent::__construct($articleId);
    }

    /**
     * A file name for the image: its name and extension, for example "<guid>.png".
     */
    public function fileName(): string
    {
        return $this->name . '.' . $this->extension;
    }

    /**
     * Size of the image in bytes.
     */
    public function size(): int
    {
        return strlen($this->bytes);
    }
}
