<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_media_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('social_media_accounts')->cascadeOnDelete();
            $table->foreignId('import_log_id')->nullable()->constrained('import_logs')->nullOnDelete();
            $table->date('recorded_date');
            $table->enum('period_type', ['daily', 'monthly']);
            $table->unsignedBigInteger('followers')->nullable();
            $table->unsignedBigInteger('following')->nullable();
            $table->unsignedBigInteger('total_likes')->nullable();
            $table->unsignedBigInteger('total_videos')->nullable();
            $table->bigInteger('followers_change')->nullable();
            $table->bigInteger('following_change')->nullable();
            $table->bigInteger('likes_change')->nullable();
            $table->bigInteger('videos_change')->nullable();
            $table->unsignedBigInteger('total_views')->nullable();
            $table->unsignedBigInteger('total_reach')->nullable();
            $table->unsignedBigInteger('total_comments')->nullable();
            $table->unsignedBigInteger('total_shares')->nullable();
            $table->unsignedBigInteger('total_saves')->nullable();
            $table->string('source', 100)->default('Social Blade');
            $table->boolean('is_anomaly')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['account_id', 'recorded_date', 'period_type', 'source'], 'social_media_metrics_account_date_period_source_unique');
            $table->index('recorded_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_media_metrics');
    }
};
