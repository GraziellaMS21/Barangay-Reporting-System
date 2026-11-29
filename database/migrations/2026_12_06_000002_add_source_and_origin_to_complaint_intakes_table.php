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
        Schema::table('complaint_intakes', function (Blueprint $table) {
            $table->string('complaint_number', 50)->nullable()->index()->after('id');
            $table->string('source', 30)->default('online_portal')->after('complaint_number'); // online_portal, walk_in, concern_handoff
            $table->foreignId('source_report_id')->nullable()->constrained('reports')->nullOnDelete()->after('source');
            $table->foreignId('encoded_by')->nullable()->constrained('users')->nullOnDelete()->after('source_report_id');
            $table->foreignId('purok_id')->nullable()->constrained('puroks')->nullOnDelete()->after('complainant_residency_claim');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('complaint_intakes', function (Blueprint $table) {
            $table->dropForeign(['source_report_id']);
            $table->dropForeign(['encoded_by']);
            $table->dropForeign(['purok_id']);
            $table->dropColumn(['complaint_number', 'source', 'source_report_id', 'encoded_by', 'purok_id']);
        });
    }
};
