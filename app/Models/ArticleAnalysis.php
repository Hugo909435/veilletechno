<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class ArticleAnalysis extends Model
{
    /** @use HasFactory<\Database\Factories\ArticleAnalysisFactory> */
    use HasFactory;

    protected $table = 'article_analysis';

    protected $fillable = [
        'article_id',
        'ai_summary',
        'fallback_summary',
        'category',
        'signal_type',
        'impact_level',
        'impact_score',
        'global_score',
        'audience',
        'recommended_action',
        'why_it_matters',
        'confidence_score',
        'analysis_source',
        'ai_error',
        'analyzed_at',
    ];

    protected function casts(): array
    {
        return [
            'audience' => 'array',
            'impact_score' => 'integer',
            'global_score' => 'integer',
            'confidence_score' => 'integer',
            'analyzed_at' => 'datetime',
        ];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
