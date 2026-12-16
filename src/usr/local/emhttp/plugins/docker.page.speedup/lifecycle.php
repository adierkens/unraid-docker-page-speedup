<?php
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__.'/webgui_speedup.php';
require_once __DIR__.'/ca_home.php';

// Relative path, enabled value, original SHA-256, patched SHA-256.
const TARGETS = [
    'TEMPLATE_CACHE' => ['dynamix.docker.manager/include/DockerClient.php', '1',
        'df6bda14817a2b1cd52cee4d7cf14a0e69272bef1be6aea73a692cce251a5826',
        '452db30260b597826d7c53769a6b75a3b35ade66713d78b7e17748ee46ce45d0'],
    'STATS_INTERVAL' => ['dynamix.docker.manager/nchan/docker_load', null,
        '5092a17ddfdccfda8fdb78626a16ce857695170983d93aee0bdb6935bef2a3bf', null],
    'NCHAN_BATCH' => ['dynamix/include/DefaultPageLayout.php', '3',
        '8267cb23acf4af1204ff0525757a32d9129d8712d26d20f1f08ecedd14013bb4',
        '1df8f3587b9ef416b751794945eca1e3f697f4eb92c2974dd8493547fb63cfec'],
    'DOCKER_SPINNER' => ['dynamix.docker.manager/DockerContainers.page', '1',
        'f87cda51ab7241f16721bfcdcf946d6de74906323ca810f8023c15789d4592f1',
        'ee4cb226f44d95673f61e90820b2ae8dbf7130059c4e9c5caeb5565d2a3daac1'],
    'CA_HOME' => ['community.applications/include/exec.php', '1',
        '5c3997d8564018970c71b2451ed835c9c387d0970c7eb6c0a811167bad25f04d',
        'ab2239f8b4e5d1f28912b5b0c3a9fc88ba8d2ad20dad8532f1e2350e6940622e'],
];
const CA_HELPERS_SHA256 = '130ae1a2f9a9ed1496c540d70b72131c915ce319463c6b5f72f4895745ed9e4d';

function requireOk($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}

function readSource($path) {
    clearstatcache(true, $path);
    requireOk(!is_link($path) && is_file($path), "Expected a regular file: $path");
    $data = file_get_contents($path);
    requireOk($data !== false && $data !== '', "Cannot read $path");
    return $data;
}

function stageSource($path, $data) {
    $tmp = dirname($path).'/.dps-'.bin2hex(random_bytes(12));
    $fp = fopen($tmp, 'xb');
    requireOk($fp, "Cannot stage $path");
    register_shutdown_function(static function () use ($tmp) {
        if (file_exists($tmp)) unlink($tmp);
    });
    $written = fwrite($fp, $data);
    $mode = fileperms($path);
    requireOk(fclose($fp) && $written === strlen($data) && $mode !== false
        && chmod($tmp, $mode & 0777), "Staging failed: $path");
    return $tmp;
}

function runPhp(array $args) {
    $cmd = array_merge([PHP_BINARY, '-d', 'short_open_tag=1'], $args);
    exec(implode(' ', array_map('escapeshellarg', $cmd)).' 2>&1', $lines, $rc);
    requireOk($rc === 0, implode(' ', $lines) ?: "PHP command failed ($rc)");
}

function isPatched($key, $live) {
    [, , $stockHash, $patchedHash] = TARGETS[$key];
    if ($key !== 'STATS_INTERVAL') return hash('sha256', $live) === $patchedHash;
    // Only the busy interval can vary. Keep the idle sleep and all other bytes pinned.
    $stock = preg_replace('/sleep\((?:[2-9]|[1-5][0-9]|60)\);(?=\s*}\s*}\s*\z)/', 'sleep(1);', $live);
    return $stock !== $live && hash('sha256', $stock) === $stockHash;
}

function patchSource($key, $path, $base, $value) {
    if ($key === 'CA_HOME') {
        requireOk(PHP_VERSION_ID >= 80100, 'Apps Home requires PHP 8.1 or newer');
        requireOk(hash('sha256', readSource(dirname($path).'/helpers.php')) === CA_HELPERS_SHA256,
            'Unsupported Community Applications helpers.php');
    }
    if ($key === 'TEMPLATE_CACHE') {
        $copy = stageSource($path, $base);
        runPhp([__DIR__.'/dockerclient_speedup.php', $copy]);
        return readSource($copy);
    }
    return match ($key) {
        'STATS_INTERVAL' => str_replace('sleep(1);', "sleep($value);", $base),
        'NCHAN_BATCH' => layoutSource($base),
        'DOCKER_SPINNER' => panelSource($base),
        'CA_HOME' => homeSource($base),
    };
}

