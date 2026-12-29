<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every uploaded file: website content, avatars and onboarding documents. `purpose` decides who may
 * see it. `url` is empty for private files, which are opened through links that expire.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->nullableMorphs('uploader');
            $table->string('purpose');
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

            $table->index(['purpose', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
