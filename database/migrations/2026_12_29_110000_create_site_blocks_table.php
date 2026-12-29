<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Content shared by the whole website: menus, footer, contact details. The website finds a block by
 * its slug; what it holds is in content_versions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_blocks', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('published_version_id')->nullable()->constrained('content_versions')->nullOnDelete();
            $table->string('slug')->unique();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_blocks');
    }
};
