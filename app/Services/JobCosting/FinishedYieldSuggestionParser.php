<?php

namespace App\Services\JobCosting;

use App\Support\JobCostingDecimal;
use InvalidArgumentException;

final class FinishedYieldSuggestionParser
{
    private const MAX_DESCRIPTION_LENGTH = 1000;

    private const YIELD_UNITS = 'grm|gram|gr|ml|porsi|prs|pcs|pack|slc|btl|loyang|pac|btr';

    public function parse(?string $description): array
    {
        if ($description === null || strlen($description) > self::MAX_DESCRIPTION_LENGTH) {
            return [];
        }

        $description = trim($description);

        if ($description === '') {
            return [];
        }

        $number = '(?:\d{1,3}(?:\.\d{3})+|\d+)(?:,\d{1,2})?';
        $unit = self::YIELD_UNITS;

        if (preg_match('/^1\s+resep\s*(?:=|-)\s*(?<count>'.$number.')\s+(?<package>pack)\s*@\s*(?<size>'.$number.')\s+(?<size_unit>grm|gram|gr)\s*$/iu', $description, $match)) {
            try {
                $packageCount = $this->parseIndonesianNumber($match['count']);
                $packageSize = $this->parseIndonesianNumber($match['size']);

                if (str_contains($packageCount, '.') || bccomp($packageCount, '0', 2) <= 0) {
                    return [];
                }

                if (bccomp($packageSize, '0', 2) <= 0) {
                    return [];
                }

                $totalWeight = bcadd(bcmul($packageCount, $packageSize, 4), '0', 2);
                JobCostingDecimal::assertQuantity($totalWeight);
            } catch (InvalidArgumentException) {
                return [];
            }

            $weightUnit = $match['size_unit'];

            return [
                $this->suggestion($description, 'package_count', $packageCount, 'pck', 'Jumlah kemasan per resep'),
                $this->suggestion($description, 'package_total_weight', $totalWeight, $weightUnit, 'Total berat per resep (jumlah kemasan × berat per kemasan)'),
            ];
        }

        if (preg_match('/^1\s+resep\s*(?:=|-)\s*(?<quantity>'.$number.')\s+(?<unit>'.$unit.')\s*$/iu', $description, $match)) {
            try {
                $quantity = $this->parseIndonesianNumber($match['quantity']);
            } catch (InvalidArgumentException) {
                return [];
            }

            if (bccomp($quantity, '0', 2) <= 0) {
                return [];
            }

            return [$this->suggestion($description, 'simple_quantity', $quantity, $match['unit'], 'Jumlah hasil per resep')];
        }

        return [];
    }

    private function suggestion(string $source, string $type, string $quantity, string $unit, string $interpretation): array
    {
        $id = hash('sha256', implode('|', [$source, $type, $quantity, mb_strtolower($unit)]));

        return [
            'id' => $id,
            'quantity' => $quantity,
            'unit' => $unit,
            'type' => $type,
            'interpretation' => $interpretation,
            'provenance' => $source,
        ];
    }

    private function parseIndonesianNumber(string $value): string
    {
        if (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/', $value)) {
            $value = str_replace('.', '', $value);
        } elseif (! preg_match('/^\d+(?:,\d{1,2})?$/', $value)) {
            throw new InvalidArgumentException('Format angka deskripsi tidak didukung.');
        }

        $value = str_replace(',', '.', $value);
        JobCostingDecimal::assertQuantity($value);

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}
