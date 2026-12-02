<?php

// Dedicated temporary LOCAL server only. Never reads application/production data.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, 'Isolated task validation failed: '.get_class($error).PHP_EOL);
    exit(1);
});

$port = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT);
if (! $app->environment('local') || ! $port || $port < 1025 || $port > 65535 || $port === 3306) {
    throw new RuntimeException('Supply the nonstandard port of a disposable loopback-only MySQL server.');
}
$config = config('database.connections.mysql');
$config = array_replace($config, [
    'host' => '127.0.0.1', 'port' => $port, 'database' => 'mysql',
    'username' => 'root', 'password' => '', 'url' => null, 'unix_socket' => '',
]);
config(['database.connections.task_validation' => $config]);
$connection = DB::connection('task_validation');
$version = $connection->selectOne('SELECT VERSION() AS version')->version;
$database = 'spacedev_editor_validation_'.date('Ymd_His').'_'.bin2hex(random_bytes(4));
$connection->statement("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
DB::purge('task_validation');
config(['database.connections.task_validation.database' => $database, 'database.default' => 'task_validation']);
DB::setDefaultConnection('task_validation');
if (DB::selectOne('SELECT DATABASE() AS db')->db !== $database) {
    throw new RuntimeException('Isolation guard failed.');
}
if (Artisan::call('migrate', ['--database' => 'task_validation', '--force' => true]) !== 0) {
    throw new RuntimeException('Incremental installation failed.');
}
$environment = getenv();
foreach ([
    'EDITOR_MYSQL_VALIDATION' => '1', 'EDITOR_MYSQL_DATABASE' => $database,
    'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_URL' => '',
    'DB_DATABASE' => $database, 'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) $port,
    'DB_USERNAME' => 'root', 'DB_PASSWORD' => '', 'DB_SOCKET' => '',
    'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
] as $key => $value) {
    $environment[$key] = $value;
}
$process = proc_open([
    PHP_BINARY, 'vendor/phpunit/phpunit/phpunit',
    'tests/Feature/AccessManagementTest.php', 'tests/Feature/MySqlEditorValidationTest.php',
    '--log-junit', 'storage/app/private/task-collaboration-mysql-results.xml',
], [STDIN, STDOUT, STDERR], $pipes, dirname(__DIR__), $environment);
if (! is_resource($process)) {
    throw new RuntimeException('Unable to start tests.');
}
$exitCode = proc_close($process);
$rows = 0;
foreach (DB::select('SHOW TABLES') as $row) {
    $table = array_values((array) $row)[0];
    if ($table !== 'migrations') {
        $rows += DB::table($table)->count();
    }
}
$report = [
    'php' => PHP_VERSION, 'mysql' => $version, 'database' => $database,
    'host' => '127.0.0.1', 'port' => $port, 'phpunit_exit_code' => $exitCode,
    'remaining_application_rows' => $rows,
    'collaboration_migration_applied' => DB::table('migrations')->where('migration', '2026_11_01_000001_add_task_collaboration')->exists(),
    'production_accessed' => false, 'existing_local_database_accessed' => false,
    'mysql57_executed' => str_starts_with($version, '5.7.'),
];
file_put_contents(dirname(__DIR__).'/docs/task-collaboration-mysql-validation.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL);
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
exit($exitCode === 0 && $rows === 0 ? 0 : 1);
