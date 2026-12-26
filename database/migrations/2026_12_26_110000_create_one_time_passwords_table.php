<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The current one-time code of an admin or customer, at most one per purpose: a new code replaces
 * the old one, and a used code is deleted. Only keyed hashes are stored: of the
 * code, and of the metadata (e.g. which record) the code was requested for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('one_time_passwords', function (Blueprint $table) {
            $table->id();
            $table->string('account_type');
            $table->unsignedBigInteger('account_id');
            $table->string('purpose');
            $table->string('code_hash', 64);
            $table->string('metadata_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('sent_at');
            $table->dateTime('expires_at');
            $table->timestamps();

            $table->unique(['account_type', 'account_id', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('one_time_passwords');
    }
};
