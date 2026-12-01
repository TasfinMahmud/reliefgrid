<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feature 16 – one value voucher per household per programme (opaque QR code).
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_programme_id')->constrained()->cascadeOnDelete();
            $table->foreignId('household_id')->constrained()->restrictOnDelete();
            $table->string('code', 40)->unique();
            $table->decimal('value', 10, 2);
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('issued_at');
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['voucher_programme_id', 'household_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vouchers');
    }
};
