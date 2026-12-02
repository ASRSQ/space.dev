<?php

// Local-only upgrade: backup -> clone -> incremental migration -> row verification -> optional local apply.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, 'Local upgrade stopped: '.get_class($error).'. Backup and preflight databases were retained; inspect local logs.'.PHP_EOL);
    exit(1);
});
$config = config('database.connections.mysql');
if (! $app->environment('local') || ! in_array($config['host'], ['127.0.0.1', 'localhost', '::1'], true)
    || ! empty($config['url']) || ! empty($config['unix_socket'])) {
    throw new RuntimeException('Explicit local loopback MySQL configuration required.');
}
$source = DB::connection('mysql');
$columns = [];
foreach ($source->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
    $table = array_values((array) $row)[0];
    if ($table !== 'migrations') {
        $columns[$table] = $source->getSchemaBuilder()->getColumnListing($table);
    }
}
$fingerprint = static function ($connection) use ($columns): string {
    $hashes = [];
    foreach ($columns as $table => $fields) {
        $rows = [];
        foreach ($connection->table($table)->select($fields)->cursor() as $row) {
            $rows[] = hash('sha256', serialize((array) $row));
        }
        sort($rows);
        $hashes[$table] = hash('sha256', serialize($rows));
    }
    ksort($hashes);

    return hash('sha256', serialize($hashes));
};
$before = $fingerprint($source);
$stamp = date('Ymd_His').'_'.bin2hex(random_bytes(4));
$backup = storage_path('app/private/local-access-before-'.$stamp.'.sql');
$binary = getenv('MYSQL_BIN_DIR') ?: 'C:/laragon/bin/mysql/mysql-8.4.3-winx64/bin';
$environment = getenv();
$environment['MYSQL_PWD'] = $config['password'] ?? '';
$client = ['--protocol=TCP', '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['username'], '--default-character-set=utf8mb4'];
$run = static function (array $command, array $descriptors) use ($environment): void {
    $process = proc_open($command, $descriptors, $pipes, dirname(__DIR__), $environment);
    if (! is_resource($process) || proc_close($process) !== 0) {
        throw new RuntimeException('Local backup/import process failed.');
    }
};
$run([$binary.'/mysqldump.exe', ...$client, '--single-transaction', '--no-tablespaces', '--set-gtid-purged=OFF', '--routines', '--triggers', '--result-file='.$backup, $config['database']], [STDIN, STDOUT, STDERR]);
$clone = 'spacedev_local_access_preflight_'.$stamp;
$source->statement("CREATE DATABASE `$clone` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$run([$binary.'/mysql.exe', ...$client, $clone], [['file', $backup, 'r'], STDOUT, STDERR]);
config(['database.connections.local_access_clone' => array_replace($config, ['database' => $clone])]);
$paths = [
    'database/migrations/2026_10_23_000001_add_organization_access_management.php',
    'database/migrations/2026_11_01_000001_add_task_collaboration.php',
];
$migrate = static function (string $connection) use ($paths): void {
    if (Artisan::call('migrate', ['--database' => $connection, '--path' => $paths, '--force' => true]) !== 0) {
        throw new RuntimeException('Incremental migration failed.');
    }
};
$migrate('local_access_clone');
if (! hash_equals($before, $fingerprint(DB::connection('local_access_clone')))) {
    throw new RuntimeException('Original row values changed in clone. No local source upgrade performed.');
}
$apply = in_array('--apply', $argv, true);
if ($apply) {
    $migrate('mysql');
}
$unchanged = hash_equals($before, $fingerprint($source));
$report = [
    'source_database' => $config['database'], 'preflight_database' => $clone,
    'backup' => basename($backup), 'paths' => $paths, 'applied_to_local_source' => $apply,
    'preflight_original_row_values_preserved' => true, 'local_original_row_values_preserved' => $unchanged,
    'comparison' => 'All original columns of all pre-existing base tables, excluding migration bookkeeping; unordered row multiset hashes.',
    'production_accessed' => false,
];
file_put_contents(dirname(__DIR__).'/docs/local-collaboration-upgrade.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL);
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
exit($unchanged ? 0 : 1);
