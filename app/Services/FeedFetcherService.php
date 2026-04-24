<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Source;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;

class FeedFetcherService
{
    private const REQUEST_TIMEOUT_SECONDS = 15;
    private const CONNECT_TIMEOUT_SECONDS = 5;
    private const RECENT_DAYS = 7;
    private const MAX_ITEMS_PER_FEED = 50;

    /**
     * @return array{source_id:int, source_name:string, parsed:int, created:int, skipped:int}
     */
    public function fetchSource(Source $source): array
    {
        $parsedItems = $this->downloadFeedItems($source);
        $created = 0;
        $skipped = 0;
        $fetchedAt = now();

        foreach ($parsedItems as $item) {
            if (! isset($item['title'], $item['url']) || blank($item['title']) || blank($item['url'])) {
                $skipped++;
                continue;
            }

            $sanitizedRawContent = $this->sanitizeRawContent($item['raw_content'] ?? null);

            $article = Article::query()->firstOrCreate(
                ['url' => $item['url']],
                [
                    'source_id' => $source->id,
                    'external_id' => $item['external_id'] ?? null,
                    'title' => $item['title'],
                    'slug' => $this->buildSlug($item['title'], $item['url']),
                    'excerpt' => $item['excerpt'] ?? $this->makeExcerptFromRaw($sanitizedRawContent),
                    'raw_content' => $sanitizedRawContent,
                    'published_at' => $item['published_at'] ?? null,
                    'fetched_at' => $fetchedAt,
                    'language' => $item['language'] ?? null,
                    'image_url' => $item['image_url'] ?? null,
                    'reddit_score' => $item['reddit_score'] ?? null,
                    'reddit_comments' => $item['reddit_comments'] ?? null,
                ]
            );

            if ($article->wasRecentlyCreated) {
                $created++;
            } else {
                $skipped++;
            }
        }

        return [
            'source_id' => $source->id,
            'source_name' => $source->name,
            'parsed' => count($parsedItems),
            'created' => $created,
            'skipped' => $skipped,
        ];
    }

    /**
     * @return array{source_id:int, source_name:string, parsed:int}
     */
    public function testSource(Source $source): array
    {
        $parsedItems = $this->downloadFeedItems($source);

        return [
            'source_id' => $source->id,
            'source_name' => $source->name,
            'parsed' => count($parsedItems),
        ];
    }

    /**
     * @return array<int, array{
     *     title:string,
     *     url:string,
     *     excerpt:?string,
     *     raw_content:?string,
     *     published_at:?Carbon,
     *     image_url:?string,
     *     external_id:?string,
     *     language:?string,
     *     reddit_score:?int,
     *     reddit_comments:?int
     * }>
     */
    private function parseFeed(string $xmlContent, Source $source): array
    {
        $xml = $this->loadXml($xmlContent);

        if (isset($xml->channel)) {
            return $this->parseRss($xml);
        }

        if ($xml->getName() === 'feed') {
            if ($this->isRedditSource($source)) {
                return $this->parseRedditAtom($xml);
            }

            return $this->parseAtom($xml);
        }

        throw new RuntimeException('Unsupported feed format. Expected RSS or Atom.');
    }

    /**
     * @return array<int, array{
     *     title:string,
     *     url:string,
     *     excerpt:?string,
     *     raw_content:?string,
     *     published_at:?Carbon,
     *     image_url:?string,
     *     external_id:?string,
     *     language:?string,
     *     reddit_score:?int,
     *     reddit_comments:?int
     * }>
     */
    private function downloadFeedItems(Source $source): array
    {
        $statusMessagePrefix = $this->isRedditSource($source) ? 'Reddit feed request failed' : 'Feed request failed';

        $response = Http::accept('application/rss+xml, application/xml, text/xml;q=0.9, */*;q=0.8')
            ->withUserAgent($this->userAgentForSource($source))
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->timeout(self::REQUEST_TIMEOUT_SECONDS)
            ->retry(2, 300, throw: false)
            ->get($source->feed_url);

        if (! $response->successful()) {
            $status = $response->status();
            $hint = '';

            if ($this->isRedditSource($source) && $status === 403) {
                $hint = ' Reddit rejected the request (HTTP 403). Check User-Agent and rate limit.';
            }

            if ($this->isRedditSource($source) && $status === 429) {
                $hint = ' Reddit rate limit reached (HTTP 429).';
            }

            throw new RuntimeException("{$statusMessagePrefix}: HTTP {$status}.{$hint}");
        }

        return $this->parseFeed($response->body(), $source);
    }

