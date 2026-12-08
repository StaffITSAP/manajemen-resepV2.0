<?php

namespace App\Services\JobCosting;

use App\Models\Resep;
use App\Support\JobCostingDecimal;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use JsonException;

class BuildJobCostingSnapshot
{
    public function __construct(private readonly FinishedYieldSuggestionParser $parser) {}

    public function prepareRecipeSelection(int $recipeId): array
    {
        $recipe = $this->loadRecipe($recipeId);
        $this->assertUsableRecipe($recipe);
        $suggestions = $this->parser->parse($recipe->deskripsi);
        $unitOptions = array_values(array_unique(array_column($suggestions, 'unit')));

        return [
            'token' => $this->makeSourceToken($recipe),
            'description' => $recipe->deskripsi,
            'unit_options' => $unitOptions,
            'default_unit' => $unitOptions[0] ?? null,
        ];
    }

    public function handle(int $recipeId, int $recipeCount, string $actualYield, array $selection): array
    {
        $recipe = $this->loadRecipe($recipeId, lockForUpdate: true);
        $this->assertUsableRecipe($recipe);

        if ($recipeCount < 1 || $recipeCount > 1_000_000) {
            throw ValidationException::withMessages(['jumlah_resep' => 'Jumlah resep harus antara 1 dan 1.000.000.']);
        }

        $this->assertSourceIsCurrent($recipe, $selection['source_token'] ?? null);

        [$yield, $yieldUnit, $yieldSource] = $this->resolveYield($recipe, $selection);

        try {
            JobCostingDecimal::assertQuantity($actualYield);
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['hasil_aktual' => $exception->getMessage()]);
        }

