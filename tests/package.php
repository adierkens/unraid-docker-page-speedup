<?php
if (PHP_SAPI !== 'cli') exit(1);

function check($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}

function packageFiles() {
    $xml = new DOMDocument();
    check($xml->load(__DIR__.'/../docker.page.speedup.plg', LIBXML_NONET), 'Malformed installer');
    $plugin = $xml->documentElement;
    $repo = 'adierkens/unraid-docker-page-speedup';
    check($plugin->getAttribute('pluginURL') === "https://raw.githubusercontent.com/$repo/main/docker.page.speedup.plg"
        && $plugin->getAttribute('support') === "https://github.com/$repo", 'Unexpected installer URLs');
    $root = '/usr/local/emhttp/plugins/docker.page.speedup/';
    $payload = $scripts = [];
    foreach ($xml->getElementsByTagName('FILE') as $entry) {
        $text = $entry->getElementsByTagName('INLINE')->item(0)->textContent;
        if (!$entry->hasAttribute('Name')) {
            check($entry->getAttribute('Run') === '/bin/bash', 'Unknown installer action');
            $scripts[] = $text;
            continue;
        }
        $path = $entry->getAttribute('Name');
        $name = basename($path);
        check($path === $root.$name && !isset($payload[$name]), "Unexpected or duplicate file: $name");
        $source = file_get_contents(__DIR__."/../src$path");
        check($text === "\n\n".$source."\n", "Stale package: $name");
        $payload[$name] = trim($text)."\n";
    }
    $expected = array_map('basename', glob(__DIR__."/../src$root*"));
    $actual = array_keys($payload);
    sort($actual);
    sort($expected);
    check($actual === $expected && count($scripts) === 3, 'Missing payload or installer action');
    check(str_contains($scripts[2], 'unpatch.sh || exit 1'), 'Removal must stop on failed restore');
    check(!preg_match('/\b(?:kill|pkill|killall|restart|wget|curl)\b/', implode("\n", $scripts)
        .$payload['apply.sh'].$payload['unpatch.sh'].$payload['lifecycle.php']), 'Unexpected process control or download');
    return $payload;
}

if (realpath($argv[0]) === __FILE__) {
    printf("Verified %d embedded files and fork URLs\n", count(packageFiles()));
}
