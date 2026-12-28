<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feature 13 – a shelter damage assessment: checklist, photos, score and grade.
        Schema::create('damage_assessments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();                             // DA-00001
            $table->foreignId('household_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('block_id')->constrained()->restrictOnDelete();
            $table->foreignId('shelter_repair_request_id')->nullable()->constrained()->nullOnDelete(); // Feature 12 request graded
            $table->string('shelter_number', 30)->nullable();
            $table->string('cause', 30);                                      // storm | flood | landslide | fire | wear | other
            $table->date('damaged_on')->nullable();
            $table->json('checklist');                                        // the answers
            $table->decimal('score', 5, 1);                                   // 0–100
            $table->string('grade', 20)->index();                             // minor | moderate | major | destroyed
            $table->json('drivers');                                          // [{factor, value, points}]
            $table->string('method', 20)->default('checklist');               // checklist | ml-service
            $table->decimal('photo_adjustment', 5, 1)->default(0);            // points added/removed by the photo model
            $table->boolean('occupied')->default(true);                       // family still living in it
            $table->string('status', 20)->default('draft')->index();          // draft | final
            $table->text('notes')->nullable();
            $table->foreignId('assessed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('assessed_at');
            $table->timestamp('finalised_at')->nullable();
            $table->timestamps();
        });

        Schema::create('damage_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('damage_assessment_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name', 255)->nullable();
            $table->string('caption', 200)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('geo_source', 10)->nullable();                     // exif | device | none
            $table->timestamp('captured_at')->nullable();
            $table->json('features')->nullable();                             // what the photo model saw
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('damage_photos');
        Schema::dropIfExists('damage_assessments');
    }
};
