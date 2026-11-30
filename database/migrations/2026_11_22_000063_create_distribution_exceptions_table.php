<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feature 3 – anything that did not go as planned at the counter.
        Schema::create('distribution_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('distribution_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('household_id')->nullable()->constrained()->nullOnDelete();
            $table->string('token_uid', 60)->nullable();
            $table->string('type', 40)->index();
            $table->text('details');
            $table->uuid('client_uuid')->nullable()->index();
            $table->boolean('offline')->default(false);
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('occurred_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('distribution_exceptions');
    }
};
