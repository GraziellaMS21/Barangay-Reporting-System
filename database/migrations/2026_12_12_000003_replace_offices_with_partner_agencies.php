<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Create partner_agencies table
        if (! Schema::hasTable('partner_agencies')) {
            Schema::create('partner_agencies', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('code', 60)->nullable()->unique();
                $table->string('contact_person')->nullable();
                $table->string('contact_email')->nullable();
                $table->string('contact_phone')->nullable();
                $table->string('contact')->nullable();
                $table->string('address')->nullable();
                $table->string('description', 500)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // 2. Migrate external / referenced offices into partner_agencies (deduplicated by normalized name)
        $officeToAgencyMap = [];
        $officeDefaultAssigneeMap = [];

        if (Schema::hasTable('offices')) {
            $referencedOfficeIds = collect();

            if (Schema::hasTable('referrals')) {
                if (Schema::hasColumn('referrals', 'office_id')) {
                    $referencedOfficeIds = $referencedOfficeIds->merge(DB::table('referrals')->whereNotNull('office_id')->pluck('office_id'));
                }
                if (Schema::hasColumn('referrals', 'agency_id')) {
                    $referencedOfficeIds = $referencedOfficeIds->merge(DB::table('referrals')->whereNotNull('agency_id')->pluck('agency_id'));
                }
            }
            if (Schema::hasTable('agency_registrations') && Schema::hasColumn('agency_registrations', 'office_id')) {
                $referencedOfficeIds = $referencedOfficeIds->merge(DB::table('agency_registrations')->whereNotNull('office_id')->pluck('office_id'));
            }
            if (Schema::hasTable('agency_invitations') && Schema::hasColumn('agency_invitations', 'office_id')) {
                $referencedOfficeIds = $referencedOfficeIds->merge(DB::table('agency_invitations')->whereNotNull('office_id')->pluck('office_id'));
            }
            if (Schema::hasTable('escalation_destinations') && Schema::hasColumn('escalation_destinations', 'office_id')) {
                $referencedOfficeIds = $referencedOfficeIds->merge(DB::table('escalation_destinations')->whereNotNull('office_id')->pluck('office_id'));
            }
            if (Schema::hasTable('users') && Schema::hasColumn('users', 'office_id')) {
                $referencedOfficeIds = $referencedOfficeIds->merge(
                    DB::table('users')->where('role', 'agency')->whereNotNull('office_id')->pluck('office_id')
                );
            }

            $referencedSet = $referencedOfficeIds->unique()->flip();
            $existingByName = DB::table('partner_agencies')
                ->get(['id', 'name'])
                ->mapWithKeys(fn ($row) => [strtolower(trim((string) $row->name)) => (int) $row->id])
                ->all();

            foreach (DB::table('offices')->orderBy('id')->get() as $office) {
                if (! empty($office->default_assignee_id)) {
                    $officeDefaultAssigneeMap[(int) $office->id] = (int) $office->default_assignee_id;
                }

                $isExternal = (bool) ($office->is_external ?? false)
                    || ! (bool) ($office->is_internal ?? true)
                    || (($office->type ?? null) === 'external');

                if (! $isExternal && ! $referencedSet->has($office->id)) {
                    continue;
                }

                $normName = strtolower(trim((string) $office->name));
                if (isset($existingByName[$normName])) {
                    $officeToAgencyMap[(int) $office->id] = $existingByName[$normName];

                    continue;
                }

                $agencyId = (int) DB::table('partner_agencies')->insertGetId([
                    'name' => $office->name,
                    'code' => null,
                    'contact_person' => $office->contact_person ?? null,
                    'contact_email' => $office->contact_email ?? null,
                    'contact_phone' => $office->contact_phone ?? null,
                    'contact' => $office->contact ?? null,
                    'address' => $office->address ?? null,
                    'description' => $office->description ?? null,
                    'is_active' => (bool) ($office->is_active ?? true),
                    'created_at' => $office->created_at ?? now(),
                    'updated_at' => $office->updated_at ?? now(),
                ]);

                $existingByName[$normName] = $agencyId;
                $officeToAgencyMap[(int) $office->id] = $agencyId;
            }
        }

        // 3. Re-point referrals (unify office_id + agency_id -> partner_agency_id)
        if (Schema::hasTable('referrals')) {
            if (! Schema::hasColumn('referrals', 'partner_agency_id')) {
                Schema::table('referrals', function (Blueprint $table) {
                    $table->foreignId('partner_agency_id')->nullable()->after('case_id')->constrained('partner_agencies')->nullOnDelete();
                });
            }

            $hasOfficeId = Schema::hasColumn('referrals', 'office_id');
            $hasAgencyId = Schema::hasColumn('referrals', 'agency_id');
            if ($hasOfficeId || $hasAgencyId) {
                $cols = ['id'];
                if ($hasOfficeId) {
                    $cols[] = 'office_id';
                }
                if ($hasAgencyId) {
                    $cols[] = 'agency_id';
                }

                foreach (DB::table('referrals')->get($cols) as $ref) {
                    $oldId = ($hasAgencyId ? $ref->agency_id : null) ?? ($hasOfficeId ? $ref->office_id : null);
                    if ($oldId !== null && isset($officeToAgencyMap[(int) $oldId])) {
                        DB::table('referrals')->where('id', $ref->id)->update([
                            'partner_agency_id' => $officeToAgencyMap[(int) $oldId],
                        ]);
                    }
                }

                Schema::table('referrals', function (Blueprint $table) use ($hasOfficeId, $hasAgencyId) {
                    if ($hasOfficeId) {
                        $table->dropConstrainedForeignId('office_id');
                    }
                    if ($hasAgencyId) {
                        $table->dropConstrainedForeignId('agency_id');
                    }
                });
            }
        }

        // 4. Re-point agency_registrations, agency_invitations, escalation_destinations, users
        $this->repointOfficeFk('agency_registrations', 'office_id', 'partner_agency_id', $officeToAgencyMap, 'nullOnDelete');
        $this->repointOfficeFk('agency_invitations', 'office_id', 'partner_agency_id', $officeToAgencyMap, 'cascadeOnDelete');
        $this->repointOfficeFk('escalation_destinations', 'office_id', 'partner_agency_id', $officeToAgencyMap, 'nullOnDelete');
        $this->repointOfficeFk('users', 'office_id', 'partner_agency_id', $officeToAgencyMap, 'nullOnDelete');

        // 5. Re-point routing_rules (external -> partner_agency_id, internal -> default_assignee_id)
        if (Schema::hasTable('routing_rules')) {
            Schema::table('routing_rules', function (Blueprint $table) {
                if (! Schema::hasColumn('routing_rules', 'partner_agency_id')) {
                    $table->foreignId('partner_agency_id')->nullable()->after('category_id')->constrained('partner_agencies')->nullOnDelete();
                }
                if (! Schema::hasColumn('routing_rules', 'default_assignee_id')) {
                    $table->foreignId('default_assignee_id')->nullable()->after('partner_agency_id')->constrained('users')->nullOnDelete();
                }
            });

            if (Schema::hasColumn('routing_rules', 'office_id')) {
                foreach (DB::table('routing_rules')->get(['id', 'office_id', 'within_authority']) as $rule) {
                    $updates = [];
                    if ($rule->office_id !== null) {
                        if (isset($officeToAgencyMap[(int) $rule->office_id])) {
                            $updates['partner_agency_id'] = $officeToAgencyMap[(int) $rule->office_id];
                        }
                        if (isset($officeDefaultAssigneeMap[(int) $rule->office_id])) {
                            $updates['default_assignee_id'] = $officeDefaultAssigneeMap[(int) $rule->office_id];
                        }
                    }
                    if (! empty($updates)) {
                        DB::table('routing_rules')->where('id', $rule->id)->update($updates);
                    }
                }

                Schema::table('routing_rules', function (Blueprint $table) {
                    $table->dropConstrainedForeignId('office_id');
                });
            }
        }

        // 6. Re-point categories (default_office_id -> default_partner_agency_id + default_assignee_id)
        if (Schema::hasTable('categories')) {
            Schema::table('categories', function (Blueprint $table) {
                if (! Schema::hasColumn('categories', 'default_partner_agency_id')) {
                    $table->foreignId('default_partner_agency_id')->nullable()->constrained('partner_agencies')->nullOnDelete();
                }
                if (! Schema::hasColumn('categories', 'default_assignee_id')) {
                    $table->foreignId('default_assignee_id')->nullable()->constrained('users')->nullOnDelete();
                }
            });

            if (Schema::hasColumn('categories', 'default_office_id')) {
                foreach (DB::table('categories')->whereNotNull('default_office_id')->get(['id', 'default_office_id']) as $cat) {
                    $updates = [];
                    if (isset($officeToAgencyMap[(int) $cat->default_office_id])) {
                        $updates['default_partner_agency_id'] = $officeToAgencyMap[(int) $cat->default_office_id];
                    }
                    if (isset($officeDefaultAssigneeMap[(int) $cat->default_office_id])) {
                        $updates['default_assignee_id'] = $officeDefaultAssigneeMap[(int) $cat->default_office_id];
                    }
                    if (! empty($updates)) {
                        DB::table('categories')->where('id', $cat->id)->update($updates);
                    }
                }

                Schema::table('categories', function (Blueprint $table) {
                    $table->dropConstrainedForeignId('default_office_id');
                });
            }
        }

        // 7. Drop office_id from reports and status_logs (internal concerns route directly to User Accounts)
        if (Schema::hasTable('reports') && Schema::hasColumn('reports', 'office_id')) {
            Schema::table('reports', function (Blueprint $table) {
                $table->dropConstrainedForeignId('office_id');
            });
        }

        if (Schema::hasTable('status_logs') && Schema::hasColumn('status_logs', 'office_id')) {
            Schema::table('status_logs', function (Blueprint $table) {
                $table->dropConstrainedForeignId('office_id');
            });
        }

        // 8. Drop legacy offices table
        Schema::dropIfExists('offices');
    }

    public function down(): void
    {
        // Forward-only consolidation migration.
    }

    /**
     * @param  array<int, int>  $officeToAgencyMap
     */
    private function repointOfficeFk(string $tableName, string $oldCol, string $newCol, array $officeToAgencyMap, string $onDelete): void
    {
        if (! Schema::hasTable($tableName)) {
            return;
        }

        if (! Schema::hasColumn($tableName, $newCol)) {
            Schema::table($tableName, function (Blueprint $table) use ($newCol, $onDelete) {
                $col = $table->foreignId($newCol)->nullable()->constrained('partner_agencies');
                if ($onDelete === 'cascadeOnDelete') {
                    $col->cascadeOnDelete();
                } else {
                    $col->nullOnDelete();
                }
            });
        }

        if (Schema::hasColumn($tableName, $oldCol)) {
            foreach (DB::table($tableName)->whereNotNull($oldCol)->get(['id', $oldCol]) as $row) {
                $mappedId = $officeToAgencyMap[(int) $row->{$oldCol}] ?? null;
                if ($mappedId !== null) {
                    DB::table($tableName)->where('id', $row->id)->update([$newCol => $mappedId]);
                }
            }

            Schema::table($tableName, function (Blueprint $table) use ($oldCol) {
                $table->dropConstrainedForeignId($oldCol);
            });
        }
    }
};
