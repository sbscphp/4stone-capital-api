<?php

use App\Enums\TransactionStatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money moving in or out through a payment gateway. Amounts are kobo. `gateway` records which
 * provider handled the transaction so it is always verified and reconciled through that provider,
 * whatever the default gateway is at the time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('reference', 40)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_account_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type')->index();
            $table->string('status')->default(TransactionStatusEnum::PENDING->value)->index();
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('amount_paid')->nullable();
            $table->unsignedBigInteger('fee')->default(0);
            $table->char('currency', 3)->default('NGN');
            $table->string('gateway')->index();
            $table->string('gateway_reference')->nullable();
            $table->string('channel')->nullable();
            $table->string('checkout_url', 2048)->nullable();
            $table->string('failure_reason')->nullable();
            $table->json('metadata')->nullable();
            $table->json('gateway_response')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();

            $table->index(['gateway', 'gateway_reference']);
            $table->index(['customer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
