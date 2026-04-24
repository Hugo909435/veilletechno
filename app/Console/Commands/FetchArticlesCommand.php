<?php

namespace App\Console\Commands;

use App\Models\Source;
use App\Services\FeedFetcherService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class FetchArticlesCommand extends Command
{
    protected $signature = 'radar:fetch-articles';

    protected $description = 'Fetch and ingest recent articles from active RSS sources';

    public function handle(FeedFetcherService $feedFetcherService): int
    {
        $sources = Source::query()
            ->where('is_active', true)
            ->where('type', 'rss')
            ->orderBy('id')
            ->get();

        if ($sources->isEmpty()) {
            $this->warn('No active sources found.');
            Log::warning('radar:fetch-articles completed with no active sources.');

            return self::SUCCESS;
        }

        $totalParsed = 0;
        $totalCreated = 0;
        $totalSkipped = 0;
        $totalErrors = 0;

        $this->info("Starting RSS fetch for {$sources->count()} active sources...");

        foreach ($sources as $source) {
            try {
                $result = $feedFetcherService->fetchSource($source);
                $source->forceFill([
                    'last_fetched_at' => now(),
                    'last_error' => null,
                ])->save();

                $totalParsed += $result['parsed'];
                $totalCreated += $result['created'];
                $totalSkipped += $result['skipped'];

                $message = sprintf(
                    '[OK] %s (id:%d): parsed=%d created=%d skipped=%d',
                    $source->name,
                    $source->id,
                    $result['parsed'],
                    $result['created'],
                    $result['skipped']
                );

                $this->line($message);
                Log::info('RSS source fetched successfully.', $result);
            } catch (\Throwable $exception) {
                $totalErrors++;
                $source->forceFill([
                    'last_fetched_at' => now(),
                    'last_error' => Str::limit($exception->getMessage(), 5000),
                ])->save();

                $this->error(sprintf(
                    '[ERROR] %s (id:%d): %s',
                    $source->name,
                    $source->id,
                    $exception->getMessage()
                ));

                if (str_contains(strtolower($source->feed_url), 'reddit.com')) {
                    $statusHint = str_contains($exception->getMessage(), 'HTTP 429')
                        ? 'rate_limited'
                        : (str_contains($exception->getMessage(), 'HTTP 403') ? 'forbidden' : 'generic_error');

                    Log::warning('Reddit source fetch issue detected.', [
                        'source_id' => $source->id,
                        'source_name' => $source->name,
                        'feed_url' => $source->feed_url,
                        'status_hint' => $statusHint,
                        'error' => $exception->getMessage(),
                    ]);
                }

                Log::error('RSS source fetch failed.', [
                    'source_id' => $source->id,
                    'source_name' => $source->name,
                    'feed_url' => $source->feed_url,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        $summary = sprintf(
            'Fetch completed: sources=%d parsed=%d created=%d skipped=%d errors=%d',
            $sources->count(),
            $totalParsed,
            $totalCreated,
            $totalSkipped,
            $totalErrors
        );

        $this->info($summary);
        Log::info('radar:fetch-articles completed.', [
            'sources' => $sources->count(),
            'parsed' => $totalParsed,
            'created' => $totalCreated,
            'skipped' => $totalSkipped,
            'errors' => $totalErrors,
        ]);

        return self::SUCCESS;
    }
}
