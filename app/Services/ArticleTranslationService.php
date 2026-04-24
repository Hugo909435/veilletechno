<?php

namespace App\Services;

use App\Models\Article;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Stichoza\GoogleTranslate\GoogleTranslate;

class ArticleTranslationService
{
    /**
     * @return array{
     *   locale:string,
     *   title:string,
     *   summary:string,
     *   translated:bool
     * }
     */
    public function translateArticle(Article $article, string $targetLocale): array
    {
        $article->loadMissing('analysis');

        $normalizedLocale = strtolower(trim($targetLocale));
        $title = trim((string) $article->title);
        $summary = trim((string) ($article->analysis?->ai_summary ?? $article->analysis?->fallback_summary ?? ''));

        if (! in_array($normalizedLocale, ['fr', 'en'], true)) {
            return [
                'locale' => 'fr',
                'title' => $title,
                'summary' => $summary,
                'translated' => false,
            ];
        }

        if (! $this->isEnabled()) {
            return [
                'locale' => $normalizedLocale,
                'title' => $title,
                'summary' => $summary,
                'translated' => false,
            ];
        }

        $cacheKey = sprintf(
            'article_translation:%d:%s:%s',
            $article->id,
            $normalizedLocale,
            sha1($title.'|'.$summary)
        );

        /** @var array{locale:string,title:string,summary:string,translated:bool} $payload */
        $payload = Cache::remember($cacheKey, now()->addDays(7), function () use ($article, $normalizedLocale, $title, $summary): array {
            try {
                $translator = new GoogleTranslate($normalizedLocale);
                $translator->setSource($this->sourceLocale($article->language));

                return [
                    'locale' => $normalizedLocale,
                    'title' => $title !== '' ? $translator->translate($title) : '',
                    'summary' => $summary !== '' ? $translator->translate($summary) : '',
                    'translated' => true,
                ];
            } catch (\Throwable $exception) {
                Log::warning('Article translation failed, original content returned.', [
                    'article_id' => $article->id,
                    'target_locale' => $normalizedLocale,
                    'error' => $exception->getMessage(),
                ]);

                return [
                    'locale' => $normalizedLocale,
                    'title' => $title,
                    'summary' => $summary,
                    'translated' => false,
                ];
            }
        });

        return $payload;
    }

    private function isEnabled(): bool
    {
        return (bool) config('services.translation.enabled', true);
    }

    private function sourceLocale(?string $language): string
    {
        $normalized = Str::lower(trim((string) $language));

        return match ($normalized) {
            'fr', 'en' => $normalized,
            default => 'auto',
        };
    }
}
