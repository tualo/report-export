<?php

namespace Tualo\Office\ReportExport\Commandline;

use Tualo\Office\Basic\CommandLineInstallSQL;
use Tualo\Office\Basic\ICommandline;

class Install extends CommandLineInstallSQL implements ICommandline
{
    public static $shortName = 'report-export';
    public static $files = ['export_datei' => 'Buchhaltungsexporte einrichten'];

    public static function getDir(): string
    {
        return dirname(__DIR__);
    }

    public static function exitOnError(): bool
    {
        return true;
    }
}
