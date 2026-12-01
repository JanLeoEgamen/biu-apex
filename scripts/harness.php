<?php

/**
 * Docs/code drift harness. Dependency-free.
 *
 *   php scripts/harness.php          drift checks, then the test suite
 *   php scripts/harness.php --docs   drift checks only (fast)
 *   php scripts/harness.php --hook   Claude Code Stop hook: docs only, exit 2 on drift
 *
 * It proves the docs MENTION what the code contains (as a backticked string).
 * It cannot prove the docs are accurate: that stays a human/agent duty.
 * Every check is listed in docs/harness.md; add both together.
 */
const CODE_DIRS = ['app/', 'routes/', 'database/', 'resources/', 'config/', 'bootstrap/'];
const REQUIRED_DOCS = [
    'README', 'harness', 'architecture', 'api', 'security', 'database',
    'frontend', 'testing', 'known-issues', 'changelog',
    'decisions', 'runbook', 'recipes',
];
// Framework endpoints nobody should have to document by hand.
const INTERNAL_URIS = ['/up', '/storage/{path}'];

$root = dirname(__DIR__);
chdir($root);

$mode = $argv[1] ?? '';
$hook = $mode === '--hook';

// Hook safety: when Claude is already continuing because of this hook, never block again, or it loops forever.
if ($hook) {
    $payload = json_decode((string) stream_get_contents(STDIN), true);
    if (is_array($payload) && ! empty($payload['stop_hook_active'])) {
        exit(0);
    }
}

function doc(string $name): string
{
    $file = "docs/$name.md";

    return is_file($file) ? (string) file_get_contents($file) : '';
}

function mentions(string $doc, string $needle): bool
{
    return str_contains($doc, "`$needle`");
}

$problems = [];

// 6. required docs exist (checked first so the rest can assume they do)
foreach (REQUIRED_DOCS as $name) {
    if (! is_file("docs/$name.md")) {
        $problems[] = "docs/$name.md: file is missing.";
    }
}

// 1. every route `METHOD /uri` is in docs/api.md
$routes = json_decode((string) shell_exec('"'.PHP_BINARY.'" artisan route:list --json 2>&1'), true);
if (! is_array($routes)) {
    $problems[] = 'docs/api.md: could not read `php artisan route:list --json`, so routes were not checked.';
} else {
    $api = doc('api');
    foreach ($routes as $route) {
        $uri = '/'.ltrim($route['uri'], '/');
        if (in_array($uri, INTERNAL_URIS, true) || str_starts_with($uri, '/_')) {
            continue;
        }
        foreach (explode('|', $route['method']) as $method) {
            if ($method !== 'HEAD' && ! mentions($api, "$method $uri")) {
                $problems[] = "docs/api.md: route `$method $uri` is not documented.";
            }
        }
    }
}

// 2. every permission (each quoted word in Role::PERMISSIONS) and the protected role name is in docs/security.md
if (is_file('app/Models/Role.php')) {
    $role = file_get_contents('app/Models/Role.php');
    $names = [];
    if (preg_match('/const PERMISSIONS = \[(.*?)\];/s', $role, $block)) {
        preg_match_all("/'([^']+)'/", $block[1], $m);
        $names = $m[1];
    }
    if (preg_match("/const SUPER_ADMIN = '([^']+)'/", $role, $m)) {
        $names[] = $m[1];
    }
    $security = doc('security');
    foreach ($names as $permission) {
        if (! mentions($security, $permission)) {
            $problems[] = "docs/security.md: permission `$permission` is not documented.";
        }
    }
}

// 3. every created table is in docs/database.md (Spatie names come from config/permission.php)
$spatieTables = [];
if (is_file('config/permission.php')) {
    $config = file_get_contents('config/permission.php');
    if (preg_match("/'table_names'\s*=>\s*\[(.*?)\n\s*\],/s", $config, $block)) {
        preg_match_all("/'(\w+)'\s*=>\s*'(\w+)'/", $block[1], $pairs, PREG_SET_ORDER);
        foreach ($pairs as [, $key, $table]) {
            $spatieTables[$key] = $table;
        }
    }
}
$database = doc('database');
foreach (glob('database/migrations/*.php') as $migration) {
    preg_match_all('/Schema::create\(\s*(?:\'([^\']+)\'|\$tableNames\[\'(\w+)\'\])/', file_get_contents($migration), $m, PREG_SET_ORDER);
    foreach ($m as $hit) {
        $table = $hit[1] !== '' ? $hit[1] : ($spatieTables[$hit[2] ?? ''] ?? null);
        if ($table === null) {
            $problems[] = 'docs/database.md: '.basename($migration).' creates a table whose name could not be resolved.';
        } elseif (! mentions($database, $table)) {
            $problems[] = "docs/database.md: table `$table` is not documented.";
        }
    }
}

// 4. every frontend page module (non-component, non-layout view, plus JS entry files) is in docs/frontend.md
$frontend = doc('frontend');
$pages = array_merge(
    array_filter(
        array_map(fn ($f) => str_replace('\\', '/', $f), recursiveFiles('resources/views')),
        fn ($f) => ! preg_match('#^resources/views/(components|layouts)/#', $f)
    ),
    // Every JS module, in any subfolder (pages/, ui/): a page's script is part of its page module.
    array_map(fn ($f) => str_replace('\\', '/', $f), array_filter(recursiveFiles('resources/js'), fn ($f) => str_ends_with($f, '.js')))
);
foreach ($pages as $page) {
    if (! mentions($frontend, $page)) {
        $problems[] = "docs/frontend.md: page module `$page` is not documented.";
    }
}

// 5. code changed but changelog untouched
$status = shell_exec('git status --porcelain -uall 2>&1');
if (is_string($status) && ! str_starts_with($status, 'fatal')) {
    $changed = [];
    foreach (array_filter(explode("\n", $status)) as $line) {
        $path = trim(substr($line, 3));
        $changed[] = trim(str_contains($path, ' -> ') ? explode(' -> ', $path)[1] : $path, '"');
    }
    $codeChanged = array_filter($changed, function ($p) {
        foreach (CODE_DIRS as $dir) {
            if (str_starts_with($p, $dir)) {
                return true;
            }
        }

        return false;
    });
    if ($codeChanged && ! in_array('docs/changelog.md', $changed, true)) {
        $problems[] = 'docs/changelog.md: code changed ('.reset($codeChanged).($codeChanged > 1 ? ' and others' : '').') but the changelog was not updated.';
    }
}

function recursiveFiles(string $dir): array
{
    $out = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
        $out[] = $file->getPathname();
    }
    sort($out);

    return $out;
}

if ($problems) {
    $out = "Docs are out of sync with the code. Update these before finishing:\n - ".implode("\n - ", $problems)."\n";
    fwrite($hook ? STDERR : STDOUT, $out);
    if ($hook) {
        exit(2);
    }
} else {
    echo "Drift checks: OK\n";
}

if ($hook || $mode === '--docs') {
    exit($problems ? 1 : 0);
}

// Tests run even when drift was found, so one run shows everything that is red.
echo "\nRunning tests...\n";
passthru('"'.PHP_BINARY.'" artisan test', $testExit);

exit($problems || $testExit ? 1 : 0);