    /**
     * @return array<int, array{
     *     title:string,
     *     url:string,
     *     excerpt:?string,
     *     raw_content:?string,
     *     published_at:?Carbon,
     *     image_url:?string,
     *     external_id:?string,
     *     language:?string,
     *     reddit_score:?int,
     *     reddit_comments:?int
     * }>
     */
    private function parseRss(SimpleXMLElement $xml): array
    {
        $items = [];
        $threshold = now()->subDays(self::RECENT_DAYS);
        $channelLanguage = $this->normalizeText((string) $xml->channel->language);

        foreach ($xml->channel->item as $item) {
            $publishedAt = $this->parseDate(
                (string) $item->pubDate,
                $this->readNamespaceValue($item, 'dc', 'date')
            );

            if ($publishedAt && $publishedAt->lt($threshold)) {
                continue;
            }

            $title = $this->normalizeText((string) $item->title);
            $url = $this->extractRssItemUrl($item);

            if (! $title || ! $url) {
                continue;
            }

            $rawContent = $this->readNamespaceValue($item, 'content', 'encoded');
            $rawContent ??= $this->nullIfEmpty((string) $item->description);
            $excerpt = $this->makeExcerpt(
                $this->nullIfEmpty((string) $item->description)
                    ?? $this->readNamespaceValue($item, 'content', 'encoded')
            );

            $items[] = [
                'title' => $title,
                'url' => $url,
                'excerpt' => $excerpt,
                'raw_content' => $rawContent,
                'published_at' => $publishedAt,
                'image_url' => $this->extractImageUrl($item, $rawContent),
                'external_id' => $this->normalizeText((string) $item->guid),
                'language' => $this->readNamespaceValue($item, 'dc', 'language') ?? $channelLanguage,
                'reddit_score' => null,
                'reddit_comments' => null,
            ];

            if (count($items) >= self::MAX_ITEMS_PER_FEED) {
                break;
            }
        }

        return $items;
    }

    /**
     * @return array<int, array{
     *     title:string,
     *     url:string,
     *     excerpt:?string,
     *     raw_content:?string,
     *     published_at:?Carbon,
     *     image_url:?string,
     *     external_id:?string,
     *     language:?string,
     *     reddit_score:?int,
     *     reddit_comments:?int
     * }>
     */
    private function parseAtom(SimpleXMLElement $xml): array
    {
        $items = [];
        $threshold = now()->subDays(self::RECENT_DAYS);
        $feedLanguage = $this->extractXmlLanguage($xml);

        foreach ($xml->entry as $entry) {
            $publishedAt = $this->parseDate((string) $entry->published, (string) $entry->updated);

            if ($publishedAt && $publishedAt->lt($threshold)) {
                continue;
            }

            $title = $this->normalizeText((string) $entry->title);
            $url = $this->extractAtomEntryUrl($entry);

            if (! $title || ! $url) {
                continue;
            }

            $rawContent = $this->nullIfEmpty((string) $entry->content)
                ?? $this->nullIfEmpty((string) $entry->summary);

            $items[] = [
                'title' => $title,
                'url' => $url,
                'excerpt' => $this->makeExcerpt((string) $entry->summary ?: $rawContent),
                'raw_content' => $rawContent,
                'published_at' => $publishedAt,
                'image_url' => $this->extractImageUrl($entry, $rawContent),
                'external_id' => $this->normalizeText((string) $entry->id),
                'language' => $this->extractXmlLanguage($entry) ?? $feedLanguage,
                'reddit_score' => null,
                'reddit_comments' => null,
            ];

            if (count($items) >= self::MAX_ITEMS_PER_FEED) {
                break;
            }
        }

        return $items;
    }

