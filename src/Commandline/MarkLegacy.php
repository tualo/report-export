<?php

namespace Tualo\Office\ReportExport\Commandline;

use Garden\Cli\Args;
use Garden\Cli\Cli;
use RuntimeException;
use Tualo\Office\Basic\ICommandline;
use Tualo\Office\Basic\TualoApplication as App;
use Tualo\Office\ReportExport\LegacyExport;

class MarkLegacy implements ICommandline
{
    public static function getCommandName(): string
    {
        return 'report-export-mark-legacy';
    }

    public static function setup(Cli $cli)
    {
        $cli->command(self::getCommandName())
            ->description('Markiert Altbelege bis einschließlich einer Buchungsperiode als exportiert')
            ->opt('client', 'Mandant', true, 'string')
            ->opt('through', 'Letzte einzuschließende Buchungsperiode (JJJJ-MM)', true, 'string')
            ->opt('apply', 'Markierung speichern (sonst nur Vorschau)', false, 'boolean');
    }

    public static function run(Args $args): void
    {
        try {
            App::run();
            $session = App::get('session');
            $client = $args->getOpt('client');
            $row = $session->db?->singleRow(
                'SELECT username db_user, password db_pass, id db_name, host db_host, port db_port
                 FROM macc_clients WHERE id = {client}',
                ['client' => $client]
            );
            if (!$row) {
                throw new RuntimeException('Mandant nicht gefunden.');
            }
            $db = $session->newDBByRow($row);
            try {
                $period = $args->getOpt('through');
                $apply = (bool)$args->getOpt('apply', false);
                $counts = LegacyExport::mark($db, $period, $apply);
                printf(
                    "%s – Mandant %s bis einschließlich %s: %d Belege, %d Positionen.\n",
                    $apply ? 'Markiert' : 'Vorschau (keine Änderung)',
                    $client,
                    $period,
                    $counts['belege'],
                    $counts['positionen']
                );
            } finally {
                $db->close();
            }
        } catch (\Exception $e) {
            fwrite(STDERR, 'Altbestandsmarkierung fehlgeschlagen: ' . $e->getMessage() . PHP_EOL);
            exit(1);
        }
    }
}
