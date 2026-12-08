<?php

namespace App\Filament\Resources\JobCostingResource\Pages;

use App\Filament\Resources\JobCostingResource;
use App\Models\JobCosting;
use App\Services\JobCosting\PostJobCostingToAccurate;
use App\Support\JobCostingDecimal;
use Filament\Actions\Action;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

class ViewJobCosting extends ViewRecord
{
    protected static string $resource = JobCostingResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('edit')
                ->label('Edit')
                ->url(fn (JobCosting $record): string => JobCostingResource::getUrl('edit', ['record' => $record]))
                ->visible(fn (JobCosting $record): bool => JobCostingResource::canEdit($record)),
            Action::make('postJobOrder')
                ->label('POST Job Order (Pemakaian Bahan)')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Kirim Job Order ke Accurate')
                ->modalDescription('Mengirim Kebutuhan Bahan Job Costing sebagai pemakaian bahan untuk pekerjaan ke Accurate. Gudang mengikuti pilihan pada Job Costing.')
                ->tooltip('Mengirim pemakaian bahan Job Costing ke Accurate.')
                ->visible(fn (JobCosting $record): bool => auth()->id() === (int) $record->user_id)
                ->disabled(fn (JobCosting $record): bool => filled($record->accurate_job_order_number) || ! $record->hasCompleteIngredientCodeSnapshots())
                ->action(function (JobCosting $record): void {
                    try {
                        $number = app(PostJobCostingToAccurate::class)->postJobOrder($record);
                        Notification::make()->title('Job Order berhasil dikirim')->body("Nomor Accurate: {$number}")->success()->send();
                    } catch (ValidationException $exception) {
                        Notification::make()->title('Job Order gagal dikirim')->body(collect($exception->errors())->flatten()->implode("\n"))->danger()->send();
                    }
                }),
            Action::make('postRollOver')
                ->label('POST Roll Over (Penyelesaian Produksi)')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('Kirim Roll Over ke Accurate')
                ->modalDescription('Mengirim REAL HASIL sebagai penyelesaian produksi ke Accurate dan mengalokasikan biaya Job Order. Gudang mengikuti pilihan pada Job Costing.')
                ->tooltip(fn (JobCosting $record): string => blank($record->accurate_job_order_number)
                    ? 'Penyelesaian produksi memakai nomor Job Order Accurate. POST Job Order terlebih dahulu.'
                    : (filled($record->accurate_rollover_number)
                        ? 'Penyelesaian produksi sudah dikirim ke Accurate.'
                        : 'Mengirim REAL HASIL sebagai penyelesaian produksi ke Accurate.'))
                ->visible(fn (JobCosting $record): bool => auth()->id() === (int) $record->user_id)
                ->disabled(fn (JobCosting $record): bool => blank($record->accurate_job_order_number) || filled($record->accurate_rollover_number) || ! $record->hasOutputCodeSnapshot())
                ->action(function (JobCosting $record): void {
                    try {
                        $number = app(PostJobCostingToAccurate::class)->postRollOver($record);
                        Notification::make()->title('Roll Over berhasil dikirim')->body("Nomor Accurate: {$number}")->success()->send();
                    } catch (ValidationException $exception) {
                        Notification::make()->title('Roll Over gagal dikirim')->body(collect($exception->errors())->flatten()->implode("\n"))->danger()->send();
                    }
                }),
            Action::make('printPdf')
                ->label('Print PDF')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->url(fn (JobCosting $record): string => route('job-costings.print', ['record' => $record])),
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Job Costing')->schema([
                TextEntry::make('nomor')->label('Nomor'),
                TextEntry::make('tanggal')->label('Tanggal')->date('d/m/Y'),
                TextEntry::make('warehouse_name_snapshot')->label('Gudang')->placeholder('Belum ditentukan'),
                TextEntry::make('accurate_job_order_number')->label('No. Accurate Job Order')->placeholder('Belum dipost'),
                TextEntry::make('accurate_rollover_number')->label('No. Accurate Roll Over')->placeholder('Belum dipost'),
                TextEntry::make('resep_nama_snapshot')->label('Resep'),
                TextEntry::make('barang_hasil_snapshot')->label('Barang Hasil'),
                TextEntry::make('jumlah_resep')->label('Jumlah Resep'),
                TextEntry::make('jadi_per_resep')->label('JADI per Resep')->suffix(fn ($record) => ' '.$record->satuan_hasil_snapshot),
                TextEntry::make('jadi_sumber_snapshot')->label('Dasar Perhitungan JADI')->formatStateUsing(fn ($state) => match ($state) {
                    'manual' => 'Input Manual',
                    'manual_override' => 'Koreksi pengguna',
                    'description_simple_quantity' => 'Deskripsi Resep — jumlah hasil',
                    'description_package_count' => 'Deskripsi Resep — jumlah kemasan',
                    'description_package_total_weight' => 'Deskripsi Resep — total berat kemasan',
                    default => 'Tidak tersedia',
                }),
                TextEntry::make('user.name')->label('Dibuat oleh'),
                TextEntry::make('deskripsi_resep_snapshot')->label('Deskripsi Resep (snapshot)')->placeholder('Deskripsi tidak tersedia saat Job Costing dibuat')->columnSpanFull(),
            ])->columns(['default' => 1, 'md' => 2])->columnSpanFull(),
            Section::make('Hasil Job Costing')->schema([
                TextEntry::make('jadi_diharapkan')->label('Expected JADI')->suffix(fn ($record) => ' '.$record->satuan_hasil_snapshot),
                TextEntry::make('hasil_aktual')->label('REAL HASIL')->suffix(fn ($record) => ' '.$record->satuan_hasil_snapshot),
                TextEntry::make('selisih')->label('SELISIH')->suffix(fn ($record) => ' '.$record->satuan_hasil_snapshot),
                TextEntry::make('keterangan_selisih')->label('Keterangan Penyebab Selisih')->placeholder('-')->columnSpanFull(),
            ])->columns(['default' => 1, 'md' => 3])->columnSpanFull(),
            Section::make('Kebutuhan Bahan')->schema([
                RepeatableEntry::make('items')->label('')->table([
                    TableColumn::make('Nama Bahan'),
                    TableColumn::make('Kebutuhan'),
                ])->schema([
                    TextEntry::make('nama_bahan_snapshot'),
                    TextEntry::make('jumlah_dibutuhkan')
                        ->formatStateUsing(fn ($state, $record): string => JobCostingDecimal::formatIndonesian((string) $state).' '.$record->satuan_snapshot),
                ])->columnSpanFull(),
            ])->columns(1)->columnSpanFull(),
        ]);
    }
}
