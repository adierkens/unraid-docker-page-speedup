<?php
// Only load the pinned functions under test, never the request dispatcher.
function loadFunction($source, $name) {
    $start = strpos($source, "function $name(");
    $end = strpos($source, "\n}", $start);
    check($start !== false && $end > $start, "Missing function: $name");
    eval(substr($source, $start, $end + 2 - $start));
}
function debug($message) {
    if (str_contains($message, 'Write JSON File '.$GLOBALS['catalog'])) ++$GLOBALS['writes'];
}
function versionCheck($row) { return false; }
function readXmlFile($path) { return json_decode(file_get_contents($path), true); }
function addMissingVars($row) { return $row; }
function fixTemplates($row) { return $row; }
function markdown($text) { return $text; }
function tr($text) { return $text; }

$stock = readSource("$fixtures/ca-exec.original");
$source = readSource($ca);
foreach (['getGlobals','readJsonFile','writeJsonFile','ca_file_put_contents','mySort','searchArray'] as $fn) {
    loadFunction($helperSource, $fn);
}
foreach (['dpsTemplateLookup','dpsSortTemplates','dpsSaveConverted','getConvertedTemplates'] as $fn) {
    loadFunction($source, $fn);
}
$caSettings = ['unRaidVersion'=>'7.3.2'];
foreach (['stock'=>$stock,'candidate'=>$source] as $name=>$body) {
    $start = strpos($body, '  $appfeedCA = ');
    $end = strpos($body, "\n  }", $start);
    check($start && $end > $start, 'Missing compatibility check');
    $methods[$name] = static function ($templates) use ($start, $end, $body) {
        global $caSettings;
        $GLOBALS['templates'] = $templates;
        $script = '';
        eval(substr($body, $start, $end + 4 - $start));
        return [$appfeedCA, $script];
    };
}
check(preg_match('/\$appfeedCA = .*"PluginURL","([^"]+)"/', $stock, $match), 'Missing compatibility URL');
$supported = ['PluginURL'=>$match[1], 'MinVer'=>'7.3.2'];
$deprecated = ['PluginURL'=>$match[1], 'MinVer'=>'8.0.0'];
foreach ([[],[[]],[$supported],[$deprecated],[$deprecated,$supported],[1=>$supported,0=>$deprecated],
          [[],3=>$deprecated],[['PluginURL'=>true,'MinVer'=>'7.0.0'],$deprecated]] as $list) {
    check($methods['stock']($list) === $methods['candidate']($list), 'Warning or selected plugin changed');
}
check($methods['candidate']([$deprecated])[1] !== '', 'Suppressed compatibility warning');

foreach (['FirstSeen','RecommendedDate','trending','downloads','trendDelta','Featured'] as $field) {
    foreach ([[], [0], [3,2,3,null,-1,0,'2','02',5.4,'',-2], ['a','B','A','b'], [true,false,null,true]] as $values) {
        $rows = [];
        foreach ($values as $i=>$value) $rows[10+$i*2] = ['id'=>$i] + ($value === null ? [] : [$field=>$value]);
        $expected = $rows;
        $sortOrder = ['sortBy'=>$field, 'sortDir'=>'Down'];
        usort($expected, 'mySort');
        dpsSortTemplates($rows, true);
        check([...$rows] === $expected, "Home rank, ties and sparse keys: $field");
    }
}
check(substr_count($source, 'dpsSortTemplates($file, true);') === 6, 'Unexpected ranking scope');

$catalog = "$dir/catalog";
$index = "$dir/index";
unset($GLOBALS['script']);
$caPaths = ['community-templates-info'=>$catalog, 'community-templates-info-old'=>$index,
    'humanReadable'=>false, 'convertedTemplates'=>"$dir/private/"];
$_POST['action'] = 'test';
$writes = 0;
$row = ['Repository'=>'test', 'Author'=>'a', 'Description'=>'d', 'Date'=>'',
    'Plugin'=>true, 'PluginURL'=>'example', 'Support'=>'x'];
writeJsonFile($catalog, [[], $row]);
$expected = file_get_contents($index);
foreach (['unchanged','missing','stale','json','human','previous error'] as $case) {
    if ($case === 'missing') unlink($index);
    if ($case === 'stale') file_put_contents($index, '[]');
    if ($case === 'json') file_put_contents($catalog, json_encode([[], $row]));
    if ($case === 'previous error') {
        file_put_contents($catalog, serialize([[], $row]));
        $GLOBALS['script'] = 'previous write error';
    }
    $caPaths['humanReadable'] = $case === 'human';
    unset($GLOBALS['templates']);
    $writes = 0;
    getConvertedTemplates();
    check($writes === (int)($case !== 'unchanged') && file_get_contents($index) === $expected
        && readJsonFile($catalog) === [[], $row], "Catalog write: $case");
}
unset($GLOBALS['script']);
mkdir("$dir/private/repo", 0700, true);
$xml = "$dir/private/repo/a.xml";
foreach (['one','two'] as $repo) {
    file_put_contents($xml, json_encode(['Repository'=>$repo] + $row));
    getConvertedTemplates();
    check(readJsonFile($catalog)[2]['Repository'] === $repo, 'Private template update');
}
unlink($xml);
getConvertedTemplates();
check(readJsonFile($catalog) === [[], $row], 'Private template removal');
echo "Apps Home ordering, compatibility warnings, catalog writes and private templates passed\n";
