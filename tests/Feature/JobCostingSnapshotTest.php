<?php

namespace Tests\Feature;

use App\Models\BahanResep;
use App\Models\MasterBarang;
use App\Models\MasterSatuan;
use App\Models\Produksi;
use App\Models\Resep;
use App\Services\JobCosting\BuildJobCostingSnapshot;
use App\Services\JobCosting\FinishedYieldSuggestionParser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class JobCostingSnapshotTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('master_satuan', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('kode')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('master_barang', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->foreignId('satuan_id');
            $table->string('jenis');
            $table->boolean('status_aktif')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('resep', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->foreignId('barang_setengah_jadi_id');
            $table->integer('jumlah_barang_setengah_jadi');
            $table->text('deskripsi')->nullable();
            $table->boolean('status_aktif')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('bahan_resep', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resep_id');
            $table->foreignId('bahan_id');
            $table->decimal('jumlah', 10, 2);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('resep_logs', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });
        Schema::create('produksi', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('log_perubahans', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('log_perubahans');
        Schema::dropIfExists('produksi');
        Schema::dropIfExists('resep_logs');
        Schema::dropIfExists('bahan_resep');
        Schema::dropIfExists('resep');
        Schema::dropIfExists('master_barang');
        Schema::dropIfExists('master_satuan');
        parent::tearDown();
    }

    public function test_matcha_recipe_calculates_expected_yield_and_multiple_units(): void
    {
        [$recipe] = $this->makeRecipe();
        $selection = $this->suggestedSelection($recipe, '950 ml');
        $snapshot = app(BuildJobCostingSnapshot::class)->handle($recipe->id, 3, '2700', $selection);

        self::assertSame('950.00', $snapshot['yield']);
        self::assertSame('ml', $snapshot['satuan_hasil']);
        self::assertSame('description_simple_quantity', $snapshot['yield_source']);
        self::assertSame('1 Resep = 950 ml', $snapshot['deskripsi_resep']);
        self::assertSame('2850.00', $snapshot['expected']);
        self::assertSame('150.00', $snapshot['variance']);
        self::assertSame(['1500.00', '1500.00'], array_column($snapshot['items'], 'jumlah_dibutuhkan'));
        self::assertSame(['Gram', 'Mililiter'], array_column($snapshot['items'], 'satuan_snapshot'));
        self::assertSame(0, Produksi::query()->count());
    }

    public function test_snapshot_keeps_recipe_values_after_source_recipe_changes(): void
    {
        [$recipe, $ingredients] = $this->makeRecipe();
        $selection = $this->suggestedSelection($recipe, '950 ml');
        $snapshot = app(BuildJobCostingSnapshot::class)->handle($recipe->id, 3, '2700', $selection);
        $ingredientSnapshots = $snapshot['items'];
        $kilogram = MasterSatuan::create(['nama' => 'Kilogram', 'kode' => 'KG']);
        Model::withoutEvents(function () use ($recipe, $ingredients, $kilogram) {
            $recipe->update(['nama' => 'Updated Matcha', 'jumlah_barang_setengah_jadi' => 800, 'deskripsi' => 'Changed description']);
            $ingredients[0]->update(['jumlah' => '900.00']);
            $ingredients[0]->bahan->update(['nama' => 'Renamed Matcha', 'satuan_id' => $kilogram->id]);
        });

        self::assertSame('Matcha Biang', $snapshot['resep_nama']);
        self::assertSame('1 Resep = 950 ml', $snapshot['deskripsi_resep']);
        self::assertSame('2850.00', $snapshot['expected']);
        self::assertSame('1500.00', $snapshot['items'][0]['jumlah_dibutuhkan']);
        self::assertSame('Matcha powder', $ingredientSnapshots[0]['nama_bahan_snapshot']);
        self::assertSame('Gram', $ingredientSnapshots[0]['satuan_snapshot']);
    }

    public function test_inactive_recipe_is_rejected(): void
    {
        [$recipe] = $this->makeRecipe();
        $selection = $this->suggestedSelection($recipe, '950 ml');
        Model::withoutEvents(fn () => $recipe->update(['status_aktif' => false]));

        $this->expectException(ValidationException::class);
        app(BuildJobCostingSnapshot::class)->handle($recipe->id, 3, '2700', $selection);
    }

    public function test_zero_actual_yield_is_allowed_and_actual_above_expected_has_negative_variance(): void
    {
        [$recipe] = $this->makeRecipe();
        $selection = $this->suggestedSelection($recipe, '950 ml');
        $zero = app(BuildJobCostingSnapshot::class)->handle($recipe->id, 3, '0', $selection);
        $above = app(BuildJobCostingSnapshot::class)->handle($recipe->id, 3, '3000', $selection);

        self::assertSame('2850.00', $zero['variance']);
        self::assertSame('-150.00', $above['variance']);
    }

    public function test_negative_actual_invalid_decimal_and_storage_overflow_are_rejected(): void
    {
        [$recipe] = $this->makeRecipe();
        foreach (['-1', '1.001', '10000000000000000'] as $actual) {
            try {
                app(BuildJobCostingSnapshot::class)->handle($recipe->id, 3, $actual, $this->suggestedSelection($recipe, '950 ml'));
                self::fail("Expected invalid actual yield {$actual} to be rejected.");
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_calculated_quantity_over_database_limit_is_rejected(): void
    {
        [$recipe, $ingredients] = $this->makeRecipe();
        Model::withoutEvents(fn () => $ingredients[0]->update(['jumlah' => '9999999999999999.99']));

        $this->expectException(ValidationException::class);
        app(BuildJobCostingSnapshot::class)->handle($recipe->id, 3, '2700', $this->suggestedSelection($recipe, '950 ml'));
    }

    public function test_package_unit_selection_uses_parser_values_and_does_not_scale_ingredients_by_output_unit(): void
    {
        [$recipe] = $this->makeRecipe('1 Resep = 10 Pack @450 grm');
        $service = app(BuildJobCostingSnapshot::class);
        $token = $service->prepareRecipeSelection($recipe->id)['token'];
        $suggestions = app(FinishedYieldSuggestionParser::class)->parse($recipe->deskripsi);

        self::assertSame(['10', '4500.00'], array_column($suggestions, 'quantity'));
        self::assertSame(['pck', 'grm'], array_column($suggestions, 'unit'));

        $snapshot = $service->handle($recipe->id, 3, '12000', [
            'source_token' => $token,
            'yield_unit' => 'grm',
        ]);

        self::assertSame('13500.00', $snapshot['expected']);
        self::assertSame('grm', $snapshot['satuan_hasil']);
        self::assertSame(['1500.00', '1500.00'], array_column($snapshot['items'], 'jumlah_dibutuhkan'));
    }

    public function test_audited_recipe_descriptions_produce_the_expected_total_for_each_supported_unit(): void
    {
        $cases = [
            ['Balado Chips', '1 resep = 150 grm', 3, 'grm', '450.00'],
            ['Kulit Pie', '1 resep = 10 pcs', 4, 'pcs', '40.00'],
            ['Acar Kol', '1 resep - 300 grm', 3, 'grm', '900.00'],
            ['Acar Lobak', '1 resep = 10080 grm', 2, 'grm', '20160.00'],
            ['Cendol Prepare', '1 Resep = 10 Pack @450 grm', 3, 'pck', '30.00'],
            ['Cendol Prepare', '1 Resep = 10 Pack @450 grm', 3, 'grm', '13500.00'],
        ];

        foreach ($cases as [$name, $description, $count, $unit, $expected]) {
            [$recipe] = $this->makeRecipe($description, $name);
            $service = app(BuildJobCostingSnapshot::class);
            $preview = $service->prepareRecipeSelection($recipe->id);
            $isPackageYield = str_contains($description, 'Pack');
            self::assertSame($isPackageYield ? ['pck', 'grm'] : [$unit], $preview['unit_options']);
            self::assertSame($isPackageYield ? 'pck' : $unit, $preview['default_unit']);

            $snapshot = $service->handle($recipe->id, $count, '0', [
                'source_token' => $preview['token'],
                'yield_unit' => $unit,
            ]);

            self::assertSame(bcdiv($expected, (string) $count, 2), $snapshot['yield']);
            self::assertSame($expected, $snapshot['expected'], "Unexpected total for {$name} ({$unit}).");
            self::assertSame($unit, $snapshot['satuan_hasil']);
        }
    }

    public function test_yield_quantity_cannot_be_overridden_and_unparsed_recipes_cannot_be_saved(): void
    {
        [$recipe] = $this->makeRecipe('Unclear yield text');
        $preview = app(BuildJobCostingSnapshot::class)->prepareRecipeSelection($recipe->id);
        self::assertSame([], $preview['unit_options']);
        self::assertNull($preview['default_unit']);

        $this->expectException(ValidationException::class);
        app(BuildJobCostingSnapshot::class)->handle($recipe->id, 2, '6000', [
            'source_token' => $preview['token'],
            'yield_quantity' => '3000',
            'yield_unit' => 'pack',
        ]);
    }

    public function test_changed_recipe_data_invalidates_the_selection_token(): void
    {
        [$recipe, $ingredients] = $this->makeRecipe();
        $selection = $this->suggestedSelection($recipe, '950 ml');
        Model::withoutEvents(fn () => $ingredients[0]->update(['jumlah' => '501.00']));

        $this->expectException(ValidationException::class);
        app(BuildJobCostingSnapshot::class)->handle($recipe->id, 3, '2700', $selection);
    }

    public function test_changed_recipe_description_invalidates_the_loaded_yield(): void
    {
        [$recipe] = $this->makeRecipe();
        $selection = $this->suggestedSelection($recipe, '950 ml');
        Model::withoutEvents(fn () => $recipe->update(['deskripsi' => '1 Resep = 900 ml']));

        $this->expectException(ValidationException::class);
        app(BuildJobCostingSnapshot::class)->handle($recipe->id, 3, '2700', $selection);
    }

    public function test_selected_parser_unit_and_computed_values_are_rebuilt_server_side(): void
    {
        [$recipe] = $this->makeRecipe('1 Resep = 10 Pack @450 grm');
        $selection = $this->suggestedSelection($recipe, '4500.00 grm');
        $selection['yield_quantity'] = '1000';
        $selection['expected'] = '999999';
        $selection['variance'] = '999999';

        $snapshot = app(BuildJobCostingSnapshot::class)->handle($recipe->id, 3, '12000', $selection);
        self::assertSame('4500.00', $snapshot['yield']);
        self::assertSame('grm', $snapshot['satuan_hasil']);
        self::assertSame('13500.00', $snapshot['expected']);
        self::assertSame('1500.00', $snapshot['variance']);
        self::assertSame('description_package_total_weight', $snapshot['yield_source']);
    }

    public function test_units_not_offered_by_the_parser_are_rejected(): void
    {
        [$recipe] = $this->makeRecipe('1 Resep = 950 ml');
        $token = app(BuildJobCostingSnapshot::class)->prepareRecipeSelection($recipe->id)['token'];

        foreach (['pack', '<script>', ''] as $unit) {
            try {
                app(BuildJobCostingSnapshot::class)->handle($recipe->id, 1, '0', [
                    'source_token' => $token,
                    'yield_unit' => $unit,
                ]);
                self::fail("Expected unsupported unit {$unit} to be rejected.");
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_ambiguous_or_missing_description_never_falls_back_to_legacy_structured_quantity(): void
    {
        [$recipe] = $this->makeRecipe('1 resep = 25 pack (75 grm)');
        self::assertSame(1, $recipe->jumlah_barang_setengah_jadi);

        $preview = app(BuildJobCostingSnapshot::class)->prepareRecipeSelection($recipe->id);
        self::assertSame([], $preview['unit_options']);
        self::assertNull($preview['default_unit']);

        $this->expectException(ValidationException::class);
        app(BuildJobCostingSnapshot::class)->handle($recipe->id, 1, '0', [
            'source_token' => $preview['token'],
            'yield_unit' => '',
        ]);
    }

    private function suggestedSelection(Resep $recipe, string $expectedLabel): array
    {
        $preview = app(BuildJobCostingSnapshot::class)->prepareRecipeSelection($recipe->id);
        $suggestion = collect(app(FinishedYieldSuggestionParser::class)->parse($recipe->deskripsi))
            ->first(fn (array $item) => $expectedLabel === $item['quantity'].' '.$item['unit']);

        self::assertNotNull($suggestion, 'The requested test suggestion must be produced by the parser.');

        return [
            'source_token' => $preview['token'],
            'yield_unit' => $suggestion['unit'],
        ];
    }

    private function makeRecipe(string $description = '1 Resep = 950 ml'): array
    {
        return Model::withoutEvents(function () use ($description) {
            $gram = MasterSatuan::create(['nama' => 'Gram', 'kode' => 'GR']);
            $ml = MasterSatuan::create(['nama' => 'Mililiter', 'kode' => 'ML']);
            $matcha = MasterBarang::create(['nama' => 'Matcha powder', 'satuan_id' => $gram->id, 'jenis' => 'bahan', 'status_aktif' => true]);
            $milk = MasterBarang::create(['nama' => 'Fresh milk', 'satuan_id' => $ml->id, 'jenis' => 'bahan', 'status_aktif' => true]);
            $output = MasterBarang::create(['nama' => 'Matcha Biang', 'satuan_id' => $ml->id, 'jenis' => 'setengah_jadi', 'status_aktif' => true]);
            $recipe = Resep::create(['nama' => 'Matcha Biang', 'barang_setengah_jadi_id' => $output->id, 'jumlah_barang_setengah_jadi' => 1, 'deskripsi' => $description, 'status_aktif' => true]);
            $ingredients = [
                BahanResep::create(['resep_id' => $recipe->id, 'bahan_id' => $matcha->id, 'jumlah' => '500.00']),
                BahanResep::create(['resep_id' => $recipe->id, 'bahan_id' => $milk->id, 'jumlah' => '500.00']),
            ];

            return [$recipe, $ingredients];
        });
    }
}
