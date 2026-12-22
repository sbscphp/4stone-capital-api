<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every signature-verified webhook delivery, stored before it is processed. The unique
 * (gateway, payload_hash) pair makes redeliveries of the same event a no-op.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->string('gateway');
            $table->string('event');
            $table->string('type')->index();
            $table->string('reference')->nullable()->index();
            $table->char('payload_hash', 64);
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->string('processing_error')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'payload_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
    }
};
