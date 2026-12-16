<?php
// Exercise the emitted loop with a changing /proc view and no real worker starts.
$begin = strpos($procLayout, '        $dpsWorkerRunning =');
$end = strpos($procLayout, '    } else {', $begin);
requireOk($begin !== false && $end !== false, 'Missing proc loop');
$loop = substr($procLayout, $begin, $end - $begin);
requireOk(substr_count($loop, 'exec(') === 2, 'Unexpected proc command path');
$loop = str_replace(['exec(', 'file_get_contents(', 'readlink(', 'scandir(', 'getmypid()'],
    ['workerCommand(', 'workerFile(', 'workerNamespace(', 'workerPids(', '14'], $loop);

function workerPids($path, $sort) {
    return match ($GLOBALS['fault']) {
        'directory' => false,
        'partial' => ['.', '10','11','12','13'],
        default => ['.', 'self', '10','11','12','13','14','15'],
    };
}
function workerFile($path) {
    global $fault;
    return match ($path) {
        '/proc/10/comm' => $fault === 'permission' ? false : "one\n",
        '/proc/10/cmdline' => $fault === 'exited' ? false : "/usr/bin/php\0-q\0/root/webGui/nchan/one\0",
        '/proc/11/comm' => "sample_long_sta\n",
        '/proc/11/cmdline' => "/bin/bash\0/root/plugins/example/nchan/sample_long_status\0",
        '/proc/12/comm' => "two\n",
        '/proc/12/cmdline' => "/usr/bin/php\0-q\0/root/webGui/nchan/two-extra\0",
        '/proc/13/comm' => "three\n",
        '/proc/13/cmdline' => "/bin/echo\0/root/webGui/nchan/three\0",
        '/proc/14/comm' => "php-fpm\n",
        '/proc/15/comm' => $fault === 'manual' ? "upsmon\n" : "apcupsd\n",
        default => false,
    };
}
function workerNamespace($path) {
    global $fault;
    if ($path === '/proc/self/ns/net' && $fault === 'unavailable') return false;
    if ($path === '/proc/10/ns/mnt' && $fault === 'namespace') return 'other';
    return basename($path).':[1]';
}
function workerCommand($command, &$output = null, &$status = null) {
    global $checks, $starts;
    preg_match("~nchan/([\\w-]+)'~", $command, $match);
    if (str_starts_with($command, 'pgrep ')) {
        $checks[] = $match[1];
        $status = $match[1] === 'three' ? 1 : 0;
    } else {
        $starts[] = $match[1];
    }
}
$running = ['webGui/nchan/one:poll', 'plugins/example/nchan/sample_long_status', 'webGui/nchan/two', 'webGui/nchan/three'];
foreach (['ok','namespace','permission','exited','directory','unavailable','manual','partial'] as $fault) {
    $checks = $starts = [];
    eval($loop);
    $expected = match ($fault) {
        'ok','manual','partial' => ['two','three'],
        'directory','unavailable' => ['one','sample_long_status','two','three'],
        default => ['one','two','three'],
    };
    requireOk($checks === $expected && $starts === ['three'], "Unsafe fallback: $fault");
}
$running = ['webGui/nchan/four'];
$checks = $starts = [];
$fault = 'ok';
eval($loop);
requireOk($checks === ['four'] && !$starts, 'Changed worker registry');
