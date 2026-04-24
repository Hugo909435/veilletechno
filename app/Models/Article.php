<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Model;

class Article extends Model
{
    /** @use HasFactory<\Database\Factories\ArticleFactory> */
    use HasFactory;

    protected $fillable = [
        'source_id',
        'external_id',
        'title',
        'slug',
        'url',
        'excerpt',
        'raw_content',
        'published_at',
        'fetched_at',
        'language',
        'image_url',
        'reddit_score',
        'reddit_comments',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'fetched_at' => 'datetime',
            'reddit_score' => 'integer',
            'reddit_comments' => 'integer',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function analysis(): HasOne
    {
        return $this->hasOne(ArticleAnalysis::class);
    }

    public function savedArticles(): HasMany
    {
        return $this->hasMany(SavedArticle::class);
    }

    public function savedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'saved_articles')
            ->withPivot('note')
            ->withTimestamps();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function scopeApplyDashboardFilters(Builder $query, array $filters): Builder
    {
        $search = trim((string) ($filters['q'] ?? ''));
        $category = $this->stringFilter($filters['category'] ?? null);
        $signalType = $this->stringFilter($filters['signal_type'] ?? null);
        $impactLevel = $this->stringFilter($filters['impact_level'] ?? null);
        $audience = $this->stringFilter($filters['audience'] ?? null);
        $recommendedAction = $this->stringFilter($filters['recommended_action'] ?? null);
        $sourceId = isset($filters['source']) && is_numeric($filters['source']) ? (int) $filters['source'] : null;
        $period = $this->stringFilter($filters['period'] ?? null);

        $query
            ->when($search !== '', function (Builder $searchQuery) use ($search): void {
                $like = '%'.$search.'%';

                $searchQuery->where(function (Builder $nested) use ($like): void {
                    $nested->where('articles.title', 'like', $like)
                        ->orWhereHas('analysis', function (Builder $analysis) use ($like): void {
                            $analysis
                                ->where('ai_summary', 'like', $like)
                                ->orWhere('fallback_summary', 'like', $like);
                        });
                });
            })
            ->when($sourceId, function (Builder $sourceQuery, int $resolvedSourceId): void {
                $sourceQuery->where('articles.source_id', $resolvedSourceId);
            })
            ->when($period, function (Builder $periodQuery, string $resolvedPeriod): void {
                $this->applyPeriodConstraint($periodQuery, $resolvedPeriod);
            });

        $hasAnalysisFilter = $category || $signalType || $impactLevel || $audience || $recommendedAction;

        if ($hasAnalysisFilter) {
            $query->whereHas('analysis', function (Builder $analysisQuery) use (
                $category,
                $signalType,
                $impactLevel,
                $audience,
                $recommendedAction
            ): void {
                if ($category) {
                    $analysisQuery->where('category', $category);
                }

                if ($signalType) {
                    $analysisQuery->where('signal_type', $signalType);
                }

                if ($impactLevel) {
                    $analysisQuery->where('impact_level', $impactLevel);
                }

                if ($recommendedAction) {
                    $analysisQuery->where('recommended_action', $recommendedAction);
                }

                if ($audience) {
                    if ($analysisQuery->getConnection()->getDriverName() === 'sqlite') {
                        $analysisQuery->where('audience', 'like', '%"'.$audience.'"%');
                    } else {
                        $analysisQuery->whereJsonContains('audience', $audience);
                    }
                }
            });
        }

        return $query;
    }

    private function stringFilter(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }

    private function applyPeriodConstraint(Builder $query, string $period): void
    {
        $start = match ($period) {
            'today' => now()->startOfDay(),
            '7d' => now()->subDays(7),
            '30d' => now()->subDays(30),
            default => null,
        };

        if (! $start instanceof Carbon) {
            return;
        }

        $query->where(function (Builder $dateQuery) use ($start): void {
            $dateQuery->where('articles.published_at', '>=', $start)
                ->orWhere(function (Builder $fallback) use ($start): void {
                    $fallback->whereNull('articles.published_at')
                        ->where('articles.fetched_at', '>=', $start);
                });
        });
    }

    public function rawExcerpt(int $limit = 1800): ?string
    {
        if (! is_string($this->raw_content) || trim($this->raw_content) === '') {
            return null;
        }

        $plain = trim(preg_replace('/\s+/', ' ', strip_tags($this->raw_content)) ?? '');
        if ($plain === '') {
            return null;
        }

        return Str::limit($plain, $limit);
    }
}
