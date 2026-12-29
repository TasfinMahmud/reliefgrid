<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 19 – the access log and its flags are audit records: they must outlive the account they are about.
 * The two tables were created with "delete the rows with the user"; from now on a user who has a trail
 * cannot be deleted at all (accounts are closed, not removed – see ProfileController::destroy).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['data_access_logs', 'data_access_flags'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropForeign(['user_id']);
                $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['data_access_logs', 'data_access_flags'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropForeign(['user_id']);
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }
};
