<?php
if (PHP_SAPI !== 'cli') exit(1);

function layoutSource($source) {
    $snapshot = <<<'PHP'
        // Linux comm is truncated to 15 bytes. Use it only to shortlist candidates.
        $dpsWorkerRunning = (static function ($running) {
            $names = [];
            foreach ($running as $row) {
                $names[substr(basename(explode(':', $row, 2)[0]), 0, 15)] = true;
            }
            $namespaces = [];
            foreach (['cgroup','ipc','mnt','net','pid','time','user','uts'] as $ns) {
                $link = @readlink("/proc/self/ns/$ns");
                if ($link === false) return null;
                $namespaces[$ns] = $link;
            }
            $pids = [];
            $entries = @scandir('/proc', SCANDIR_SORT_NONE);
            if (!$entries) return null;
            foreach ($entries as $pid) {
                if (!ctype_digit($pid)) continue;
                $name = rtrim((string)@file_get_contents("/proc/$pid/comm"), "\n");
                if (isset($names[$name])) $pids[$name][] = $pid;
            }
            return static function ($path) use ($pids, $namespaces) {
                foreach ($pids[substr(basename($path), 0, 15)] ?? [] as $pid) {
                    foreach ($namespaces as $ns => $link) {
                        if (@readlink("/proc/$pid/ns/$ns") !== $link) continue 2;
                    }
                    // Recheck the full script at use. Unknown interpreters fall back to Unraid.
                    $cmd = @file_get_contents("/proc/$pid/cmdline", false, null, 0, 512);
                    if ($cmd === "/usr/bin/php\0-q\0$path\0" || $cmd === "/bin/bash\0$path\0") return true;
                }
                return false;
            };
        })($running);
PHP;
    $skip = '            if ($dpsWorkerRunning && $dpsWorkerRunning("$docroot/$script")) continue;';
    $theme = <<<'PHP'
// The stock helper rewrites log.htm on every navigation, even when the CSS is identical.
$dpsLogColor = @hash_file('sha256', "$docroot/plugins/dynamix/include/ThemeHelper.php") === 'bd4d5c5dade53682ddac6ae552eebfe5e6769445f6fc0196eb554d950fb4d5e7'
    ? $themeHelper->getFgColor() : null;
$dpsLogHash = match ($dpsLogColor) {
    '#1c1c1c' => '874f1eaadba4428da910d6a10cc310a9b2b021c75ac2911c3e8af89fc46735df',
    '#f2f2f2' => '42b029e1eed91e621368ae28f526253113304402f161542ca917821bd75c391d',
    default => null,
};
if (!$dpsLogHash || @hash_file('sha256', "$docroot/plugins/dynamix.docker.manager/log.htm") !== $dpsLogHash) {
    $themeHelper->updateDockerLogColor($docroot);
}
unset($dpsLogColor, $dpsLogHash);
PHP;
    $display = <<<'PHP'
        if (in_array($myPage['name'] ?? '', ['Dashboard','Docker','Apps','Main','Shares','Settings','Tools','VMs','Plugins','USB','Plex_Streams',
            'AddContainer','UpdateContainer','AddVM','UpdateVM','VMTemplates',
            'DockerSettings','DockerFolders','ca_settings','AutoUpdateApps','VMSettings','CPUset','NetworkSettings',
            'ManagementAccess','DateTime','DisplaySettings','Diagnostics'], true)) {
            if ($button['name'] === 'nutFooter' && isset($path)
                && (stripos($path, 'dashboard') === false || $path === 'Dashboard')
                && hash('sha256', $button['text']) === '3fd836dee3d28420440c12d04524c87bf7e9226e662177369a417de9f57354db'
                && @hash_file('sha256', "$docroot/plugins/nut-dw/include/nut_config.php") === 'a84a0491b62c6efa6ceff84c050f20a7e8c36b47813f1d659c968c0714df16d4') {
                $dpsNut = @parse_ini_file('/boot/config/plugins/nut-dw/nut-dw.cfg');
                $dpsSkipFooter = is_array($dpsNut) && ($dpsNut['SERVICE'] ?? null) === 'disable'
                    && ($dpsNut['FOOTER'] ?? 'disable') === 'disable';
                unset($dpsNut);
                if ($dpsSkipFooter && $path === 'Dashboard') {
                    // A manually started upsmon can appear after the earlier Nchan scan.
                    $dpsSkipFooter = (static function () {
                        $pids = @scandir('/proc', SCANDIR_SORT_NONE);
                        if (!$pids || !in_array((string)getmypid(), $pids, true)) return false;
                        foreach ($pids as $pid) {
                            if (!ctype_digit($pid)) continue;
                            $name = @file_get_contents("/proc/$pid/comm");
                            if (!$name || !str_ends_with($name, "\n") || rtrim($name, "\n") === 'upsmon') return false;
                        }
                        return true;
                    })();
                }
                if ($dpsSkipFooter) continue;
            }
        }
        if ($button['name'] === 'TempButton'
            && hash('sha256', $button['text']) === '7d62a8ef2669500f765b182efd9cec7bbd114d19aff0a3679bdb2770eac706b2'
            && isset($dpsWorkerRunning) && $dpsWorkerRunning("$docroot/plugins/dynamix.system.temp/nchan/system_temp")) {
            $button['text'] = str_replace('exec("pgrep system_temp")', 'true', $button['text']);
        }
PHP;
    $loop = '        foreach ($running as $row) {';
    $check = '            $output = [];';
    $buttons = '    foreach ($buttonPages as $button) {';
    return strtr($source, [
        $loop => $snapshot."\n".$loop,
        $check => $skip."\n".$check,
        '$themeHelper->updateDockerLogColor($docroot);' => $theme,
        $buttons => $buttons."\n".$display,
    ]);
}

function panelSource($source) {
    $timer = <<<'JS'
function loadlist(init) {
  timers.docker = setTimeout(function(){$('div.spinner.fixed').show('slow');},500);
JS;
    $replacement = <<<'JS'
function dpsHiddenNativeTable() {
  var table = document.getElementById('docker_containers');
  var wrapper = table && table.closest('.TableContainer');
  // Folders hides this wrapper inline. A closed legacy accordion can still be opened.
  if (!wrapper || wrapper.style.display !== 'none' || table.closest('details')
      || !$('#docker-folders-frame').is(':visible') || $(table).is(':visible')) return null;
  return table;
}
function loadlist(init) {
  var hiddenInitialLoad = false;
  timers.docker = setTimeout(function(){
    // The native buttons have no dimensions until loadlist finishes, even when enabled.
    hiddenInitialLoad = init === true && $('.js-actions').css('display') === 'none' && !!dpsHiddenNativeTable();
    if (!hiddenInitialLoad) $('div.spinner.fixed').show('slow');
  },500);
JS;
    $hide = "\$('div.spinner.fixed').hide('slow');";
    return strtr($source, [$timer => $replacement, $hide => "if (!hiddenInitialLoad) $hide"]);
}
