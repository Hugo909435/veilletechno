<?php

namespace App\Services;

use App\Models\Article;
use App\Models\ArticleAnalysis;
use App\Support\ArticleTaxonomy;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use JsonException;
use RuntimeException;
use Throwable;

class ArticleAiAnalysisService
{
    public function __construct(
        private readonly FallbackArticleAnalysisService $fallbackService
    ) {
    }

    /**
     * Analyze one article and persist the analysis row.
     * Returns null when the article already has analysis and force=false.
     */
    public function analyzeAndStore(
        Article $article,
        bool $force = false,
        bool $onlyFallback = false,
        bool $onlyAi = false
    ): ?ArticleAnalysis {
        $article->loadMissing('source', 'analysis');

        if ($article->analysis !== null && ! $force) {
            return null;
        }

        $fallback = $this->fallbackService->analyze($article);
        $analysisPayload = $fallback;
        $priorityScore = $this->fallbackService->computePriorityScore($article);
        $aiError = null;

        $shouldTryAi = ! $onlyFallback;
        $skipReason = null;

        if (! $this->isAiProviderSupported()) {
            $shouldTryAi = false;
            $skipReason = 'AI provider not supported.';
        } elseif (! $this->isAiEnabled()) {
            $shouldTryAi = false;
            $skipReason = 'AI disabled by configuration.';
        } elseif (! $this->hasApiKey()) {
            $shouldTryAi = false;
            $skipReason = 'OpenAI API key missing.';
        } elseif (! $onlyAi && $priorityScore < $this->minRuleScore()) {
            $shouldTryAi = false;
            $skipReason = sprintf('Priority score %d below threshold %d.', $priorityScore, $this->minRuleScore());
        }

        if ($shouldTryAi) {
            try {
                $aiPayload = $this->requestAiAnalysis($article);
                $analysisPayload = $this->mergeAiWithFallback($fallback, $aiPayload);
            } catch (Throwable $exception) {
                $aiError = Str::limit($exception->getMessage(), 2000, '');
                $analysisPayload = $fallback;
                $analysisPayload['ai_error'] = $aiError;

                Log::warning('AI analysis failed. Fallback used.', [
                    'article_id' => $article->id,
                    'source_id' => $article->source_id,
                    'priority_score' => $priorityScore,
                    'error' => $aiError,
                ]);
            }
        } else {
            if ($onlyAi && $skipReason !== null) {
                $aiError = $skipReason;
                $analysisPayload['ai_error'] = $aiError;
            }

            Log::info('AI skipped for article; fallback used.', [
                'article_id' => $article->id,
                'source_id' => $article->source_id,
                'priority_score' => $priorityScore,
                'only_fallback' => $onlyFallback,
                'only_ai' => $onlyAi,
                'reason' => $skipReason,
            ]);
        }

        try {
            return ArticleAnalysis::query()->updateOrCreate(
                ['article_id' => $article->id],
                [
                    'ai_summary' => $analysisPayload['ai_summary'],
                    'fallback_summary' => $analysisPayload['fallback_summary'],
                    'category' => $analysisPayload['category'],
                    'signal_type' => $analysisPayload['signal_type'],
                    'impact_level' => $analysisPayload['impact_level'],
                    'impact_score' => $analysisPayload['impact_score'],
                    'audience' => $analysisPayload['audience'],
                    'recommended_action' => $analysisPayload['recommended_action'],
                    'why_it_matters' => $analysisPayload['why_it_matters'],
                    'confidence_score' => $analysisPayload['confidence_score'],
                    'analysis_source' => $analysisPayload['analysis_source'],
                    'ai_error' => $analysisPayload['ai_error'],
                    'analyzed_at' => now(),
                ]
            );
        } catch (Throwable $exception) {
            // Last safety net: never break pipeline because one article cannot be persisted.
            Log::error('Failed to persist analysis payload.', [
                'article_id' => $article->id,
                'source_id' => $article->source_id,
                'analysis_source' => $analysisPayload['analysis_source'] ?? 'fallback',
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    private function isAiEnabled(): bool
    {
        return (bool) config('services.ai.enabled', true);
    }

    private function hasApiKey(): bool
    {
        return trim((string) config('services.openai.api_key', '')) !== '';
    }

    private function isAiProviderSupported(): bool
    {
        return strtolower((string) config('services.ai.provider', 'openai')) === 'openai';
    }

    private function minRuleScore(): int
    {
        return max(0, min(100, (int) config('services.ai.min_rule_score', 50)));
    }

    private function model(): string
    {
        return (string) config('services.ai.model', 'gpt-4o-mini');
    }

    /**
     * @return array{
     *   ai_summary:string,
     *   category:string,
     *   signal_type:string,
     *   impact_level:string,
     *   impact_score:int,
     *   audience:array<int,string>,
     *   recommended_action:string,
     *   why_it_matters:string,
     *   confidence_score:int
     * }
     */
    private function requestAiAnalysis(Article $article): array
    {
        $apiKey = trim((string) config('services.openai.api_key', ''));
        if ($apiKey === '') {
            throw new RuntimeException('OPENAI_API_KEY is missing.');
        }

        $payload = $this->buildArticlePayload($article);
        $requestStartedAt = microtime(true);

        try {
            $response = Http::baseUrl((string) config('services.openai.base_url', 'https://api.openai.com/v1'))
                ->acceptJson()
                ->asJson()
                ->withToken($apiKey)
                ->withUserAgent('BusinessRadarAiClient/1.0')
                ->connectTimeout(5)
                ->timeout((int) config('services.openai.timeout', 30))
                ->retry(1, 400, throw: false)
                ->post('chat/completions', [
                    'model' => $this->model(),
                    'temperature' => 0.1,
                    'response_format' => [
                        'type' => 'json_schema',
                        'json_schema' => [
                            'name' => 'article_analysis',
                            'strict' => true,
                            'schema' => $this->analysisJsonSchema(),
                        ],
                    ],
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => $this->systemPrompt(),
                        ],
                        [
                            'role' => 'user',
                            'content' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        ],
                    ],
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('OpenAI connection failed: '.$exception->getMessage(), 0, $exception);
        }

        if (! $response->successful()) {
            $status = $response->status();
            $apiMessage = (string) ($response->json('error.message') ?? '');
            $message = "OpenAI request failed ({$status}).";

            if ($apiMessage !== '') {
                $message .= ' '.$apiMessage;
            }

            throw new RuntimeException($message);
        }

        $content = $response->json('choices.0.message.content');
        $jsonText = $this->extractContentText($content);

        if (! is_string($jsonText) || trim($jsonText) === '') {
            throw new RuntimeException('OpenAI returned an empty analysis response.');
        }

        $decoded = $this->decodeJson($jsonText);
        $validated = $this->validateAnalysisPayload($decoded);

        Log::info('AI analysis successful.', [
            'article_id' => $article->id,
            'source_id' => $article->source_id,
            'model' => $this->model(),
            'duration_ms' => (int) ((microtime(true) - $requestStartedAt) * 1000),
            'total_tokens' => $response->json('usage.total_tokens'),
        ]);

        return $validated;
    }

    /**
     * @return array<string, mixed>
     */
    private function mergeAiWithFallback(array $fallback, array $ai): array
    {
        $merged = array_merge($fallback, $ai, [
            'fallback_summary' => $fallback['fallback_summary'] ?? null,
            'analysis_source' => 'ai',
            'ai_error' => null,
        ]);

        $usedFallbackFields = 0;

        if (! is_string($merged['ai_summary']) || trim($merged['ai_summary']) === '') {
            $merged['ai_summary'] = null;
            $usedFallbackFields++;
        }

        if (! is_array($merged['audience']) || $merged['audience'] === []) {
            $merged['audience'] = $fallback['audience'] ?? ['startup'];
            $usedFallbackFields++;
        }

        if ($usedFallbackFields > 0) {
            $merged['analysis_source'] = 'hybrid';
        }

        return $merged;
    }

    /**
     * @return array{
     *   title:string,
     *   excerpt:?string,
     *   raw_content:?string,
     *   source:array{name:string,url:string,category_hint:?string,reliability_score:int},
     *   published_at:?string
     * }
     */
    private function buildArticlePayload(Article $article): array
    {
        $rawContent = $this->sanitizeContentForAi($article->raw_content);
        if (is_string($rawContent)) {
            $rawContent = Str::limit($rawContent, 4000, '');
        }

        return [
            'title' => (string) $article->title,
            'excerpt' => $this->sanitizeContentForAi($article->excerpt),
            'raw_content' => $rawContent,
            'source' => [
                'name' => (string) ($article->source?->name ?? 'Source inconnue'),
                'url' => (string) ($article->source?->url ?? ''),
                'category_hint' => $article->source?->category_hint,
                'reliability_score' => (int) ($article->source?->reliability_score ?? 0),
            ],
            'published_at' => $article->published_at instanceof Carbon
                ? $article->published_at->toIso8601String()
                : null,
        ];
    }

    /**
     * @param  mixed  $content
     */
    private function extractContentText(mixed $content): ?string
    {
        if (is_string($content)) {
            return $content;
        }

        if (! is_array($content)) {
            return null;
        }

        foreach ($content as $part) {
            if (! is_array($part)) {
                continue;
            }

            if (isset($part['text']) && is_string($part['text'])) {
                return $part['text'];
            }

            if (isset($part['text']['value']) && is_string($part['text']['value'])) {
                return $part['text']['value'];
            }

            if (isset($part['value']) && is_string($part['value'])) {
                return $part['value'];
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(string $text): array
    {
        $trimmed = trim($text);

        if (str_starts_with($trimmed, '```')) {
            $trimmed = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $trimmed) ?? $trimmed;
        }

        try {
            $decoded = json_decode($trimmed, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('OpenAI response is not valid JSON: '.$exception->getMessage(), 0, $exception);
        }

        if (! is_array($decoded)) {
            throw new RuntimeException('OpenAI response JSON must be an object.');
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{
     *   ai_summary:string,
     *   category:string,
     *   signal_type:string,
     *   impact_level:string,
     *   impact_score:int,
     *   audience:array<int,string>,
     *   recommended_action:string,
     *   why_it_matters:string,
     *   confidence_score:int
     * }
     */
    private function validateAnalysisPayload(array $payload): array
    {
        $validator = Validator::make($payload, [
            'ai_summary' => ['required', 'string', 'max:1000'],
            'category' => ['required', 'string', Rule::in(ArticleTaxonomy::CATEGORIES)],
            'signal_type' => ['required', 'string', Rule::in(ArticleTaxonomy::SIGNAL_TYPES)],
            'impact_level' => ['required', 'string', Rule::in(ArticleTaxonomy::IMPACT_LEVELS)],
            'impact_score' => ['required', 'integer', 'min:0', 'max:100'],
            'audience' => ['required', 'array', 'min:1', 'max:6'],
            'audience.*' => ['string', Rule::in(ArticleTaxonomy::AUDIENCES)],
            'recommended_action' => ['required', 'string', Rule::in(ArticleTaxonomy::RECOMMENDED_ACTIONS)],
            'why_it_matters' => ['required', 'string', 'max:1000'],
            'confidence_score' => ['required', 'integer', 'min:0', 'max:100'],
        ]);

        if ($validator->fails()) {
            throw new RuntimeException('Invalid AI analysis payload: '.$validator->errors()->first());
        }

        /** @var array{
         *   ai_summary:string,
         *   category:string,
         *   signal_type:string,
         *   impact_level:string,
         *   impact_score:int,
         *   audience:array<int,string>,
         *   recommended_action:string,
         *   why_it_matters:string,
         *   confidence_score:int
         * } $validated
         */
        $validated = $validator->validated();
        $validated['audience'] = array_values(array_unique($validated['audience']));

        return $validated;
    }

    private function systemPrompt(): string
    {
        return implode("\n", [
            'Tu es un analyste business et digital pour Business Radar.',
            'Réponds uniquement en JSON valide, sans markdown.',
            'Le résumé doit être en français, court, 2 à 3 phrases maximum.',
            'Respecte strictement les valeurs autorisées pour category, signal_type, impact_level, recommended_action et audience.',
        ]);
    }

    private function sanitizeContentForAi(?string $content): ?string
    {
        if (! is_string($content) || trim($content) === '') {
            return null;
        }

        $plain = trim(preg_replace('/\s+/', ' ', strip_tags($content)) ?? '');
        return $plain === '' ? null : $plain;
    }

    /**
     * @return array<string, mixed>
     */
    private function analysisJsonSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => [
                'ai_summary',
                'category',
                'signal_type',
                'impact_level',
                'impact_score',
                'audience',
                'recommended_action',
                'why_it_matters',
                'confidence_score',
            ],
            'properties' => [
                'ai_summary' => ['type' => 'string'],
                'category' => ['type' => 'string', 'enum' => ArticleTaxonomy::CATEGORIES],
                'signal_type' => ['type' => 'string', 'enum' => ArticleTaxonomy::SIGNAL_TYPES],
                'impact_level' => ['type' => 'string', 'enum' => ArticleTaxonomy::IMPACT_LEVELS],
                'impact_score' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                'audience' => [
                    'type' => 'array',
                    'items' => ['type' => 'string', 'enum' => ArticleTaxonomy::AUDIENCES],
                    'minItems' => 1,
                    'maxItems' => 6,
                ],
                'recommended_action' => ['type' => 'string', 'enum' => ArticleTaxonomy::RECOMMENDED_ACTIONS],
                'why_it_matters' => ['type' => 'string'],
                'confidence_score' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
            ],
        ];
    }
}
