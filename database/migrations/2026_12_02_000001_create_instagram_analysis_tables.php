<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_media_accounts', function (Blueprint $table) {
            $table->string('external_account_id')->nullable();
            $table->text('biography')->nullable();
            $table->text('profile_picture_url')->nullable();
            $table->string('category')->nullable();
            $table->boolean('verified')->nullable();
            $table->string('data_source')->nullable();
            $table->dateTime('synced_at')->nullable();
        });

        Schema::create('social_media_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('social_media_accounts')->cascadeOnDelete();
            $table->string('platform_post_id');
            $table->string('shortcode')->nullable();
            $table->text('post_url')->nullable();
            $table->text('caption')->nullable();
            $table->json('hashtags')->nullable();
            $table->string('content_type');
            $table->text('thumbnail_url')->nullable();
            $table->dateTime('published_at');
            $table->timestamps();
            $table->unique(['account_id', 'platform_post_id']);
            $table->index(['account_id', 'published_at']);
        });

        Schema::create('social_media_post_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('social_media_posts')->cascadeOnDelete();
            $table->dateTime('recorded_at');
            foreach (['likes', 'comments', 'views', 'reach', 'shares', 'saves'] as $metric) {
                $table->unsignedBigInteger($metric)->nullable();
            }
            $table->double('engagement_rate')->nullable();
            $table->string('source', 40);
            $table->timestamps();
            $table->unique(['post_id', 'recorded_at', 'source']);
        });

        Schema::create('ai_analysis_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('social_media_accounts')->cascadeOnDelete();
            $table->string('analysis_type');
            $table->dateTime('period_start');
            $table->dateTime('period_end');
            $table->unsignedInteger('total_posts_analyzed')->default(0);
            $table->json('input_summary');
            $table->json('analysis_result')->nullable();
            $table->string('ai_provider');
            $table->string('ai_model');
            $table->enum('status', ['pending', 'processing', 'completed', 'failed'])->default('pending');
            $table->string('stage')->default('queued');
            $table->text('error_message')->nullable();
            $table->dateTime('analyzed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('social_media_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->nullable()->constrained('social_media_accounts')->nullOnDelete();
            $table->string('provider');
            $table->string('operation');
            foreach (['total_records', 'success_records', 'failed_records'] as $column) {
                $table->unsignedInteger($column)->default(0);
            }
            $table->string('status');
            $table->text('error_message')->nullable();
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_media_sync_logs');
        Schema::dropIfExists('ai_analysis_reports');
        Schema::dropIfExists('social_media_post_metrics');
        Schema::dropIfExists('social_media_posts');
        Schema::table('social_media_accounts', fn (Blueprint $table) => $table->dropColumn([
            'external_account_id', 'biography', 'profile_picture_url', 'category', 'verified', 'data_source', 'synced_at',
        ]));
    }
};
