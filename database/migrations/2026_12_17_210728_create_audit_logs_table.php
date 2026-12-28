<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only audit trail. Rows are never updated or deleted (the model refuses), so there is
 * no updated_at and no soft delete. Actor and subject are polymorphic, without foreign keys, so a
 * log entry outlives anything it refers to. `client_account_id` is the client account the action was
 * about, if any: it decides which co-holders of a joint account may see the entry.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('event')->index();
            $table->nullableMorphs('actor');
            $table->nullableMorphs('auditable');
            $table->unsignedBigInteger('client_account_id')->nullable()->index();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('request_id', 64)->nullable()->index();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