    /**
     * @return array<int, array{
     *     title:string,
     *     url:string,
     *     excerpt:?string,
     *     raw_content:?string,
     *     published_at:?Carbon,
     *     image_url:?string,
     *     external_id:?string,
     *     language:?string,
     *     reddit_score:?int,
     *     reddit_comments:?int
     * }>
     */
    private function parseRedditAtom(SimpleXMLElement $xml): array
    {
        $items = [];
        $threshold = now()->subDays(self::RECENT_DAYS);

        foreach ($xml->entry as $entry) {
            $publishedAt = $this->parseDate((string) $entry->published, (string) $entry->updated);

            if ($publishedAt && $publishedAt->lt($threshold)) {
                continue;
            }

            $title = $this->normalizeText((string) $entry->title);
            $url = $this->extractAtomEntryUrl($entry);

            if (! $title || ! $url) {
                continue;
            }

            $rawContent = $this->nullIfEmpty((string) $entry->content)
                ?? $this->nullIfEmpty((string) $entry->summary);

            $metrics = $this->extractRedditMetrics($rawContent ?? (string) $entry->summary);

            $items[] = [
                'title' => $title,
                'url' => $url,
                'excerpt' => $this->makeExcerpt((string) $entry->summary ?: $rawContent),
                'raw_content' => $rawContent,
                'published_at' => $publishedAt,
                'image_url' => $this->extractImageUrl($entry, $rawContent),
                'external_id' => $this->normalizeText((string) $entry->id),
                'language' => 'en',
                'reddit_score' => $metrics['reddit_score'],
                'reddit_comments' => $metrics['reddit_comments'],
            ];

            if (count($items) >= self::MAX_ITEMS_PER_FEED) {
                break;
            }
        }

        return $items;
    }

