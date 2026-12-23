<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class ActionMenuComponentTest extends TestCase
{
    public function test_array_items_render_links_dividers_and_danger_actions(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-action-menu id="customer-actions" label="Customer actions" :items="$items" />
        BLADE, [
            'items' => [
                ['label' => 'View', 'href' => '/customers/1', 'icon' => 'view'],
                ['divider' => true],
                [
                    'label' => 'Delete',
                    'icon' => 'delete',
                    'danger' => true,
                    'attributes' => [
                        'data-modal-open' => 'confirm-delete',
                        'data-delete-url' => '/customers/1',
                        'data-delete-name' => 'Asha Rao',
                    ],
                ],
            ],
        ]);

        $this->assertStringContainsString('data-action-menu', $html);
        $this->assertStringContainsString('aria-haspopup="menu"', $html);
        $this->assertStringContainsString('Customer actions', $html);
        $this->assertStringContainsString('href="/customers/1"', $html);
        $this->assertStringContainsString('role="separator"', $html);
        $this->assertStringContainsString('text-red-600', $html);
        $this->assertStringContainsString('data-modal-open="confirm-delete"', $html);
        $this->assertStringContainsString('data-delete-url="/customers/1"', $html);
        $this->assertStringContainsString('Delete', $html);
    }
}
