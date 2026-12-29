<?php

namespace App\Domain\Updates;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Database copy taken just before an update, written in PHP so it also works on
 * shared hosting without mysqldump. One SQL statement per line, gzip-compressed.
 * Only MySQL/MariaDB (and SQLite files) are supported, like the rest of FB Ecom Solution IT.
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
        // M-20: dump inside one transaction so concurrent orders cannot tear the backup
        // (InnoDB repeatable-read snapshot), check every write, and record per-table row
        // counts in a trailer comment the restore verifies (see restore()).
        $counts = [];
        try {
            $connection->transaction(function () use ($connection, $gz, &$counts): void {
                $this->write($gz, "SET FOREIGN_KEY_CHECKS=0;\n");
                foreach ($this->tables() as $table) {
                    $create = (array) $connection->selectOne('SHOW CREATE TABLE `'.$table.'`');
                    $this->write($gz, 'DROP TABLE IF EXISTS `'.$table."`;\n".preg_replace('/\s*\n\s*/', ' ', (string) array_values($create)[1]).";\n");
                    $countRow = (array) ($connection->selectOne('SELECT COUNT(*) AS c FROM `'.$table.'`') ?? []);
                    $counts[$table] = (int) ($countRow['c'] ?? 0);

                    $batch = [];
                    foreach ($connection->cursor('SELECT * FROM `'.$table.'`') as $record) {
                        $batch[] = '('.implode(',', array_map([$this, 'literal'], (array) $record)).')';
                        if (count($batch) === 200) {
                            $this->write($gz, 'INSERT INTO `'.$table.'` VALUES '.implode(',', $batch).";\n");
                            $batch = [];
                        }
                    }
                    if ($batch) {
                        $this->write($gz, 'INSERT INTO `'.$table.'` VALUES '.implode(',', $batch).";\n");
                    }
                }
                $this->write($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
                $this->write($gz, '-- backup-row-counts: '.json_encode($counts, JSON_UNESCAPED_SLASHES)."\n");
            });
        } catch (RuntimeException $e) {
            @gzclose($gz);
            @unlink($file);

            throw $e;
        }
        if (! gzclose($gz)) {
            @unlink($file);

            throw new RuntimeException('Could not finish writing '.$file.' (disk full?). The backup is incomplete and was removed.');
        }
    }

    /** gzwrite that fails loudly instead of silently truncating the backup. */
    private function write(mixed $gz, string $line): void
    {
        if (gzwrite($gz, $line) === false) {
            throw new RuntimeException('Could not write to the backup file.');
        }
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

        // H-8: validate the backup FIRST — stream the whole file and only drop a table
        // once the backup is known to exist, be readable, be complete (trailing
        // SET FOREIGN_KEY_CHECKS=1;) and carry row counts. A corrupt backup used to
        // destroy the database before it was even opened.
        $expectedCounts = $this->validate($file);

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

        // M-20: verify the restore actually brought every row back.
        if ($expectedCounts !== null) {
            $bad = [];
            foreach ($expectedCounts as $table => $expected) {
                $row = (array) ($connection->selectOne('SELECT COUNT(*) AS c FROM `'.$table.'`') ?? []);
                $actual = (int) ($row['c'] ?? -1);
                if ($actual !== (int) $expected) {
                    $bad[] = $table.' (expected '.$expected.', got '.$actual.')';
                }
            }
            if ($bad !== []) {
                throw new RuntimeException('Restore finished but row counts do not match the backup: '.implode(', ', $bad).'. The database may be incomplete — check it before going live.');
            }
        }
    }

    /**
     * Stream the backup once without changing anything: first line must be the
     * FOREIGN_KEY_CHECKS=0 header, the stream must end with FOREIGN_KEY_CHECKS=1
     * (a truncated file does not), and the row-counts trailer is returned when present
     * (older backups without one return null and skip the count check).
     *
     * @return array<string, int>|null
     */
    private function validate(string $file): ?array
    {
        if (! is_file($file) || ! is_readable($file)) {
            throw new RuntimeException('Backup file missing: '.$file);
        }
        $gz = gzopen($file, 'rb');
        if (! $gz) {
            throw new RuntimeException('Backup file missing: '.$file);
        }
        $first = true;
        $sawClose = false;
        $counts = null;
        while (($line = gzgets($gz)) !== false) {
            $line = trim($line);
            if ($first) {
                if ($line !== 'SET FOREIGN_KEY_CHECKS=0;') {
                    gzclose($gz);

                    throw new RuntimeException('Backup file is not a valid FB Ecom Solution IT database backup (bad header). Nothing was changed.');
                }
                $first = false;
            }
            if ($line === 'SET FOREIGN_KEY_CHECKS=1;') {
                $sawClose = true;
            }
            if (str_starts_with($line, '-- backup-row-counts: ')) {
                $decoded = json_decode(substr($line, 22), true);
                $counts = is_array($decoded) ? array_map('intval', $decoded) : null;
            }
        }
        gzclose($gz);
        if ($first) {
            throw new RuntimeException('Backup file is empty. Nothing was changed.');
        }
        if (! $sawClose) {
            throw new RuntimeException('Backup file looks truncated (missing SET FOREIGN_KEY_CHECKS=1;). Nothing was changed.');
        }

        return $counts;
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
