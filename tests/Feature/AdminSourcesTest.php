<?php

namespace Tests\Feature;

use App\Models\Source;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminSourcesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_admin_sources(): void
    {
        $this->get('/admin/sources')->assertRedirect('/dashboard');
    }

    public function test_non_admin_user_is_forbidden(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)
            ->get('/admin/sources')
            ->assertForbidden();
    }

    public function test_admin_can_view_sources_page(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        Source::factory()->create([
            'name' => 'Example Source',
            'feed_url' => 'https://example.com/feed.xml',
        ]);

        $this->actingAs($admin)
            ->get('/admin/sources')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('AdminSources')
                ->has('sources', 1)
                ->has('aiStatus')
                ->has('articles')
                ->where('sources.0.name', 'Example Source')
            );
    }

    public function test_admin_can_create_update_toggle_and_delete_source(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->post('/admin/sources', [
                'name' => 'New Source',
                'url' => 'https://new-source.example',
                'feed_url' => 'https://new-source.example/feed.xml',
                'type' => 'rss',
                'category_hint' => 'IA',
                'reliability_score' => 8,
                'is_active' => true,
            ])
            ->assertRedirect();

        $source = Source::query()->where('name', 'New Source')->first();
        $this->assertNotNull($source);

        $this->actingAs($admin)
            ->patch("/admin/sources/{$source->id}", [
                'name' => 'Updated Source',
                'url' => 'https://updated-source.example',
                'feed_url' => 'https://updated-source.example/feed.xml',
                'type' => 'rss',
                'category_hint' => 'Marketing digital',
                'reliability_score' => 6,
                'is_active' => false,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('sources', [
            'id' => $source->id,
            'name' => 'Updated Source',
            'is_active' => false,
            'reliability_score' => 6,
        ]);

        $this->actingAs($admin)
            ->patch("/admin/sources/{$source->id}/toggle")
            ->assertRedirect();

        $this->assertDatabaseHas('sources', [
            'id' => $source->id,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->delete("/admin/sources/{$source->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('sources', [
            'id' => $source->id,
        ]);
    }

    public function test_admin_can_test_feed_and_store_last_status(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $source = Source::factory()->create([
            'name' => 'Test Source',
            'feed_url' => 'https://feed-ok.example/rss.xml',
        ]);

        Http::fake([
            'https://feed-ok.example/rss.xml' => Http::response($this->singleItemRssXml(), 200, [
                'Content-Type' => 'application/rss+xml',
            ]),
        ]);

        $this->actingAs($admin)
            ->post("/admin/sources/{$source->id}/test")
            ->assertRedirect();

        $source->refresh();

        $this->assertNotNull($source->last_fetched_at);
        $this->assertNull($source->last_error);
    }

    public function test_admin_test_feed_stores_last_error_when_feed_fails(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $source = Source::factory()->create([
            'name' => 'Broken Source',
            'feed_url' => 'https://feed-broken.example/rss.xml',
        ]);

        Http::fake([
            'https://feed-broken.example/rss.xml' => Http::response('upstream error', 500),
        ]);

        $this->actingAs($admin)
            ->post("/admin/sources/{$source->id}/test")
            ->assertRedirect();

        $source->refresh();

        $this->assertNotNull($source->last_fetched_at);
        $this->assertNotNull($source->last_error);
        $this->assertStringContainsString('HTTP 500', $source->last_error);
    }

    private function singleItemRssXml(): string
    {
        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0">
  <channel>
    <title>Single Item Feed</title>
    <item>
      <title>One Item</title>
      <link>https://feed-ok.example/articles/1</link>
      <description>Simple description</description>
      <pubDate>Fri, 24 Apr 2026 10:00:00 GMT</pubDate>
    </item>
  </channel>
</rss>
XML;
    }
}
