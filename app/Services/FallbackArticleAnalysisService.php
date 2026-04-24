<?php

namespace App\Services;

use App\Models\Article;
use App\Support\ArticleTaxonomy;
use Illuminate\Support\Str;

class FallbackArticleAnalysisService
{
    private const CATEGORY_KEYWORDS = [
        'IA' => ['ai', 'artificial intelligence', 'openai', 'claude', 'gemini', 'llm', 'machine learning'],
        'SEO / GEO / Search' => ['seo', 'geo', 'search', 'google search', 'ai overview', 'ranking', 'serp', 'schema.org', 'backlinks'],
        'E-commerce' => ['shopify', 'ecommerce', 'e-commerce', 'woocommerce', 'prestashop', 'checkout', 'conversion', 'marketplace'],
        'SaaS / Startups' => ['saas', 'startup', 'product hunt', 'mrr', 'arr', 'founder', 'bootstrap'],
        'Développement' => ['laravel', 'vue', 'react', 'next.js', 'php', 'javascript', 'typescript', 'github', 'api', 'framework'],
        'Cybersécurité' => ['security', 'vulnerability', 'exploit', 'breach', 'malware', 'ransomware', 'cve'],
        'Paiement / Fintech' => ['stripe', 'payment', 'fintech', 'checkout', 'fraud', 'chargeback', 'paypal'],
        'Marketing digital' => ['ads', 'meta ads', 'google ads', 'campaign', 'acquisition', 'growth', 'conversion rate'],
        'Réglementation' => ['gdpr', 'rgpd', 'regulation', 'law', 'privacy', 'compliance', 'tax'],
        'Infrastructure / Cloud' => ['aws', 'cloud', 'hosting', 'server', 'database', 'outage', 'kubernetes', 'docker'],
        'Outils / Productivité' => ['tool', 'productivity', 'automation', 'workflow', 'notion', 'zapier', 'make'],
    ];

    private const SIGNAL_KEYWORDS = [
        'opportunité' => ['opportunity', 'new market', 'launch', 'growth', 'trend', 'demand'],
        'menace' => ['decline', 'penalty', 'ban', 'outage', 'breach', 'risk', 'fees increase'],
        'tendance' => ['trend', 'rising', 'adoption', 'report', 'study'],
        'outil' => ['tool', 'app', 'platform', 'software', 'extension'],
        'réglementation' => ['regulation', 'gdpr', 'rgpd', 'law', 'compliance'],
        'sécurité' => ['vulnerability', 'exploit', 'malware', 'breach', 'cve'],
        'mise à jour produit' => ['update', 'release', 'feature', 'changelog'],
    ];

    private const TITLE_STRONG_IMPACT_KEYWORDS = [
        'google',
        'openai',
        'shopify',
        'stripe',
        'aws',
        'security breach',
        'cve',
        'breach',
    ];

    /**
     * @return array{
     *   ai_summary:null,
     *   fallback_summary:string,
     *   category:string,
     *   signal_type:string,
     *   impact_level:string,
     *   impact_score:int,
     *   audience:array<int,string>,
     *   recommended_action:string,
     *   why_it_matters:string,
     *   confidence_score:int,
     *   analysis_source:string,
     *   ai_error:null
     * }
     */
    public function analyze(Article $article): array
    {
        $article->loadMissing('source');

        $title = trim((string) $article->title);
        $excerpt = $this->sanitizeText($article->excerpt);
        $rawContent = $this->sanitizeText($article->raw_content, 2500);
        $fullText = $this->normalize($title.' '.$excerpt.' '.$rawContent);
        $titleOnly = $this->normalize($title);

        $fallbackSummary = $this->buildFallbackSummary($title, $excerpt, $rawContent);
        $category = $this->detectCategory($fullText, $article->source?->category_hint);
        $signalType = $this->detectSignalType($fullText);

        ['level' => $impactLevel, 'score' => $impactScore] = $this->detectImpact(
            title: $titleOnly,
            fullText: $fullText,
            category: $category,
            reliabilityScore: (int) ($article->source?->reliability_score ?? 0),
            signalType: $signalType
        );

        $audience = $this->detectAudience($category, $signalType, $fullText);
        $recommendedAction = $this->recommendAction($impactLevel, $signalType);
        $whyItMatters = $this->buildWhyItMatters($category, $signalType, $impactLevel);
        $confidence = $this->deterministicConfidence($article);

        return [
            'ai_summary' => null,
            'fallback_summary' => $fallbackSummary,
            'category' => $category,
            'signal_type' => $signalType,
            'impact_level' => $impactLevel,
            'impact_score' => $impactScore,
            'audience' => $audience,
            'recommended_action' => $recommendedAction,
            'why_it_matters' => $whyItMatters,
            'confidence_score' => $confidence,
            'analysis_source' => 'fallback',
            'ai_error' => null,
        ];
    }

