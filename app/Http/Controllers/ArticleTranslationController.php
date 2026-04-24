<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Services\ArticleTranslationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ArticleTranslationController extends Controller
{
    public function show(Request $request, Article $article, ArticleTranslationService $translationService): JsonResponse
    {
        $validated = $request->validate([
            'target_locale' => ['required', 'string', Rule::in(['fr', 'en'])],
        ]);

        $payload = $translationService->translateArticle($article, $validated['target_locale']);

        return response()->json($payload);
    }
}

