<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Public identifier for roles. A migration of its own, not an edit of the create migration, because
 * roles already exist: each needs a value before the column can be required and unique.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('roles', 'uuid')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->uuid()->nullable()->after('id');
            });
        }

        foreach (DB::table('roles')->whereNull('uuid')->pluck('id') as $id) {
            DB::table('roles')->where('id', $id)->update(['uuid' => (string) Str::uuid7()]);
        }

        Schema::table('roles', function (Blueprint $table) {
            $table->uuid()->nullable(false)->change();
        });

        if (! Schema::hasIndex('roles', ['uuid'], 'unique')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->unique('uuid');
            });
        }
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn('uuid');
        });
    }
};
