<?php
/**
 * fix_encoding.php - Fix UTF-8 mojibake across all PHP files
 * Run once via CLI: php fix_encoding.php
 * Or via browser: http://localhost/school_management_system/fix_encoding.php
 * DELETE THIS FILE after running.
 */

// Mapping: UTF-8 sequence (as raw bytes) => ASCII/clean replacement
// These are valid UTF-8 chars that show as garbled when browser/editor uses wrong charset
$replacements = [
    "\xE2\x80\x94" => '--',      // U+2014 em dash
    "\xE2\x80\x93" => '-',       // U+2013 en dash
    "\xE2\x80\x9C" => '"',       // U+201C left double quote
    "\xE2\x80\x9D" => '"',       // U+201D right double quote
    "\xE2\x80\x98" => "'",       // U+2018 left single quote
    "\xE2\x80\x99" => "'",       // U+2019 right single quote / apostrophe
    "\xE2\x94\x80" => '-',       // U+2500 box drawing horizontal
    "\xE2\x88\x92" => '-',       // U+2212 minus sign
    "\xE2\x80\xA6" => '...',     // U+2026 horizontal ellipsis
    "\xE2\x80\xA2" => '*',       // U+2022 bullet
    "\xC2\xA0"     => ' ',       // U+00A0 non-breaking space
    "\xE2\x84\xA2" => '(TM)',    // U+2122 trademark
    "\xC2\xA9"     => '(c)',     // U+00A9 copyright
    "\xC2\xAE"     => '(R)',     // U+00AE registered
    "\xEF\xBB\xBF" => '',        // BOM - remove it
];

$dir = __DIR__;
$results = [];
$fixed = 0;
$unchanged = 0;

foreach (glob($dir . '/*.php') as $path) {
    $filename = basename($path);
    // Skip this script itself
    if ($filename === 'fix_encoding.php') continue;

    $original = file_get_contents($path);
    if ($original === false) {
        $results[] = ['file' => $filename, 'status' => 'ERROR: could not read'];
        continue;
    }

    $cleaned = str_replace(array_keys($replacements), array_values($replacements), $original);

    if ($cleaned !== $original) {
        // Count how many replacements were made
        $count = 0;
        foreach ($replacements as $find => $replace) {
            $count += substr_count($original, $find);
        }
        if (file_put_contents($path, $cleaned) !== false) {
            $results[] = ['file' => $filename, 'status' => "Fixed ($count replacements)"];
            $fixed++;
        } else {
            $results[] = ['file' => $filename, 'status' => 'ERROR: could not write'];
        }
    } else {
        $unchanged++;
    }
}

// Output
header('Content-Type: text/plain; charset=UTF-8');
echo "=== Mojibake Fix Results ===\n\n";
foreach ($results as $r) {
    echo $r['file'] . ' ... ' . $r['status'] . "\n";
}
echo "\nDone. Fixed: $fixed files. Unchanged: $unchanged files.\n";
echo "\nIMPORTANT: Delete fix_encoding.php now!\n";
