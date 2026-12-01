<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PositionRequest;
use App\Models\Position;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PositionController extends Controller
{
    public function __construct(
        protected AuditLogger $audit,
    ) {}

    public function store(PositionRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $rawKey = trim((string) ($validated['key'] ?? ''));
        $key = $rawKey !== ''
            ? $rawKey
            : Str::snake(Str::slug($validated['label'], '_'));

        if ($key === '' || Position::query()->where('key', $key)->exists()) {
            return response()->json([
                'message' => 'A position with that key already exists.',
                'errors' => ['key' => ['A position with that key already exists.']],
            ], 422);
        }

        $nextSort = ((int) Position::query()->max('sort_order')) + 1;
        $position = Position::create([
            'key' => $key,
            'label' => trim($validated['label']),
            'is_system' => false,
            'is_active' => true,
            'sort_order' => $nextSort,
            'default_preset' => ($validated['default_preset'] ?? '') !== '' ? $validated['default_preset'] : null,
        ]);

        $this->audit->log($request->user(), 'position.created', $position, [], [
            'key' => $position->key,
            'label' => $position->label,
            'default_preset' => $position->default_preset,
        ]);

        return response()->json([
            'message' => "Position '{$position->label}' added.",
            'row' => $this->formatRow($position),
        ], 201);
    }

    public function update(PositionRequest $request, Position $position): JsonResponse
    {
        $validated = $request->validated();
        $old = [
            'label' => $position->label,
            'default_preset' => $position->default_preset,
        ];

        $nextPreset = array_key_exists('default_preset', $validated)
            ? (($validated['default_preset'] ?? '') !== '' ? $validated['default_preset'] : null)
            : $position->default_preset;

        $position->update([
            'label' => trim($validated['label']),
            'default_preset' => $nextPreset,
        ]);

        $this->audit->log($request->user(), 'position.updated', $position, $old, [
            'label' => $position->label,
            'default_preset' => $position->default_preset,
        ]);

        return response()->json([
            'message' => "Position '{$position->label}' updated.",
            'row' => $this->formatRow($position),
        ]);
    }

    public function toggle(Request $request, Position $position): JsonResponse
    {
        $oldActive = $position->is_active;
        $position->update(['is_active' => ! $oldActive]);

        $this->audit->log(
            $request->user(),
            $position->is_active ? 'position.reactivated' : 'position.deactivated',
            $position,
            ['is_active' => $oldActive],
            ['is_active' => $position->is_active]
        );

        return response()->json([
            'message' => $position->is_active
                ? "Position '{$position->label}' reactivated."
                : "Position '{$position->label}' deactivated.",
            'row' => $this->formatRow($position),
        ]);
    }

    public function destroy(Request $request, Position $position): JsonResponse
    {
        if ($position->is_system) {
            return response()->json([
                'message' => 'System positions cannot be deleted; deactivate them instead.',
            ], 422);
        }

        if ($position->isReferenced()) {
            return response()->json([
                'message' => 'Positions assigned to existing users cannot be deleted; deactivate them instead.',
            ], 422);
        }

        $this->audit->log($request->user(), 'position.deleted', $position, [
            'key' => $position->key,
            'label' => $position->label,
        ], []);

        $position->delete();

        return response()->json([
            'message' => "Position '{$position->label}' deleted.",
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function formatRow(Position $position): array
    {
        return [
            'id' => $position->id,
            'cells' => [
                'label' => $position->label,
                'key' => $position->key,
                'default_preset' => $position->default_preset ?? '',
            ],
            'is_active' => $position->is_active,
            'is_system' => $position->is_system,
            'is_referenced' => $position->isReferenced(),
            'update_url' => route('admin.positions.update', $position),
            'toggle_url' => route('admin.positions.toggle', $position),
            'delete_url' => route('admin.positions.destroy', $position),
        ];
    }
}
