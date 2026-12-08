<?php

namespace App\Services\JobCosting;

use App\Models\JobCosting;
use App\Services\Accurate\Signature;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class PostJobCostingToAccurate
{
    public function postJobOrder(JobCosting $record): string
    {
        return DB::transaction(function () use ($record): string {
            $jobCosting = JobCosting::query()->with('items')->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $this->assertCreator($jobCosting);

            if (filled($jobCosting->accurate_job_order_number)) {
                throw ValidationException::withMessages(['accurate' => 'Job Order untuk Job Costing ini sudah pernah dikirim.']);
            }
            if (! $jobCosting->hasCompleteIngredientCodeSnapshots()) {
                throw ValidationException::withMessages(['detailItem' => 'Snapshot kode Accurate bahan tidak lengkap. Tinjau Job Costing sebelum posting.']);
            }

            $warehouse = $this->warehouse($jobCosting->warehouse_name_snapshot);
            $details = [];
            foreach ($jobCosting->items as $item) {
                $itemNo = trim((string) $item->kode_barang_snapshot);
                $quantity = (string) $item->jumlah_dibutuhkan;
                if ($itemNo === '' || bccomp($quantity, '0', 2) <= 0) {
                    throw ValidationException::withMessages(['detailItem' => 'Kode Accurate dan kebutuhan bahan positif wajib tersedia.']);
                }
                $details[] = $this->itemLine($itemNo, $quantity, $item->satuan_snapshot, $warehouse);
            }

            if ($details === []) {
                throw ValidationException::withMessages(['detailItem' => 'Tidak ada kebutuhan bahan untuk Job Order.']);
            }

            $payload = [
                'transDate' => Carbon::parse($jobCosting->tanggal)->format('d/m/Y'),
                'description' => 'Job Costing '.$jobCosting->nomor.' - '.$jobCosting->resep_nama_snapshot,
                'detailItem' => $details,
                'warehouseId' => $warehouse['id'],
                'warehouseName' => $warehouse['name'],
            ];

            $json = $this->post('job-order/save.do', $payload);
            $number = $this->documentNumber($json);
            if ($number === null) {
                throw ValidationException::withMessages(['accurate' => 'Job Order terkirim, tetapi nomor Accurate tidak ditemukan pada respons. Periksa Accurate sebelum mencoba ulang.']);
            }

            $jobCosting->forceFill([
                'accurate_job_order_number' => $number,
                'accurate_job_order_id' => $this->documentId($json),
            ])->save();

            return $number;
        });
    }

    public function postRollOver(JobCosting $record): string
    {
        return DB::transaction(function () use ($record): string {
            $jobCosting = JobCosting::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $this->assertCreator($jobCosting);

            if (blank($jobCosting->accurate_job_order_number)) {
                throw ValidationException::withMessages(['accurate' => 'POST Job Order terlebih dahulu.']);
            }
            if (filled($jobCosting->accurate_rollover_number)) {
                throw ValidationException::withMessages(['accurate' => 'Roll Over untuk Job Costing ini sudah pernah dikirim.']);
            }
            if (bccomp((string) $jobCosting->hasil_aktual, '0', 2) <= 0) {
                throw ValidationException::withMessages(['hasil_aktual' => 'REAL HASIL harus lebih besar dari nol untuk POST Roll Over.']);
            }
            if (! $jobCosting->hasOutputCodeSnapshot()) {
                throw ValidationException::withMessages(['accurate' => 'Snapshot kode Accurate barang hasil tidak tersedia. Tinjau Job Costing sebelum posting.']);
            }

            $warehouse = $this->warehouse($jobCosting->warehouse_name_snapshot);
            $jobOrder = $this->get('job-order/detail.do', ['number' => $jobCosting->accurate_job_order_number]);
            $jobOrderData = $jobOrder['d'] ?? $jobOrder['r'] ?? [];
            $allocation = $jobOrderData['totalAmount'] ?? $jobOrderData['total'] ?? null;
            if (! is_numeric($allocation) || (float) $allocation <= 0) {
                throw ValidationException::withMessages(['accurate' => 'Total biaya Job Order tidak tersedia untuk alokasi Roll Over.']);
            }

            $itemNo = trim((string) $jobCosting->barang_hasil_kode_snapshot);
            if ($itemNo === '') {
                throw ValidationException::withMessages(['accurate' => 'Kode Accurate barang hasil tidak tersedia pada snapshot Job Costing.']);
            }
            $detail = $this->itemLine($itemNo, (string) $jobCosting->hasil_aktual, $jobCosting->satuan_hasil_snapshot, $warehouse);
            $detail['portion'] = 100;
            $detail['allocationCost'] = (float) $allocation;

            $payload = [
                'transDate' => Carbon::parse($jobCosting->tanggal)->format('d/m/Y'),
                'jobOrderNumber' => $jobCosting->accurate_job_order_number,
                'rollOverType' => 'ITEM',
                'description' => $jobCosting->hasil_aktual.' '.$jobCosting->satuan_hasil_snapshot.' '.$jobCosting->barang_hasil_snapshot,
                'detailItem' => [$detail],
                'warehouseId' => $warehouse['id'],
                'warehouseName' => $warehouse['name'],
                'allocationCost' => (float) $allocation,
            ];

            $json = $this->post('roll-over/save.do', $payload);
            $number = $this->documentNumber($json);
            if ($number === null) {
                throw ValidationException::withMessages(['accurate' => 'Roll Over terkirim, tetapi nomor Accurate tidak ditemukan pada respons. Periksa Accurate sebelum mencoba ulang.']);
            }

            $jobCosting->forceFill([
                'accurate_rollover_number' => $number,
                'accurate_rollover_id' => $this->documentId($json),
            ])->save();

            return $number;
        });
    }

    private function assertCreator(JobCosting $record): void
    {
        abort_unless(auth()->id() === (int) $record->user_id, 403);
    }

    private function warehouse(?string $name): array
    {
        if (! in_array($name, ['KITCHEN', 'BAR'], true)) {
            throw ValidationException::withMessages(['warehouse' => 'Gudang Job Costing tidak valid.']);
        }
        $json = $this->get('warehouse/list.do', [
            'fields' => 'id,name,description,suspended',
            'sp.page' => 1,
            'sp.pageSize' => 200,
        ]);
        foreach (($json['d'] ?? []) as $row) {
            $rowName = (string) ($row['name'] ?? $row['description'] ?? '');
            if ($rowName === $name && ! filter_var($row['suspended'] ?? false, FILTER_VALIDATE_BOOL)) {
                return ['id' => (int) $row['id'], 'name' => $rowName];
            }
        }
        throw ValidationException::withMessages(['warehouse' => 'Gudang pilihan tidak ditemukan atau tidak aktif di Accurate.']);
    }

    private function itemLine(string $itemNo, string $quantity, string $unitName, array $warehouse): array
    {
        $line = [
            'itemNo' => $itemNo,
            'quantity' => $quantity,
            'warehouseId' => $warehouse['id'],
            'warehouseName' => $warehouse['name'],
        ];
        $item = $this->get('item/detail.do', ['no' => $itemNo]);
        $itemData = $item['d'] ?? $item['r'] ?? [];
        if ($itemData !== []) {
            for ($index = 1; $index <= 5; $index++) {
                $unit = $itemData['unit'.$index] ?? [];
                if (mb_strtolower(trim((string) ($unit['name'] ?? ''))) === mb_strtolower(trim($unitName)) && filled($unit['id'] ?? null)) {
                    $line['itemUnitId'] = (int) $unit['id'];
                    return $line;
                }
            }
        }

        $line['itemUnitName'] = $unitName;

        return $line;
    }

    private function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, $query);
    }

    private function post(string $path, array $payload): array
    {
        return $this->request('POST', $path, $payload);
    }

    private function request(string $method, string $path, array $data): array
    {
        $timestamp = Signature::makeTimestamp((string) config('accurate.tz', 'Asia/Jakarta'));
        $headers = [
            'Authorization' => 'Bearer '.(string) config('accurate.token'),
            'X-Api-AppKey' => (string) config('accurate.app_key'),
            'X-Api-Timestamp' => $timestamp,
            'X-Api-Signature' => Signature::hmac($timestamp, (string) config('accurate.secret')),
            'Accept' => 'application/json',
        ];
        $base = rtrim((string) config('accurate.base_url'), '/');
        $query = ['dbId' => config('accurate.db_id')];

        $request = Http::withHeaders($headers)->timeout(40)->withOptions(['verify' => (bool) config('accurate.verify_ssl', true)]);
        $response = $method === 'GET'
            ? $request->get($base.'/'.$path, $query + $data)
            : $request->post($base.'/'.$path.'?'.http_build_query($query), $data);

        if (! $response->successful()) {
            throw ValidationException::withMessages(['accurate' => "HTTP {$response->status()} saat mengakses Accurate: ".substr($response->body(), 0, 500)]);
        }

        return $response->json() ?: [];
    }

    private function documentNumber(array $json): ?string
    {
        $number = data_get($json, 'd.number') ?? data_get($json, 'r.number') ?? data_get($json, 'number');
        return is_scalar($number) && filled($number) ? (string) $number : null;
    }

    private function documentId(array $json): ?int
    {
        $id = data_get($json, 'd.id') ?? data_get($json, 'r.id') ?? data_get($json, 'id');
        return is_numeric($id) ? (int) $id : null;
    }
}
