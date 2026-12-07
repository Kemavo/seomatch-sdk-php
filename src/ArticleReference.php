<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch;

/**
 * Where an article created by SeoMatch lives on your site: the answer to {@see Events\ArticleCreated}.
 *
 * SeoMatch keeps both values. It sends the id back in the path of every later call
 * (/api/articles/{id}/...) and shows the URL as the article link.
 */
final class ArticleReference
{
    /** Your id of the article: 1 to 64 characters of A-Z, a-z, 0-9, "_" and "-". */
    public readonly string $id;

    /** The absolute http(s) URL of the article on your site. */
    public readonly string $url;

    /**
     * @param string|int $id  Your id of the article, for example a database key or a GUID
     * @param string     $url The absolute URL of the article, for example "https://example.com/blog/42"
     *
     * @throws \InvalidArgumentException when the id is not URL-safe or the URL is not absolute
     */
    public function __construct(string|int $id, string $url)
    {
        $id = trim((string) $id);
        if (preg_match(Server::ID_PATTERN, $id) !== 1) {
            throw new \InvalidArgumentException(
                'The article id must be 1 to 64 characters of A-Z, a-z, 0-9, "_" and "-": SeoMatch sends it back in URLs.'
            );
        }

        $url = trim($url);
        if (preg_match('~^https?://[^\s/?#@]+(?:[/?#]\S*)?$~i', $url) !== 1) {
            throw new \InvalidArgumentException('The article URL must be an absolute http(s) URL such as https://example.com/blog/42.');
        }

        $this->id = $id;
        $this->url = $url;
    }
}
