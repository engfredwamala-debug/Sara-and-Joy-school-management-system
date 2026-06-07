<?php
// fix_mojibake_cli.php — run via: php fix_mojibake_cli.php
// Replaces UTF-8 mojibake sequences with clean ASCII in all target PHP files.

$files = [
    __DIR__ . '/budget.php',
    __DIR__ . '/term_reset.php',
    __DIR__ . '/student_export.php',
    __DIR__ . '/student_discounts.php',
    __DIR__ . '/students_director.php',
    __DIR__ . '/finances_director.php',
    __DIR__ . '/academic_director.php',
    __DIR__ . '/dashboard_director.php',
    __DIR__ . '/fees.php',
    __DIR__ . '/payments.php',
    __DIR__ . '/branches.php',
    __DIR__ . '/branch_detail.php',
    __DIR__ . '/users.php',
    __DIR__ . '/profile.php',
    __DIR__ . '/data_transfer.php',
    __DIR__ . '/enrollment_reset.php',
    __DIR__ . '/export_archive.php',
    __DIR__ . '/old_data_panel.php',
    __DIR__ . '/academic_records.php',
    __DIR__ . '/teachers.php',
    __DIR__ . '/dashboard.php',
];

// [mojibake_bytes, clean_ascii]
$pairs = [
    ["\xe2\x80\x94", '--'],    // U+2014 em dash
    ["\xe2\x80\x93", '-'],     // U+2013 en dash
    ["\xe2\x80\x9c", '"'],     // U+201C left double quote
    ["\xe2\x80\x99", "'"],     // U+2019 right single quote
    ["\xe2\x80\x98", "'"],     // U+2018 left single quote
    ["\xe2\x80\x9d", '"'],     // U+201D right double quote
    ["\xe2\x94\x80", '-'],     // U+2500 box drawing horizontal
    ["\xe2\x88\x92", '-'],     // U+2212 minus sign
    ["\xe2\x80\xa6", '...'],   // U+2026 ellipsis
    ["\xe2\x80\xa2", '*'],     // U+2022 bullet
    ["\xc2\xa0",     ' '],     // U+00A0 non-breaking space
];

$totalFixed = 0;
$totalReplacements = 0;

foreach ($files as $fpath) {
    if (!file_exists($fpath)) {
        echo "SKIP (not found): $fpath\n";
        continue;
    }

    $content  = file_get_contents($fpath);
    $original = $content;
    $fileCount = 0;

    foreach ($pairs as [$moji, $clean]) {
        $count = substr_count($content, $moji);
        if ($count > 0) {
            $content = str_replace($moji, $clean, $content);
            $fileCount += $count;
        }
    }

    if ($content !== $original) {
        file_put_contents($fpath, $content);
        printf("FIXED  [%4d replacements]  %s\n", $fileCount, basename($fpath));
        $totalFixed++;
        $totalReplacements += $fileCount;
    } else {
        printf("CLEAN  (no mojibake)            %s\n", basename($fpath));
    }
}

echo "\nDone. $totalFixed file(s) fixed, $totalReplacements total replacements.\n";