function prepareChange($root, $key, $value) {
    [$relative, $on, $stockHash] = TARGETS[$key];
    $path = "$root/$relative";
    if ($key === 'STATS_INTERVAL') {
        requireOk(is_string($value) && preg_match('/^([1-9]|[1-5][0-9]|60)$/D', $value), 'Invalid stats interval');
        $enabled = $value !== '1';
    } else {
        requireOk($value === '0' || $value === $on, "Invalid setting: $key");
        $enabled = $value === $on;
    }

    $backup = $path.'.dpspeedup.orig';
    $saved = file_exists($backup) || is_link($backup);
    if (!$saved && !$enabled && !file_exists($path)) return null;
    $live = readSource($path);
    if (!$saved) {
        requireOk(!isPatched($key, $live), "Missing original backup: $backup");
        if (!$enabled) return null;
    }
    $base = $saved ? readSource($backup) : $live;
    requireOk(hash('sha256', $base) === $stockHash, 'Unsupported original: '.($saved ? $backup : $path));
    requireOk($live === $base || isPatched($key, $live), "External change; keeping $path and backup");
    if ($key === 'TEMPLATE_CACHE' && $enabled && $live !== $base) return null;
    $next = $enabled ? patchSource($key, $path, $base, $value) : $base;
    requireOk(!$enabled || isPatched($key, $next), "Unexpected patch output: $path");
    if ($live === $next && $enabled) return null;
    $candidate = stageSource($path, $next);
    runPhp(['-l', $candidate]);
    return compact('path', 'backup', 'saved', 'base', 'live', 'next', 'candidate', 'enabled');
}

function installChange($change) {
    $path = $change['path'];
    $backup = $change['backup'];
    requireOk(readSource($path) === $change['live'] && readSource($change['candidate']) === $change['next'],
        "Concurrent edit: $path");
    if (!$change['saved']) {
        // A hard link creates the backup without overwriting a concurrent install.
        $copy = stageSource($path, $change['base']);
        requireOk(link($copy, $backup), "Cannot save original: $backup");
    }
    requireOk(readSource($backup) === $change['base'] && readSource($path) === $change['live']
        && rename($change['candidate'], $path), "Concurrent edit or replace failed: $path");
}

function retireBackup($change) {
    $backup = $change['backup'];
    requireOk(readSource($change['path']) === $change['base'] && readSource($backup) === $change['base']
        && unlink($backup), "Cannot retire backup: $backup");
}

function applyChanges($changes) {
    $installed = [];
    try {
        foreach ($changes as $change) {
            installChange($change);
            $installed[] = $change;
            requireOk(readSource($change['path']) === $change['next'], "Verification failed: ".$change['path']);
        }
    } catch (RuntimeException $failure) {
        $errors = [$failure->getMessage()];
        foreach (array_reverse($installed) as $change) {
            $path = $change['path'];
            try {
                $copy = stageSource($path, $change['live']);
                requireOk(readSource($path) === $change['next'] && rename($copy, $path)
                    && readSource($path) === $change['live'], "Manual recovery required: $path");
                if (!$change['saved']) retireBackup($change);
            } catch (RuntimeException $rollback) {
                $errors[] = $rollback->getMessage();
            }
        }
        throw new RuntimeException(implode('; ', $errors));
    }
    foreach ($changes as $change) {
        if (!$change['enabled']) retireBackup($change);
    }
}

function reconcile($root, $remove, $cfg) {
    $cfg = $remove ? ['STATS_INTERVAL'=>'1'] : $cfg + ['TEMPLATE_CACHE'=>'1', 'STATS_INTERVAL'=>'5'];
    $changes = [];
    foreach (TARGETS as $key => $_) {
        $change = prepareChange($root, $key, $cfg[$key] ?? '0');
        if ($change) $changes[] = $change;
    }
    applyChanges($changes);
}

if (realpath($argv[0]) === __FILE__) {
    openlog('docker-page-speedup', LOG_PID, LOG_USER);
    try {
        $lock = fopen(__FILE__, 'r');
        requireOk($lock && flock($lock, LOCK_EX), 'Cannot lock patcher');
        requireOk(in_array($argv[1] ?? '', ['apply','remove'], true), 'Expected apply or remove');
        $remove = $argv[1] === 'remove';
        $cfg = $remove ? [] : parse_ini_file('/boot/config/plugins/docker.page.speedup/docker.page.speedup.cfg', false, INI_SCANNER_RAW);
        requireOk(is_array($cfg), 'Cannot load settings');
        reconcile('/usr/local/emhttp/plugins', $remove, $cfg);
    } catch (RuntimeException $e) {
        fwrite(STDERR, $e->getMessage()."\n");
        syslog(LOG_ERR, $e->getMessage());
        exit(1);
    }
}
