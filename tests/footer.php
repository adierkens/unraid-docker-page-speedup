<?php
// Exercise the theme guard against both stock log templates without calling sed.
(static function ($source, $fixtures, $dir) {
    $start = strpos($source, '$dpsLogColor =');
    $end = strpos($source, '$display[\'font\'] =', $start);
    requireOk($start !== false && $end > $start, 'Missing theme guard');
    $guard = substr($source, $start, $end - $start);
    $docroot = "$dir/theme";
    $helper = "$docroot/plugins/dynamix/include/ThemeHelper.php";
    $log = "$docroot/plugins/dynamix.docker.manager/log.htm";
    mkdir(dirname($helper), 0700, true);
    mkdir(dirname($log), 0700, true);
    copy("$fixtures/ThemeHelper.original", $helper);
    $template = readSource("$fixtures/DockerLog.original");
    $themeHelper = new class {
        public $color, $calls;
        function getFgColor() { return $this->color; }
        function updateDockerLogColor($root) { ++$this->calls; }
    };
    foreach (['#1c1c1c','#f2f2f2'] as $color) {
        $matching = preg_replace('/^\.logLine\{color:#......;/m', '.logLine{color:'.$color.';', $template);
        foreach (['match','switch','changed','missing','unknown helper'] as $case) {
            $themeHelper->calls = 0;
            $themeHelper->color = $case === 'switch' ? ($color === '#1c1c1c' ? '#f2f2f2' : '#1c1c1c') : $color;
            if ($case === 'missing') unlink($log);
            else file_put_contents($log, $case === 'changed' ? $matching.' ' : $matching);
            if ($case === 'unknown helper') file_put_contents($helper, 'changed');
            eval($guard);
            requireOk($themeHelper->calls === (int)($case !== 'match'), "Theme update: $color $case");
            if ($case === 'unknown helper') copy("$fixtures/ThemeHelper.original", $helper);
        }
    }
})($footerLayout, $fixtures, $dir);

// Render the complete pinned fragments with fixture settings and no host commands.
function renderIndicators($parts, $path, $config, $settings, $running, $temperature) {
    $display = ['refresh'=>5,'unit'=>'C','number'=>'.,'];
    $mytiles = ['existing'=>['column2'=>'native UPS']];
    $probe = static function ($cmd) use ($running) {
        if (str_starts_with($cmd, 'pgrep -x upsmon ')) return $running ? '15' : null;
        if (str_starts_with($cmd, 'pgrep -x apcupsd ')) return '16';
        if (str_starts_with($cmd, 'find /var/log/packages/')) return 'nut';
        throw new RuntimeException('Unexpected NUT command');
    };
    $config = str_replace(["require_once '/usr/local/emhttp/plugins/nut-dw/include/nut_helpers.php';",
        'parse_ini_file("/boot/config/plugins/$sName/$sName.cfg")', 'shell_exec('], ['', '$settings', '$probe('], $config);
    ob_start();
    foreach (['TempButton','nutFooter'] as $key) {
        if (!isset($parts[$key])) continue;
        $body = str_replace(["<?require_once '/usr/local/emhttp/plugins/nut-dw/include/nut_config.php';?>",
            "parse_ini_file('/etc/unraid-version')", 'exec("pgrep system_temp")'],
            [$config, "['version'=>'7.3.2']", '$temperature'], $parts[$key]);
        requireOk(!preg_match('/\b(?:(?:require_once|include)\s|(?:shell_exec|exec|parse_ini_file)\s*\()/', $body), 'Unmocked indicator dependency');
        eval('?>'.preg_replace('/<\?(?!php|=)/i', '<?php ', $body));
    }
    return [trim(ob_get_clean()), $mytiles];
}

