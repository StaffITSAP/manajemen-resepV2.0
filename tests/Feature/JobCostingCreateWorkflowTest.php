<?php

namespace Tests\Feature;

use App\Filament\Resources\JobCostingResource\Pages\CreateJobCosting;
use App\Models\BahanResep;
use App\Models\JobCosting;
use App\Models\MasterBarang;
use App\Models\MasterSatuan;
use App\Models\Permission;
use App\Models\Resep;
use App\Models\Role;
use App\Models\User;
use App\Services\JobCosting\BuildJobCostingSnapshot;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class JobCostingCreateWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('username')->nullable();
            $table->string('role')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('user_role', function (Blueprint $table) {
            $table->foreignId('user_id');
            $table->foreignId('role_id');
            $table->primary(['user_id', 'role_id']);
        });
        Schema::create('role_permission', function (Blueprint $table) {
            $table->foreignId('role_id');
            $table->foreignId('permission_id');
            $table->primary(['role_id', 'permission_id']);
        });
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
            $table->string('kode')->nullable();
            $table->foreignId('satuan_id');
            $table->string('jenis');
            $table->decimal('stok', 10, 2)->default(0);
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
        Schema::create('job_costings', function (Blueprint $table) {
            $table->id();
            $table->string('nomor')->unique();
            $table->date('tanggal');
            $table->foreignId('user_id');
            $table->string('warehouse_name_snapshot')->nullable();
            $table->string('accurate_job_order_number')->nullable();
            $table->unsignedBigInteger('accurate_job_order_id')->nullable();
            $table->string('accurate_rollover_number')->nullable();
            $table->unsignedBigInteger('accurate_rollover_id')->nullable();
            $table->foreignId('resep_id')->nullable();
            $table->string('resep_nama_snapshot');
            $table->string('barang_hasil_snapshot');
            $table->string('barang_hasil_kode_snapshot')->nullable();
            $table->string('satuan_hasil_snapshot');
            $table->unsignedInteger('jumlah_resep');
            $table->decimal('jadi_per_resep', 18, 2);
            $table->string('jadi_sumber_snapshot', 48)->nullable();
            $table->text('deskripsi_resep_snapshot')->nullable();
            $table->decimal('jadi_diharapkan', 18, 2);
            $table->decimal('hasil_aktual', 18, 2);
            $table->decimal('selisih', 18, 2);
            $table->text('keterangan_selisih')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('job_costing_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_costing_id');
            $table->foreignId('bahan_id')->nullable();
            $table->string('nama_bahan_snapshot');
            $table->string('kode_barang_snapshot')->nullable();
            $table->string('satuan_snapshot');
            $table->decimal('jumlah_per_resep', 18, 2);
            $table->decimal('jumlah_dibutuhkan', 18, 2);
            $table->timestamps();
        });
        Schema::create('produksi', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('log_perubahans', fn (Blueprint $table) => $table->id());
        Schema::create('resep_logs', fn (Blueprint $table) => $table->id());

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::create([
            'name' => 'Job Costing Tester',
            'email' => 'job-costing@example.test',
            'username' => 'job-costing-tester',
            'password' => 'secret',
            'role' => 'superadmin',
        ]));
    }

    protected function tearDown(): void
    {
        foreach (['resep_logs', 'log_perubahans', 'produksi', 'job_costing_items', 'job_costings', 'bahan_resep', 'resep', 'master_barang', 'master_satuan', 'role_permission', 'user_role', 'permissions', 'roles', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_changing_recipe_replaces_prior_yield_values_and_clears_actual_yield(): void
    {
        [$recipeA] = $this->makeRecipe('1 resep = 10 Pack @450 grm');
        [$recipeB] = $this->makeRecipe('1 resep = 950 ml', 'Matcha Biang');

        $form = Livewire::test(CreateJobCosting::class)
            ->assertSee('Satuan Resep')
            ->assertSee('JADI')
            ->assertSee('Deskripsi Resep (referensi)')
            ->assertDontSee('JADI per Resep')
            ->set('data.resep_id', $recipeA->id)
            ->assertSet('data.satuan_resep', 'pck')
            ->assertSet('data.resep_deskripsi_preview', '1 resep = 10 Pack @450 grm')
            ->assertSee('pck')
            ->assertSee('grm')
            ->assertDontSee('Total berat per resep')
            ->set('data.jumlah_resep', 3)
            ->assertSee('30,00 pck')
            ->set('data.satuan_resep', 'grm')
            ->assertSee('13.500,00 grm')
            ->assertSet('data.hasil_aktual', null)
            ->set('data.hasil_aktual', '5')
            ->set('data.resep_id', $recipeB->id);

        $form->assertSet('data.satuan_resep', 'ml')
            ->assertSet('data.hasil_aktual', null)
            ->assertSet('data.resep_deskripsi_preview', '1 resep = 950 ml')
            ->assertSee('2.850,00 ml');

        [$unknownRecipe] = $this->makeRecipe('Deskripsi tidak dikenali', 'Unclear Recipe');
        $form->set('data.resep_id', $unknownRecipe->id)
            ->assertSet('data.satuan_resep', null)
            ->assertSet('data.resep_deskripsi_preview', 'Deskripsi tidak dikenali')
            ->assertSee('Deskripsi Resep tidak menyediakan satuan JADI yang didukung.');
    }

    public function test_variance_recalculates_reactively_from_formatted_real_yield(): void
    {
        [$recipe] = $this->makeRecipe('1 resep = 10 pcs');

        Livewire::test(CreateJobCosting::class)
            ->set('data.resep_id', $recipe->id)
            ->set('data.jumlah_resep', 3)
            ->set('data.hasil_aktual', '1.000')
            ->assertSee('-970,00 pcs')
            ->set('data.hasil_aktual', '25')
            ->assertSee('5,00 pcs');
    }

    public function test_existing_superadmin_and_permission_gates_are_preserved(): void
    {
        $role = Role::create(['name' => 'job-costing-creator']);
        $permission = Permission::create(['name' => 'create_job_costing']);
        $viewPermission = Permission::create(['name' => 'view_job_costing']);
        $role->permissions()->attach($permission->id);
        $role->permissions()->attach($viewPermission->id);
        $creator = User::create([
            'name' => 'Creator',
            'email' => 'creator@example.test',
            'username' => 'creator',
            'password' => 'secret',
            'role' => 'staff',
        ]);
        $creator->roles()->attach($role->id);

        $this->actingAs($creator);
        Livewire::test(CreateJobCosting::class)->assertSuccessful();

        $withoutPermission = User::create([
            'name' => 'No permission',
            'email' => 'no-permission@example.test',
            'username' => 'no-permission',
            'password' => 'secret',
            'role' => 'staff',
        ]);
        $this->actingAs($withoutPermission);
        Livewire::test(CreateJobCosting::class)->assertForbidden();
    }

    public function test_create_recalculates_snapshot_despite_tampered_preview_values_and_has_no_production_side_effects(): void
    {
        [$recipe, $ingredients, $output] = $this->makeRecipe('1 Resep = 10 Pack @450 grm');
        $preview = app(BuildJobCostingSnapshot::class)->prepareRecipeSelection($recipe->id);
        Http::fake();

        Livewire::test(CreateJobCosting::class)
            ->set('data', [
                'tanggal' => '2026-12-05',
                'warehouse_name_snapshot' => 'BAR',
                'resep_id' => $recipe->id,
                'jumlah_resep' => 3,
                'resep_deskripsi_preview' => '1 Resep = 10 Pack @450 grm',
                'resep_deskripsi_preview' => '1 Resep = 10 Pack @450 grm',
                'yield_source_token' => $preview['token'],
                'satuan_resep' => 'grm',
                'hasil_aktual' => '12000',
                'jadi_diharapkan' => '999999',
                'selisih' => '999999',
                'pratinjau_bahan' => [['nama_bahan_snapshot' => 'tampered', 'jumlah_dibutuhkan' => '1']],
                'keterangan_selisih' => '',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $record = JobCosting::query()->with('items')->firstOrFail();
        self::assertSame('4500.00', $record->jadi_per_resep);
        self::assertSame('13500.00', $record->jadi_diharapkan);
        self::assertSame('1500.00', $record->selisih);
        self::assertSame('grm', $record->satuan_hasil_snapshot);
        self::assertSame('description_package_total_weight', $record->jadi_sumber_snapshot);
        self::assertSame('1 Resep = 10 Pack @450 grm', $record->deskripsi_resep_snapshot);
        self::assertSame(['1500.00', '1500.00'], $record->items->pluck('jumlah_dibutuhkan')->all());
        self::assertEquals(0, $output->fresh()->stok);
        self::assertSame(0, \App\Models\Produksi::query()->count());
        Http::assertNothingSent();

        Model::withoutEvents(function () use ($recipe, $ingredients, $output): void {
            $recipe->update(['nama' => 'Renamed Recipe', 'deskripsi' => 'Changed after create', 'status_aktif' => false]);
            $output->update(['nama' => 'Renamed Output']);
            $ingredients[0]->update(['jumlah' => '900.00']);
            $ingredients[0]->bahan->update(['nama' => 'Renamed Powder']);
            $ingredients[0]->bahan->satuan->update(['nama' => 'Gram Baru']);
            $output->satuan->update(['nama' => 'Mililiter Baru']);
        });

        $record->refresh()->load('items');
        self::assertSame('Sample Recipe', $record->resep_nama_snapshot);
        self::assertSame('Sample Recipe', $record->barang_hasil_snapshot);
        self::assertSame('grm', $record->satuan_hasil_snapshot);
        self::assertSame('1 Resep = 10 Pack @450 grm', $record->deskripsi_resep_snapshot);
        self::assertSame(['Gram', 'Mililiter'], $record->items->pluck('satuan_snapshot')->all());
        self::assertSame(['1500.00', '1500.00'], $record->items->pluck('jumlah_dibutuhkan')->all());
    }

    public function test_create_normalizes_indonesian_thousands_separator_for_actual_yield(): void
    {
        [$recipe] = $this->makeRecipe('1 resep = 1.120 grm');
        $preview = app(BuildJobCostingSnapshot::class)->prepareRecipeSelection($recipe->id);

        Livewire::test(CreateJobCosting::class)
            ->set('data', [
                'tanggal' => '2026-12-08',
                'warehouse_name_snapshot' => 'BAR',
                'resep_id' => $recipe->id,
                'jumlah_resep' => 1,
                'resep_deskripsi_preview' => '1 resep = 1.120 grm',
                'yield_source_token' => $preview['token'],
                'satuan_resep' => 'grm',
                'hasil_aktual' => '1.000',
                'keterangan_selisih' => 'uji separator ribuan',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        self::assertSame('1000.00', JobCosting::query()->firstOrFail()->hasil_aktual);
    }

    public function test_job_order_and_roll_over_post_expected_payloads_using_fake_http_only(): void
    {
        [$recipe] = $this->makeRecipe('1 resep = 10 pcs');
        $preview = app(BuildJobCostingSnapshot::class)->prepareRecipeSelection($recipe->id);
        Livewire::test(CreateJobCosting::class)
            ->set('data', [
                'tanggal' => '2026-12-08',
                'warehouse_name_snapshot' => 'BAR',
                'resep_id' => $recipe->id,
                'jumlah_resep' => 3,
                'resep_deskripsi_preview' => '1 resep = 10 pcs',
                'yield_source_token' => $preview['token'],
                'satuan_resep' => 'pcs',
                'hasil_aktual' => '27',
                'keterangan_selisih' => null,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $record = JobCosting::query()->with('items')->firstOrFail();
        $responses = Http::sequence()
            ->push(['s' => true, 'd' => [[
                'id' => 501,
                'name' => 'BAR',
                'suspended' => false,
            ]]], 200)
            ->push(['s' => true, 'd' => [
                'id' => 601, 'no' => 'POWDER-1', 'suspended' => false,
                'unit1' => ['id' => 701, 'name' => 'Gram'],
            ]], 200)
            ->push(['s' => true, 'd' => [
                'id' => 602, 'no' => 'MILK-1', 'suspended' => false,
                'unit1' => ['id' => 702, 'name' => 'Mililiter'],
            ]], 200)
            ->push(['s' => true, 'd' => ['id' => 801, 'number' => 'JO.TEST.001']], 200)
            ->push(['s' => true, 'd' => [[
                'id' => 501, 'name' => 'BAR', 'suspended' => false,
            ]]], 200)
            ->push(['s' => true, 'd' => ['totalAmount' => 150000]], 200)
            ->push(['s' => true, 'd' => [
                'id' => 603, 'no' => 'SAMPLE-OUTPUT', 'suspended' => false,
                'unit1' => ['id' => 703, 'name' => 'pcs'],
            ]], 200)
            ->push(['s' => true, 'd' => ['id' => 901, 'number' => 'RO.TEST.001']], 200);
        Http::fake(['*' => $responses]);

        $service = app(\App\Services\JobCosting\PostJobCostingToAccurate::class);
        self::assertSame('JO.TEST.001', $service->postJobOrder($record));
        self::assertSame('RO.TEST.001', $service->postRollOver($record->fresh()));

        Http::assertSent(function ($request): bool {
            return str_contains($request->url(), 'job-order/save.do')
                && $request->method() === 'POST'
                && data_get($request->data(), 'warehouseId') === 501
                && data_get($request->data(), 'warehouseName') === 'BAR'
                && count(data_get($request->data(), 'detailItem', [])) === 2
                && data_get($request->data(), 'detailItem.0.quantity') === '1500.00'
                && data_get($request->data(), 'detailItem.0.itemUnitId') === 701;
        });
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'roll-over/save.do')
            && $request->method() === 'POST'
            && data_get($request->data(), 'jobOrderNumber') === 'JO.TEST.001'
            && data_get($request->data(), 'detailItem.0.quantity') === '27.00'
            && data_get($request->data(), 'detailItem.0.itemUnitId') === 703
            && data_get($request->data(), 'allocationCost') === 150000.0);
        Http::assertSentCount(8);

        $record->refresh();
        self::assertSame('JO.TEST.001', $record->accurate_job_order_number);
        self::assertSame('RO.TEST.001', $record->accurate_rollover_number);
        self::assertSame(801, $record->accurate_job_order_id);
        self::assertSame(901, $record->accurate_rollover_id);
    }

    public function test_roll_over_is_rejected_before_http_when_job_order_has_not_been_posted(): void
    {
        [$recipe] = $this->makeRecipe('1 resep = 10 pcs');
        $preview = app(BuildJobCostingSnapshot::class)->prepareRecipeSelection($recipe->id);
        Livewire::test(CreateJobCosting::class)
            ->set('data', [
                'tanggal' => '2026-12-08', 'warehouse_name_snapshot' => 'BAR', 'resep_id' => $recipe->id,
                'jumlah_resep' => 1, 'resep_deskripsi_preview' => '1 resep = 10 pcs', 'yield_source_token' => $preview['token'], 'satuan_resep' => 'pcs',
                'hasil_aktual' => '10',
            ])->call('create')->assertHasNoFormErrors();

        Http::fake();
        $record = JobCosting::query()->firstOrFail();
        try {
            app(\App\Services\JobCosting\PostJobCostingToAccurate::class)->postRollOver($record);
            self::fail('Roll Over should require an Accurate Job Order reference.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            self::assertArrayHasKey('accurate', $exception->errors());
        }
        Http::assertNothingSent();
    }

    public function test_unmatched_unit_falls_back_to_unit_name_without_network_post(): void
    {
        [$recipe] = $this->makeRecipe('1 resep = 10 pcs');
        $preview = app(BuildJobCostingSnapshot::class)->prepareRecipeSelection($recipe->id);
        Livewire::test(CreateJobCosting::class)
            ->set('data', [
                'tanggal' => '2026-12-08', 'warehouse_name_snapshot' => 'BAR', 'resep_id' => $recipe->id,
                'jumlah_resep' => 1, 'resep_deskripsi_preview' => '1 resep = 10 pcs', 'yield_source_token' => $preview['token'], 'satuan_resep' => 'pcs',
                'hasil_aktual' => '10',
            ])->call('create')->assertHasNoFormErrors();

        Http::fake([
            '*warehouse/list.do*' => Http::response(['s' => true, 'd' => [['id' => 501, 'name' => 'BAR']]], 200),
            '*item/detail.do*' => Http::response(['s' => true, 'd' => ['id' => 601, 'no' => 'POWDER-1', 'unit1' => ['id' => 701, 'name' => 'Different Unit']]], 200),
            '*' => Http::response(['s' => true, 'd' => []], 200),
        ]);
        $record = JobCosting::query()->firstOrFail();
        $service = new \App\Services\JobCosting\PostJobCostingToAccurate();
        try {
            $service->postJobOrder($record);
            self::fail('No fake save response should be accepted.');
        } catch (\Illuminate\Validation\ValidationException) {
            // The fake POST responds unsuccessfully after the unit-name fallback payload is sent.
        }

        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'job-order/save.do')
            && data_get($request->data(), 'detailItem.0.itemUnitName') === 'Gram'
            && ! array_key_exists('itemUnitId', data_get($request->data(), 'detailItem.0', [])));
    }

    private function makeRecipe(string $description, string $name = 'Sample Recipe'): array
    {
        return Model::withoutEvents(function () use ($description, $name) {
            $gram = MasterSatuan::create(['nama' => 'Gram', 'kode' => 'GR']);
            $ml = MasterSatuan::create(['nama' => 'Mililiter', 'kode' => 'ML']);
            $powder = MasterBarang::create(['nama' => 'Powder', 'kode' => 'POWDER-1', 'satuan_id' => $gram->id, 'jenis' => 'bahan', 'stok' => '0.00', 'status_aktif' => true]);
            $milk = MasterBarang::create(['nama' => 'Milk', 'kode' => 'MILK-1', 'satuan_id' => $ml->id, 'jenis' => 'bahan', 'stok' => '0.00', 'status_aktif' => true]);
            $output = MasterBarang::create(['nama' => $name, 'kode' => 'SAMPLE-OUTPUT', 'satuan_id' => $ml->id, 'jenis' => 'setengah_jadi', 'stok' => '0.00', 'status_aktif' => true]);
            $recipe = Resep::create(['nama' => $name, 'barang_setengah_jadi_id' => $output->id, 'jumlah_barang_setengah_jadi' => 1, 'deskripsi' => $description, 'status_aktif' => true]);
            $ingredients = [
                BahanResep::create(['resep_id' => $recipe->id, 'bahan_id' => $powder->id, 'jumlah' => '500.00']),
                BahanResep::create(['resep_id' => $recipe->id, 'bahan_id' => $milk->id, 'jumlah' => '500.00']),
            ];

            return [$recipe, $ingredients, $output];
        });
    }
}
