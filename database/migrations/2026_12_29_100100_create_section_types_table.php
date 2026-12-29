<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The building blocks of pages. `fields` defines what a section of the type holds; the frontend has
 * one component per `key`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('section_types', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('key')->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->json('fields');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('section_types');
    }
};