(static function ($source, $fixtures, $dir) {
    $start = strpos($source, '    foreach ($buttonPages as $button) {');
    $end = strpos($source, '        annotate($button', $start);
    requireOk($start !== false && $end !== false, 'Missing button filter');
    $docroot = "$dir/emhttp";
    $config = "$docroot/plugins/nut-dw/include/nut_config.php";
    mkdir(dirname($config), 0700, true);
    copy("$fixtures/NutConfig.original", $config);
    $loop = str_replace(['/boot/config/plugins/nut-dw/nut-dw.cfg','scandir(', 'file_get_contents(', 'getmypid()'],
        ["$dir/nut.cfg", 'workerPids(', 'workerFile(', '14'],
        substr($source, $start, $end - $start)).'$shown[$button["name"]] = $button["text"]; }';
    $buttons = [];
    foreach (['nutFooter','TempButton'] as $name) {
        $buttons[$name] = ['name'=>$name, 'text'=>explode("\n---\n", readSource("$fixtures/$name.original"), 2)[1]];
    }
    $buttons['other'] = ['name'=>'other', 'text'=>'exec("pgrep system_temp")'];
    $off = "SERVICE=\"disable\"\n";
    foreach ([
        ['Docker', $off, true, true, true],
        ['Docker/AddContainer', $off, true, true, true],
        ['Docker/UpdateContainer', 'SERVICE="enable"', true, false, true],
        ['VMs/VMTemplates', $off, true, true, true],
        ['Dashboard/AddVM', $off, true, false, true],
        ['Apps', $off.'FOOTER="disable"', false, true, false],
        ['VMs', $off.'FOOTER="enable"', true, false, true],
        ['Settings', 'SERVICE="enable"', true, false, true],
        ['Settings/DockerSettings', $off, true, true, true],
        ['Settings/DockerFolders', $off, true, true, true],
        ['Settings/ca_settings', $off, true, true, true],
        ['Settings/ca_settings', $off.'FOOTER="enable"', true, false, true],
        ['Settings/AutoUpdateApps', $off, true, true, true],
        ['Settings/AutoUpdateApps', 'SERVICE="enable"', true, false, true],
        ['Settings/CPUset', $off, null, true, false],
        ['Tools/Diagnostics', $off, true, true, true],
        ['Settings/Unknown', $off, true, false, true],
        ['Dashboard', $off, true, false, true, 'manual'],
        ['Dashboard', $off."FOOTER=\"enable\"\nREFRESH=\"enable\"", true, false, true, 'manual'],
        ['Dashboard', $off, true, false, true, 'partial'],
        ['Dashboard', $off, true, false, true, 'permission'],
        ['Dashboard', $off, true, false, true, 'directory'],
        ['Dashboard', $off, true, true, true],
        ['Dashboard', 'SERVICE="enable"', true, false, true],
        ['Dashboard', $off.'FOOTER="enable"', true, false, true],
        ['NUTsettings', $off, true, false, true],
        ['USB', $off, true, true, true],
        ['Plex_Streams', $off, true, true, true],
        ['Tools', '', false, false, false],
        ['Shares', null, true, false, true],
        ['Main', $off, null, true, false],
        ['Plugins', $off, true, true, true],
    ] as $case) {
        [$path, $settings, $worker, $skip, $reuse] = $case;
        $GLOBALS['fault'] = $case[5] ?? 'ok';
        $myPage = ['name'=>basename($path)];
        if ($settings === null) unlink("$dir/nut.cfg");
        else file_put_contents("$dir/nut.cfg", $settings);
        $dpsWorkerRunning = $worker === null ? null : static fn($script) =>
            $worker && $script === "$docroot/plugins/dynamix.system.temp/nchan/system_temp";
        $buttonPages = $buttons;
        $shown = [];
        eval($loop);
        requireOk(isset($shown['nutFooter']) === !$skip, "Footer guard: $path");
        $expected = $buttons['TempButton']['text'];
        if ($reuse) $expected = str_replace('exec("pgrep system_temp")', 'true', $expected);
        requireOk($shown['TempButton'] === $expected && $shown['other'] === $buttons['other']['text'], "Temperature guard: $path");
        if ($path === 'Dashboard' || $path === 'Docker') {
            $running = $GLOBALS['fault'] === 'manual';
            $args = [$path, readSource($config), parse_ini_string($settings), $running, $worker];
            $stock = renderIndicators(array_column($buttons, 'text', 'name'), ...$args);
            requireOk($stock === renderIndicators($shown, ...$args), "Indicator output or dashboard tiles changed: $path");
            requireOk(isset($stock[1]['UPS(NUT)']['column2']) === $running, 'Missing manual NUT tile');
            requireOk(str_contains($stock[0], 'function getNUTfooter()') === ($running && isset($args[2]['FOOTER'])), 'Wrong NUT footer');
        }
    }
    foreach (['buttons','config'] as $changed) {
        $buttonPages = $buttons;
        if ($changed === 'config') file_put_contents($config, 'changed');
        else {
            $buttonPages['nutFooter']['text'] .= 'changed';
            $buttonPages['TempButton']['text'] .= 'changed';
        }
        $shown = [];
        eval($loop);
        requireOk(isset($shown['nutFooter']), "Changed $changed must retain footer");
        if ($changed === 'buttons') requireOk($shown['TempButton'] === $buttonPages['TempButton']['text'], 'Changed temperature code');
    }
})($footerLayout, $fixtures, $dir);