    private function loadXml(string $xmlContent): SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($xmlContent, SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);
        } finally {
            libxml_use_internal_errors($previous);
        }

        if (! $xml instanceof SimpleXMLElement) {
            throw new RuntimeException('Invalid XML response for feed.');
        }

        return $xml;
    }

    private function extractRssItemUrl(SimpleXMLElement $item): ?string
    {
        $direct = $this->normalizeUrl((string) $item->link);
        if ($direct) {
            return $direct;
        }

        foreach ($item->link as $linkNode) {
            $attributes = $linkNode->attributes();
            $href = $this->normalizeUrl((string) ($attributes['href'] ?? ''));
            if ($href) {
                return $href;
            }
        }

        return null;
    }

    private function extractAtomEntryUrl(SimpleXMLElement $entry): ?string
    {
        $fallback = null;

        foreach ($entry->link as $link) {
            $attributes = $link->attributes();
            $href = $this->normalizeUrl((string) ($attributes['href'] ?? ''));
            if (! $href) {
                continue;
            }

            $rel = (string) ($attributes['rel'] ?? '');
            if ($rel === '' || $rel === 'alternate') {
                return $href;
            }

            $fallback ??= $href;
        }

        return $fallback;
    }

    private function extractImageUrl(SimpleXMLElement $node, ?string $rawContent): ?string
    {
        foreach ($node->enclosure as $enclosure) {
            $attributes = $enclosure->attributes();
            $url = $this->normalizeUrl((string) ($attributes['url'] ?? ''));
            $type = strtolower((string) ($attributes['type'] ?? ''));
            if ($url && ($type === '' || str_starts_with($type, 'image/'))) {
                return $url;
            }
        }

        $namespaces = $node->getNameSpaces(true);

        if (isset($namespaces['media'])) {
            $media = $node->children($namespaces['media']);

            foreach (['content', 'thumbnail'] as $tag) {
                foreach ($media->{$tag} as $imageNode) {
                    $attributes = $imageNode->attributes();
                    $url = $this->normalizeUrl((string) ($attributes['url'] ?? ''));
                    if ($url) {
                        return $url;
                    }
                }
            }
        }

        if (isset($namespaces['itunes'])) {
            $itunes = $node->children($namespaces['itunes']);
            if (isset($itunes->image)) {
                $attributes = $itunes->image->attributes();
                $url = $this->normalizeUrl((string) ($attributes['href'] ?? ''));
                if ($url) {
                    return $url;
                }
            }
        }

        return $this->extractImageFromHtml($rawContent);
    }

    private function extractImageFromHtml(?string $html): ?string
    {
        if (! $html || ! preg_match('/<img[^>]+src=[\'\"]([^\'\"]+)[\'\"]/i', $html, $matches)) {
            return null;
        }

        return $this->normalizeUrl($matches[1] ?? null);
    }

    private function readNamespaceValue(SimpleXMLElement $node, string $prefix, string $field): ?string
    {
        $namespaces = $node->getNameSpaces(true);
        if (! isset($namespaces[$prefix])) {
            return null;
        }

        $children = $node->children($namespaces[$prefix]);
        return $this->nullIfEmpty((string) $children->{$field});
    }

    private function extractXmlLanguage(SimpleXMLElement $node): ?string
    {
        $attributes = $node->attributes('xml', true);
        if (! $attributes) {
            return null;
        }

        return $this->nullIfEmpty((string) ($attributes['lang'] ?? ''));
    }

    private function parseDate(?string ...$candidates): ?Carbon
    {
        foreach ($candidates as $candidate) {
            $value = $this->nullIfEmpty($candidate);
            if (! $value) {
                continue;
            }

            try {
                return Carbon::parse($value);
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    private function makeExcerpt(?string $value): ?string
    {
        $value = $this->nullIfEmpty($value);
        if (! $value) {
            return null;
        }

        return Str::limit(trim(html_entity_decode(strip_tags($value))), 500, '');
    }

    private function makeExcerptFromRaw(?string $value): ?string
    {
        return $this->makeExcerpt($value);
    }

    private function normalizeText(?string $value): ?string
    {
        $value = $this->nullIfEmpty($value);
        if (! $value) {
            return null;
        }

        return trim(html_entity_decode(strip_tags($value)));
    }

    private function normalizeUrl(?string $value): ?string
    {
        $value = $this->nullIfEmpty($value);
        if (! $value) {
            return null;
        }

        $value = html_entity_decode(trim($value));

        if (str_starts_with($value, '//')) {
            $value = 'https:'.$value;
        }

        return filter_var($value, FILTER_VALIDATE_URL) ? $value : null;
    }

    private function nullIfEmpty(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }

    private function buildSlug(string $title, string $url): string
    {
        $base = Str::slug(Str::limit($title, 140, ''));

        if ($base === '') {
            $host = parse_url($url, PHP_URL_HOST) ?: 'article';
            $path = parse_url($url, PHP_URL_PATH) ?: '';
            $base = Str::slug($host.' '.$path);
        }

        if ($base === '') {
            $base = 'article';
        }

        $suffix = substr(md5($url), 0, 8);
        $maxBaseLength = 255 - 1 - strlen($suffix);
        $base = substr($base, 0, $maxBaseLength);

        return $base.'-'.$suffix;
    }

    private function sanitizeRawContent(?string $value): ?string
    {
        $value = $this->nullIfEmpty($value);
        if (! $value) {
            return null;
        }

        $plain = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($value))) ?? '');
        if ($plain === '') {
            return null;
        }

        return Str::limit($plain, 60000, '');
    }

    private function isRedditSource(Source $source): bool
    {
        $feedHost = (string) (parse_url($source->feed_url, PHP_URL_HOST) ?? '');
        $siteHost = (string) (parse_url($source->url, PHP_URL_HOST) ?? '');

        return str_contains(strtolower($feedHost), 'reddit.com') || str_contains(strtolower($siteHost), 'reddit.com');
    }

    private function userAgentForSource(Source $source): string
    {
        if ($this->isRedditSource($source)) {
            return 'BusinessRadarRedditBot/1.0 (by /u/businessradar)';
        }

        return 'BusinessRadarBot/1.0 (+https://business-radar.local)';
    }

    /**
     * @return array{reddit_score:?int, reddit_comments:?int}
     */
    private function extractRedditMetrics(?string $content): array
    {
        if (! is_string($content) || trim($content) === '') {
            return ['reddit_score' => null, 'reddit_comments' => null];
        }

        $plain = trim(html_entity_decode(strip_tags($content)));

        $score = null;
        $comments = null;

        if (preg_match('/([0-9]+(?:[.,][0-9]+)?\s*[kKmM]?)\s+points?/i', $plain, $scoreMatches)) {
            $score = $this->parseMetricValue($scoreMatches[1]);
        }

        if (preg_match('/([0-9]+(?:[.,][0-9]+)?\s*[kKmM]?)\s+comments?/i', $plain, $commentsMatches)) {
            $comments = $this->parseMetricValue($commentsMatches[1]);
        }

        return [
            'reddit_score' => $score,
            'reddit_comments' => $comments,
        ];
    }

    private function parseMetricValue(string $raw): ?int
    {
        $normalized = strtolower(trim(str_replace(',', '.', $raw)));

        if ($normalized === '') {
            return null;
        }

        if (! preg_match('/^([0-9]+(?:\.[0-9]+)?)([km]?)$/', str_replace(' ', '', $normalized), $matches)) {
            return is_numeric($normalized) ? (int) round((float) $normalized) : null;
        }

        $value = (float) $matches[1];
        $suffix = $matches[2] ?? '';

        if ($suffix === 'k') {
            $value *= 1000;
        } elseif ($suffix === 'm') {
            $value *= 1000000;
        }

        return (int) round($value);
    }
}
