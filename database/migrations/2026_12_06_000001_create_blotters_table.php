<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('blotters', function (Blueprint $table) {
            $table->id();
            $table->string('blotter_number', 50)->unique()->index();
            $table->foreignId('fiscal_year_id')->constrained('fiscal_years');
            $table->date('incident_date');
            $table->string('incident_time', 20)->nullable();
            $table->timestamp('reported_at')->useCurrent();
            $table->foreignId('purok_id')->nullable()->constrained('puroks')->nullOnDelete();
            $table->string('incident_location')->nullable();
            $table->string('incident_type', 100)->nullable();

            // Reporter Information
            $table->string('reporter_name');
            $table->string('reporter_contact', 50)->nullable();
            $table->text('reporter_address')->nullable();

            // Respondent / Other Person Details
            $table->string('respondent_name')->nullable();
            $table->text('respondent_details')->nullable();

            // Official Narrative / Factual Record
            $table->text('narrative');

            // Status & Origin
            $table->string('status', 30)->default('recorded')->index(); // recorded, amended, archived
            $table->string('source', 30)->default('walk_in'); // walk_in, concern_handoff
            $table->foreignId('source_report_id')->nullable()->constrained('reports')->nullOnDelete();

            // Append-only official supplements / amendments
            $table->json('supplements')->nullable();

            // Recording Officer
            $table->foreignId('recorded_by')->constrained('users');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('blotters');
    }
};
