<?php

namespace App\Domain\Updates;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Database copy taken just before an update, written in PHP so it also works on
 * shared hosting without mysqldump. One SQL statement per line, gzip-compressed.
 * Only MySQL/MariaDB (and SQLite files) are supported, like the rest of E-Commerce Kit.
 */
class DatabaseBackup
{
    /** @param list<string>|null $only limit to these tables (tests); null = every table */
    public function __construct(private ?array $only = null) {}

    /** @return list<string> */
    private function tables(): array
    {
        $tables = array_map(fn ($row) => (string) array_values((array) $row)[0], DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"));

        return $this->only === null ? $tables : array_values(array_intersect($tables, $this->only));
    }

    public function dump(string $file): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if ($driver === 'sqlite') {
            $db = (string) $connection->getConfig('database');
            if ($db !== ':memory:' && ! copy($db, $file)) {
                throw new RuntimeException('Could not copy the SQLite database.');
            }

            return;
        }
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Database backups support MySQL/MariaDB only.');
        }

        $gz = gzopen($file, 'wb6');
        if (! $gz) {
            throw new RuntimeException('Could not write '.$file);
        }
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=0;\n");
        foreach ($this->tables() as $table) {
            $create = (array) $connection->selectOne('SHOW CREATE TABLE `'.$table.'`');
            gzwrite($gz, 'DROP TABLE IF EXISTS `'.$table."`;\n".preg_replace('/\s*\n\s*/', ' ', (string) array_values($create)[1]).";\n");

            $batch = [];
            foreach ($connection->cursor('SELECT * FROM `'.$table.'`') as $record) {
                $batch[] = '('.implode(',', array_map([$this, 'literal'], (array) $record)).')';
                if (count($batch) === 200) {
                    gzwrite($gz, 'INSERT INTO `'.$table.'` VALUES '.implode(',', $batch).";\n");
                    $batch = [];
                }
            }
            if ($batch) {
                gzwrite($gz, 'INSERT INTO `'.$table.'` VALUES '.implode(',', $batch).";\n");
            }
        }
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
        gzclose($gz);
    }

    public function restore(string $file): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() === 'sqlite') {
            $db = (string) $connection->getConfig('database');
            if ($db !== ':memory:' && is_file($file)) {
                $connection->disconnect();
                copy($file, $db);
            }

            return;
        }

        // Tables created by the failed update would otherwise stay behind.
        $connection->statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ($this->tables() as $table) {
            $connection->statement('DROP TABLE IF EXISTS `'.$table.'`');
        }

        $gz = gzopen($file, 'rb');
        if (! $gz) {
            throw new RuntimeException('Backup file missing: '.$file);
        }
        while (($line = gzgets($gz)) !== false) {
            $line = trim($line);
            if ($line !== '') {
                $connection->unprepared($line);
            }
        }
        gzclose($gz);
        $connection->statement('SET FOREIGN_KEY_CHECKS=1');
    }

    /** A value as a one-line SQL literal (newlines escaped, so each statement stays on one line). */
    private function literal(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return "'".strtr((string) $value, ['\\' => '\\\\', "\0" => '\\0', "\n" => '\\n', "\r" => '\\r', "'" => "\\'", "\x1a" => '\\Z'])."'";
    }
}
