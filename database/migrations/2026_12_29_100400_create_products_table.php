<?php

use App\Enums\ProductStatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Investment products. Holdings, subscriptions and redemptions point here, so what they need is in
 * columns; what the website says about a product is in content_versions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('published_version_id')->nullable()->constrained('content_versions')->nullOnDelete();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('erp_code')->nullable()->unique();
            $table->string('type')->index();
            $table->string('risk_level')->nullable()->index();
            $table->unsignedBigInteger('min_investment')->nullable();
            $table->string('currency', 3)->default('NGN');
            $table->string('sec_approval_reference')->nullable();
            $table->date('sec_approved_at')->nullable();
            $table->string('status')->default(ProductStatusEnum::DRAFT->value)->index();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
