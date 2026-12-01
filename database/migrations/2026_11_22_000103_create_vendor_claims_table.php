<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feature 16 – a vendor's invoice for redeemed vouchers, reconciled against the recorded redemptions.
        Schema::create('vendor_claims', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->date('period_from')->nullable();
            $table->date('period_to');
            $table->decimal('claimed_amount', 12, 2);   // what the vendor's invoice says
            $table->decimal('verified_amount', 12, 2);  // sum of the redemptions in this batch
            $table->decimal('difference', 12, 2);       // claimed − verified
            $table->unsignedInteger('redemption_count');
            $table->string('invoice_reference', 60)->nullable();
            $table->string('status', 20)->index();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('settled_at')->nullable();
            $table->decimal('settled_amount', 12, 2)->nullable();
            $table->string('payment_reference', 60)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_claims');
    }
};
