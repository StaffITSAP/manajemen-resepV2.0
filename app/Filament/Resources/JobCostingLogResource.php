<?php

namespace App\Filament\Resources;

use App\Filament\Resources\JobCostingLogResource\Pages\ListJobCostingLogs;
use App\Models\JobCosting;
use App\Support\JobCostingDecimal;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class JobCostingLogResource extends Resource
{
    protected static ?string $model = JobCosting::class;

    protected static ?string $slug = 'job-costing-logs';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|\UnitEnum|null $navigationGroup = 'Laporan';

    protected static ?string $navigationLabel = 'Log Job Costing';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('Dibuat Pada')->dateTime('d/m/Y H:i')->sortable(),
            TextColumn::make('user.name')->label('Dibuat Oleh')->placeholder('-')->searchable(),
            TextColumn::make('nomor')->label('Nomor Job Costing')->searchable()->sortable(),
            TextColumn::make('tanggal')->label('Tanggal Job Costing')->date('d/m/Y')->sortable(),
            TextColumn::make('resep_nama_snapshot')->label('Resep')->searchable(),
            TextColumn::make('jumlah_resep')->label('Jumlah Resep')->numeric(),
            TextColumn::make('jadi_diharapkan')->label('Expected JADI')->formatStateUsing(fn ($state, JobCosting $record): string => JobCostingDecimal::formatIndonesian((string) $state).' '.$record->satuan_hasil_snapshot),
            TextColumn::make('hasil_aktual')->label('REAL HASIL')->formatStateUsing(fn ($state, JobCosting $record): string => JobCostingDecimal::formatIndonesian((string) $state).' '.$record->satuan_hasil_snapshot),
            TextColumn::make('selisih')->label('SELISIH')->formatStateUsing(fn ($state, JobCosting $record): string => JobCostingDecimal::formatIndonesian((string) $state).' '.$record->satuan_hasil_snapshot),
        ])->recordActions([
            Action::make('view')
                ->label('Lihat')
                ->url(fn (JobCosting $record): string => JobCostingResource::getUrl('view', ['record' => $record])),
        ])->toolbarActions([])->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListJobCostingLogs::route('/')];
    }

    public static function canViewAny(): bool
    {
        return Gate::allows('viewAny', JobCosting::class);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user');
    }
}
