<?php

namespace Tualo\Office\ReportExport\Routes;

use InvalidArgumentException;
use RuntimeException;
use Tualo\Office\Basic\Route;
use Tualo\Office\Basic\RouteWrapper;
use Tualo\Office\Basic\TualoApplication as App;
use Tualo\Office\ReportExport\AccountingExport as Exporter;
use Tualo\Office\ReportExport\ExportSummary;

class AccountingExport extends RouteWrapper
{
    public static function register()
    {
        Route::add('/report-export/positions', static function () {
            self::respond(static function (Exporter $exporter) {
                $start = filter_var($_GET['start'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                if ($start === false) {
                    throw new InvalidArgumentException('Ungültiger Seitenanfang.');
                }
                return $exporter->positions(Exporter::period($_GET['period'] ?? null), $start);
            });
        }, ['get'], true);

        Route::add('/report-export/invoices', static function () {
            self::respond(static fn (Exporter $exporter, string $user) => [
                'id' => $exporter->invoices(
                    $user,
                    Exporter::selection($_POST['positions'] ?? null),
                    Exporter::period($_POST['period'] ?? null)
                ),
            ]);
        }, ['post'], true);

        Route::add('/report-export/customers', static function () {
            self::respond(static fn (Exporter $exporter, string $user) => ['id' => $exporter->customers($user)]);
        }, ['post'], true);

        Route::add('/report-export/history', static function () {
            self::respond(static fn (Exporter $exporter, string $user) => [
                'rows' => $exporter->history($user),
                'invoices' => $exporter->canRead(Exporter::INVOICES),
                'customers' => $exporter->canRead(Exporter::CUSTOMERS),
            ]);
        }, ['get'], true);

        Route::add('/report-export/download/(?P<id>[0-9]+)', static function (array $matches) {
            self::respond(static function (Exporter $exporter, string $user) use ($matches): ?array {
                $file = $exporter->download($user, $matches['id']);
                $name = \Tualo\Office\DS\Routes\Export::filesystemName($file['dateiname']);
                header('Content-Disposition: attachment; filename="' . $name . '"');
                header('Cache-Control: no-store');
                App::contenttype('application/octet-stream');
                App::body($file['inhalt']);
                return null;
            });
        }, ['get'], true);

        Route::add('/report-export/summary/(?P<id>[0-9]+)', static function (array $matches) {
            self::respond(static function (Exporter $exporter, string $user) use ($matches): ?array {
                $pdf = ExportSummary::pdf($exporter->summary($user, $matches['id']));
                header('Content-Disposition: attachment; filename="Kontenbericht-' . $matches['id'] . '.pdf"');
                header('Cache-Control: no-store');
                App::contenttype('application/pdf');
                App::body($pdf);
                return null;
            });
        }, ['get'], true);
    }

    private static function respond(callable $action): void
    {
        App::contenttype('application/json');
        try {
            $session = App::get('session');
            $user = $session->getUsername();
            $db = $session->getDB();
            if ($user === false || $user === '' || $db === null) {
                throw new RuntimeException('Keine aktive Mandantensitzung für den Buchhaltungsexport.');
            }
            $result = $action(new Exporter($db), $user);
            if ($result !== null) {
                foreach ($result as $name => $value) {
                    App::result($name, $value);
                }
                App::result('success', true);
            }
        } catch (InvalidArgumentException $e) {
            App::result('success', false);
            App::result('msg', $e->getMessage());
        } catch (\Throwable $e) {
            App::logger('ReportExport')->error('Buchhaltungsexport fehlgeschlagen', ['exception' => $e]);
            App::result('success', false);
            App::result('msg', 'Der Buchhaltungsexport ist fehlgeschlagen. Details stehen im Anwendungsprotokoll.');
        }
    }
}
