<?php

use Tualo\Office\Basic\MYSQL\Database;
use Tualo\Office\Basic\TualoApplication as App;
use Tualo\Office\ReportExport\AccountingExport as Exporter;
use Tualo\Office\ReportExport\LegacyExport;

require $argv[1] ?? __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/AccountingExport.php';
require_once __DIR__ . '/../src/ExportSummary.php';
require_once __DIR__ . '/../src/InvoiceLines.php';
require_once __DIR__ . '/../src/LegacyExport.php';

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function rejected(callable $action, string $message): void
{
    try {
        $action();
    } catch (InvalidArgumentException $exception) {
        expect(str_contains($exception->getMessage(), $message), $exception->getMessage());
        return;
    }
    throw new RuntimeException('Expected export rejection: ' . $message);
}

$host = '127.0.0.1';
$user = getenv('REPORT_EXPORT_TEST_USER') ?: getenv('USER');
$password = getenv('REPORT_EXPORT_TEST_PASSWORD') ?: '';
$schema = 'report_export_test_' . bin2hex(random_bytes(6));
$directory = sys_get_temp_dir() . '/' . $schema;
$admin = new mysqli($host, $user, $password);
$admin->query('CREATE DATABASE `' . $schema . '` CHARACTER SET utf8mb4');
mkdir($directory, 0700);

