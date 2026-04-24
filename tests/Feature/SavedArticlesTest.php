<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\SavedArticle;
use App\Models\Source;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SavedArticlesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_saved_routes(): void
    {
        $savedArticle = SavedArticle::factory()->create();

        $this->get(route('saved.index'))->assertRedirect('/dashboard');
        $this->patch(route('saved.update', $savedArticle), ['note' => 'Private note'])->assertRedirect('/dashboard');
        $this->delete(route('saved.destroy', $savedArticle))->assertRedirect('/dashboard');
    }

    public function test_saved_page_lists_only_authenticated_user_favorites(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $source = Source::factory()->create();

        $ownArticle = Article::factory()->create(['source_id' => $source->id, 'title' => 'Own saved article']);
        $otherArticle = Article::factory()->create(['source_id' => $source->id, 'title' => 'Other saved article']);

        SavedArticle::factory()->create([
            'user_id' => $user->id,
            'article_id' => $ownArticle->id,
            'note' => 'My note',
        ]);

        SavedArticle::factory()->create([
            'user_id' => $otherUser->id,
            'article_id' => $otherArticle->id,
            'note' => 'Not mine',
        ]);

        $this->actingAs($user)
            ->get(route('saved.index'))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('SavedArticles')
                ->has('saved.data', 1)
                ->where('saved.data.0.article.title', 'Own saved article')
                ->where('saved.data.0.note', 'My note')
            );
    }

    public function test_user_can_create_and_remove_favorite_without_duplicates(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();
        $article = Article::factory()->create(['source_id' => $source->id]);

        $this->actingAs($user)
            ->post(route('articles.save', $article))
            ->assertRedirect();

        $this->assertDatabaseCount('saved_articles', 1);
        $this->assertDatabaseHas('saved_articles', [
            'user_id' => $user->id,
            'article_id' => $article->id,
        ]);

        $this->actingAs($user)
            ->post(route('articles.save', $article))
            ->assertRedirect();

        $this->assertDatabaseCount('saved_articles', 0);
    }

    public function test_user_can_update_own_saved_note(): void
    {
        $user = User::factory()->create();
        $saved = SavedArticle::factory()->create([
            'user_id' => $user->id,
            'note' => null,
        ]);

        $this->actingAs($user)
            ->patch(route('saved.update', $saved), ['note' => 'Priorite Q2'])
            ->assertRedirect();

        $this->assertDatabaseHas('saved_articles', [
            'id' => $saved->id,
            'user_id' => $user->id,
            'note' => 'Priorite Q2',
        ]);
    }

    public function test_user_cannot_update_or_delete_another_user_saved_article(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $saved = SavedArticle::factory()->create([
            'user_id' => $owner->id,
            'note' => 'Owner note',
        ]);

        $this->actingAs($intruder)
            ->patch(route('saved.update', $saved), ['note' => 'Hacked'])
            ->assertForbidden();

        $this->actingAs($intruder)
            ->delete(route('saved.destroy', $saved))
            ->assertForbidden();

        $this->assertDatabaseHas('saved_articles', [
            'id' => $saved->id,
            'user_id' => $owner->id,
            'note' => 'Owner note',
        ]);
    }
}
