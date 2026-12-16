<?php
if (PHP_SAPI !== 'cli') exit(1);

function homeSource($source) {
    $conversion = <<<'PHP'
// Docker Page Speedup: CA conversion v1
function dpsSaveConverted($path, $converted) {
  global $caPaths;
  // getGlobals loaded this request's catalog. Compare after all private XML
  // checks, including order and keys. Never cache across requests.
  if (!isset($GLOBALS['script']) && $converted === $GLOBALS['templates'] && !$caPaths['humanReadable']
      && @file_get_contents($path, false, null, 0, 2) === 'a:') {
    // CA also maintains a plugin support index. Repair missing/stale copies.
    $plugins = [];
    foreach ($converted as $key => $row) {
      if (!empty($row['Plugin'])) {
        $plugins[$key] = ['PluginURL'=>$row['PluginURL'], 'Support'=>$row['Support']];
      }
    }
    $expected = json_encode($plugins, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($expected !== false && @file_get_contents($caPaths['community-templates-info-old']) === $expected) {
      return;
    }
  }
  writeJsonFile($path, $converted);
}

PHP;
    $home = <<<'PHP'
function dpsTemplateLookup($file) {
  $indexes = [];
  return static function ($key, $value, $start = 0) use ($file, &$indexes) {
    // Only index packed feeds and exact text keys. Preserve CA's loose comparisons otherwise.
    if (!is_string($value) || $value === '' || is_numeric($value) || !is_array($file) || !array_is_list($file)
        || !is_int($start) || $start < 0) {
      return searchArray($file, $key, $value, $start);
    }
    if (!isset($indexes[$key])) {
      $indexes[$key] = [];
      foreach ($file as $i => $row) {
        $candidate = $row[$key] ?? null;
        if ($candidate === null) continue;
        if (!is_string($candidate)) {
          $indexes[$key] = false;
          break;
        }
        $indexes[$key][$candidate][] = $i;
      }
    }
    if ($indexes[$key] === false) return searchArray($file, $key, $value, $start);
    foreach ($indexes[$key][$value] ?? [] as $i) {
      if ($i >= $start) return $i;
    }
    return false;
  };
}

function dpsSortTemplates(&$file, $home = false) {
  global $sortOrder;
  $field = $sortOrder['sortBy'] ?? null;
  if (count($file) < 2 || !in_array($sortOrder['sortDir'] ?? null, ['Up','Down'], true)
      || !in_array($field, ['Name','SortName','SortAuthor','FirstSeen','RecommendedDate','trending','downloads',
          'trendDelta','Featured','topTrending','topPerforming','random'], true)) {
    usort($file, 'mySort');
    return;
  }
  // CA changes this global on the first comparison, including for subsequent result groups.
  if ($field === 'Name') $field = $sortOrder['sortBy'] = 'SortName';
  $text = $field === 'SortName' || $field === 'SortAuthor';
  $raw = $field === 'downloads' || $field === 'trendDelta';
  $keys = [];
  foreach ($file as $row) {
    $value = $row[$field] ?? '';
    $supported = $text ? is_string($value) :
      ($value === '' || is_numeric($value) || (!$raw && is_bool($value)));
    if (!$supported || (is_float($value) && !is_finite($value))) {
      usort($file, 'mySort');
      return;
    }
    $keys[] = $raw ? $value : strtolower((string)$value);
  }
  $file = array_values($file);
  if ($home && $sortOrder['sortDir'] === 'Down') {
    // PHP 8 preserves tie order. Home stops at the first few eligible rows.
    arsort($keys, SORT_REGULAR);
    $file = (static function ($rows, $keys) {
      foreach ($keys as $index => $_) yield $rows[$index];
    })($file, $keys);
    return;
  }
  // Break ties by input position, so multisort never compares whole templates.
  $positions = array_keys($keys);
  $direction = $sortOrder['sortDir'] === 'Down' ? SORT_DESC : SORT_ASC;
  array_multisort($keys, $direction, SORT_REGULAR, $positions, SORT_ASC, SORT_NUMERIC, $file);
}

PHP;
    // A third catalog write outside getConvertedTemplates must remain unconditional.
    $convert = 'function getConvertedTemplates() {';
    $start = strpos($source, $convert);
    $end = strpos($source, "\n}", $start);
    $write = 'writeJsonFile($caPaths[\'community-templates-info\'],$myTemplates);';
    $body = str_replace($write, str_replace('writeJsonFile', 'dpsSaveConverted', $write),
        substr($source, $start, $end - $start));
    $source = substr_replace($source, $conversion."\n".$body, $start, $end - $start);
    $rank = 'function appOfDay($file) {';
    return strtr($source, [
        $rank => $home."\n".$rank,
        'usort($file,"mySort");' => 'dpsSortTemplates($file, true);',
        '  $appfeedCA = searchArray($GLOBALS[\'templates\'],"PluginURL",' =>
            '  $appfeedCA = dpsTemplateLookup($GLOBALS[\'templates\'])("PluginURL",',
    ]);
}