try {
    App::set('configuration', []);
    App::set('tempPath', $directory);
    $db = new Database($user, $password, $schema, $host);
    $sql = $db->mysqli;
    $sql->set_charset('utf8mb4');
    $sql->query('CREATE TABLE blg_hdr_rechnung (id BIGINT PRIMARY KEY, buchungsdatum DATE, brutto DECIMAL(11,2) DEFAULT 0) ENGINE=InnoDB');
    $sql->query('CREATE TABLE blg_rejected_rechnung (destination BIGINT NOT NULL) ENGINE=InnoDB');
    $sql->query('CREATE TABLE blg_pos_rechnung (id BIGINT PRIMARY KEY, beleg BIGINT NOT NULL, pos INT,
        FOREIGN KEY (beleg) REFERENCES blg_hdr_rechnung (id)) ENGINE=InnoDB');
    $migration = file_get_contents(__DIR__ . '/../src/sql/export_datei.sql');
    for ($i = 0; $i < 2; $i++) {
        foreach (array_filter(array_map('trim', $db->explode_by_delimiter($migration))) as $statement) {
            $sql->query($statement);
        }
    }
    $sql->query("INSERT INTO blg_hdr_rechnung (id,buchungsdatum) VALUES (12,'2026-01-01'),(120,'2026-02-01'),(121,'2026-01-01')");
    $sql->query('INSERT INTO blg_pos_rechnung (id,beleg,pos) VALUES (10,12,1),(11,12,2),(20,120,1),(30,121,1)');
    $sql->query('CREATE TABLE ds (table_name VARCHAR(64), displayfield VARCHAR(32), read_table VARCHAR(64),
        searchfield VARCHAR(32), searchany INT, phpexporter VARCHAR(20))');
    $sql->query('CREATE TABLE ds_column (table_name VARCHAR(64), column_name VARCHAR(32), data_type VARCHAR(16),
        existsreal INT, is_primary INT, is_generated INT)');
    $sql->query('CREATE TABLE ds_column_list_export (table_name VARCHAR(64), column_name VARCHAR(32),
        label VARCHAR(32), active INT, position INT)');
    $sql->query('CREATE TABLE ds_access (table_name VARCHAR(64), role VARCHAR(16), `read` INT)');
    $sql->query("CREATE VIEW view_session_groups AS SELECT 'test' AS `group`");

    $invoices = Exporter::INVOICES;
    $customers = Exporter::CUSTOMERS;
    foreach ([$invoices => 70, $customers => 74] as $dataset => $count) {
        $invoice = $dataset === $invoices;
        $key = $invoice ? 'row_id' : 'kunde_01';
        $fields = [];
        for ($i = 1; $i <= $count; $i++) {
            $column = sprintf($invoice ? '%02d' : 'kunde_%02d', $i);
            $fields[] = '`' . $column . '` VARCHAR(100)';
            $sql->query("INSERT INTO ds_column VALUES ('$dataset','$column','varchar',1," . (int)($column === $key) . ',0)');
            $position = $invoice ? $i : $count + 1 - $i;
            $sql->query("INSERT INTO ds_column_list_export VALUES ('$dataset','$column','$column',1,$position)");
        }
        if ($invoice) {
            $fields[] = 'row_id CHAR(15), helperperiod CHAR(7)';
            $sql->query("INSERT INTO ds_column VALUES ('$dataset','row_id','char',1,1,0),('$dataset','helperperiod','char',1,0,0)");
        }
        $sql->query("CREATE TABLE `$dataset` (" . implode(',', $fields) . ')');
        $sql->query("INSERT INTO ds VALUES ('$dataset','$key','','',0,'DIFX')");
        $sql->query("INSERT INTO ds_access VALUES ('$dataset','test',1)");
    }
    $sql->query("INSERT INTO `$invoices` (`01`,`02`,`04`,row_id,helperperiod) VALUES
        ('RAD40','0','12','120000000000000','2026-01'),
        ('RAD40','0','120','120000000000000','2026-02'),
        ('RAE40','100',NULL,'120000000000010','2026-01'),
        ('RAE40','200',NULL,'120000000000011','2026-01'),
        ('RAE40','300',NULL,'120000000000020','2026-02'),
        ('RAE40','400',NULL,'121000000000030','2026-01')");
    $sql->query("INSERT INTO `$customers` (`kunde_01`,`kunde_02`) VALUES ('1001','Müller')");
    $sql->query("UPDATE `$invoices` SET `03`=' ', `04`='01', `05`='001', `06`='0', `07`='0', `08`='',
        `09`=IF(`02`='100','0.30','0'), `10`=`09`, `11`='009',
        `12`=IF(`02`='200','12.40','0'), `13`=`12`
        WHERE `01`='RAE40'");

    $exporter = new Exporter($db);
    rejected(fn () => Exporter::period('2026-13'), 'Buchungsperiode');
    rejected(fn () => Exporter::selection('[{"id":10}]'), 'Positionsnummer');
    expect(array_column($exporter->positions('2026-01', 0)['rows'], 'id') === ['10', '11', '30'], 'Period filter');
    rejected(fn () => $exporter->invoices('bookkeeper', ['10', '20'], '2026-01'), 'außerhalb');
    rejected(fn () => $exporter->invoices('bookkeeper', ['30'], '2026-01'), 'nicht alle Zeilen');
    expect($exporter->history() === [], 'Rejected export must not leave a file');

    $id = $exporter->invoices('bookkeeper', ['11'], '2026-01');
    $file = $exporter->download((string)$id);
    expect($file['inhalt'] === "\"RAD40\",\"0\",\"12\"\n"
        . "\"RAE40\",\"100\",\" \",\"01\",\"001\",\"0\",\"0\",\"\",\"0.30\",\"0.30\",\"009\",\"0.00\",\"0.00\"\n"
        . "\"RAE40\",\"200\",\" \",\"01\",\"001\",\"0\",\"0\",\"\",\"0.00\",\"0.00\",\"009\",\"12.40\",\"12.40\"\n",
        'DIFX contains exactly the selected invoice');
    $summary = $exporter->summary((string)$id);
    expect($summary['period'] === '2026-01' && !$summary['periodFromAssignments'], 'Summary uses the archived filter period');
    expect($summary['accounts'] === [
        ['account' => '100', 'net0' => '0,30', 'net19' => '0,00', 'total' => '0,30'],
        ['account' => '200', 'net0' => '0,00', 'net19' => '12,40', 'total' => '12,40'],
    ], 'Summary reads each exported net amount exactly once');
    expect($summary['totals'] === ['net0' => '0,30', 'net19' => '12,40', 'total' => '12,70'],
        'Grand total sums both VAT groups across accounts');
    $sql->query("UPDATE `$invoices` SET `09`='99.99' WHERE `01`='RAE40'");
    $sql->query('UPDATE export_datei SET periode=NULL WHERE id=' . $id);
    $range = $exporter->summary((string)$id);
    expect($range['period'] === '2026-01' && $range['periodFromAssignments'] && $range['accounts'] === $summary['accounts'],
        'Summary derives an unfiltered period without using current View amounts');
    expect(array_column($exporter->positions('2026-01', 0)['rows'], 'id') === ['30'], 'Exported invoice disappears from the filtered list');
    rejected(fn () => $exporter->invoices('bookkeeper', ['10'], null), 'bereits exportiert');
    $sql->query("CREATE TRIGGER reject_assignment BEFORE UPDATE ON blg_pos_rechnung
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Test: assignment failed'");
    try {
        $exporter->invoices('bookkeeper', ['20'], '2026-02');
        throw new RuntimeException('Expected assignment failure');
    } catch (mysqli_sql_exception $exception) {
        expect(str_contains($exception->getMessage(), 'Test: assignment failed'), $exception->getMessage());
    }
    $sql->query('DROP TRIGGER reject_assignment');
    expect(count($exporter->history()) === 1, 'Assignment failure must roll back the archived file');
    expect(array_column($exporter->positions('2026-02', 0)['rows'], 'id') === ['20'], 'Invoice remains visible after a failed export');
    $customerId = $exporter->customers('other-bookkeeper');
    rejected(fn () => $exporter->summary((string)$customerId), 'nur für Rechnungsexporte');
    expect($exporter->download((string)$customerId)['inhalt'] === "\"1001\",\"M\xFCller\"\n", 'Archived DIFX bytes');
    $history = $exporter->history();
    expect(array_map('intval', array_column($history, 'id')) === [$customerId, $id], 'History includes exports by different users');
    expect(count($history) === 2 && (int)$history[0]['positionen'] === 0 && (int)$history[1]['positionen'] === 2, 'Archive metadata');

    $sql->query("INSERT INTO blg_hdr_rechnung (id,buchungsdatum) VALUES (122,'2026-01-31'),(123,'2025-12-01'),(124,NULL)");
    $sql->query('INSERT INTO blg_pos_rechnung (id,beleg,pos) VALUES (12,12,3),(40,122,1),(41,122,2),(50,123,1),(60,124,1)');
    $sql->query("INSERT INTO `$invoices` (`01`,`02`,row_id,helperperiod)
        VALUES ('RAE40','100','120000000000012','2026-01')");
    expect(array_column($exporter->positions('2026-01', 0)['rows'], 'id') === ['30'], 'A partially marked invoice is not offered for export');
    $expected = ['belege' => 3, 'positionen' => 4];
    expect(LegacyExport::mark($db, '2026-01', false) === $expected, 'Legacy preview includes the cutoff day and skips partial exports');
    expect(count($exporter->history()) === 2, 'Legacy preview does not create an archive entry');
    $sql->query("CREATE TRIGGER reject_legacy_assignment BEFORE UPDATE ON blg_pos_rechnung
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Test: legacy assignment failed'");
    try {
        LegacyExport::mark($db, '2026-01', true);
        throw new RuntimeException('Expected legacy assignment failure');
    } catch (mysqli_sql_exception $exception) {
        expect(str_contains($exception->getMessage(), 'Test: legacy assignment failed'), $exception->getMessage());
    }
    $sql->query('DROP TRIGGER reject_legacy_assignment');
    expect(count($exporter->history()) === 2, 'Failed legacy assignment rolls back its marker');
    expect(LegacyExport::mark($db, '2026-01', true) === $expected, 'Legacy mark matches the preview');
    $legacy = $exporter->history();
    expect(count($legacy) === 3 && (int)$legacy[0]['zeilen'] === 0 && (int)$legacy[0]['positionen'] === 4, 'Shared legacy marker without a file');
    $assigned = $sql->query('SELECT id FROM blg_pos_rechnung WHERE export_datei = ' . (int)$legacy[0]['id'] . ' ORDER BY id');
    expect(array_map('intval', array_column($assigned->fetch_all(), 0)) === [30, 40, 41, 50], 'Legacy mark only affects the selected complete invoices');
    expect(LegacyExport::mark($db, '2026-01', true) === ['belege' => 0, 'positionen' => 0], 'Legacy mark is idempotent');
    expect(count($exporter->history()) === 3, 'No extra marker on a repeated run');
    rejected(fn () => $exporter->download((string)$legacy[0]['id']), 'nicht verfügbar');
    expect($exporter->positions('2026-01', 0) === ['rows' => [], 'more' => false], 'Legacy-marked rows also disappear');

    $sql->query("INSERT INTO blg_hdr_rechnung (id,buchungsdatum) VALUES (400,'2026-03-01'),(401,'2026-03-01')");
    $sql->query('INSERT INTO blg_pos_rechnung (id,beleg,pos,export_datei)
        SELECT 1000+seq, IF(seq<=105,400,401), seq, IF(seq<=105,' . (int)$legacy[0]['id'] . ',NULL) FROM seq_1_to_206');
    $sql->query("INSERT INTO `$invoices` (`01`,`02`,row_id,helperperiod)
        SELECT 'RAE40','100',CONCAT(RPAD(beleg,6,'0'),LPAD(id,9,'0')),'2026-03'
        FROM blg_pos_rechnung WHERE beleg IN (400,401)");
    $page = $exporter->positions('2026-03', 0);
    expect($page['more'] && array_column($page['rows'], 'id') === array_map('strval', range(1106, 1205)), 'Open positions fill the first page even when earlier rows are already exported');
    $page = $exporter->positions('2026-03', 100);
    expect(!$page['more'] && array_column($page['rows'], 'id') === ['1206'], 'Offset and next-page state count only open positions');

    $sql->query("INSERT INTO blg_hdr_rechnung VALUES
        (125,'2026-04-01',8),(126,'2026-04-01',-5),(127,'2026-04-01',-4),(128,'2026-04-01',1)");
    $sql->query('INSERT INTO blg_rejected_rechnung VALUES (126),(126)');
    $sql->query('INSERT INTO blg_pos_rechnung (id,beleg,pos) VALUES
        (150,125,1),(151,125,2),(152,125,3),(160,126,1),(161,126,2),(170,127,1),(180,128,1)');
    foreach ([125, 126, 127, 128] as $invoice) {
        $amount = $invoice === 126 ? '-5.00' : ($invoice === 127 ? '-4.00' : '0.00');
        $sql->query("INSERT INTO `$invoices` (`01`,`02`,`04`,`22`,`23`,`24`,`25`,`32`,`33`,`34`,`35`,`37`,`38`,`39`,`40`,row_id,helperperiod)
            VALUES ('RAD40','0','$invoice','$amount','$amount','$amount','$amount','$amount','0','0','0','0','0','0','0',
                    RPAD('$invoice',15,'0'),'2026-04')");
    }
    $headerFill = [];
    foreach (array_merge(range(5, 21), range(26, 31), [36]) as $field) {
        $headerFill[] = '`' . sprintf('%02d', $field) . "`='0'";
    }
    $sql->query("UPDATE `$invoices` SET " . implode(',', $headerFill) . " WHERE `01`='RAD40' AND `04` IN ('125','126','127','128')");
    foreach ([
        [150, 125, '500', '10.00', '0'],
        [151, 125, '500', '-4.00', '0'],
        [152, 125, '500', '0', '2.00'],
        [160, 126, '500', '-3.00', '0'],
        [161, 126, '500', '-2.00', '0'],
        [170, 127, '600', '0', '-4.00'],
        [180, 128, '700', '-1.00', '0'],
    ] as [$position, $invoice, $account, $net0, $net19]) {
        $taxField = $net19 === '0' ? '' : '0';
        $sql->query("INSERT INTO `$invoices` (`01`,`02`,`03`,`04`,`05`,`06`,`07`,`08`,`09`,`10`,`11`,`12`,`13`,row_id,helperperiod)
            VALUES ('RAE40','$account',' ','01','001','0','0','$taxField','$net0','$net0','009','$net19','$net19',
                    CONCAT(RPAD('$invoice',6,'0'),LPAD('$position',9,'0')),'2026-04')");
    }
    $historyBeforeRejection = count($exporter->history());
    rejected(fn () => $exporter->invoices('bookkeeper', ['150', '180'], '2026-04'), 'Konto 700');
    expect(count($exporter->history()) === $historyBeforeRejection
        && (int)$sql->query('SELECT COUNT(*) FROM blg_pos_rechnung WHERE beleg IN (125,128) AND export_datei IS NOT NULL')->fetch_row()[0] === 0,
        'Negative residual rolls back the complete export');
    $groupedId = $exporter->invoices('bookkeeper', ['150', '160', '170'], '2026-04');
    $grouped = $exporter->download((string)$groupedId);
    expect((int)$grouped['positionen'] === 6 && (int)$grouped['zeilen'] === 7,
        'Archive distinguishes original positions from grouped export rows');
    $lines = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\n", rtrim($grouped['inhalt'], "\n")));
    expect(array_column($lines, 0) === ['RAD40','RAE40','RAE40','RAD40','RAE40','RAD40','RAE40'], 'Grouped rows remain under their own invoice');
    expect([$lines[0][1], $lines[3][1], $lines[5][1]] === ['0','1','2'], 'Invoice, cancellation and credit types');
    expect([$lines[1][8], $lines[2][11], $lines[4][8], $lines[6][11]] === ['6.00','2.00','5.00','4.00'],
        'Positions are grouped by account and tax and converted to positive amounts');
    expect($lines[3][21] === '5.00' && $lines[5][21] === '4.00', 'Cancellation and credit header amounts are positive');
    expect($exporter->summary((string)$groupedId)['totals'] === ['net0' => '1,00', 'net19' => '-2,00', 'total' => '-1,00'],
        'Summary applies the invoice type to grouped amounts');
    expect((int)$sql->query("SELECT COUNT(*) FROM blg_pos_rechnung WHERE export_datei=$groupedId")->fetch_row()[0] === 6,
        'All original positions are assigned to the archive');
    $sql->query("DELETE FROM ds_access WHERE table_name='$invoices'");
    rejected(fn () => $exporter->download((string)$id), 'nicht verfügbar');
    rejected(fn () => $exporter->summary((string)$id), 'nicht verfügbar');
    expect(array_map('intval', array_column($exporter->history(), 'id')) === [$customerId], 'History respects revoked DS permissions');
    echo "Buchhaltungsexport: Integrationstest bestanden.\n";
} finally {
    $admin->query('DROP DATABASE `' . $schema . '`');
    rmdir($directory);
}
