<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class SetupAddRowTableComponentTest extends TestCase
{
    use RefreshDatabase;
    public function test_component_renders_empty_state_and_add_form(): void
    {
        $html = Blade::render(
            '<x-setup.add-row-table :columns="$columns" :rows="$rows" store-route="/store" empty-text="Nothing here yet." />',
            [
                'columns' => [
                    ['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true],
                ],
                'rows' => [],
            ]
        );

        $this->assertStringContainsString('Nothing here yet.', $html);
        $this->assertStringContainsString('data-art-add-form', $html);
        $this->assertStringContainsString('data-art-add-btn', $html);
    }

    public function test_component_hides_delete_for_system_and_referenced_rows(): void
    {
        $html = Blade::render(
            '<x-setup.add-row-table :columns="$columns" :rows="$rows" store-route="/store" update-route-template="/u/__ID__" toggle-route-template="/t/__ID__" delete-route-template="/d/__ID__" />',
            [
                'columns' => [
                    ['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true],
                ],
                'rows' => [
                    [
                        'id' => 1,
                        'cells' => ['name' => 'Seeded Default'],
                        'is_active' => true,
                        'is_system' => true,
                        'is_referenced' => false,
                    ],
                    [
                        'id' => 2,
                        'cells' => ['name' => 'User Added'],
                        'is_active' => true,
                        'is_system' => false,
                        'is_referenced' => false,
                    ],
                ],
            ]
        );

        $tableHtml = explode('<script>', $html)[0];
        $this->assertSame(1, substr_count($tableHtml, 'data-art-delete'));
        $this->assertSame(2, substr_count($tableHtml, 'data-art-toggle'));
        $this->assertStringContainsString('Default', $tableHtml);
    }
}
