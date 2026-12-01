<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feature 16 – a (partial) redemption of a voucher at a registered vendor.
        Schema::create('voucher_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->timestamp('redeemed_at');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->boolean('token_checked')->default(false); // household card scanned together with the voucher
            $table->foreignId('vendor_claim_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['vendor_id', 'vendor_claim_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_redemptions');
    }
};
