<?php

namespace App\Services\System;

use App\Models\BackupHistory;
use App\Services\AuditLogger;
use App\Services\SettingStore;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Backup dan restore MySQL/MariaDB murni PHP, sehingga tidak bergantung pada mysqldump di PATH Windows.
 * Berkas: SQL ter-gzip dengan tanda tangan HMAC. Restore hanya menerima berkas buatan instalasi ini (APP_KEY sama).
 */
class BackupService
{
    private const SKIP_DATA = ['cache', 'cache_locks', 'sessions', 'jobs', 'failed_jobs'];

    /** Tidak ditimpa saat restore, supaya lisensi dan jejak audit tidak dapat dimundurkan. */
    private const KEEP_ON_RESTORE = ['licenses', 'audit_logs', 'backup_histories'];

    /** Titik koma membuat berkas tetap dapat diimpor langsung lewat klien mysql. */
    private const SEPARATOR = ";\n-- >8 --\n";

    public function dir(): string
    {
        File::ensureDirectoryExists($dir = storage_path('app/private/backups'));

        return $dir;
    }

    public function create(string $type = 'manual'): BackupHistory
    {
        @set_time_limit(0);
        $name = 'backup-'.now()->format('Ymd-His').'-'.$type.'-'.bin2hex(random_bytes(3)).'.sql.gz';
        $path = $this->dir().'/'.$name;
        $row = new BackupHistory(['filename' => $name, 'type' => $type, 'created_by' => Auth::id()]);
        try {
            $this->dump($path);
            $row->fill(['status' => 'success', 'size' => filesize($path), 'checksum' => hash_file('sha256', $path)])->save();
            File::put($path.'.sig', $this->signature($path));
        } catch (Throwable $e) {
            File::delete($path);
            $row->fill(['status' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 900)])->save();
            throw $e;
        }
        AuditLogger::log('backup.created', $row, [], ['filename' => $name, 'size' => $row->size]);
        $this->prune();

        return $row;
    }

    public function restore(BackupHistory $backup): void
    {
        @set_time_limit(0);
        $path = $this->path($backup);
        if (! File::exists($path.'.sig') || ! hash_equals($this->signature($path), trim(File::get($path.'.sig')))) {
            throw new RuntimeException('Tanda tangan berkas backup tidak cocok. Restore dibatalkan.');
        }
        $this->create('pre_restore');

        $pdo = DB::connection()->getPdo();
        $gz = gzopen($path, 'rb');
        $buffer = '';
        $run = function (string $sql) use ($pdo) {
            $sql = trim($sql);
            if ($sql === '' || (preg_match('/^(?:DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO) `([^`]+)`/', $sql, $m) && in_array($m[1], self::KEEP_ON_RESTORE, true))) {
                return;
            }
            $pdo->exec($sql);
        };
        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            while (! gzeof($gz)) {
                $buffer .= gzread($gz, 1 << 20);
                while (($p = strpos($buffer, self::SEPARATOR)) !== false) {
                    $run(substr($buffer, 0, $p));
                    $buffer = substr($buffer, $p + strlen(self::SEPARATOR));
                }
            }
            $run($buffer);
        } finally {
            gzclose($gz);
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }
        app(SettingStore::class)->forget();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        BackupHistory::create(['filename' => $backup->filename, 'type' => 'restore', 'status' => 'success', 'size' => $backup->size, 'checksum' => $backup->checksum]);
        AuditLogger::log('backup.restored', $backup, [], ['filename' => $backup->filename]);
    }

    public function path(BackupHistory $backup): string
    {
        $path = $this->dir().'/'.basename($backup->filename);
        if (! File::exists($path)) {
            throw new RuntimeException('Berkas backup sudah tidak ada di server.');
        }

        return $path;
    }

    private function dump(string $path): void
    {
        $pdo = DB::connection()->getPdo();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            throw new RuntimeException('Backup hanya mendukung MySQL/MariaDB.');
        }
        $gz = gzopen($path, 'wb6') ?: throw new RuntimeException('Folder backup tidak dapat ditulisi.');
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $started = ! $pdo->inTransaction() && $pdo->beginTransaction();
        gzwrite($gz, 'SET FOREIGN_KEY_CHECKS=0'.self::SEPARATOR);
        try {
            foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
                $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
                gzwrite($gz, "DROP TABLE IF EXISTS `$table`".self::SEPARATOR.$create.self::SEPARATOR);
                if (in_array($table, self::SKIP_DATA, true)) {
                    continue;
                }
                $rows = $pdo->query("SELECT * FROM `$table`");
                $batch = [];
                $columns = null;
                $flush = function () use (&$batch, &$columns, $gz, $table) {
                    if ($batch) {
                        gzwrite($gz, "INSERT INTO `$table` ($columns) VALUES\n".implode(",\n", $batch).self::SEPARATOR);
                        $batch = [];
                    }
                };
                while ($r = $rows->fetch(PDO::FETCH_ASSOC)) {
                    $columns ??= '`'.implode('`,`', array_keys($r)).'`';
                    $batch[] = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? $v : $pdo->quote((string) $v)), $r)).')';
                    if (count($batch) >= 200) {
                        $flush();
                    }
                }
                $flush();
            }
        } finally {
            if ($started) {
                $pdo->commit();
            }
            gzclose($gz);
        }
    }

    private function signature(string $path): string
    {
        return hash_hmac_file('sha256', $path, 'backup|'.config('app.key'));
    }

    private function prune(): void
    {
        $keep = (int) setting('security.retention_backup');
        BackupHistory::where('type', '!=', 'restore')->where('status', 'success')->latest('id')->skip($keep)->take(500)->get()->each(function ($b) {
            File::delete([$this->dir().'/'.basename($b->filename), $this->dir().'/'.basename($b->filename).'.sig']);
            $b->delete();
        });
    }
}
