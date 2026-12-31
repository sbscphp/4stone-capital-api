<?php

use App\Enums\ContentStatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every version of every page, product, article and site block. The public site reads only the
 * version its content points to, so edits stay private until they are published.
 * content_usages records what a version uses, and is hence created here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_versions', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->morphs('contentable');
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->unsignedInteger('number');
            $table->string('title');
            $table->string('summary', 500)->nullable();
            $table->uuid('cover_image_id')->nullable();
            $table->uuid('document_id')->nullable();
            $table->boolean('is_downloadable')->default(true);
            $table->json('seo')->nullable();
            $table->json('sections');
            $table->json('contributor_ids');
            $table->string('review_note', 1000)->nullable();
            $table->string('status')->default(ContentStatusEnum::DRAFT->value);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('publish_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['contentable_type', 'contentable_id', 'number']);
            $table->index(['status', 'publish_at']);
        });

        Schema::create('content_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_version_id')->constrained()->cascadeOnDelete();
            $table->morphs('usable');

            $table->unique(['content_version_id', 'usable_type', 'usable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_usages');
        Schema::dropIfExists('content_versions');
    }
};
