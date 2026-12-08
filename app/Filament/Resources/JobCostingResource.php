<?php

namespace App\Filament\Resources;

use App\Filament\Resources\JobCostingResource\Pages\CreateJobCosting;
use App\Filament\Resources\JobCostingResource\Pages\EditJobCosting;
use App\Filament\Resources\JobCostingResource\Pages\ListJobCostings;
use App\Filament\Resources\JobCostingResource\Pages\ViewJobCosting;
use App\Models\JobCosting;
use App\Models\Resep;
use App\Services\JobCosting\BuildJobCostingSnapshot;
use App\Services\JobCosting\FinishedYieldSuggestionParser;
use App\Support\JobCostingDecimal;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Support\RawJs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;

class JobCostingResource extends Resource
{
    protected static ?string $model = JobCosting::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calculator';

    protected static string|\UnitEnum|null $navigationGroup = 'Produksi';

    protected static ?string $navigationLabel = 'Job Costing';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Job Costing')->schema([
                DatePicker::make('tanggal')->label('Tanggal')->required()->default(now()),
                Select::make('warehouse_name_snapshot')
                    ->label('Gudang')
                    ->options([
                        'KITCHEN' => 'KITCHEN',
                        'BAR' => 'BAR',
                    ])
                    ->placeholder('Pilih gudang')
                    ->required()
                    ->helperText('Pilih gudang untuk Job Costing ini.'),
                Select::make('resep_id')->label('Resep')->required()->searchable()->live()
                    ->options(fn () => Resep::query()->where('status_aktif', true)->orderBy('nama')->pluck('nama', 'id'))
                    ->afterStateUpdated(function ($state, Set $set): void {
                        $set('satuan_resep', null);
                        $set('hasil_aktual', null);
                        $set('yield_source_token', null);
                        $set('resep_deskripsi_preview', null);

                        if (! $state) {
                            return;
                        }

                        try {
                            $preview = app(BuildJobCostingSnapshot::class)->prepareRecipeSelection((int) $state);
                            $set('yield_source_token', $preview['token']);
                            $set('resep_deskripsi_preview', $preview['description']);
                            $set('satuan_resep', $preview['default_unit']);
                        } catch (\Illuminate\Validation\ValidationException) {
                            // The server validates the active recipe again when the record is saved.
                        }
                    }),
                TextInput::make('jumlah_resep')->label('Jumlah Resep')->numeric()->integer()->minValue(1)->default(1)->required()->live(),
                Placeholder::make('deskripsi_resep')->label('Deskripsi Resep (referensi)')
                    ->content(fn (Get $get) => self::descriptionReference($get('resep_deskripsi_preview')))
                    ->columnSpanFull(),
                Select::make('satuan_resep')->label('Satuan Resep')->live()
                    ->options(fn (Get $get) => self::yieldUnitOptions($get('resep_deskripsi_preview')))
                    ->selectablePlaceholder(false)
                    ->required()
                    ->afterStateUpdated(fn (Set $set) => $set('hasil_aktual', null)),
                Placeholder::make('jadi_validation')->hiddenLabel()
                    ->content(fn () => new HtmlString('Deskripsi Resep tidak menyediakan satuan JADI yang didukung.'))
                    ->visible(fn (Get $get) => filled($get('resep_id')) && self::yieldUnitOptions($get('resep_deskripsi_preview')) === [])
                    ->columnSpanFull(),
                Placeholder::make('jadi_total')->label('JADI')
                    ->content(fn (Get $get) => self::valueField(self::calculatedYieldDisplay($get('resep_deskripsi_preview'), $get('satuan_resep'), $get('jumlah_resep'))))
                    ->extraAttributes(['style' => 'display:block;width:100%;']),
                Hidden::make('yield_source_token'),
                Hidden::make('resep_deskripsi_preview')->dehydrated(false),
            ])->columns(['default' => 1, 'md' => 2])->columnSpanFull(),
            Section::make('Kebutuhan Bahan')->schema([
                Placeholder::make('pratinjau_bahan')
                    ->hiddenLabel()
                    ->content(fn (Get $get) => self::ingredientPreview($get('resep_id'), $get('jumlah_resep')))
                    ->columnSpanFull()
                    ->extraAttributes(['style' => 'display:block;width:100%;']),
            ])->columns(1)->columnSpanFull(),
            Section::make('Hasil Job Costing')->schema([
                Placeholder::make('jadi_diharapkan')->label('Expected JADI')
                    ->content(fn (Get $get) => self::valueField(self::calculatedYieldDisplay($get('resep_deskripsi_preview'), $get('satuan_resep'), $get('jumlah_resep'))))
                    ->extraAttributes(['style' => 'display:block;width:100%;']),
                TextInput::make('hasil_aktual')->label('REAL HASIL')
                    ->mask(RawJs::make('$money($input, \',\', \'.\')'))
                    ->required()->live()
                    ->suffix(fn (Get $get) => $get('satuan_resep'))
                    ->extraInputAttributes(['class' => 'h-10']),
                Placeholder::make('selisih')->label('SELISIH')
                    ->content(fn (Get $get) => self::valueField(self::varianceDisplay($get('resep_deskripsi_preview'), $get('satuan_resep'), $get('jumlah_resep'), $get('hasil_aktual'))))
                    ->extraAttributes(['style' => 'display:block;width:100%;']),
                Textarea::make('keterangan_selisih')->label('Keterangan Penyebab Selisih')->maxLength(5000)->rows(3)->columnSpanFull(),
            ])->columns(['default' => 1, 'md' => 2, 'xl' => 3])->columnSpanFull(),
        ]);
    }

    private static function valueField(string $value): HtmlString
    {
        return new HtmlString(view('filament.components.job-costing-value', compact('value'))->render());
    }

    private static function descriptionReference(mixed $description): HtmlString
    {
        $description = is_string($description) && $description !== '' ? $description : 'Pilih Resep untuk menampilkan deskripsi.';

        return new HtmlString('<div class="whitespace-pre-wrap">'.e($description).'</div>');
    }

    private static function yieldUnitOptions(mixed $description): array
    {
        $units = array_values(array_unique(array_column(
            app(FinishedYieldSuggestionParser::class)->parse(is_string($description) ? $description : null),
            'unit',
        )));

        return $units === [] ? [] : array_combine($units, $units);
    }

    private static function calculatedYieldDisplay(mixed $description, mixed $unit, mixed $count): string
    {
        $quantity = self::yieldPerRecipe($description, $unit);

        if ($quantity === null || ! self::validCount($count) || ! is_string($unit) || $unit === '') {
            return '';
        }

        try {
            return JobCostingDecimal::formatIndonesian(JobCostingDecimal::multiply($quantity, (int) $count)).' '.$unit;
        } catch (\InvalidArgumentException) {
            return '';
        }
    }

    private static function varianceDisplay(mixed $description, mixed $unit, mixed $count, mixed $actual): string
    {
        $expected = self::yieldPerRecipe($description, $unit);

        if ($expected === null || ! self::validCount($count) || ! is_string($unit) || $unit === '' || ! is_scalar($actual) || (string) $actual === '') {
            return '';
        }

        try {
            $expected = JobCostingDecimal::multiply($expected, (int) $count);
            $actual = self::normalizeIndonesianDecimal($actual);

            return JobCostingDecimal::formatIndonesian(JobCostingDecimal::subtract($expected, $actual)).' '.$unit;
        } catch (\InvalidArgumentException) {
            return '';
        }
    }

    private static function normalizeIndonesianDecimal(string $value): string
    {
        if (str_contains($value, ',')) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } else {
            // The REAL HASIL mask uses dot as the thousands separator and comma as decimal separator.
            $value = str_replace('.', '', $value);
        }

        return $value;
    }

    private static function yieldPerRecipe(mixed $description, mixed $unit): ?string
    {
        if (! is_string($unit) || $unit === '') {
            return null;
        }

        $suggestion = collect(app(FinishedYieldSuggestionParser::class)->parse(is_string($description) ? $description : null))
            ->firstWhere('unit', $unit);

        return $suggestion['quantity'] ?? null;
    }

    private static function validCount(mixed $count): bool
    {
        if (! is_string($count) && ! is_int($count)) {
            return false;
        }

        $count = (string) $count;

        return preg_match('/^\d{1,7}$/', $count) === 1 && (int) $count >= 1 && (int) $count <= 1_000_000;
    }

    private static function ingredientPreview(mixed $id, mixed $count): HtmlString
    {
        $recipe = $id ? Resep::with('bahanResep.bahan.satuan')->find($id) : null;
        $rows = collect();

        if ($recipe && is_numeric($count) && (int) $count > 0) {
            $rows = $recipe->bahanResep->sortBy('id')->map(fn ($item) => [
                'nama' => $item->bahan?->nama ?? 'Bahan tidak tersedia',
                'jumlah' => JobCostingDecimal::formatIndonesian(bcmul((string) $item->jumlah, (string) (int) $count, 2)),
                'satuan' => $item->bahan?->satuan?->nama ?? '—',
            ]);
        }

        return new HtmlString(view('filament.components.job-costing-ingredients', [
            'rows' => $rows,
            'emptyMessage' => $recipe ? 'Masukkan jumlah resep yang valid untuk melihat kebutuhan bahan.' : 'Pilih resep untuk melihat kebutuhan bahan.',
        ])->render());
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('nomor')->label('No. Job Costing')->searchable()->sortable(),
            TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
            TextColumn::make('resep_nama_snapshot')->label('Resep')->searchable(),
            TextColumn::make('jumlah_resep')->label('Jumlah Resep')->numeric(),
            TextColumn::make('jadi_diharapkan')->label('Expected JADI')->formatStateUsing(fn ($state, JobCosting $record) => JobCostingDecimal::formatIndonesian((string) $state).' '.$record->satuan_hasil_snapshot),
            TextColumn::make('hasil_aktual')->label('REAL HASIL')->formatStateUsing(fn ($state, JobCosting $record) => JobCostingDecimal::formatIndonesian((string) $state).' '.$record->satuan_hasil_snapshot),
            TextColumn::make('selisih')->label('SELISIH')->formatStateUsing(fn ($state, JobCosting $record) => JobCostingDecimal::formatIndonesian((string) $state).' '.$record->satuan_hasil_snapshot),
            TextColumn::make('user.name')->label('Dibuat oleh'),
        ])->recordActions([Action::make('view')->label('Lihat')->url(fn (JobCosting $record) => static::getUrl('view', ['record' => $record]))]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJobCostings::route('/'),
            'create' => CreateJobCosting::route('/create'),
            'edit' => EditJobCosting::route('/{record}/edit'),
            'view' => ViewJobCosting::route('/{record}'),
        ];
    }

    public static function canViewAny(): bool
    {
        return Gate::allows('viewAny', JobCosting::class);
    }

    public static function canCreate(): bool
    {
        return Gate::allows('create', JobCosting::class);
    }

    public static function canEdit($record): bool
    {
        return auth()->id() === (int) $record->user_id
            && blank($record->accurate_job_order_number)
            && blank($record->accurate_rollover_number)
            && Gate::allows('update', $record);
    }

    public static function canDelete($record): bool
    {
        return Gate::allows('delete', $record);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['user', 'items']);
    }
}
