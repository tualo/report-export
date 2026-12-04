<?php

namespace Tualo\Office\ReportExport;

use RuntimeException;
use Tualo\Office\PUG\PUGRenderingHelper;
use Tualo\Office\RemoteBrowser\RemotePDF;

class ExportSummary
{
    public static function amounts(string $dif, int $lines): array
    {
        $accounts = [];
        $count = $positionCount = 0;
        $factor = null;
        foreach (explode("\n", rtrim($dif, "\n")) as $line) {
            ++$count;
            $fields = str_getcsv($line, ',', '"', '');
            if ($fields[0] === 'RAD40') {
                if (!isset($fields[1]) || !in_array($fields[1], ['0', '1', '2'], true)) {
                    throw new RuntimeException('Die DIFX-Datei enthält eine ungültige Belegart.');
                }
                $factor = $fields[1] === '0' ? 1 : -1;
                continue;
            }
            if ($factor === null || $fields[0] !== 'RAE40' || !isset($fields[11]) || !preg_match('/\A-?[0-9]+\z/', $fields[1])) {
                throw new RuntimeException('Die DIFX-Datei enthält eine ungültige Positionszeile.');
            }
            $account = $fields[1];
            // RAE40 fields 09 and 12 are the exported net amounts, not the repeated 10 and 13.
            $accounts[$account][0] = ($accounts[$account][0] ?? 0) + self::cents($fields[8]) * $factor;
            $accounts[$account][19] = ($accounts[$account][19] ?? 0) + self::cents($fields[11]) * $factor;
            ++$positionCount;
        }
        if ($positionCount === 0 || $count !== $lines) {
            throw new RuntimeException('Die Zeilenanzahl der DIFX-Datei stimmt nicht mit dem Export überein.');
        }
        ksort($accounts, SORT_NUMERIC);
        $rows = [];
        $net0 = $net19 = 0;
        foreach ($accounts as $account => $amounts) {
            $net0 += $amounts[0];
            $net19 += $amounts[19];
            $rows[] = [
                'account' => (string)$account,
                'net0' => self::format($amounts[0]),
                'net19' => self::format($amounts[19]),
                'total' => self::format($amounts[0] + $amounts[19]),
            ];
        }
        return [
            'accounts' => $rows,
            'totals' => [
                'net0' => self::format($net0),
                'net19' => self::format($net19),
                'total' => self::format($net0 + $net19),
            ],
        ];
    }

    public static function html(array $data): string
    {
        return PUGRenderingHelper::getPug()->renderFile(__DIR__ . '/pug/export-summary.pug', $data);
    }

    public static function pdf(array $data): string
    {
        $pdf = RemotePDF::browsershot(null, 'report-export')
            ->setHtml(self::html($data))
            ->pdf();
        if (!str_starts_with($pdf, '%PDF-')) {
            throw new RuntimeException('Der Kontenbericht konnte nicht als PDF erzeugt werden.');
        }
        return $pdf;
    }

    private static function cents(string $value): int
    {
        if (!preg_match('/\A-?[0-9]{1,9}(?:\.([0-9]{2}))?\z/', $value)) {
            throw new RuntimeException('Die DIFX-Datei enthält einen ungültigen Nettobetrag.');
        }
        return str_contains($value, '.') ? (int)str_replace('.', '', $value) : (int)$value * 100;
    }

    private static function format(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.');
    }
}
