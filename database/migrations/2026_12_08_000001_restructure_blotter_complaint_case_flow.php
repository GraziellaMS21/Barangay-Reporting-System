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
        // 1. Add complaint_id to blotters table
        Schema::table('blotters', function (Blueprint $table) {
            if (! Schema::hasColumn('blotters', 'complaint_id')) {
                $table->foreignId('complaint_id')->nullable()->constrained('complaint_intakes')->nullOnDelete()->after('source_report_id');
            }
        });

        // 2. Add blotter_id and attachments to complaint_intakes table
        Schema::table('complaint_intakes', function (Blueprint $table) {
            if (! Schema::hasColumn('complaint_intakes', 'blotter_id')) {
                $table->foreignId('blotter_id')->nullable()->constrained('blotters')->nullOnDelete()->after('source_report_id');
            }
            if (! Schema::hasColumn('complaint_intakes', 'attachments')) {
                $table->json('attachments')->nullable()->after('field_provenance');
            }
        });

        // 3. Make case_number nullable on cases table and add blotter_record_number
        Schema::table('cases', function (Blueprint $table) {
            if (! Schema::hasColumn('cases', 'blotter_record_number')) {
                $table->string('blotter_record_number', 50)->nullable()->after('case_number');
            }
            $table->string('case_number')->nullable()->change();
        });

        // 4. Create complaint_notes table for internal notes and follow-up logs
        if (! Schema::hasTable('complaint_notes')) {
            Schema::create('complaint_notes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('complaint_id')->constrained('complaint_intakes')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->text('body');
                $table->string('note_type', 30)->default('internal'); // internal, phone_followup, in_person_followup
                $table->string('contacted_person', 150)->nullable();
                $table->date('contact_date')->nullable();
                $table->timestamps();
            });
        }

        // 5. Create complaint_clarifications table for portal clarification thread
        if (! Schema::hasTable('complaint_clarifications')) {
            Schema::create('complaint_clarifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('complaint_id')->constrained('complaint_intakes')->cascadeOnDelete();
                $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
                $table->text('question');
                $table->text('response')->nullable();
                $table->timestamp('responded_at')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('complaint_clarifications');
        Schema::dropIfExists('complaint_notes');

        Schema::table('cases', function (Blueprint $table) {
            if (Schema::hasColumn('cases', 'blotter_record_number')) {
                $table->dropColumn('blotter_record_number');
            }
        });

        Schema::table('complaint_intakes', function (Blueprint $table) {
            if (Schema::hasColumn('complaint_intakes', 'blotter_id')) {
                $table->dropForeign(['blotter_id']);
                $table->dropColumn('blotter_id');
            }
            if (Schema::hasColumn('complaint_intakes', 'attachments')) {
                $table->dropColumn('attachments');
            }
        });

        Schema::table('blotters', function (Blueprint $table) {
            if (Schema::hasColumn('blotters', 'complaint_id')) {
                $table->dropForeign(['complaint_id']);
                $table->dropColumn('complaint_id');
            }
        });
    }
};
