<div style="display:block; width:100%; overflow-x:auto; border:1px solid #e5e7eb; border-radius:0.5rem; background:#fff;">
    @if ($rows->isEmpty())
        <p style="margin:0; padding:1rem; color:#6b7280; font-size:0.875rem;">{{ $emptyMessage }}</p>
    @else
        <div style="width:100%; overflow-x:auto;">
            <table style="width:100%; min-width:28rem; table-layout:fixed; border-collapse:collapse; font-size:0.875rem;">
                <colgroup>
                    <col style="width:66.6667%;">
                    <col style="width:33.3333%;">
                </colgroup>
                <thead style="background:#f9fafb; color:#4b5563; font-size:0.75rem; text-align:left;">
                    <tr>
                        <th scope="col" style="padding:0.75rem 1rem; font-weight:600;">Nama Bahan</th>
                        <th scope="col" style="padding:0.75rem 1rem; text-align:right; font-weight:600;">Kebutuhan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr style="border-top:1px solid #f3f4f6;">
                            <th scope="row" style="padding:0.75rem 1rem; text-align:left; vertical-align:top; font-weight:500; color:#111827; overflow-wrap:anywhere;">{{ $row['nama'] }}</th>
                            <td style="padding:0.75rem 1rem; text-align:right; vertical-align:top; white-space:nowrap; font-variant-numeric:tabular-nums; color:#374151;">{{ $row['jumlah'] }} <span style="color:#6b7280;">{{ $row['satuan'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
