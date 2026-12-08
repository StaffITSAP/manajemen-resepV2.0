<?php

namespace App\Filament\Resources\JobCostingResource\Pages;

use App\Filament\Resources\JobCostingResource;
use App\Models\JobCosting;
use App\Services\JobCosting\BuildJobCostingSnapshot;
use App\Support\JobCostingDecimal;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EditJobCosting extends EditRecord
{
    protected static string $resource = JobCostingResource::class;

    protected function authorizeAccess(): void
    {
        abort_unless(JobCostingResource::canEdit($this->getRecord()), 403);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $preview = app(BuildJobCostingSnapshot::class)->prepareRecipeSelection((int) $this->record->resep_id);

        $data['satuan_resep'] = $this->record->satuan_hasil_snapshot;
        $data['hasil_aktual'] = JobCostingDecimal::formatIndonesian((string) $this->record->hasil_aktual);
        $data['yield_source_token'] = $preview['token'];
        $data['resep_deskripsi_preview'] = $preview['description'];

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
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

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data): JobCosting {
            $locked = JobCosting::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            abort_unless(JobCostingResource::canEdit($locked), 403);

            $snapshot = app(BuildJobCostingSnapshot::class)->handle(
                (int) $data['resep_id'],
                (int) $data['jumlah_resep'],
                (string) $data['hasil_aktual'],
                ['source_token' => $data['yield_source_token'], 'yield_unit' => $data['satuan_resep']],
            );

            $locked->fill([
                'tanggal' => $data['tanggal'],
                'warehouse_name_snapshot' => $data['warehouse_name_snapshot'],
                'resep_id' => $snapshot['resep']->id,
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
            ])->save();

            $locked->items()->delete();
            $locked->items()->createMany($snapshot['items']);

            return $locked;
        });
    }

    protected function getRedirectUrl(): string
    {
        return JobCostingResource::getUrl('view', ['record' => $this->record]);
    }
}
