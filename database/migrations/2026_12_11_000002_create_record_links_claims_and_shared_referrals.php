<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Create record_links table (polymorphic links for complaints, blotters, etc.)
        if (! Schema::hasTable('record_links')) {
            Schema::create('record_links', function (Blueprint $table) {
                $table->id();
                $table->string('source_type');
                $table->unsignedBigInteger('source_id');
                $table->string('target_type');
                $table->unsignedBigInteger('target_id');
                $table->unsignedBigInteger('primary_id')->nullable();
                $table->string('relationship_type', 32)->default('related'); // duplicate, cross_complaint, related, supplemental, recurring
                $table->string('status', 32)->default('suggested'); // suggested, confirmed, dismissed
                $table->string('source', 32)->default('rules'); // rules, ai, staff
                $table->decimal('score', 5, 3)->nullable();
                $table->json('matched_signals')->nullable();
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->text('reason')->nullable();
                $table->timestamps();

                $table->unique(
                    ['source_type', 'source_id', 'target_type', 'target_id', 'relationship_type'],
                    'record_links_unique_rel'
                );
                $table->index(['source_type', 'source_id'], 'record_links_source_idx');
                $table->index(['target_type', 'target_id'], 'record_links_target_idx');
                $table->index(['relationship_type', 'status'], 'record_links_rel_status_idx');
                $table->index(['primary_id'], 'record_links_primary_idx');
            });
        }

        // 2. Add supplements column to complaint_intakes if missing
        if (Schema::hasTable('complaint_intakes') && ! Schema::hasColumn('complaint_intakes', 'supplements')) {
            Schema::table('complaint_intakes', function (Blueprint $table) {
                $table->json('supplements')->nullable()->after('attachments');
            });
        }

        // 3. Create case_claims table (supporting Primary Claim & Counterclaims under the same case)
        if (! Schema::hasTable('case_claims')) {
            Schema::create('case_claims', function (Blueprint $table) {
                $table->id();
                $table->foreignId('case_id')->constrained('cases')->cascadeOnDelete();
                $table->foreignId('source_complaint_id')->nullable()->constrained('complaint_intakes')->nullOnDelete();
                $table->string('claim_type', 30)->default('primary'); // primary, counterclaim
                $table->string('complainant_name');
                $table->string('complainant_contact', 50)->nullable();
                $table->text('complainant_address')->nullable();
                $table->string('respondent_name');
                $table->string('respondent_contact', 50)->nullable();
                $table->text('respondent_address')->nullable();
                $table->text('allegations');
                $table->text('relief_requested')->nullable();
                $table->json('evidence')->nullable();
                $table->boolean('kp_eligible')->default(true);
                $table->text('kp_ineligibility_reason')->nullable();
                $table->string('status', 30)->default('pending'); // pending, admitted, barred, resolved, dismissed
                $table->timestamp('certificate_to_bar_counterclaim_issued_at')->nullable();
                $table->foreignId('certificate_to_bar_counterclaim_issued_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['case_id', 'claim_type']);
                $table->index(['source_complaint_id']);
            });
        }

        // 4. Update referrals table with polymorphic columns & shared referral fields
        if (Schema::hasTable('referrals')) {
            Schema::table('referrals', function (Blueprint $table) {
                if (! Schema::hasColumn('referrals', 'referralable_type')) {
                    $table->string('referralable_type')->nullable()->after('case_id');
                }
                if (! Schema::hasColumn('referrals', 'referralable_id')) {
                    $table->unsignedBigInteger('referralable_id')->nullable()->after('referralable_type');
                }
                if (! Schema::hasColumn('referrals', 'reason_category')) {
                    $table->string('reason_category', 100)->nullable()->after('referral_text');
                }
                if (! Schema::hasColumn('referrals', 'method')) {
                    $table->string('method', 50)->nullable()->after('sent_via'); // formal_endorsement, phone_coordination, walk_in_escort, resident_self_referral
                }
                if (! Schema::hasColumn('referrals', 'contact_person')) {
                    $table->string('contact_person', 150)->nullable()->after('agency_name');
                }
                if (! Schema::hasColumn('referrals', 'information_shared')) {
                    $table->json('information_shared')->nullable()->after('reason_category');
                }
                if (! Schema::hasColumn('referrals', 'resident_informed')) {
                    $table->boolean('resident_informed')->default(false)->after('information_shared');
                }
                if (! Schema::hasColumn('referrals', 'resident_informed_how')) {
                    $table->string('resident_informed_how', 100)->nullable()->after('resident_informed');
                }
                if (! Schema::hasColumn('referrals', 'created_by')) {
                    $table->foreignId('created_by')->nullable()->after('prepared_by')->constrained('users')->nullOnDelete();
                }
            });

            // Add index on polymorphic columns
            Schema::table('referrals', function (Blueprint $table) {
                $table->index(['referralable_type', 'referralable_id'], 'referrals_referralable_idx');
            });

            // Backfill existing report and case referrals
            DB::table('referrals')
                ->whereNotNull('report_id')
                ->whereNull('referralable_type')
                ->update([
                    'referralable_type' => 'App\Models\Report',
                    'referralable_id' => DB::raw('report_id'),
                ]);

            DB::table('referrals')
                ->whereNotNull('case_id')
                ->whereNull('referralable_type')
                ->update([
                    'referralable_type' => 'App\Models\BarangayCase',
                    'referralable_id' => DB::raw('case_id'),
                ]);

            // Backfill complaints that have status = 'referred'
            $referredComplaints = DB::table('complaint_intakes')
                ->where('status', 'referred')
                ->get();

            $activeFiscalYear = DB::table('fiscal_years')->where('is_active', true)->first()
                ?? DB::table('fiscal_years')->orderByDesc('year')->first();
            $fyId = $activeFiscalYear?->id ?? 1;

            foreach ($referredComplaints as $complaint) {
                $alreadyExists = DB::table('referrals')
                    ->where('referralable_type', 'App\Models\ComplaintIntake')
                    ->where('referralable_id', $complaint->id)
                    ->exists();

                if (! $alreadyExists) {
                    $target = 'External Agency';
                    $reason = $complaint->outcome_reason;

                    if ($complaint->outcome_reason && preg_match('/^Referred to ([^:]+):(.*)$/s', $complaint->outcome_reason, $matches)) {
                        $target = trim($matches[1]);
                        $reason = trim($matches[2]);
                    }

                    $refNo = 'REF-CMP-'.str_pad((string) $complaint->id, 5, '0', STR_PAD_LEFT);

                    DB::table('referrals')->insert([
                        'fiscal_year_id' => $fyId,
                        'referralable_type' => 'App\Models\ComplaintIntake',
                        'referralable_id' => $complaint->id,
                        'reference_no' => $refNo,
                        'agency_name' => $target,
                        'referral_text' => $reason,
                        'reason_category' => 'Jurisdiction / Referral',
                        'mode' => 'manual',
                        'status' => 'sent',
                        'sent_via' => 'hand_delivered',
                        'sent_at' => $complaint->reviewed_at ?? $complaint->updated_at ?? now(),
                        'prepared_by' => $complaint->reviewed_by,
                        'created_by' => $complaint->reviewed_by,
                        'follow_up_owner_id' => $complaint->reviewed_by,
                        'created_at' => $complaint->reviewed_at ?? now(),
                        'updated_at' => $complaint->reviewed_at ?? now(),
                    ]);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('case_claims');
        Schema::dropIfExists('record_links');

        if (Schema::hasColumn('complaint_intakes', 'supplements')) {
            Schema::table('complaint_intakes', function (Blueprint $table) {
                $table->dropColumn('supplements');
            });
        }

        if (Schema::hasTable('referrals')) {
            Schema::table('referrals', function (Blueprint $table) {
                $table->dropIndex('referrals_referralable_idx');
                $table->dropConstrainedForeignId('created_by');
                $table->dropColumn([
                    'referralable_type',
                    'referralable_id',
                    'reason_category',
                    'method',
                    'contact_person',
                    'information_shared',
                    'resident_informed',
                    'resident_informed_how',
                ]);
            });
        }
    }
};
