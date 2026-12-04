<?php

namespace Tualo\Office\ReportExport;

use InvalidArgumentException;
use RuntimeException;

class InvoiceLines
{
    private const POSITION_AMOUNTS = ['09', '10', '12', '13'];
    private const HEADER_AMOUNTS = ['22', '23', '24', '25', '32', '33', '34', '35', '37', '38', '39', '40'];

    public static function prepare(string $invoice, string $type, array $header, array $positions): array
    {
        $header['02'] = $type;
        $factor = $type === '0' ? 1 : -1;
        if ($factor === -1) {
            foreach (self::HEADER_AMOUNTS as $field) {
                $amount = self::cents($header[$field] ?? null) * $factor;
                if ($amount < 0) {
                    throw new InvalidArgumentException("Beleg $invoice enthält einen nicht darstellbaren Kopfbetrag in Feld $field.");
                }
                $header[$field] = self::decimal($amount);
            }
        }

        $groups = [];
        foreach ($positions as $position) {
            $groupFields = [];
            for ($i = 1; $i <= 70; $i++) {
                $field = sprintf('%02d', $i);
                if (!in_array($field, self::POSITION_AMOUNTS, true)) {
                    $groupFields[] = $position[$field] ?? null;
                }
            }
            $key = json_encode($groupFields, JSON_THROW_ON_ERROR);
            if (!isset($groups[$key])) {
                $groups[$key] = ['row' => $position, 'amounts' => array_fill_keys(self::POSITION_AMOUNTS, 0)];
            }
            foreach (self::POSITION_AMOUNTS as $field) {
                $groups[$key]['amounts'][$field] += self::cents($position[$field] ?? null) * $factor;
            }
        }

        $rows = [$header];
        foreach ($groups as $group) {
            foreach ($group['amounts'] as $field => $amount) {
                if ($amount < 0) {
                    $account = $group['row']['02'];
                    throw new InvalidArgumentException("Beleg $invoice, Konto $account: Die Summe in Feld $field ist negativ und kann nicht exportiert werden.");
                }
                if ($amount > 99999999999) {
                    $account = $group['row']['02'];
                    throw new InvalidArgumentException("Beleg $invoice, Konto $account: Die Summe in Feld $field überschreitet die Feldgröße.");
                }
                $group['row'][$field] = self::decimal($amount);
            }
            $rows[] = $group['row'];
        }
        return $rows;
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw new RuntimeException('Der Buchhaltungsdatensatz enthält einen ungültigen Betrag.');
        }
        $value = (string)$value;
        if (!preg_match('/\A(-?)([0-9]{1,9})(?:\.([0-9]{2}))?\z/', $value, $matches)) {
            throw new RuntimeException('Der Buchhaltungsdatensatz enthält einen ungültigen Betrag.');
        }
        return ($matches[1] === '-' ? -1 : 1) * ((int)$matches[2] * 100 + (int)($matches[3] ?? 0));
    }

    private static function decimal(int $amount): string
    {
        return intdiv($amount, 100) . '.' . str_pad((string)($amount % 100), 2, '0', STR_PAD_LEFT);
    }
}
