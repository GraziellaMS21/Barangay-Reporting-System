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
        // 1. Add is_sensitive to categories
        if (! Schema::hasColumn('categories', 'is_sensitive')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->boolean('is_sensitive')->default(false)->after('is_active');
            });
        }

        // 2. Add primary_report_id cache column to reports
        if (! Schema::hasColumn('reports', 'primary_report_id')) {
            Schema::table('reports', function (Blueprint $table) {
                $table->foreignId('primary_report_id')
                    ->nullable()
                    ->after('merged_into_id')
                    ->constrained('reports')
                    ->nullOnDelete();
            });
        }

        // 3. Create report_links table
        if (! Schema::hasTable('report_links')) {
            Schema::create('report_links', function (Blueprint $table) {
                $table->id();
                $table->foreignId('concern_id')->constrained('reports')->cascadeOnDelete();
                $table->foreignId('primary_concern_id')->constrained('reports')->cascadeOnDelete();
                $table->string('relationship_type', 32)->default('duplicate'); // duplicate, related, supplemental, recurring
                $table->string('status', 32)->default('suggested'); // suggested, confirmed, dismissed
                $table->string('source', 32)->default('rules'); // rules, ai, staff
                $table->decimal('score', 5, 3)->nullable();
                $table->json('matched_signals')->nullable();
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->text('reason')->nullable();
                $table->timestamps();

                $table->unique(['concern_id', 'primary_concern_id', 'relationship_type'], 'report_links_unique_relationship');
                $table->index(['concern_id', 'status']);
                $table->index(['primary_concern_id', 'status']);
                $table->index(['relationship_type', 'status']);
            });
        }

        // 4. Seed / flag sensitive categories (VAWC, child protection, confidential)
        $sensitiveSlugs = ['vawc', 'child-protection', 'confidential-incident'];
        DB::table('categories')->whereIn('slug', $sensitiveSlugs)->update(['is_sensitive' => true]);

        foreach ([
            ['name' => 'VAWC & Domestic Protection', 'slug' => 'vawc', 'risk_weight' => 50, 'is_sensitive' => true],
            ['name' => 'Child Protection & Abuse', 'slug' => 'child-protection', 'risk_weight' => 50, 'is_sensitive' => true],
            ['name' => 'Confidential Resident Incident', 'slug' => 'confidential-incident', 'risk_weight' => 50, 'is_sensitive' => true],
        ] as $cat) {
            $existing = DB::table('categories')->where('slug', $cat['slug'])->first();
            if ($existing) {
                DB::table('categories')->where('id', $existing->id)->update(['is_sensitive' => true]);
            } else {
                DB::table('categories')->insert([
                    'name' => $cat['name'],
                    'slug' => $cat['slug'],
                    'risk_weight' => $cat['risk_weight'],
                    'is_active' => true,
                    'is_sensitive' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // 5. Migrate duplicate_suggestions into report_links
        if (Schema::hasTable('duplicate_suggestions')) {
            $suggestions = DB::table('duplicate_suggestions')->get();
            foreach ($suggestions as $suggestion) {
                $status = match ($suggestion->decision) {
                    'merged' => 'confirmed',
                    'dismissed' => 'dismissed',
                    default => 'suggested',
                };
                $source = $suggestion->decision === 'merged' ? 'staff' : 'rules';
                $reason = $suggestion->decision === 'merged' ? 'Migrated merged duplicate' : null;

                DB::table('report_links')->updateOrInsert(
                    [
                        'concern_id' => $suggestion->report_id,
                        'primary_concern_id' => $suggestion->candidate_id,
                        'relationship_type' => 'duplicate',
                    ],
                    [
                        'status' => $status,
                        'source' => $source,
                        'score' => $suggestion->score,
                        'decided_by' => $suggestion->decided_by,
                        'decided_at' => $suggestion->updated_at ?? now(),
                        'reason' => $reason,
                        'created_at' => $suggestion->created_at ?? now(),
                        'updated_at' => $suggestion->updated_at ?? now(),
                    ]
                );

                if ($suggestion->decision === 'merged') {
                    DB::table('reports')
                        ->where('id', $suggestion->report_id)
                        ->update(['primary_report_id' => $suggestion->candidate_id]);
                }
            }
        }

        // 6. Migrate reports with merged_into_id set
        $mergedReports = DB::table('reports')->whereNotNull('merged_into_id')->get();
        foreach ($mergedReports as $rep) {
            DB::table('reports')->where('id', $rep->id)->update(['primary_report_id' => $rep->merged_into_id]);

            DB::table('report_links')->updateOrInsert(
                [
                    'concern_id' => $rep->id,
                    'primary_concern_id' => $rep->merged_into_id,
                    'relationship_type' => 'duplicate',
                ],
                [
                    'status' => 'confirmed',
                    'source' => 'staff',
                    'reason' => 'Migrated merged duplicate from merged_into_id',
                    'decided_at' => $rep->updated_at ?? now(),
                    'created_at' => $rep->created_at ?? now(),
                    'updated_at' => $rep->updated_at ?? now(),
                ]
            );
        }

        // 7. Backfill: for existing merged reports, restore their previous status from the status log; fall back to under_review.
        $reportsWithMergedStatus = DB::table('reports')->where('status', 'merged')->get();
        foreach ($reportsWithMergedStatus as $rep) {
            $lastNonMergedLog = DB::table('status_logs')
                ->where('report_id', $rep->id)
                ->where('from_status', '!=', 'merged')
                ->where('to_status', 'merged')
                ->latest('id')
                ->first();

            $restoredStatus = ($lastNonMergedLog && filled($lastNonMergedLog->from_status) && $lastNonMergedLog->from_status !== 'merged')
                ? $lastNonMergedLog->from_status
                : 'under_review';

            DB::table('reports')->where('id', $rep->id)->update([
                'status' => $restoredStatus,
            ]);

            DB::table('status_logs')->insert([
                'report_id' => $rep->id,
                'from_status' => 'merged',
                'to_status' => $restoredStatus,
                'note' => 'Status restored from legacy merged state during duplicate link migration.',
                'user_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('report_links');

        if (Schema::hasColumn('reports', 'primary_report_id')) {
            Schema::table('reports', function (Blueprint $table) {
                $table->dropConstrainedForeignId('primary_report_id');
            });
        }

        if (Schema::hasColumn('categories', 'is_sensitive')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->dropColumn('is_sensitive');
            });
        }
    }
};
