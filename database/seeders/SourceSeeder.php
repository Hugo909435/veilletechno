<?php

namespace Database\Seeders;

use App\Models\Source;
use Illuminate\Database\Seeder;

class SourceSeeder extends Seeder
{
    /**
     * Endpoints RSS that are most likely to change over time.
     * Update them here in one place if a feed URL evolves.
     */
    private const FEED_URLS_TO_REVIEW = [
        'OpenAI News' => 'https://openai.com/news/rss.xml',
        'Google AI Blog' => 'https://blog.google/technology/ai/rss/',
        'Search Engine Land' => 'https://searchengineland.com/feed',
        'Shopify Blog' => 'https://www.shopify.com/blog/feed',
        'TechCrunch Startups' => 'https://techcrunch.com/category/startups/feed/',
        'Stripe Blog' => 'https://stripe.com/blog/feed.rss',
    ];

    /**
     * Seed the application's sources table with reliable RSS feeds.
     */
    public function run(): void
    {
        $sources = [
            // IA
            $this->source('OpenAI News', 'https://openai.com/news', self::FEED_URLS_TO_REVIEW['OpenAI News'], 'IA', 10),
            $this->source('Google AI Blog', 'https://blog.google/technology/ai/', self::FEED_URLS_TO_REVIEW['Google AI Blog'], 'IA', 9),
            $this->source('VentureBeat AI', 'https://venturebeat.com/ai/', 'https://venturebeat.com/ai/feed/', 'IA', 8),

            // SEO / Search / GEO
            $this->source('Search Engine Land', 'https://searchengineland.com', self::FEED_URLS_TO_REVIEW['Search Engine Land'], 'SEO / Search / GEO', 9),
            $this->source('Search Engine Journal', 'https://www.searchenginejournal.com', 'https://www.searchenginejournal.com/feed/', 'SEO / Search / GEO', 8),
            $this->source('Moz Blog', 'https://moz.com/blog', 'https://moz.com/blog/feed', 'SEO / Search / GEO', 8),

            // e-commerce
            $this->source('Shopify Blog', 'https://www.shopify.com/blog', self::FEED_URLS_TO_REVIEW['Shopify Blog'], 'e-commerce', 9),
            $this->source('Practical Ecommerce', 'https://www.practicalecommerce.com', 'https://www.practicalecommerce.com/feed', 'e-commerce', 8),
            $this->source('Retail Dive', 'https://www.retaildive.com', 'https://www.retaildive.com/feeds/news/', 'e-commerce', 8),

            // SaaS / startups
            $this->source('TechCrunch Startups', 'https://techcrunch.com', self::FEED_URLS_TO_REVIEW['TechCrunch Startups'], 'SaaS / startups', 9),
            $this->source('SaaStr', 'https://www.saastr.com', 'https://www.saastr.com/feed/', 'SaaS / startups', 8),
            $this->source('Y Combinator Blog', 'https://www.ycombinator.com/blog', 'https://www.ycombinator.com/blog/rss', 'SaaS / startups', 8),

            // developpement
            $this->source('GitHub Blog', 'https://github.blog', 'https://github.blog/feed/', 'développement', 9),
            $this->source('InfoQ', 'https://www.infoq.com', 'https://www.infoq.com/feed/', 'développement', 8),
            $this->source('Stack Overflow Blog', 'https://stackoverflow.blog', 'https://stackoverflow.blog/feed/', 'développement', 8),

            // cybersecurite
            $this->source('Krebs on Security', 'https://krebsonsecurity.com', 'https://krebsonsecurity.com/feed/', 'cybersécurité', 9),
            $this->source('The Hacker News', 'https://thehackernews.com', 'https://feeds.feedburner.com/TheHackersNews', 'cybersécurité', 8),
            $this->source('CISA Advisories', 'https://www.cisa.gov/cybersecurity-advisories', 'https://www.cisa.gov/cybersecurity-advisories/all.xml', 'cybersécurité', 10),

            // fintech / paiement
            $this->source('Finextra', 'https://www.finextra.com', 'https://www.finextra.com/rss/headlines.aspx', 'fintech / paiement', 8),
            $this->source('The Paypers', 'https://thepaypers.com', 'https://thepaypers.com/feed', 'fintech / paiement', 8),
            $this->source('Stripe Blog', 'https://stripe.com/blog', self::FEED_URLS_TO_REVIEW['Stripe Blog'], 'fintech / paiement', 9),

            // marketing digital
            $this->source('HubSpot Marketing Blog', 'https://blog.hubspot.com/marketing', 'https://blog.hubspot.com/marketing/rss.xml', 'marketing digital', 9),
            $this->source('Social Media Examiner', 'https://www.socialmediaexaminer.com', 'https://www.socialmediaexaminer.com/feed/', 'marketing digital', 8),
            $this->source('Content Marketing Institute', 'https://contentmarketinginstitute.com', 'https://contentmarketinginstitute.com/feed/', 'marketing digital', 8),

            // Reddit / signaux utilisateurs
            $this->source('Reddit - SaaS', 'https://www.reddit.com/r/SaaS/', 'https://www.reddit.com/r/SaaS/.rss', 'SaaS / startups', 7),
            $this->source('Reddit - Startups', 'https://www.reddit.com/r/startups/', 'https://www.reddit.com/r/startups/.rss', 'SaaS / startups', 7),
            $this->source('Reddit - Entrepreneur', 'https://www.reddit.com/r/Entrepreneur/', 'https://www.reddit.com/r/Entrepreneur/.rss', 'business', 7),
            $this->source('Reddit - Small Business', 'https://www.reddit.com/r/smallbusiness/', 'https://www.reddit.com/r/smallbusiness/.rss', 'business', 6),
            $this->source('Reddit - Shopify', 'https://www.reddit.com/r/shopify/', 'https://www.reddit.com/r/shopify/.rss', 'e-commerce', 8),
            $this->source('Reddit - Ecommerce', 'https://www.reddit.com/r/ecommerce/', 'https://www.reddit.com/r/ecommerce/.rss', 'e-commerce', 8),
            $this->source('Reddit - SEO', 'https://www.reddit.com/r/SEO/', 'https://www.reddit.com/r/SEO/.rss', 'SEO / Search / GEO', 7),
            $this->source('Reddit - Web Dev', 'https://www.reddit.com/r/webdev/', 'https://www.reddit.com/r/webdev/.rss', 'developpement', 7),
            $this->source('Reddit - Programming', 'https://www.reddit.com/r/programming/', 'https://www.reddit.com/r/programming/.rss', 'developpement', 7),
            $this->source('Reddit - Cybersecurity', 'https://www.reddit.com/r/cybersecurity/', 'https://www.reddit.com/r/cybersecurity/.rss', 'cybersecurite', 7),
            $this->source('Reddit - Artificial Intelligence', 'https://www.reddit.com/r/artificial/', 'https://www.reddit.com/r/artificial/.rss', 'IA', 7),
            $this->source('Reddit - LocalLLaMA', 'https://www.reddit.com/r/LocalLLaMA/', 'https://www.reddit.com/r/LocalLLaMA/.rss', 'IA', 7),
        ];

        $seenFeedUrls = [];

        foreach ($sources as $source) {
            if (isset($seenFeedUrls[$source['feed_url']])) {
                continue;
            }

            $seenFeedUrls[$source['feed_url']] = true;

            Source::query()->updateOrCreate(
                ['feed_url' => $source['feed_url']],
                [
                    'name' => $source['name'],
                    'url' => $source['url'],
                    'type' => $source['type'],
                    'category_hint' => $source['category_hint'],
                    'reliability_score' => $source['reliability_score'],
                    'is_active' => $source['is_active'],
                ]
            );
        }
    }

    private function source(
        string $name,
        string $url,
        string $feedUrl,
        string $categoryHint,
        int $reliabilityScore
    ): array {
        return [
            'name' => $name,
            'url' => $url,
            'feed_url' => $feedUrl,
            'type' => 'rss',
            'category_hint' => $categoryHint,
            'reliability_score' => $reliabilityScore,
            'is_active' => true,
        ];
    }
}
