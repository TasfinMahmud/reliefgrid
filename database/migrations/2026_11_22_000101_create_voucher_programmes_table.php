<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feature 16 – a round of value vouchers for the households entitled in an assistance cycle.
        Schema::create('voucher_programmes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->foreignId('assistance_cycle_id')->constrained()->restrictOnDelete();
            $table->string('currency', 3)->default('BDT');
            $table->decimal('base_value', 10, 2)->default(0);
            $table->decimal('per_member_value', 10, 2)->default(0);
            $table->decimal('max_value', 10, 2)->nullable();
            $table->date('valid_from');
            $table->date('valid_until');
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_programmes');
    }
};
