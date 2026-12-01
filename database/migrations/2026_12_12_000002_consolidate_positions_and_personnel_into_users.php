<?php

use App\Support\BarangayPosition;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add position and moved personnel fields onto users
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'position')) {
                    $table->string('position', 60)->nullable()->index()->after('role');
                }
                if (! Schema::hasColumn('users', 'contact_number')) {
                    $table->string('contact_number', 50)->nullable()->after('position');
                }
                if (! Schema::hasColumn('users', 'term_start')) {
                    $table->date('term_start')->nullable()->after('contact_number');
                }
                if (! Schema::hasColumn('users', 'term_end')) {
                    $table->date('term_end')->nullable()->after('term_start');
                }
                if (! Schema::hasColumn('users', 'is_signatory')) {
                    $table->boolean('is_signatory')->default(false)->after('term_end');
                }
                if (! Schema::hasColumn('users', 'signature_path')) {
                    $table->string('signature_path')->nullable()->after('is_signatory');
                }
                if (! Schema::hasColumn('users', 'notes')) {
                    $table->text('notes')->nullable()->after('signature_path');
                }
            });
        }

        // Load position id -> canonical code map before dropping positions table
        $positionCodeMap = [];
        if (Schema::hasTable('positions')) {
            foreach (DB::table('positions')->get(['id', 'code']) as $pos) {
                $positionCodeMap[$pos->id] = $this->normalizePositionCode($pos->code);
            }
        }

        // 2. Migrate personnel records onto users, preserving every link
        $personnelToUserMap = [];
        if (Schema::hasTable('personnel')) {
            $personnelRows = DB::table('personnel')->orderBy('id')->get();
            foreach ($personnelRows as $p) {
                $mappedPosition = $positionCodeMap[$p->position_id] ?? null;
                $targetUserId = null;

                if ($p->user_id && DB::table('users')->where('id', $p->user_id)->exists()) {
                    $targetUserId = (int) $p->user_id;
                } elseif (! empty($p->email)) {
                    $byEmail = DB::table('users')
                        ->whereRaw('LOWER(email) = ?', [strtolower(trim($p->email))])
                        ->first(['id']);
                    if ($byEmail) {
                        $targetUserId = (int) $byEmail->id;
                    }
                }

                if ($targetUserId === null && ! empty($p->full_name)) {
                    $byName = DB::table('users')
                        ->whereIn('role', ['admin', 'staff'])
                        ->whereRaw('LOWER(name) = ?', [strtolower(trim($p->full_name))])
                        ->first(['id']);
                    if ($byName) {
                        $targetUserId = (int) $byName->id;
                    }
                }

                // If no matching user account exists, create an inactive placeholder user so historical FKs are never lost.
                if ($targetUserId === null) {
                    $candidateEmail = (! empty($p->email) && ! DB::table('users')->where('email', $p->email)->exists())
                        ? $p->email
                        : "migrated-personnel-{$p->id}@calarian.local";

                    $migrationNote = trim(implode("\n", array_filter([
                        $p->notes,
                        "Auto-migrated from legacy personnel record #{$p->id} without a prior login account.",
                    ])));

                    $targetUserId = (int) DB::table('users')->insertGetId([
                        'name' => $p->full_name,
                        'email' => $candidateEmail,
                        'password' => Hash::make(Str::random(32)),
                        'role' => 'staff',
                        'position' => $mappedPosition,
                        'contact_number' => $p->contact_number,
                        'term_start' => $p->term_start,
                        'term_end' => $p->term_end,
                        'is_signatory' => (bool) $p->is_signatory,
                        'signature_path' => $p->signature_path,
                        'notes' => $migrationNote,
                        'is_active' => false,
                        'must_change_password' => true,
                        'created_at' => $p->created_at ?? now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    $existing = DB::table('users')->where('id', $targetUserId)->first();
                    $updates = [];

                    if ($mappedPosition !== null && (empty($existing->position) || $p->is_active)) {
                        $updates['position'] = $mappedPosition;
                    }
                    if (! empty($p->contact_number) && empty($existing->contact_number)) {
                        $updates['contact_number'] = $p->contact_number;
                    }
                    if (! empty($p->term_start) && empty($existing->term_start)) {
                        $updates['term_start'] = $p->term_start;
                    }
                    if (! empty($p->term_end) && empty($existing->term_end)) {
                        $updates['term_end'] = $p->term_end;
                    }
                    if ($p->is_signatory) {
                        $updates['is_signatory'] = true;
                    }
                    if (! empty($p->signature_path) && empty($existing->signature_path)) {
                        $updates['signature_path'] = $p->signature_path;
                    }
                    if (! empty($p->notes) && empty($existing->notes)) {
                        $updates['notes'] = $p->notes;
                    }

                    if (! empty($updates)) {
                        $updates['updated_at'] = now();
                        DB::table('users')->where('id', $targetUserId)->update($updates);
                    }
                }

                $personnelToUserMap[$p->id] = $targetUserId;
            }
        }

        // 3. Update signatory_assignments: replace position_id with user_id + position string
        if (Schema::hasTable('signatory_assignments')) {
            Schema::table('signatory_assignments', function (Blueprint $table) {
                if (! Schema::hasColumn('signatory_assignments', 'user_id')) {
                    $table->foreignId('user_id')->nullable()->after('role_label')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('signatory_assignments', 'position')) {
                    $table->string('position', 60)->nullable()->index()->after('user_id');
                }
            });

            if (Schema::hasColumn('signatory_assignments', 'position_id')) {
                foreach (DB::table('signatory_assignments')->get(['id', 'position_id']) as $sig) {
                    $code = $positionCodeMap[$sig->position_id] ?? null;
                    DB::table('signatory_assignments')
                        ->where('id', $sig->id)
                        ->update(['position' => $code]);
                }

                Schema::table('signatory_assignments', function (Blueprint $table) {
                    $table->dropConstrainedForeignId('position_id');
                });
            }
        }

        // 4. Re-point all *_personnel_id foreign keys to *_user_id referencing users.id
        $this->migratePersonnelFk('cases', 'pangkat_chairman_personnel_id', 'pangkat_chairman_user_id', $personnelToUserMap);
        $this->migratePersonnelFk('hearings', 'presided_by_personnel_id', 'presided_by_user_id', $personnelToUserMap);
        $this->migratePersonnelFk('summons', 'served_by_personnel_id', 'served_by_user_id', $personnelToUserMap);
        $this->migratePersonnelFk('case_escalations', 'decided_by_personnel_id', 'decided_by_user_id', $personnelToUserMap);
        $this->migratePersonnelFk('case_escalations', 'signed_by_personnel_id', 'signed_by_user_id', $personnelToUserMap);

        // 5. Drop legacy personnel and positions tables
        Schema::dropIfExists('personnel');
        Schema::dropIfExists('positions');

        // 6. Remove obsolete personnel.manage permission
        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->where('slug', 'personnel.manage')->delete();
        }
    }

    public function down(): void
    {
        // Forward-only consolidation migration.
    }

    private function normalizePositionCode(?string $code): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }

        if (BarangayPosition::isValid($code)) {
            return $code;
        }

        return match ($code) {
            'lupon_secretary', 'pangkat_chairman' => BarangayPosition::LUPON_MEMBER,
            'vawc_focal_person' => BarangayPosition::KAGAWAD_PEACE_ORDER,
            default => null,
        };
    }

    /**
     * @param  array<int, int>  $personnelToUserMap
     */
    private function migratePersonnelFk(string $tableName, string $oldCol, string $newCol, array $personnelToUserMap): void
    {
        if (! Schema::hasTable($tableName)) {
            return;
        }

        if (! Schema::hasColumn($tableName, $newCol)) {
            Schema::table($tableName, function (Blueprint $table) use ($newCol) {
                $table->foreignId($newCol)->nullable()->constrained('users')->nullOnDelete();
            });
        }

        if (Schema::hasColumn($tableName, $oldCol)) {
            $rows = DB::table($tableName)->whereNotNull($oldCol)->get(['id', $oldCol]);
            foreach ($rows as $row) {
                $mappedUserId = $personnelToUserMap[$row->{$oldCol}] ?? null;
                if ($mappedUserId !== null) {
                    DB::table($tableName)->where('id', $row->id)->update([$newCol => $mappedUserId]);
                }
            }

            Schema::table($tableName, function (Blueprint $table) use ($oldCol) {
                $table->dropConstrainedForeignId($oldCol);
            });
        }
    }
};
