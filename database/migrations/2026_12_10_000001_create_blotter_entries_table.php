<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blotter_entries', function (Blueprint $table) {
            $table->id();
            $table->string('blotter_number')->unique();
            $table->foreignId('fiscal_year_id')->constrained('fiscal_years');
            $table->string('source')->default('walk_in'); // walk_in, concern_handoff, referral, other
            $table->foreignId('source_report_id')->nullable()->constrained('reports')->nullOnDelete();
            $table->timestamp('incident_datetime')->nullable();
            $table->timestamp('reported_datetime');
            $table->string('reporting_person')->nullable();
            $table->text('persons_involved')->nullable();
            $table->text('description');
            $table->text('incident_location')->nullable();
            $table->foreignId('purok_id')->nullable()->constrained('puroks')->nullOnDelete();
            $table->foreignId('receiving_officer_id')->constrained('users');
            $table->foreignId('recording_officer_id')->constrained('users');
            $table->string('status')->default('recorded'); // recorded, supplemented, closed
            $table->json('attachments')->nullable();
            $table->timestamps();
        });

        Schema::create('blotter_supplements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blotter_entry_id')->constrained('blotter_entries')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users');
            $table->text('note');
            $table->string('action')->nullable();
            $table->timestamps();
        });

        Schema::create('blotter_related_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blotter_entry_id')->constrained('blotter_entries')->cascadeOnDelete();
            $table->string('related_type'); // report, complaint_intake, case
            $table->unsignedBigInteger('related_id');
            $table->string('relationship')->nullable();
            $table->foreignId('linked_by')->constrained('users');
            $table->timestamp('linked_at');
            $table->timestamps();

            $table->unique(['blotter_entry_id', 'related_type', 'related_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blotter_related_records');
        Schema::dropIfExists('blotter_supplements');
        Schema::dropIfExists('blotter_entries');
    }
};