    public function computePriorityScore(Article $article): int
    {
        $article->loadMissing('source');

        $score = max(0, (int) ($article->source?->reliability_score ?? 0)) * 5;
        $text = $this->normalize($article->title.' '.$article->excerpt.' '.$article->raw_content);
        $title = $this->normalize($article->title);

        if ($article->published_at?->isToday()) {
            $score += 15;
        } elseif ($article->published_at?->gte(now()->subDays(3))) {
            $score += 8;
        }

        foreach (ArticleTaxonomy::PRIORITY_CATEGORIES as $priorityCategory) {
            $normalizedCategory = $this->normalize($priorityCategory);
            if (str_contains($text, $normalizedCategory)) {
                $score += 10;
                break;
            }
        }

        foreach (ArticleTaxonomy::STRATEGIC_KEYWORDS as $keyword) {
            if (str_contains($title, $this->normalize($keyword))) {
                $score += 15;
                break;
            }
        }

        if ((int) ($article->reddit_score ?? 0) > 100) {
            $score += 5;
        }

        if ((int) ($article->reddit_comments ?? 0) > 50) {
            $score += 5;
        }

        return max(0, min(100, $score));
    }

    private function buildFallbackSummary(string $title, ?string $excerpt, ?string $rawContent): string
    {
        $candidate = $excerpt ?: $rawContent;
        if (! is_string($candidate) || trim($candidate) === '') {
            return Str::limit($title, 260, '');
        }

        return Str::limit(trim($candidate), 360, '');
    }

    private function detectCategory(string $text, ?string $categoryHint): string
    {
        $scores = [];

        foreach (self::CATEGORY_KEYWORDS as $category => $keywords) {
            $count = 0;

            foreach ($keywords as $keyword) {
                if (str_contains($text, $this->normalize($keyword))) {
                    $count++;
                }
            }

            if ($count > 0) {
                $scores[$category] = $count;
            }
        }

        if ($scores !== []) {
            arsort($scores);
            return array_key_first($scores);
        }

        $mappedHint = $this->mapCategoryHint($categoryHint);
        return $mappedHint ?? 'Outils / Productivité';
    }

    private function mapCategoryHint(?string $categoryHint): ?string
    {
        $normalized = $this->normalize((string) $categoryHint);
        if ($normalized === '') {
            return null;
        }

        foreach (ArticleTaxonomy::CATEGORIES as $category) {
            if (str_contains($normalized, $this->normalize($category))) {
                return $category;
            }
        }

        return match (true) {
            str_contains($normalized, 'developp') => 'Développement',
            str_contains($normalized, 'cyber') => 'Cybersécurité',
            str_contains($normalized, 'reglement') => 'Réglementation',
            str_contains($normalized, 'productiv') => 'Outils / Productivité',
            str_contains($normalized, 'search') || str_contains($normalized, 'seo') => 'SEO / GEO / Search',
            str_contains($normalized, 'startup') || str_contains($normalized, 'saas') => 'SaaS / Startups',
            str_contains($normalized, 'fintech') || str_contains($normalized, 'paiement') => 'Paiement / Fintech',
            str_contains($normalized, 'cloud') || str_contains($normalized, 'infra') => 'Infrastructure / Cloud',
            default => null,
        };
    }

    private function detectSignalType(string $text): string
    {
        $scores = [];

        foreach (self::SIGNAL_KEYWORDS as $signal => $keywords) {
            $count = 0;

            foreach ($keywords as $keyword) {
                if (str_contains($text, $this->normalize($keyword))) {
                    $count++;
                }
            }

            if ($count > 0) {
                $scores[$signal] = $count;
            }
        }

        if ($scores === []) {
            return 'tendance';
        }

        $priorityOrder = [
            'sécurité',
            'réglementation',
            'menace',
            'opportunité',
            'mise à jour produit',
            'outil',
            'tendance',
        ];

        arsort($scores);
        $bestScore = max($scores);

        foreach ($priorityOrder as $signal) {
            if (($scores[$signal] ?? 0) === $bestScore) {
                return $signal;
            }
        }

        return array_key_first($scores);
    }

