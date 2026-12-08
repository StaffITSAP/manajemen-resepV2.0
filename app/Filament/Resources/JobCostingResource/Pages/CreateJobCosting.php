<?php

namespace App\Filament\Resources\JobCostingResource\Pages;

use App\Filament\Resources\JobCostingResource;
use App\Models\JobCosting;
use App\Services\JobCosting\BuildJobCostingSnapshot;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateJobCosting extends CreateRecord
{
    protected static string $resource = JobCostingResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (is_string($data['hasil_aktual'] ?? null)) {
            $data['hasil_aktual'] = $this->normalizeActualYield($data['hasil_aktual']);
        }

        validator($data, [
            'tanggal' => ['required', 'date'],
            'warehouse_name_snapshot' => ['required', 'string', 'in:KITCHEN,BAR'],
            'resep_id' => ['required', 'integer', 'exists:resep,id'],
            'jumlah_resep' => ['required', 'integer', 'min:1', 'max:1000000'],
            'yield_source_token' => ['required', 'string', 'max:10000'],
            'satuan_resep' => ['required', 'string', 'max:255', 'regex:/^[\p{L}][\p{L}\p{M}\p{N} ._-]{0,49}$/u'],
            'hasil_aktual' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/'],
            'keterangan_selisih' => ['nullable', 'string', 'max:5000'],
        ])->validate();

        return $data;
    }

    private function normalizeActualYield(string $value): string
    {
        $value = trim($value);

        if (str_contains($value, ',')) {
            return str_replace(',', '.', str_replace('.', '', $value));
        }

        return str_replace('.', '', $value);
    }

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            $snapshot = app(BuildJobCostingSnapshot::class)->handle(
                (int) $data['resep_id'],
                (int) $data['jumlah_resep'],
                (string) $data['hasil_aktual'],
                [
                    'source_token' => $data['yield_source_token'],
                    'yield_unit' => $data['satuan_resep'],
                ],
            );
            $recipe = $snapshot['resep'];
            $record = JobCosting::create([
                'nomor' => 'JC-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'tanggal' => $data['tanggal'],
                'user_id' => auth()->id(),
                'warehouse_name_snapshot' => $data['warehouse_name_snapshot'],
                'resep_id' => $recipe->id,
                'resep_nama_snapshot' => $snapshot['resep_nama'],
                'barang_hasil_snapshot' => $snapshot['barang_hasil'],
                'barang_hasil_kode_snapshot' => $snapshot['barang_hasil_kode_snapshot'],
                'satuan_hasil_snapshot' => $snapshot['satuan_hasil'],
                'jumlah_resep' => (int) $data['jumlah_resep'],
                'jadi_per_resep' => $snapshot['yield'],
                'jadi_sumber_snapshot' => $snapshot['yield_source'],
                'deskripsi_resep_snapshot' => $snapshot['deskripsi_resep'],
                'jadi_diharapkan' => $snapshot['expected'],
                'hasil_aktual' => $data['hasil_aktual'],
                'selisih' => $snapshot['variance'],
                'keterangan_selisih' => $data['keterangan_selisih'] ?? null,
            ]);
            $record->items()->createMany($snapshot['items']);

            return $record;
        });
    }

    protected function getRedirectUrl(): string
    {
        return JobCostingResource::getUrl('view', ['record' => $this->record]);
    }
}
