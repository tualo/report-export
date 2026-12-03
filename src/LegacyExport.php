<?php

namespace Tualo\Office\ReportExport;

use InvalidArgumentException;
use RuntimeException;
use Tualo\Office\Basic\MYSQL\Database;

class LegacyExport
{
    private const CUTOFF = "h.buchungsdatum >= '1000-01-01' AND h.buchungsdatum <= LAST_DAY(CONCAT({period}, '-01'))";
    private const POSITIONS = 'blg_pos_rechnung p JOIN blg_hdr_rechnung h ON h.id = p.beleg';
    private const UNEXPORTED = 'p.export_datei IS NULL AND NOT EXISTS (
        SELECT 1 FROM blg_pos_rechnung assigned WHERE assigned.beleg = p.beleg AND assigned.export_datei IS NOT NULL
    )';

    public static function mark(Database $db, string $period, bool $apply): array
    {
        if (AccountingExport::period($period) === null) {
            throw new InvalidArgumentException('Bitte eine Buchungsperiode im Format JJJJ-MM angeben.');
        }
        $params = ['period' => $period];
        if (!$apply) {
            return self::count($db, $params);
        }
        if (!$db->mysqli->begin_transaction()) {
            throw new RuntimeException('Die Transaktion konnte nicht gestartet werden.');
        }
        try {
            $db->direct('SET @ignore_account_trigger = 1', []);
            // Serialize with the regular invoice export before checking the position assignments.
            if ($db->direct('SELECT h.id FROM blg_hdr_rechnung h WHERE ' . self::CUTOFF . ' ORDER BY h.id FOR UPDATE', $params) === false) {
                throw new RuntimeException('Die Altbelege konnten nicht gesperrt werden.');
            }
            $counts = self::count($db, $params);
            if ($counts['positionen'] > 0) {
                if ($db->direct(
                    "INSERT INTO export_datei (datensatz, erstellt_von, periode, dateiname, zeilen, positionen, inhalt)
                     VALUES ({dataset}, 'CLI', {period}, {name}, 0, {positions}, '')",
                    $params + [
                        'dataset' => AccountingExport::INVOICES,
                        'name' => 'Altbestand bis ' . $period,
                        'positions' => $counts['positionen'],
                    ]
                ) !== true) {
                    throw new RuntimeException('Die Altbestandsmarkierung konnte nicht angelegt werden.');
                }
                $id = $db->mysqli->insert_id;
                if ($db->direct(
                    'UPDATE ' . self::POSITIONS . ' SET p.export_datei = {id}
                     WHERE ' . self::CUTOFF . ' AND ' . self::UNEXPORTED,
                    $params + ['id' => $id]
                ) !== true || $db->mysqli->affected_rows !== $counts['positionen']) {
                    throw new RuntimeException('Der Altbestand hat sich geändert. Es wurde nichts markiert.');
                }
            }
            if (!$db->commit()) {
                throw new RuntimeException('Die Altbestandsmarkierung konnte nicht gespeichert werden.');
            }
            return $counts;
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }
    }

    private static function count(Database $db, array $params): array
    {
        $counts = $db->singleRow(
            'SELECT COUNT(DISTINCT p.beleg) belege, COUNT(*) positionen FROM ' . self::POSITIONS
                . ' WHERE ' . self::CUTOFF . ' AND ' . self::UNEXPORTED,
            $params
        );
        if (!$counts) {
            throw new RuntimeException('Der Altbestand konnte nicht ermittelt werden.');
        }
        return ['belege' => (int)$counts['belege'], 'positionen' => (int)$counts['positionen']];
    }
}