    /**
     * @return array{level:string, score:int}
     */
    private function detectImpact(
        string $title,
        string $fullText,
        string $category,
        int $reliabilityScore,
        string $signalType
    ): array {
        $hasStrategicKeyword = false;
        foreach (ArticleTaxonomy::STRATEGIC_KEYWORDS as $keyword) {
            if (str_contains($title, $this->normalize($keyword)) || str_contains($fullText, $this->normalize($keyword))) {
                $hasStrategicKeyword = true;
                break;
            }
        }

        $hasStrongTitleKeyword = false;
        foreach (self::TITLE_STRONG_IMPACT_KEYWORDS as $keyword) {
            if (str_contains($title, $this->normalize($keyword))) {
                $hasStrongTitleKeyword = true;
                break;
            }
        }

        $isStrongImpact = ($reliabilityScore >= 9 && $hasStrategicKeyword) || $hasStrongTitleKeyword;
        $isMediumImpact = $reliabilityScore >= 7 || in_array($category, ArticleTaxonomy::PRIORITY_CATEGORIES, true);

        $level = 'faible';
        if ($isStrongImpact) {
            $level = 'fort';
        } elseif ($isMediumImpact) {
            $level = 'moyen';
        }

        $score = max(10, min(60, $reliabilityScore * 6));
        if ($level === 'fort') {
            $score += 30;
        } elseif ($level === 'moyen') {
            $score += 15;
        }

        if ($hasStrategicKeyword) {
            $score += 10;
        }

        if (in_array($signalType, ['menace', 'sécurité', 'réglementation'], true)) {
            $score += 8;
        }

        return [
            'level' => $level,
            'score' => max(0, min(100, $score)),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function detectAudience(string $category, string $signalType, string $fullText): array
    {
        $audience = [];

        if (in_array($category, ['E-commerce', 'Paiement / Fintech', 'Marketing digital'], true)) {
            $audience[] = 'e-commerce';
        }

        if (in_array($category, ['SaaS / Startups', 'IA', 'Développement', 'Infrastructure / Cloud'], true)) {
            $audience[] = 'SaaS';
            $audience[] = 'startup';
        }

        if (in_array($category, ['Développement', 'Cybersécurité', 'Infrastructure / Cloud'], true)) {
            $audience[] = 'développeur';
        }

        if (in_array($category, ['SEO / GEO / Search', 'Marketing digital'], true)) {
            $audience[] = 'agence';
            $audience[] = 'freelance';
        }

        if ($signalType === 'outil' || str_contains($fullText, 'automation')) {
            $audience[] = 'freelance';
            $audience[] = 'agence';
        }

        $audience = array_values(array_unique(array_filter($audience)));
        if ($audience === []) {
            return ['startup'];
        }

        return array_values(array_intersect(ArticleTaxonomy::AUDIENCES, $audience));
    }

    private function recommendAction(string $impactLevel, string $signalType): string
    {
        if ($impactLevel === 'fort' && $signalType === 'opportunité') {
            return 'à appliquer vite';
        }

        if (in_array($signalType, ['sécurité', 'réglementation', 'menace'], true) && $impactLevel !== 'faible') {
            return 'à anticiper';
        }

        if (in_array($signalType, ['outil', 'mise à jour produit'], true)) {
            return 'à tester';
        }

        if ($impactLevel === 'moyen') {
            return 'à surveiller';
        }

        return 'à lire';
    }

    private function buildWhyItMatters(string $category, string $signalType, string $impactLevel): string
    {
        $impactSentence = match ($impactLevel) {
            'fort' => 'Le signal peut impacter rapidement des décisions business.',
            'moyen' => 'Le signal mérite un suivi rapproché pour ajuster la roadmap.',
            default => 'Le signal reste utile pour la veille opérationnelle.',
        };

        return sprintf(
            'Signal %s détecté dans la catégorie %s. %s',
            mb_strtolower($signalType),
            $category,
            $impactSentence
        );
    }

    private function deterministicConfidence(Article $article): int
    {
        $seed = crc32((string) ($article->url ?: $article->id));
        return 40 + (int) ($seed % 31);
    }

    private function sanitizeText(?string $text, int $limit = 800): ?string
    {
        if (! is_string($text) || trim($text) === '') {
            return null;
        }

        $plain = trim(preg_replace('/\s+/', ' ', strip_tags($text)) ?? '');
        if ($plain === '') {
            return null;
        }

        return Str::limit($plain, $limit, '');
    }

    private function normalize(?string $text): string
    {
        return Str::of((string) $text)->ascii()->lower()->squish()->toString();
    }
}
