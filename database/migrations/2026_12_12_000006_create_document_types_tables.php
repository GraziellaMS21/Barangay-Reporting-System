<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('key')->unique();
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('requires_watermark_until_confirmed')->default(true);
            $table->string('template_view')->nullable();
            $table->text('body_template')->nullable();
            $table->timestamps();
        });

        Schema::create('document_type_signatories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_type_id')->constrained('document_types')->cascadeOnDelete();
            $table->string('role'); // prepared_by | approved_by | attested_by | presided_by | noted_by
            $table->string('assigned_position')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_confirmed')->default(false);
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        $now = now();
        $systemTypes = [
            [
                'key' => 'blotter_extract',
                'name' => 'Blotter Certified Extract',
                'template_view' => 'admin.cases.printables.blotter-extract',
                'roles' => [
                    ['role' => 'prepared_by', 'assigned_position' => 'barangay_secretary', 'sort_order' => 1],
                    ['role' => 'approved_by', 'assigned_position' => 'punong_barangay', 'sort_order' => 2],
                ],
            ],
            [
                'key' => 'case_endorsement',
                'name' => 'Case Endorsement Letter',
                'template_view' => 'admin.case-actions.escalation.endorsement-letter',
                'roles' => [
                    ['role' => 'prepared_by', 'assigned_position' => 'barangay_secretary', 'sort_order' => 1],
                    ['role' => 'approved_by', 'assigned_position' => 'punong_barangay', 'sort_order' => 2],
                ],
            ],
            [
                'key' => 'certificate_to_file_action',
                'name' => 'Certification to File Action (CFA)',
                'template_view' => 'admin.cases.printables.cfa',
                'roles' => [
                    ['role' => 'prepared_by', 'assigned_position' => 'barangay_secretary', 'sort_order' => 1],
                    ['role' => 'approved_by', 'assigned_position' => 'punong_barangay', 'sort_order' => 2],
                ],
            ],
            [
                'key' => 'complaint',
                'name' => 'Formal Complaint (KP Form 1)',
                'template_view' => 'admin.cases.printables.complaint',
                'roles' => [
                    ['role' => 'prepared_by', 'assigned_position' => 'barangay_secretary', 'sort_order' => 1],
                    ['role' => 'approved_by', 'assigned_position' => 'punong_barangay', 'sort_order' => 2],
                ],
            ],
            [
                'key' => 'conciliation_notice',
                'name' => 'Notice of Conciliation Hearing (KP Form 8/9)',
                'template_view' => 'admin.cases.printables.conciliation-notice',
                'roles' => [
                    ['role' => 'prepared_by', 'assigned_position' => 'barangay_secretary', 'sort_order' => 1],
                    ['role' => 'presided_by', 'assigned_position' => 'punong_barangay', 'sort_order' => 2],
                ],
            ],
            [
                'key' => 'referral_letter',
                'name' => 'External Referral Letter',
                'template_view' => 'admin.referrals.letter',
                'roles' => [
                    ['role' => 'prepared_by', 'assigned_position' => 'barangay_secretary', 'sort_order' => 1],
                    ['role' => 'approved_by', 'assigned_position' => 'punong_barangay', 'sort_order' => 2],
                ],
            ],
            [
                'key' => 'settlement_agreement',
                'name' => 'Amicable Settlement Agreement',
                'template_view' => 'admin.cases.printables.settlement',
                'roles' => [
                    ['role' => 'attested_by', 'assigned_position' => 'punong_barangay', 'sort_order' => 1],
                    ['role' => 'approved_by', 'assigned_position' => 'punong_barangay', 'sort_order' => 2],
                ],
            ],
            [
                'key' => 'summons',
                'name' => 'Summons',
                'template_view' => 'admin.cases.printables.summons',
                'roles' => [
                    ['role' => 'prepared_by', 'assigned_position' => 'barangay_secretary', 'sort_order' => 1],
                    ['role' => 'presided_by', 'assigned_position' => 'punong_barangay', 'sort_order' => 2],
                ],
            ],
        ];

        foreach ($systemTypes as $type) {
            $docId = DB::table('document_types')->insertGetId([
                'name' => $type['name'],
                'key' => $type['key'],
                'is_system' => true,
                'is_active' => true,
                'requires_watermark_until_confirmed' => true,
                'template_view' => $type['template_view'],
                'body_template' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($type['roles'] as $r) {
                DB::table('document_type_signatories')->insert([
                    'document_type_id' => $docId,
                    'role' => $r['role'],
                    'assigned_position' => $r['assigned_position'],
                    'user_id' => null,
                    'sort_order' => $r['sort_order'],
                    'is_confirmed' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_type_signatories');
        Schema::dropIfExists('document_types');
    }
};
