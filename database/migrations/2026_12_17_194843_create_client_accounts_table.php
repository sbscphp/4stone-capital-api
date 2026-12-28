<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The investing entity (individual, joint, institutional) and the customers who hold or sign for
 * it. Only what ownership checks need: onboarding adds the KYC, ERP and mandate columns (spec §9).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_accounts', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('type')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('client_account_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['client_account_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_account_members');
        Schema::dropIfExists('client_accounts');
    }
};
