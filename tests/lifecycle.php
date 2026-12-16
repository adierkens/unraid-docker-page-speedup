<?php
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/package.php';
$fixtures = getenv('DPS_FIXTURES');
check($fixtures && is_dir($fixtures), 'Set DPS_FIXTURES to the directory of matching originals');
$dir = sys_get_temp_dir().'/dps-'.bin2hex(random_bytes(12));
check(mkdir($dir, 0700), 'Cannot create test directory');
register_shutdown_function(static function () use ($dir) {
    $files = new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS);
    foreach (new RecursiveIteratorIterator($files, RecursiveIteratorIterator::CHILD_FIRST) as $file) {
        if ($file->isDir() && !$file->isLink()) rmdir($file);
        else unlink($file);
    }
    rmdir($dir);
});
foreach (packageFiles() as $name => $body) file_put_contents("$dir/$name", $body);
require "$dir/lifecycle.php";

function refused($action, $expected) {
    try {
        $action();
    } catch (RuntimeException $e) {
        check(str_contains($e->getMessage(), $expected), $e->getMessage());
        return;
    }
    throw new RuntimeException("Expected refusal: $expected");
}

$dc = "$dir/dynamix.docker.manager/include/DockerClient.php";
$stats = "$dir/dynamix.docker.manager/nchan/docker_load";
$layout = "$dir/dynamix/include/DefaultPageLayout.php";
$panel = "$dir/dynamix.docker.manager/DockerContainers.page";
$ca = "$dir/community.applications/include/exec.php";
$helpers = dirname($ca).'/helpers.php';
$originals = [
    $dc=>'DockerClient.original.php', $stats=>'docker_load.original', $layout=>'layout.original',
    $panel=>'DockerContainers.original', $ca=>'ca-exec.original', $helpers=>'ca-helpers.original',
];
foreach ($originals as $file => $name) {
    if (!is_dir(dirname($file))) mkdir(dirname($file), 0700, true);
    check(copy("$fixtures/$name", $file), "Missing $name");
}
chmod($stats, 0755);
$cfg = parse_ini_file("$dir/default.cfg", false, INI_SCANNER_RAW);
$legacy = ['TEMPLATE_CACHE'=>'1', 'STATS_INTERVAL'=>'5'];
$all = $legacy + ['NCHAN_BATCH'=>'3', 'DOCKER_SPINNER'=>'1', 'CA_HOME'=>'1'];
$hashes = [
    $dc=>'452db30260b597826d7c53769a6b75a3b35ade66713d78b7e17748ee46ce45d0',
    $stats=>'3b76a79e9400426f378be309d0d51b771d5e137e73fde4dd8adc88bcce4845a6',
    $layout=>'1df8f3587b9ef416b751794945eca1e3f697f4eb92c2974dd8493547fb63cfec',
    $panel=>'ee4cb226f44d95673f61e90820b2ae8dbf7130059c4e9c5caeb5565d2a3daac1',
    $ca=>'ab2239f8b4e5d1f28912b5b0c3a9fc88ba8d2ad20dad8532f1e2350e6940622e',
];

reconcile($dir, false, $cfg);
foreach ([$layout, $panel, $ca, $helpers] as $path) {
    check(!file_exists("$path.dpspeedup.orig") && readSource($path) === readSource("$fixtures/".$originals[$path]),
        "Default changed $path");
}
foreach ([$dc, $stats] as $path) check(hash_file('sha256', $path) === $hashes[$path], "Default: $path");
check(is_executable($stats), 'Lost executable bit');
reconcile($dir, true, []);

// Existing installations have the two original backups and only two settings.
foreach ([$dc, $stats] as $path) copy($path, "$path.dpspeedup.orig");
copy("$fixtures/DockerClient.test.php", $dc);
file_put_contents($stats, str_replace('sleep(1);', 'sleep(5);', readSource($stats)));
$legacyInodes = [fileinode($dc), fileinode($stats)];
reconcile($dir, false, $legacy);
foreach ([$layout, $panel, $ca] as $path) check(!file_exists("$path.dpspeedup.orig"), 'Implicit opt-in');

$helperSource = readSource($helpers);
file_put_contents($helpers, $helperSource.' ');
refused(fn() => reconcile($dir, false, $all), 'Unsupported Community Applications helpers');
check(!file_exists("$layout.dpspeedup.orig") && !file_exists("$panel.dpspeedup.orig"), 'Partial apply');
file_put_contents($helpers, $helperSource);
file_put_contents($ca, readSource($ca).' ');
refused(fn() => reconcile($dir, false, $all), 'Unsupported original');
check(!file_exists("$ca.dpspeedup.orig"), 'Adopted unknown Apps code');
copy("$fixtures/ca-exec.original", $ca);
$changes = [prepareChange($dir, 'NCHAN_BATCH', '3'), prepareChange($dir, 'DOCKER_SPINNER', '1')];
$external = readSource($panel).' ';
file_put_contents($panel, $external);
refused(fn() => applyChanges($changes), 'Concurrent edit');
check(readSource($panel) === $external && !file_exists("$panel.dpspeedup.orig")
    && readSource($layout) === readSource("$fixtures/layout.original") && !file_exists("$layout.dpspeedup.orig"),
    'Late edit must roll back the earlier layout change');
