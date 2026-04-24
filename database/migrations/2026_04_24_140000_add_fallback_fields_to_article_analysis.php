<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('article_analysis', function (Blueprint $table): void {
            $table->text('fallback_summary')->nullable()->after('ai_summary');
            $table->string('analysis_source')->default('fallback')->index()->after('confidence_score');
            $table->text('ai_error')->nullable()->after('analysis_source');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('article_analysis', function (Blueprint $table): void {
            $table->dropIndex('article_analysis_analysis_source_index');
            $table->dropColumn(['fallback_summary', 'analysis_source', 'ai_error']);
        });
    }
};
