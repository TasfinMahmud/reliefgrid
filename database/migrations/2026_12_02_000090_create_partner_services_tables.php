<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feature 8 – partner organisations working in the camp …
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();            // PRT-001
            $table->string('name', 120);
            $table->string('type', 20);                      // ngo | un | government | community | private
            $table->string('focal_name', 120)->nullable();
            $table->string('focal_phone', 30)->nullable();
            $table->string('focal_email', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
        });

        // … the services they run, each covering one or more blocks.
        Schema::create('partner_services', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();            // SVC-00001
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('category', 20)->index();
            $table->text('description')->nullable();
            $table->string('location', 200)->nullable();     // where people go
            $table->string('opening_hours', 120)->nullable();
            $table->unsignedSmallInteger('daily_capacity')->nullable(); // people per day, if limited
            $table->boolean('referral_required')->default(false);
            $table->string('status', 20)->default('active')->index();
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('block_partner_service', function (Blueprint $table) {
            $table->foreignId('block_id')->constrained()->cascadeOnDelete();
            $table->foreignId('partner_service_id')->constrained()->cascadeOnDelete();
            $table->primary(['block_id', 'partner_service_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('block_partner_service');
        Schema::dropIfExists('partner_services');
        Schema::dropIfExists('partners');
    }
};
