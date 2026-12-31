<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every uploaded file, whatever it is for. `url` is empty for private files, which are opened through
 * links that expire. `context` is a free label to file and filter by.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->nullableMorphs('uploader');
            $table->boolean('is_public')->default(true);
            $table->string('context', 50)->nullable()->index();
            $table->string('kind');
            $table->string('title');
            $table->string('alt_text')->nullable();
            $table->string('retrieval_id');
            $table->string('url', 2048)->nullable();
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->timestamps();

            $table->index(['is_public', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
