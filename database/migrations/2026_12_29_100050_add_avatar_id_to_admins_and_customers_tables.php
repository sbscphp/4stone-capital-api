<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Not an edit of the create migrations, because those run before the media table exists.
 */
return new class extends Migration
{
    private const TABLES = ['admins', 'customers'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (! Schema::hasColumn($name, 'avatar_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->foreignId('avatar_id')->nullable()->after('uuid')->constrained('media')->nullOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('avatar_id');
            });
        }
    }
};
