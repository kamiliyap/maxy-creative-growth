<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_media_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 50);
            $table->string('username', 100);
            $table->string('account_name', 150)->nullable();
            $table->string('profile_url', 500)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['platform', 'username']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_media_accounts');
    }
};