        try {
            $expected = JobCostingDecimal::multiply($yield, $recipeCount);
            $variance = JobCostingDecimal::subtract($expected, $actualYield);
            $items = $recipe->bahanResep->map(function ($ingredient) use ($recipeCount) {
                if (! $ingredient->bahan || ! $ingredient->bahan->satuan) {
                    throw ValidationException::withMessages(['resep_id' => 'Semua bahan resep harus memiliki master barang dan satuan.']);
                }

                $standard = (string) $ingredient->jumlah;
                JobCostingDecimal::assertQuantity($standard);

                if (bccomp($standard, '0', 2) <= 0) {
                    throw ValidationException::withMessages(['resep_id' => 'Jumlah setiap bahan resep harus lebih besar dari nol.']);
                }

                return [
                    'bahan_id' => $ingredient->bahan_id,
                    'kode_barang_snapshot' => (string) $ingredient->bahan->kode,
                    'nama_bahan_snapshot' => $ingredient->bahan->nama,
                    'satuan_snapshot' => $ingredient->bahan->satuan->nama,
                    'jumlah_per_resep' => JobCostingDecimal::multiply($standard, 1),
                    'jumlah_dibutuhkan' => JobCostingDecimal::multiply($standard, $recipeCount),
                ];
            })->all();
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['jadi_per_resep' => $exception->getMessage()]);
        }

        return [
            'resep' => $recipe,
            'resep_nama' => $recipe->nama,
            'barang_hasil' => $recipe->barangSetengahJadi->nama,
            'barang_hasil_kode_snapshot' => (string) $recipe->barangSetengahJadi->kode,
            'satuan_hasil' => $yieldUnit,
            'yield_source' => $yieldSource,
            'deskripsi_resep' => $recipe->deskripsi,
            'yield' => $yield,
            'expected' => $expected,
            'variance' => $variance,
            'items' => $items,
        ];
    }

    private function resolveYield(Resep $recipe, array $selection): array
    {
        $unit = trim((string) ($selection['yield_unit'] ?? ''));

        if ($unit === '') {
            throw ValidationException::withMessages(['satuan_resep' => 'Deskripsi Resep tidak menyediakan satuan JADI yang didukung.']);
        }

        $suggestion = collect($this->parser->parse($recipe->deskripsi))->firstWhere('unit', $unit);

        if (! $suggestion) {
            throw ValidationException::withMessages(['satuan_resep' => 'Satuan JADI tidak sesuai dengan deskripsi Resep. Pilih satuan yang tersedia.']);
        }

        $quantity = JobCostingDecimal::multiply($suggestion['quantity'], 1);

        return [$quantity, $unit, 'description_'.$suggestion['type']];
    }

    private function assertSourceIsCurrent(Resep $recipe, mixed $token): void
    {
        if (! is_string($token) || $token === '') {
            throw ValidationException::withMessages(['resep_id' => 'Data Resep belum dimuat. Pilih kembali Resep sebelum menyimpan.']);
        }

        try {
            $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['resep_id' => 'Data sumber Resep tidak valid. Pilih kembali Resep sebelum menyimpan.']);
        }

        if (($payload['recipe_id'] ?? null) !== $recipe->id || ! hash_equals((string) ($payload['fingerprint'] ?? ''), $this->fingerprint($recipe))) {
            throw ValidationException::withMessages(['resep_id' => 'Data Resep berubah sejak JADI dimuat. Pilih ulang Resep dan periksa kembali nilainya.']);
        }
    }

    private function makeSourceToken(Resep $recipe): string
    {
        try {
            $payload = json_encode([
                'recipe_id' => $recipe->id,
                'fingerprint' => $this->fingerprint($recipe),
            ], JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['resep_id' => 'Data Resep tidak dapat diverifikasi.']);
        }

        return Crypt::encryptString($payload);
    }

    private function fingerprint(Resep $recipe): string
    {
        $data = [
            'id' => $recipe->id,
            'nama' => $recipe->nama,
            'deskripsi' => $recipe->deskripsi,
            'status_aktif' => (bool) $recipe->status_aktif,
            'output' => [
                'id' => $recipe->barangSetengahJadi?->id,
                'nama' => $recipe->barangSetengahJadi?->nama,
                'aktif' => (bool) $recipe->barangSetengahJadi?->status_aktif,
                'satuan_id' => $recipe->barangSetengahJadi?->satuan_id,
                'satuan' => $recipe->barangSetengahJadi?->satuan?->nama,
            ],
            'ingredients' => $recipe->bahanResep->sortBy('id')->map(fn ($ingredient) => [
                'id' => $ingredient->id,
                'bahan_id' => $ingredient->bahan_id,
                'jumlah' => (string) $ingredient->jumlah,
                'nama' => $ingredient->bahan?->nama,
                'satuan_id' => $ingredient->bahan?->satuan_id,
                'satuan' => $ingredient->bahan?->satuan?->nama,
                'aktif' => (bool) $ingredient->bahan?->status_aktif,
            ])->values()->all(),
        ];

        return hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function loadRecipe(int $recipeId, bool $lockForUpdate = false): ?Resep
    {
        if ($lockForUpdate) {
            $lockedRecipe = Resep::query()->whereKey($recipeId)->where('status_aktif', true)->lockForUpdate()->first();

            if (! $lockedRecipe) {
                return null;
            }

            $ingredientRows = DB::table('bahan_resep')
                ->where('resep_id', $recipeId)
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'bahan_id']);

            $masterIds = $ingredientRows->pluck('bahan_id')
                ->push($lockedRecipe->barang_setengah_jadi_id)
                ->unique()
                ->sort()
                ->values();

            $masterRows = DB::table('master_barang')->whereIn('id', $masterIds)->orderBy('id')->lockForUpdate()->get(['id', 'satuan_id']);
            $unitIds = $masterRows->pluck('satuan_id')->unique()->sort()->values();

            if ($unitIds->isNotEmpty()) {
                DB::table('master_satuan')->whereIn('id', $unitIds)->orderBy('id')->lockForUpdate()->get(['id']);
            }
        }

        return Resep::query()->with([
            'barangSetengahJadi.satuan',
            'bahanResep.bahan.satuan',
        ])->whereKey($recipeId)->where('status_aktif', true)->first();
    }

    private function assertUsableRecipe(?Resep $recipe): void
    {
        if (! $recipe || ! $recipe->barangSetengahJadi || ! $recipe->barangSetengahJadi->status_aktif || ! $recipe->barangSetengahJadi->satuan || $recipe->bahanResep->isEmpty()) {
            throw ValidationException::withMessages(['resep_id' => 'Resep aktif dengan barang hasil, satuan, dan bahan yang valid wajib dipilih.']);
        }
    }

}
