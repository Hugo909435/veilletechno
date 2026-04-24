<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FetchArticlesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_fetches_and_persists_only_new_articles_by_url(): void
    {
        $source = Source::factory()->create([
            'name' => 'Test Feed',
            'feed_url' => 'https://example.com/feed.xml',
            'is_active' => true,
        ]);

        Article::factory()->create([
            'source_id' => $source->id,
            'title' => 'Existing article',
            'slug' => 'existing-article',
            'url' => 'https://example.com/existing',
            'fetched_at' => now()->subHour(),
        ]);

        Http::fake([
            'https://example.com/feed.xml' => Http::response($this->rssFeedXml(), 200, [
                'Content-Type' => 'application/rss+xml',
            ]),
        ]);

        $this->artisan('radar:fetch-articles')
            ->assertExitCode(0);

        $source->refresh();
        $this->assertNotNull($source->last_fetched_at);
        $this->assertNull($source->last_error);

        $this->assertDatabaseCount('articles', 2);
        $this->assertDatabaseHas('articles', [
            'source_id' => $source->id,
            'url' => 'https://example.com/new-article',
            'title' => 'Fresh article',
        ]);

        $createdArticle = Article::query()->where('url', 'https://example.com/new-article')->first();
        $this->assertNotNull($createdArticle);
        $this->assertNotNull($createdArticle->published_at);
        $this->assertSame('https://example.com/image.jpg', $createdArticle->image_url);
        $this->assertStringContainsString('full article content', (string) $createdArticle->raw_content);
        $this->assertStringNotContainsString('<script', (string) $createdArticle->raw_content);
        $this->assertStringNotContainsString('<p>', (string) $createdArticle->raw_content);

        $this->artisan('radar:fetch-articles')
            ->assertExitCode(0);

        $this->assertDatabaseCount('articles', 2);
    }

    public function test_it_continues_if_one_source_fails_and_ignores_inactive_sources(): void
    {
        $workingSource = Source::factory()->create([
            'name' => 'Working feed',
            'feed_url' => 'https://ok.example/feed.xml',
            'is_active' => true,
        ]);

        Source::factory()->create([
            'name' => 'Broken feed',
            'feed_url' => 'https://broken.example/feed.xml',
            'is_active' => true,
        ]);

        $inactiveSource = Source::factory()->create([
            'name' => 'Inactive feed',
            'feed_url' => 'https://inactive.example/feed.xml',
            'is_active' => false,
        ]);

        Http::fake([
            'https://ok.example/feed.xml' => Http::response($this->singleItemRssXml(
                title: 'Working article',
                url: 'https://ok.example/articles/1'
            ), 200, ['Content-Type' => 'application/rss+xml']),
            'https://broken.example/feed.xml' => Http::response('upstream error', 500),
            'https://inactive.example/feed.xml' => Http::response($this->singleItemRssXml(
                title: 'Should not be fetched',
                url: 'https://inactive.example/articles/1'
            ), 200, ['Content-Type' => 'application/rss+xml']),
        ]);

        $this->artisan('radar:fetch-articles')
            ->assertExitCode(0);

        $workingSource->refresh();
        $inactiveSource->refresh();
        $brokenSource = Source::query()->where('feed_url', 'https://broken.example/feed.xml')->first();

        $this->assertNotNull($workingSource->last_fetched_at);
        $this->assertNull($workingSource->last_error);
        $this->assertNull($inactiveSource->last_fetched_at);
        $this->assertNotNull($brokenSource);
        $this->assertNotNull($brokenSource->last_fetched_at);
        $this->assertStringContainsString('HTTP 500', (string) $brokenSource->last_error);

        $this->assertDatabaseCount('articles', 1);
        $this->assertDatabaseHas('articles', [
            'source_id' => $workingSource->id,
            'url' => 'https://ok.example/articles/1',
        ]);
        $this->assertDatabaseMissing('articles', [
            'source_id' => $inactiveSource->id,
        ]);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://ok.example/feed.xml');
        Http::assertSent(fn (Request $request) => $request->url() === 'https://broken.example/feed.xml');
        Http::assertNotSent(fn (Request $request) => $request->url() === 'https://inactive.example/feed.xml');
    }

    public function test_it_parses_reddit_metrics_when_available(): void
    {
        $redditSource = Source::factory()->create([
            'name' => 'Reddit - SaaS',
            'url' => 'https://www.reddit.com/r/SaaS/',
            'feed_url' => 'https://www.reddit.com/r/SaaS/.rss',
            'is_active' => true,
        ]);

        Http::fake([
            'https://www.reddit.com/r/SaaS/.rss' => Http::response($this->redditAtomXml(), 200, [
                'Content-Type' => 'application/atom+xml',
            ]),
        ]);

        $this->artisan('radar:fetch-articles')
            ->assertExitCode(0);

        $this->assertDatabaseHas('articles', [
            'source_id' => $redditSource->id,
            'url' => 'https://www.reddit.com/r/SaaS/comments/abc123/launch_post/',
            'reddit_score' => 156,
            'reddit_comments' => 64,
        ]);
    }

    public function test_it_handles_reddit_forbidden_without_stopping_other_sources(): void
    {
        $workingSource = Source::factory()->create([
            'name' => 'Working feed',
            'feed_url' => 'https://ok.example/feed.xml',
            'is_active' => true,
        ]);

        $redditSource = Source::factory()->create([
            'name' => 'Reddit - blocked',
            'url' => 'https://www.reddit.com/r/startups/',
            'feed_url' => 'https://www.reddit.com/r/startups/.rss',
            'is_active' => true,
        ]);

        Http::fake([
            'https://ok.example/feed.xml' => Http::response($this->singleItemRssXml(
                title: 'Working article',
                url: 'https://ok.example/articles/2'
            ), 200, ['Content-Type' => 'application/rss+xml']),
            'https://www.reddit.com/r/startups/.rss' => Http::response('forbidden', 403),
        ]);

        $this->artisan('radar:fetch-articles')
            ->assertExitCode(0);

        $this->assertDatabaseHas('articles', [
            'source_id' => $workingSource->id,
            'url' => 'https://ok.example/articles/2',
        ]);

        $redditSource->refresh();
        $this->assertNotNull($redditSource->last_error);
        $this->assertStringContainsString('HTTP 403', $redditSource->last_error);
    }

    private function rssFeedXml(): string
    {
        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:media="http://search.yahoo.com/mrss/">
  <channel>
    <title>Example Feed</title>
    <language>en</language>
    <item>
      <title>Existing article</title>
      <link>https://example.com/existing</link>
      <description>Already in database</description>
      <pubDate>Fri, 24 Apr 2026 08:00:00 GMT</pubDate>
    </item>
    <item>
      <title>Fresh article</title>
      <link>https://example.com/new-article</link>
      <description><![CDATA[Fresh excerpt]]></description>
      <content:encoded><![CDATA[<p>full article content</p><script>alert('xss')</script>]]></content:encoded>
      <media:content url="https://example.com/image.jpg" type="image/jpeg" />
      <pubDate>Fri, 24 Apr 2026 09:00:00 GMT</pubDate>
    </item>
  </channel>
</rss>
XML;
    }

    private function singleItemRssXml(string $title, string $url): string
    {
        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0">
  <channel>
    <title>Single Item Feed</title>
    <item>
      <title>{$title}</title>
      <link>{$url}</link>
      <description>Simple description</description>
      <pubDate>Fri, 24 Apr 2026 10:00:00 GMT</pubDate>
    </item>
  </channel>
</rss>
XML;
    }

    private function redditAtomXml(): string
    {
        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<feed xmlns="http://www.w3.org/2005/Atom">
  <title>Reddit /r/SaaS</title>
  <entry>
    <title>Launch post from founder</title>
    <id>t3_abc123</id>
    <updated>Fri, 24 Apr 2026 10:00:00 GMT</updated>
    <published>Fri, 24 Apr 2026 10:00:00 GMT</published>
    <link rel="alternate" href="https://www.reddit.com/r/SaaS/comments/abc123/launch_post/" />
    <summary type="html"><![CDATA[&lt;p&gt;156 points&lt;/p&gt;&lt;p&gt;64 comments&lt;/p&gt;]]></summary>
  </entry>
</feed>
XML;
    }
}