copy("$fixtures/DockerContainers.original", $panel);
foreach (['NCHAN_BATCH'=>'1', 'DOCKER_SPINNER'=>'2', 'CA_HOME'=>'3', 'STATS_INTERVAL'=>'5x'] as $key => $value) {
    refused(fn() => reconcile($dir, false, [$key=>$value] + $all), 'Invalid');
}
reconcile($dir, false, $all);
check($legacyInodes === [fileinode($dc), fileinode($stats)], 'Upgrade replaced existing Docker files');
$inodes = array_map('fileinode', array_keys($hashes));
reconcile($dir, false, $all);
check($inodes === array_map('fileinode', array_keys($hashes)), 'Reapply replaced a file');
foreach ($hashes as $path => $digest) {
    check(hash_file('sha256', $path) === $digest, "Patched digest: $path");
    check(readSource("$path.dpspeedup.orig") === readSource("$fixtures/".$originals[$path]), "Backup: $path");
}
check(readSource($helpers) === $helperSource && !file_exists("$helpers.dpspeedup.orig"), 'Changed CA helpers');
check(!file_exists(dirname($ca).'/../Apps.page'), 'Unexpected Apps page');

$docroot = '/root';
$procLayout = $footerLayout = readSource($layout);
require __DIR__.'/workers.php';
require __DIR__.'/footer.php';
passthru('node '.escapeshellarg(__DIR__.'/panel.js').' '.escapeshellarg($panel), $rc);
check($rc === 0, 'Docker overlay test failed');
require __DIR__.'/home.php';

foreach ([$layout, $panel, $ca, $stats, $dc] as $path) {
    $good = readSource($path);
    $backup = "$path.dpspeedup.orig";
    $pristine = readSource($backup);
    file_put_contents($path, $good.' ');
    refused(fn() => reconcile($dir, false, $all), 'External change');
    refused(fn() => reconcile($dir, true, []), 'External change');
    check(readSource($path) === $good.' ' && readSource($backup) === $pristine, 'Overwrote external change');
    file_put_contents($path, $good);
    file_put_contents($backup, $pristine.' ');
    refused(fn() => reconcile($dir, true, []), 'Unsupported original');
    unlink($backup);
    refused(fn() => reconcile($dir, false, $all), 'Missing original');
    refused(fn() => reconcile($dir, true, []), 'Missing original');
    symlink($path, $backup);
    refused(fn() => reconcile($dir, true, []), 'regular file');
    unlink($backup);
    file_put_contents($backup, $pristine);
}
reconcile($dir, false, ['CA_HOME'=>'0', 'STATS_INTERVAL'=>'10'] + $all);
check(!file_exists("$ca.dpspeedup.orig") && readSource($ca) === readSource("$fixtures/ca-exec.original")
    && hash_file('sha256', $layout) === $hashes[$layout] && hash_file('sha256', $panel) === $hashes[$panel],
    'Independent Apps restore');
check(substr_count(readSource($stats), 'sleep(10);') === 2, 'Changing interval changed idle behavior');
reconcile($dir, false, ['STATS_INTERVAL'=>'1'] + $all);
check(!file_exists("$stats.dpspeedup.orig") && readSource($stats) === readSource("$fixtures/docker_load.original"),
    'Restore stock interval');
reconcile($dir, false, $all);
reconcile($dir, true, []);
reconcile($dir, true, []);
foreach ($originals as $file => $name) {
    check(readSource($file) === readSource("$fixtures/$name") && !file_exists("$file.dpspeedup.orig"), "Restore: $name");
}

// Exercise the packaged CLI entry point with Unraid's PHP startup directory change.
$cli = str_replace(
    ["'/boot/config/plugins/docker.page.speedup/docker.page.speedup.cfg'", "'/usr/local/emhttp/plugins'"],
    ["__DIR__.'/settings.cfg'", '__DIR__'],
    readSource("$dir/lifecycle.php"), $replacements
);
check($replacements === 2 && !str_contains($cli, '/boot/') && !str_contains($cli, '/usr/local/emhttp/'),
    'CLI paths must be isolated to the test directory');
check(file_put_contents("$dir/lifecycle.php", $cli) === strlen($cli), 'Cannot isolate lifecycle');
foreach ($all as $key => $value) file_put_contents("$dir/settings.cfg", "$key=\"$value\"\n", FILE_APPEND);
file_put_contents("$dir/startup.ini", "auto_prepend_file = \"$dir/prepend.php\"\n");
file_put_contents("$dir/prepend.php", <<<'PHP'
<?php
if (!chdir(__DIR__.'/dynamix')) exit(1);
if (basename($argv[0]) === 'lifecycle.php') file_put_contents(__DIR__.'/cwd-'.$argv[1], getcwd());
PHP);
foreach (['apply.sh'=>'apply', 'unpatch.sh'=>'remove'] as $wrapper => $action) {
    passthru('PHP_INI_SCAN_DIR='.escapeshellarg(":$dir").' bash '.escapeshellarg("$dir/$wrapper"), $status);
    check($status === 0 && readSource("$dir/cwd-$action") === realpath("$dir/dynamix"), "PHP startup: $wrapper");
    foreach ($hashes as $path => $digest) {
        $original = readSource("$fixtures/".$originals[$path]);
        if ($action === 'apply') {
            check(hash_file('sha256', $path) === $digest && readSource("$path.dpspeedup.orig") === $original,
                "Wrapper did not patch $path");
        } else {
            check(readSource($path) === $original && !file_exists("$path.dpspeedup.orig"), "Wrapper did not restore $path");
        }
    }
}
echo "Verified installer, legacy upgrade, exact outputs, repeat apply, drift guards and restoration\n";
