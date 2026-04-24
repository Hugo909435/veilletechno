<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\SavedArticle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SavedArticleController extends Controller
{
    public function index(Request $request): Response
    {
        $savedArticles = SavedArticle::query()
            ->where('user_id', $request->user()->id)
            ->with(['article.source:id,name', 'article.analysis'])
            ->latest('id')
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('SavedArticles', [
            'saved' => [
                'data' => $savedArticles->getCollection()
                    ->map(fn (SavedArticle $saved): array => [
                        'id' => $saved->id,
                        'note' => $saved->note,
                        'created_at' => optional($saved->created_at)->toIso8601String(),
                        'article' => [
                            'id' => $saved->article?->id,
                            'slug' => $saved->article?->slug,
                            'title' => $saved->article?->title,
                            'url' => $saved->article?->url,
                            'source' => $saved->article?->source?->name,
                            'published_at' => optional($saved->article?->published_at)->toIso8601String(),
                            'fetched_at' => optional($saved->article?->fetched_at)->toIso8601String(),
                            'category' => $saved->article?->analysis?->category,
                            'signal_type' => $saved->article?->analysis?->signal_type,
                            'impact_level' => $saved->article?->analysis?->impact_level,
                            'impact_score' => $saved->article?->analysis?->impact_score,
                            'global_score' => $saved->article?->analysis?->global_score ?? 0,
                            'ai_summary' => $saved->article?->analysis?->ai_summary,
                            'fallback_summary' => $saved->article?->analysis?->fallback_summary,
                            'analysis_source' => $saved->article?->analysis?->analysis_source ?? 'fallback',
                            'recommended_action' => $saved->article?->analysis?->recommended_action,
                        ],
                    ])
                    ->all(),
                'meta' => [
                    'current_page' => $savedArticles->currentPage(),
                    'last_page' => $savedArticles->lastPage(),
                    'per_page' => $savedArticles->perPage(),
                    'total' => $savedArticles->total(),
                    'links' => $savedArticles->linkCollection()->toArray(),
                ],
            ],
        ]);
    }

    public function store(Request $request, Article $article): RedirectResponse
    {
        $user = $request->user();

        $existing = SavedArticle::query()
            ->where('user_id', $user->id)
            ->where('article_id', $article->id)
            ->first();

        if ($existing) {
            $existing->delete();

            return back()->with('success', 'Article retire des favoris.');
        }

        SavedArticle::query()->firstOrCreate([
            'user_id' => $user->id,
            'article_id' => $article->id,
        ], [
            'note' => null,
        ]);

        return back()->with('success', 'Article ajoute aux favoris.');
    }

    public function update(Request $request, SavedArticle $savedArticle): RedirectResponse
    {
        $this->authorizeOwnership($request, $savedArticle);

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $savedArticle->update([
            'note' => $validated['note'] ?? null,
        ]);

        return back()->with('success', 'Note mise a jour.');
    }

    public function destroy(Request $request, SavedArticle $savedArticle): RedirectResponse
    {
        $this->authorizeOwnership($request, $savedArticle);
        $savedArticle->delete();

        return back()->with('success', 'Favori retire.');
    }

    private function authorizeOwnership(Request $request, SavedArticle $savedArticle): void
    {
        abort_if($savedArticle->user_id !== $request->user()->id, 403);
    }
}
