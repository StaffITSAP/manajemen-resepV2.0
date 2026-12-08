<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Job Costing {{ $record->nomor }}</title>
    <style>
        @page { margin: 22mm 18mm; }
        body { color: #1f2937; font-family: DejaVu Sans, sans-serif; font-size: 10pt; }
        h1 { font-size: 18pt; margin: 0 0 4px; }
        .muted { color: #6b7280; font-size: 9pt; }
        h2 { border-bottom: 1px solid #d1d5db; font-size: 12pt; margin: 22px 0 10px; padding-bottom: 6px; }
        table { border-collapse: collapse; width: 100%; }
        .details td { padding: 5px 8px 5px 0; vertical-align: top; width: 50%; }
        .label { color: #6b7280; display: block; font-size: 8pt; margin-bottom: 3px; }
        .results th, .results td, .items th, .items td { border-bottom: 1px solid #e5e7eb; padding: 8px; }
        .results th, .items th { background: #f3f4f6; font-weight: bold; text-align: left; }
        .number { text-align: right; white-space: nowrap; }
        .description { white-space: pre-wrap; }
    </style>
</head>
<body>
    <h1>Job Costing</h1>
    <div class="muted">{{ $record->nomor }} · {{ $record->tanggal?->format('d/m/Y') }}</div>

    <h2>Informasi Job Costing</h2>
    <table class="details">
        <tr>
            <td><span class="label">Resep</span>{{ $record->resep_nama_snapshot }}</td>
            <td><span class="label">Barang Hasil</span>{{ $record->barang_hasil_snapshot }}</td>
        </tr>
        <tr>
            <td><span class="label">Jumlah Resep</span>{{ $record->jumlah_resep }}</td>
            <td><span class="label">JADI per Resep</span>{{ \App\Support\JobCostingDecimal::formatIndonesian((string) $record->jadi_per_resep) }} {{ $record->satuan_hasil_snapshot }}</td>
        </tr>
        <tr>
            <td><span class="label">Dibuat Oleh</span>{{ $record->user?->name ?? '-' }}</td>
            <td><span class="label">Dibuat Pada</span>{{ $record->created_at?->format('d/m/Y H:i') ?? '-' }}</td>
        </tr>
    </table>

    <h2>Hasil Job Costing</h2>
    <table class="results">
        <thead><tr><th>Expected JADI</th><th>REAL HASIL</th><th>SELISIH</th></tr></thead>
        <tbody><tr>
            <td>{{ \App\Support\JobCostingDecimal::formatIndonesian((string) $record->jadi_diharapkan) }} {{ $record->satuan_hasil_snapshot }}</td>
            <td>{{ \App\Support\JobCostingDecimal::formatIndonesian((string) $record->hasil_aktual) }} {{ $record->satuan_hasil_snapshot }}</td>
            <td>{{ \App\Support\JobCostingDecimal::formatIndonesian((string) $record->selisih) }} {{ $record->satuan_hasil_snapshot }}</td>
        </tr></tbody>
    </table>
    <p><span class="label">Keterangan Penyebab Selisih</span>{{ $record->keterangan_selisih ?: '-' }}</p>
    <p class="description"><span class="label">Deskripsi Resep (snapshot)</span>{{ $record->deskripsi_resep_snapshot ?: 'Deskripsi tidak tersedia saat Job Costing dibuat.' }}</p>

    <h2>Kebutuhan Bahan</h2>
    <table class="items">
        <thead><tr><th>Nama Bahan</th><th class="number">Kebutuhan</th></tr></thead>
        <tbody>
        @foreach ($record->items as $item)
            <tr>
                <td>{{ $item->nama_bahan_snapshot }}</td>
                <td class="number">{{ \App\Support\JobCostingDecimal::formatIndonesian((string) $item->jumlah_dibutuhkan) }} {{ $item->satuan_snapshot }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</body>
</html>
