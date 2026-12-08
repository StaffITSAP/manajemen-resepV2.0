<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\View;
use Tests\TestCase;

class JobCostingFormPresentationTest extends TestCase
{
    public function test_ingredient_preview_renders_an_escaped_two_column_table_in_row_order(): void
    {
        $html = View::make('filament.components.job-costing-ingredients', [
            'rows' => collect([
                ['nama' => 'Bahan <utama>', 'jumlah' => '1.500,00', 'satuan' => 'gr'],
                ['nama' => 'Susu', 'jumlah' => '750,00', 'satuan' => 'ml'],
            ]),
            'emptyMessage' => 'Pilih resep.',
        ])->render();

        self::assertStringContainsString('<th scope="col"', $html);
        self::assertSame(2, substr_count($html, '<th scope="col"'));
        self::assertStringContainsString('Nama Bahan', $html);
        self::assertStringContainsString('Kebutuhan', $html);
        self::assertStringContainsString('Bahan &lt;utama&gt;', $html);
        self::assertStringNotContainsString('Bahan <utama>', $html);
        self::assertLessThan(strpos($html, 'Susu'), strpos($html, 'Bahan &lt;utama&gt;'));
    }

    public function test_ingredient_preview_shows_empty_state_without_a_selected_recipe(): void
    {
        $html = View::make('filament.components.job-costing-ingredients', [
            'rows' => collect(),
            'emptyMessage' => 'Pilih resep untuk melihat kebutuhan bahan.',
        ])->render();

        self::assertStringContainsString('Pilih resep untuk melihat kebutuhan bahan.', $html);
        self::assertStringNotContainsString('<table', $html);
    }
}
