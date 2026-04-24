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
        Schema::create('article_analysis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('ai_summary')->nullable();
            $table->string('category')->nullable()->index();
            $table->string('signal_type')->nullable()->index();
            $table->string('impact_level')->nullable()->index();
            $table->integer('impact_score')->default(0)->index();
            $table->json('audience')->nullable();
            $table->string('recommended_action')->nullable();
            $table->text('why_it_matters')->nullable();
            $table->integer('confidence_score')->nullable();
            $table->timestamp('analyzed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('article_analysis');
    }
};
