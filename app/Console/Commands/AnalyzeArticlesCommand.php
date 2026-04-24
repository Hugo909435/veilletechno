<?php

namespace App\Console\Commands;

use App\Models\Article;
use App\Services\ArticleAiAnalysisService;
use App\Services\ArticleScoringService;
use App\Support\ArticleTaxonomy;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AnalyzeArticlesCommand extends Command
{
    protected $signature = 'radar:analyze-articles
        {--limit= : Number of articles to process in this run}
        {--force : Re-analyze articles that already have analysis}
        {--only-fallback : Force local fallback analysis without OpenAI}
        {--only-ai : Try AI-first analysis (fallback still applies on failures)}';

    protected $description = 'Analyze fetched articles with AI + fallback rules, then store normalized analysis.';

    public function handle(
        ArticleAiAnalysisService $analysisService,
        ArticleScoringService $articleScoringService
    ): int {
        $lock = $this->acquireExecutionLock();
        if (! $lock) {
            $this->warn('Another analyze process is already running. Skipping this run.');
            Log::warning('radar:analyze-articles skipped because an execution lock is already held.');

            return self::SUCCESS;
        }

        $force = (bool) $this->option('force');
        $onlyFallback = (bool) $this->option('only-fallback');
        $onlyAi = (bool) $this->option('only-ai');
        $defaultLimit = max(1, (int) config('services.ai.max_articles_per_run', 20));
        $limit = max(1, (int) ($this->option('limit') ?: $defaultLimit));

        if ($onlyFallback && $onlyAi) {
            $this->error('Use either --only-fallback or --only-ai, not both.');
            return self::FAILURE;
        }

        try {
            $articles = $this->buildArticleQuery($force)
                ->limit($limit)
                ->get();

            if ($articles->isEmpty()) {
                $this->info('No articles to analyze.');
                Log::info('radar:analyze-articles finished with no matching articles.', [
                    'limit' => $limit,
                    'force' => $force,
                    'only_fallback' => $onlyFallback,
                    'only_ai' => $onlyAi,
                ]);

                return self::SUCCESS;
            }

            $created = 0;
            $updated = 0;
            $skipped = 0;
            $failed = 0;
            $aiCount = 0;
            $fallbackCount = 0;
            $hybridCount = 0;

            $this->info(sprintf(
                'Starting analysis for %d article(s) (limit=%d, force=%s, only_fallback=%s, only_ai=%s)...',
                $articles->count(),
                $limit,
                $force ? 'true' : 'false',
                $onlyFallback ? 'true' : 'false',
                $onlyAi ? 'true' : 'false'
            ));

            foreach ($articles as $article) {
                $failureKey = $this->analysisFailureCacheKey($article);

                if (! $force && Cache::has($failureKey)) {
                    $skipped++;
                    $this->line(sprintf('[SKIP] #%d %s (cooldown after previous failure)', $article->id, $article->title));
                    continue;
                }

                try {
                    $analysis = $analysisService->analyzeAndStore($article, $force, $onlyFallback, $onlyAi);

                    if ($analysis === null) {
                        $skipped++;
                        $this->line(sprintf('[SKIP] #%d %s (already analyzed or persistence issue)', $article->id, $article->title));
                        continue;
                    }

                    Cache::forget($failureKey);
                    $globalScore = $articleScoringService->computeAndStore($article->fresh(['source', 'analysis']), true);

                    if ($analysis->analysis_source === 'ai') {
                        $aiCount++;
                    } elseif ($analysis->analysis_source === 'hybrid') {
                        $hybridCount++;
                    } else {
                        $fallbackCount++;
                    }

                    if ($analysis->wasRecentlyCreated) {
                        $created++;
                        $this->line(sprintf(
                            '[OK]   #%d %s (created, source=%s, global_score=%d)',
                            $article->id,
                            $article->title,
                            $analysis->analysis_source,
                            $globalScore ?? 0
                        ));
                    } else {
                        $updated++;
                        $this->line(sprintf(
                            '[OK]   #%d %s (updated, source=%s, global_score=%d)',
                            $article->id,
                            $article->title,
                            $analysis->analysis_source,
                            $globalScore ?? 0
                        ));
                    }
                } catch (\Throwable $exception) {
                    $failed++;
                    Cache::put($failureKey, true, now()->addMinutes($this->failureCooldownMinutes()));

                    $this->error(sprintf('[ERROR] #%d %s: %s', $article->id, $article->title, $exception->getMessage()));
                    Log::error('Article analysis failed unexpectedly.', [
                        'article_id' => $article->id,
                        'source_id' => $article->source_id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }

            $summary = sprintf(
                'Analysis completed: total=%d created=%d updated=%d skipped=%d failed=%d ai=%d fallback=%d hybrid=%d',
                $articles->count(),
                $created,
                $updated,
                $skipped,
                $failed,
                $aiCount,
                $fallbackCount,
                $hybridCount
            );

            $this->info($summary);

            Log::info('radar:analyze-articles completed.', [
                'total' => $articles->count(),
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
                'failed' => $failed,
                'ai' => $aiCount,
                'fallback' => $fallbackCount,
                'hybrid' => $hybridCount,
                'limit' => $limit,
                'force' => $force,
                'only_fallback' => $onlyFallback,
                'only_ai' => $onlyAi,
            ]);

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }

    private function buildArticleQuery(bool $force): Builder
    {
        $priorityCategories = ArticleTaxonomy::PRIORITY_CATEGORIES;
        $placeholders = implode(',', array_fill(0, count($priorityCategories), '?'));

        $query = Article::query()
            ->select('articles.*')
            ->join('sources', 'sources.id', '=', 'articles.source_id')
            ->leftJoin('article_analysis as analysis', 'analysis.article_id', '=', 'articles.id')
            ->with(['source', 'analysis'])
            ->orderByRaw(
                'CASE WHEN COALESCE(articles.published_at, articles.fetched_at) >= ? THEN 1 ELSE 0 END DESC',
                [now()->subDays(3)]
            )
            ->orderByRaw("CASE WHEN sources.category_hint IN ({$placeholders}) THEN 1 ELSE 0 END DESC", $priorityCategories)
            ->orderByDesc('sources.reliability_score')
            ->orderByRaw('COALESCE(articles.published_at, articles.fetched_at) DESC')
            ->orderByDesc('articles.id');

        if (! $force) {
            $query->whereNull('analysis.id');
        }

        return $query;
    }

    private function acquireExecutionLock(): ?Lock
    {
        $lock = Cache::lock(
            'radar:analyze-articles:lock',
            max(60, (int) config('services.openai.analysis_lock_seconds', 1800))
        );

        return $lock->get() ? $lock : null;
    }

    private function analysisFailureCacheKey(Article $article): string
    {
        return 'radar:analyze-articles:failed:'.sha1((string) $article->url);
    }

    private function failureCooldownMinutes(): int
    {
        return max(1, (int) config('services.openai.analysis_failure_cooldown_minutes', 30));
    }
}
