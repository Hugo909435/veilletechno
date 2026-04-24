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
            $table->integer('global_score')->default(0)->after('impact_score')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('article_analysis', function (Blueprint $table): void {
            $table->dropIndex('article_analysis_global_score_index');
            $table->dropColumn('global_score');
        });
    }
};
