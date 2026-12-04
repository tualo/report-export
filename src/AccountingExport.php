<?php

namespace Tualo\Office\ReportExport;

use InvalidArgumentException;
use RuntimeException;
use Tualo\Office\Basic\MYSQL\Database;
use Tualo\Office\Basic\TualoApplication as App;
use Tualo\Office\DS\DSExporterHelper;
use Tualo\Office\DSX\Read\AccessControl;
use Tualo\Office\DSX\Read\RestApiGet;

class AccountingExport
{
    public const INVOICES = 'view_rechnungsausgang_buchhaltung_classic_line_dif';
    public const CUSTOMERS = 'view_kundenstammdaten_buchhaltung';
    public const PAGE_SIZE = 100;
    private const MAX_INVOICE_ROWS = 10000;
    private const MAX_CUSTOMER_ROWS = 10000;

    public function __construct(private Database $db) {}

    public static function period(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]{3}-(0[1-9]|1[0-2])\z/', $value)) {
            throw new InvalidArgumentException('Bitte eine Buchungsperiode im Format JJJJ-MM eingeben.');
        }
        return $value;
    }

    public static function selection(mixed $value): array
    {
        $ids = is_string($value) ? json_decode($value, true) : null;
        if (!is_array($ids) || !array_is_list($ids) || !$ids || count($ids) > self::PAGE_SIZE) {
            throw new InvalidArgumentException('Bitte 1 bis ' . self::PAGE_SIZE . ' Positionen auswählen.');
        }
        foreach ($ids as $id) {
            if (!is_string($id) || !preg_match('/\A[0-9]{1,9}\z/', $id)) {
                throw new InvalidArgumentException('Ungültige Positionsnummer.');
            }
        }
        return array_values(array_unique($ids));
    }

    private function requireRead(string $dataset): void
    {
        if (!$this->canRead($dataset)) {
            throw new InvalidArgumentException('Sie haben kein Leserecht für diesen Buchhaltungsexport.');
        }
    }

    public function canRead(string $dataset): bool
    {
        return (new AccessControl($this->db))->canRead($dataset);
    }

    public function positions(?string $period, int $start): array
    {
        $this->requireRead(self::INVOICES);
        $filters = [['property' => '01', 'operator' => '=', 'value' => 'RAE40']];
        if ($period !== null) {
            $filters[] = ['property' => 'helperperiod', 'operator' => '=', 'value' => $period];
        }
        $read = RestApiGet::read($this->db, [
            'tablename' => self::INVOICES,
            'filter' => $filters,
            'nodata' => 1,
        ]);
        if (($read['success'] ?? false) !== true || !isset($read['query'])) {
            throw new RuntimeException('Der Buchhaltungsdatensatz konnte nicht gelesen werden.');
        }

        // Apply the export-status filter before paging through the authorized DS rows.
        $rows = $this->db->direct(
            'SELECT CAST(p.id AS CHAR) id, CAST(p.beleg AS CHAR) beleg, p.pos,
                    r.helperperiod periode, r.`02` konto
             FROM (' . $read['query'] . ') r
             JOIN blg_pos_rechnung p ON p.id = CAST(RIGHT(r.row_id, 9) AS UNSIGNED)
                 AND p.id BETWEEN 0 AND 999999999 AND p.beleg BETWEEN 0 AND 999999
                 AND r.row_id = CONCAT(RPAD(p.beleg, 6, \'0\'), LPAD(p.id, 9, \'0\'))
             WHERE NOT EXISTS (
                 SELECT 1 FROM blg_pos_rechnung assigned
                 WHERE assigned.beleg = p.beleg AND assigned.export_datei IS NOT NULL
             )
             ORDER BY r.row_id LIMIT ' . (self::PAGE_SIZE + 1) . ' OFFSET ' . max(0, $start)
        );
        if (!is_array($rows)) {
            throw new RuntimeException('Die offenen Rechnungspositionen konnten nicht gelesen werden.');
        }
        return [
            'rows' => array_slice($rows, 0, self::PAGE_SIZE),
            'more' => count($rows) > self::PAGE_SIZE,
        ];
    }

    public function invoices(string $user, array $ids, ?string $period): int
    {
        $this->requireRead(self::INVOICES);
        if (!$this->db->mysqli->begin_transaction()) {
            throw new RuntimeException('Die Exporttransaktion konnte nicht gestartet werden.');
        }
        try {


            $selected = implode(',', array_map('intval', $ids));
            $headers = $this->db->direct(
                'SELECT h.id, LEFT(h.buchungsdatum, 7) periode,
                    CASE WHEN EXISTS (SELECT 1 FROM blg_rejected_rechnung rejected WHERE rejected.destination = h.id)
                         THEN \'1\' WHEN h.brutto < 0 THEN \'2\' ELSE \'0\' END belegart
                 FROM blg_hdr_rechnung h
                 WHERE h.id IN (SELECT p.beleg FROM blg_pos_rechnung p WHERE p.id IN (' . $selected . '))
                 ORDER BY h.id FOR UPDATE',
                [],
                'id'
            );
            if (!$headers) {
                throw new InvalidArgumentException('Die ausgewählten Positionen sind nicht mehr verfügbar.');
            }
            foreach ($headers as $header) {
                if ($period !== null && $header['periode'] !== $period) {
                    throw new InvalidArgumentException('Die Auswahl enthält Belege außerhalb der Buchungsperiode.');
                }
            }

            $invoiceIds = implode(',', array_map('intval', array_keys($headers)));
            $positions = $this->db->direct(
                'SELECT id, beleg, CAST(export_datei AS CHAR) export_datei
                 FROM blg_pos_rechnung WHERE beleg IN (' . $invoiceIds . ')
                 ORDER BY beleg, id LIMIT ' . self::MAX_INVOICE_ROWS . ' FOR UPDATE',
                [],
                'id'
            );
            if (!$positions || count($positions) + count($headers) > self::MAX_INVOICE_ROWS) {
                throw new InvalidArgumentException('Die Auswahl ist zu groß. Bitte weniger Belege auswählen.');
            }
            foreach ($ids as $id) {
                if (!isset($positions[$id])) {
                    throw new InvalidArgumentException('Die ausgewählten Positionen haben sich geändert. Bitte neu laden.');
                }
            }
            $keys = [];
            foreach ($positions as $position) {
                if ($position['export_datei'] !== null) {
                    throw new InvalidArgumentException('Mindestens ein Beleg wurde bereits exportiert. Bitte die Liste neu laden oder die vorhandene Exportdatei herunterladen.');
                }
                $keys[$position['beleg']][] = self::positionKey($position);
            }

            $headerRows = $this->invoiceRows('RAD40', '04', array_map('strval', array_keys($headers)));
            $positionRows = $this->invoiceRows('RAE40', 'row_id', array_merge(...array_values($keys)));
            $rows = [];
            foreach ($headers as $invoice => $header) {
                $invoicePositions = array_map(static fn($key) => $positionRows[$key], $keys[$invoice]);
                array_push($rows, ...InvoiceLines::prepare((string)$invoice, $header['belegart'], $headerRows[$invoice], $invoicePositions));
            }

            $id = $this->archive(self::INVOICES, $user, $period, $rows, count($positions));
            $positionIds = implode(',', array_map('intval', array_keys($positions)));
            if ($this->db->direct(
                'UPDATE blg_pos_rechnung SET export_datei = {id} WHERE export_datei IS NULL AND id IN (' . $positionIds . ')',
                ['id' => $id]
            ) !== true || $this->db->mysqli->affected_rows !== count($positions) || !$this->db->commit()) {
                throw new RuntimeException('Die Rechnungspositionen konnten nicht vollständig zugeordnet werden.');
            }
            return $id;
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function customers(string $user): int
    {
        $this->requireRead(self::CUSTOMERS);
        $rows = $this->read(self::CUSTOMERS, [], self::MAX_CUSTOMER_ROWS + 1);
        if (!$rows || count($rows) > self::MAX_CUSTOMER_ROWS) {
            throw new InvalidArgumentException('Der Kundenexport ist leer oder überschreitet ' . self::MAX_CUSTOMER_ROWS . ' Zeilen.');
        }
        return $this->archive(self::CUSTOMERS, $user, null, $rows, 0);
    }

    public function history(): array
    {
        return $this->db->direct(
            'SELECT e.id, e.erstellt_am, e.periode, e.dateiname, e.zeilen, e.positionen
             FROM export_datei e
             WHERE EXISTS (SELECT 1 FROM ds_access a JOIN view_session_groups g ON a.role = g.`group`
                 WHERE a.table_name = e.datensatz AND a.`read` = 1)
             ORDER BY e.id DESC'
        );
    }

    public function download(string $id): array
    {
        $file = $this->db->singleRow(
            'SELECT e.dateiname, e.inhalt, e.datensatz, e.periode, e.positionen, e.zeilen FROM export_datei e
             WHERE e.id = {id} AND e.zeilen > 0
             AND EXISTS (SELECT 1 FROM ds_access a JOIN view_session_groups g ON a.role = g.`group`
                 WHERE a.table_name = e.datensatz AND a.`read` = 1)',
            ['id' => $id]
        );
        if (!$file) {
            throw new InvalidArgumentException('Die Exportdatei ist nicht verfügbar.');
        }
        return $file;
    }

    public function summary(string $id): array
    {
        $file = $this->download($id);
        if ($file['datensatz'] !== self::INVOICES) {
            throw new InvalidArgumentException('Ein Kontenbericht ist nur für Rechnungsexporte verfügbar.');
        }
        $period = $file['periode'];
        $from = $to = $period;
        if ($period === null) {
            $range = $this->db->singleRow(
                'SELECT LEFT(MIN(h.buchungsdatum), 7) von, LEFT(MAX(h.buchungsdatum), 7) bis,
                        COUNT(h.buchungsdatum) positionen
                 FROM blg_pos_rechnung p JOIN blg_hdr_rechnung h ON h.id = p.beleg
                 WHERE p.export_datei = {id}',
                ['id' => $id]
            );
            if ($range && (int)$range['positionen'] === (int)$file['positionen']) {
                $from = $range['von'];
                $to = $range['bis'];
            }
        }
        return [
            'filename' => $file['dateiname'],
            'period' => $from === null ? 'Nicht vollständig ermittelbar' : ($from === $to ? $from : "$from bis $to"),
            'periodFromAssignments' => $period === null && $from !== null,
        ] + ExportSummary::amounts($file['inhalt'], (int)$file['zeilen']);
    }

    private static function positionKey(array $position): string
    {
        $invoice = (string)$position['beleg'];
        $id = (string)$position['id'];
        // The legacy view pads the invoice ID to 6 digits and the position ID to 9.
        if (!preg_match('/\A[0-9]{1,6}\z/', $invoice) || !preg_match('/\A[0-9]{1,9}\z/', $id)) {
            throw new RuntimeException('Der Positionsschlüssel überschreitet die Feldlänge des Buchhaltungsviews.');
        }
        return str_pad($invoice, 6, '0') . str_pad($id, 9, '0', STR_PAD_LEFT);
    }

    private function read(string $dataset, array $filter, int $limit): array
    {
        $result = RestApiGet::read($this->db, [
            'tablename' => $dataset,
            'filter' => $filter,
            'start' => 0,
            'limit' => $limit,
            'count' => 0,
        ]);
        if (($result['success'] ?? false) !== true || !is_array($result['data'] ?? null)) {
            throw new RuntimeException('Der Buchhaltungsdatensatz konnte nicht gelesen werden.');
        }
        return $result['data'];
    }

    private function invoiceRows(string $type, string $key, array $ids): array
    {
        $expected = array_fill_keys($ids, true);
        $rows = $this->read(self::INVOICES, [
            ['property' => '01', 'operator' => '=', 'value' => $type],
            ['property' => $key, 'operator' => 'in', 'value' => $ids],
        ], count($ids) + 1);
        $result = [];
        foreach ($rows as $row) {
            $id = $row[$key] ?? null;
            if ($row['01'] !== $type || $id === null || !isset($expected[$id])) {
                throw new RuntimeException('Der Buchhaltungsdatensatz enthält unerwartete oder mehrdeutige Rechnungszeilen.');
            }
            $result[$id] = $row;
            unset($expected[$id]);
        }
        if ($expected) {
            throw new InvalidArgumentException('Der Buchhaltungsdatensatz enthält nicht alle Zeilen der ausgewählten Belege.');
        }
        return $result;
    }

    private function archive(string $dataset, string $user, ?string $period, array $rows, int $positions): int
    {
        $format = $this->db->singleValue(
            'SELECT phpexporter FROM ds WHERE table_name = {dataset}',
            ['dataset' => $dataset],
            'phpexporter'
        );
        if ($format !== 'DIFX') {
            throw new RuntimeException('Im Buchhaltungsdatensatz ist kein DIFX-Export eingerichtet.');
        }
        $columns = DSExporterHelper::getExportColumns($this->db, $dataset);
        if ($dataset === self::CUSTOMERS) {
            $columns = $this->customerExportColumns($columns);
        } elseif (array_map(static fn($column) => (int)substr((string)$column, 0, 2), array_keys($columns)) !== range(1, 70)) {
            throw new RuntimeException('Die DS-Exportspalten für den Buchhaltungsdatensatz sind nicht korrekt eingerichtet.');
        }

        $name = ($dataset === self::INVOICES ? 'Rechnungsausgang' : 'Kundenstammdaten') . '_' . date('Ymd_His');
        $temporaryName = 'report-export-' . bin2hex(random_bytes(16));
        $directory = App::get('tempPath') . '/';
        try {
            DSExporterHelper::exportDataToXSLX($this->db, $dataset, $columns, $rows, $directory, $temporaryName, $columns);
            if (!is_file($directory . $temporaryName)) {
                throw new RuntimeException('Der DS-Exporter hat keine Exportdatei geschrieben.');
            }
            $content = file_get_contents($directory . $temporaryName);
            if ($content === false || substr_count($content, "\n") !== count($rows) || !str_ends_with($content, "\n")) {
                throw new RuntimeException('Die erzeugte Exportdatei ist unvollständig oder konnte nicht gelesen werden.');
            }
        } finally {
            if (is_file($directory . $temporaryName)) {
                unlink($directory . $temporaryName);
            }
        }

        $name .= '.dif';
        $count = count($rows);
        // Bind the DIFX bytes directly so MariaDB does not transcode them as text.
        $statement = $this->db->mysqli->prepare(
            'INSERT INTO export_datei (datensatz, erstellt_von, periode, dateiname, zeilen, positionen, inhalt)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        if ($statement === false) {
            throw new RuntimeException('Das Dateiarchiv konnte nicht geöffnet werden.');
        }
        try {
            if (
                !$statement->bind_param('ssssiis', $dataset, $user, $period, $name, $count, $positions, $content)
                || !$statement->execute()
            ) {
                throw new RuntimeException('Die Exportdatei konnte nicht archiviert werden.');
            }
            return (int)$statement->insert_id;
        } finally {
            $statement->close();
        }
    }

    private function customerExportColumns(array $columns): array
    {
        $fields = $this->db->direct(
            'SELECT LOWER(c.COLUMN_NAME) column_name FROM information_schema.COLUMNS c
             JOIN ds d ON d.table_name = {dataset}
             WHERE c.TABLE_SCHEMA = DATABASE()
               AND c.TABLE_NAME = COALESCE(NULLIF(d.read_table, \'\'), d.table_name)
             ORDER BY c.ORDINAL_POSITION',
            ['dataset' => self::CUSTOMERS]
        );
        if (!is_array($fields) || count($fields) !== 74) {
            throw new RuntimeException('Der Kundenstammdaten-View muss 74 DIFX-Felder bereitstellen.');
        }
        $expected = array_column($fields, 'column_name');
        $columns = array_change_key_case($columns, CASE_LOWER);
        $missing = array_diff($expected, array_keys($columns));
        if ($missing) {
            throw new RuntimeException('Im DS-Kundenstammdatenexport fehlen Spalten: ' . implode(', ', $missing));
        }

        $ordered = [];
        foreach ($expected as $field) {
            $ordered[$field] = $columns[$field];
        }
        return $ordered;
    }
}
