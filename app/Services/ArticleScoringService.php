<?php

namespace App\Services;

use App\Models\Article;
use App\Support\ArticleTaxonomy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class ArticleScoringService
{
    /**
     * Compute and persist score on article_analysis.global_score.
     * Returns null when the article has no analysis yet.
     */
    public function computeAndStore(Article $article, bool $force = false): ?int
    {
        $article->loadMissing(['source', 'analysis']);
        $analysis = $article->analysis;

        if (! $analysis) {
            return null;
        }

        if (! $force && (int) $analysis->global_score > 0) {
            return (int) $analysis->global_score;
        }

        $score = $this->computeScore($article);
        $analysis->global_score = $score;
        $analysis->save();

        return $score;
    }

    public function computeScore(Article $article): int
    {
        $article->loadMissing(['source', 'analysis']);
        $analysis = $article->analysis;

        if (! $analysis) {
            return 0;
        }

        $score = 0;

        // BASE
        $score += max(0, (int) ($article->source?->reliability_score ?? 0)) * 5;

        // IMPACT
        $impactLevel = $this->normalizeValue($analysis->impact_level);
        if ($impactLevel === 'fort') {
            $score += 30;
        } elseif ($impactLevel === 'moyen') {
            $score += 15;
        }

        // TYPE
        $signalType = $this->normalizeValue($analysis->signal_type);
        if (str_contains($signalType, 'opportunite')) {
            $score += 20;
        } elseif (str_contains($signalType, 'menace')) {
            $score += 15;
        } elseif (str_contains($signalType, 'tendance')) {
            $score += 10;
        }

        // FRESHNESS
        if ($article->published_at instanceof Carbon) {
            if ($article->published_at->isToday()) {
                $score += 10;
            } elseif ($article->published_at->gte(now()->subDays(3))) {
                $score += 5;
            }
        }

        // STRATEGIC KEYWORDS
        $normalizedTitle = $this->normalizeValue($article->title);
        foreach (ArticleTaxonomy::STRATEGIC_KEYWORDS as $keyword) {
            if (str_contains($normalizedTitle, $keyword)) {
                $score += 10;
                break;
            }
        }

        // REDDIT SIGNALS
        if ((int) ($article->reddit_score ?? 0) > 100) {
            $score += 10;
        }

        if ((int) ($article->reddit_comments ?? 0) > 50) {
            $score += 10;
        }

        if ((int) ($analysis->confidence_score ?? 0) > 75) {
            $score += 5;
        }

        return max(0, min(100, $score));
    }

    private function normalizeValue(?string $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        return Str::of($value)->ascii()->lower()->squish()->toString();
    }
}
