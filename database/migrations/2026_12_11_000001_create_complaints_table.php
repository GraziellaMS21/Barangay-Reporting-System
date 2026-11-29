<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaints', function (Blueprint $table) {
            $table->id();
            $table->string('complaint_number')->unique();
            $table->foreignId('fiscal_year_id')->constrained('fiscal_years');
            $table->string('source')->default('walk_in'); // online_intake, walk_in, concern_handoff, referral
            $table->foreignId('source_report_id')->nullable()->constrained('reports')->nullOnDelete();
            $table->foreignId('complaint_intake_id')->nullable()->constrained('complaint_intakes')->nullOnDelete();
            $table->foreignId('blotter_entry_id')->nullable()->constrained('blotter_entries')->nullOnDelete();
            $table->foreignId('complainant_party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->foreignId('respondent_party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('nature')->nullable();
            $table->text('narrative')->nullable();
            $table->timestamp('incident_datetime')->nullable();
            $table->text('incident_location')->nullable();
            $table->foreignId('purok_id')->nullable()->constrained('puroks')->nullOnDelete();
            $table->string('intake_status')->default('draft'); // draft, under_assessment, accepted, referred, returned_for_correction, withdrawn, concluded
            $table->string('acceptance_decision')->nullable();
            $table->text('acceptance_reason')->nullable();
            $table->text('assessment_notes')->nullable();
            $table->foreignId('assigned_intake_officer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('endorsed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('endorsed_at')->nullable();
            $table->foreignId('case_id')->nullable()->constrained('cases')->nullOnDelete();
            $table->boolean('is_confidential')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaints');
    }
};
