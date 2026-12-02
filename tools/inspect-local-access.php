<?php

// Read-only LOCAL inventory. No user names, email addresses, passwords or tokens are exported.
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$config = config('database.connections.mysql');
if (! $app->environment('local') || ! in_array($config['host'], ['127.0.0.1', 'localhost', '::1'], true)
    || ! empty($config['url']) || ! empty($config['unix_socket'])) {
    fwrite(STDERR, "Inventory requires an explicit local loopback MySQL connection.\n");
    exit(1);
}
$report = ['environment' => 'local', 'production_accessed' => false,
    'resources' => array_values(Filament::getPanel('admin')->getResources())];
try {
    $db = DB::connection('mysql');
    $report['server'] = $db->selectOne('SELECT VERSION() AS version')->version;
    $report['database'] = $db->getDatabaseName();
    foreach (['users', 'roles', 'projects', 'organizations', 'teams', 'project_memberships', 'task_collaborators'] as $table) {
        $report['tables'][$table] = Schema::connection('mysql')->hasTable($table) ? $db->table($table)->count() : null;
    }
    if (($report['tables']['roles'] ?? null) !== null && ($report['tables']['users'] ?? null) !== null) {
        $report['accounts_by_role_and_status'] = $db->table('users')->leftJoin('roles', 'roles.id', '=', 'users.role_id')
            ->select('roles.slug', 'users.status')->selectRaw('COUNT(*) AS total')->groupBy('roles.slug', 'users.status')->get()->all();
        $admin = User::where('status', 'active')->whereHas('role', fn ($q) => $q->whereIn('slug', ['admin', 'super-admin']))->first();
        if ($admin) {
            auth()->setUser($admin); // Request-only identity; no login, session or account write.
            foreach (Filament::getPanel('admin')->getResources() as $resource) {
                $report['active_local_admin_navigation'][$resource] = [
                    'allowed' => $resource::canViewAny(), 'group' => $resource::getNavigationGroup(),
                ];
            }
        }
    }
    $report['connection'] = 'available';
} catch (QueryException $error) {
    $report['connection'] = 'unavailable';
    $report['driver_code'] = $error->errorInfo[1] ?? null;
}
file_put_contents(dirname(__DIR__).'/docs/local-access-inventory.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL);
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
