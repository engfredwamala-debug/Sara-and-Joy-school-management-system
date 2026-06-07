# fix_mojibake_all.ps1
# Replaces UTF-8 mojibake sequences with clean ASCII equivalents.
# Strategy: read each file as raw bytes, decode as ISO-8859-1 (1:1 byte<->char),
# do string replacements, write raw bytes back (ISO-8859-1 encoded).
# This works because the mojibake chars are multi-byte UTF-8 sequences stored
# literally in the file, and Latin-1 decoding preserves every byte as-is.

$files = @(
    "c:\xampp\htdocs\school_management_system\budget.php",
    "c:\xampp\htdocs\school_management_system\term_reset.php",
    "c:\xampp\htdocs\school_management_system\student_export.php",
    "c:\xampp\htdocs\school_management_system\student_discounts.php",
    "c:\xampp\htdocs\school_management_system\students_director.php",
    "c:\xampp\htdocs\school_management_system\finances_director.php",
    "c:\xampp\htdocs\school_management_system\academic_director.php",
    "c:\xampp\htdocs\school_management_system\dashboard_director.php",
    "c:\xampp\htdocs\school_management_system\fees.php",
    "c:\xampp\htdocs\school_management_system\payments.php",
    "c:\xampp\htdocs\school_management_system\branches.php",
    "c:\xampp\htdocs\school_management_system\branch_detail.php",
    "c:\xampp\htdocs\school_management_system\users.php",
    "c:\xampp\htdocs\school_management_system\profile.php",
    "c:\xampp\htdocs\school_management_system\data_transfer.php",
    "c:\xampp\htdocs\school_management_system\enrollment_reset.php",
    "c:\xampp\htdocs\school_management_system\export_archive.php",
    "c:\xampp\htdocs\school_management_system\old_data_panel.php",
    "c:\xampp\htdocs\school_management_system\academic_records.php",
    "c:\xampp\htdocs\school_management_system\teachers.php",
    "c:\xampp\htdocs\school_management_system\dashboard.php"
)

$latin1 = [System.Text.Encoding]::GetEncoding("iso-8859-1")

function From-Hex([string]$hex) {
    $bytes = [byte[]]@()
    for ($i = 0; $i -lt $hex.Length; $i += 2) {
        $bytes += [Convert]::ToByte($hex.Substring($i, 2), 16)
    }
    return $latin1.GetString($bytes)
}

# Replacement pairs: [mojibake_string, clean_ascii]
# Longer/overlapping patterns first to avoid partial matches.
# UTF-8 bytes decoded as Latin-1:
#   U+2014 em dash         E2 80 94  -> "â€""  -> "--"
#   U+2013 en dash         E2 80 93  -> "â€""  -> "-"
#   U+201C left dbl quot   E2 80 9C  -> "â€œ"  -> ["]
#   U+201D right dbl quot  E2 80 9D  -> "â€"   -> ["]   (NOTE: E2 80 9D = same prefix as others)
#   U+2018 left sgl quot   E2 80 98  -> "â€˜"  -> "'"
#   U+2019 right sgl quot  E2 80 99  -> "â€™"  -> "'"
#   U+2500 box horiz       E2 94 80  -> "â"€"  -> "-"
#   U+2212 minus sign      E2 88 92  -> "âˆ'"  -> "-"
#   U+2026 ellipsis        E2 80 A6  -> "â€¦"  -> "..."
#   U+2022 bullet          E2 80 A2  -> "â€¢"  -> "*"
#   U+00A0 nbsp            C2 A0     -> "Â "   -> " "

$pairs = @(
    @( (From-Hex "E28094"), "--"  ),   # em dash
    @( (From-Hex "E28093"), "-"   ),   # en dash
    @( (From-Hex "E2809C"), '"'   ),   # left double quote
    @( (From-Hex "E28099"), "'"   ),   # right single quote / apostrophe
    @( (From-Hex "E28098"), "'"   ),   # left single quote
    @( (From-Hex "E2809D"), '"'   ),   # right double quote
    @( (From-Hex "E29480"), "-"   ),   # box drawing horizontal
    @( (From-Hex "E28892"), "-"   ),   # minus sign
    @( (From-Hex "E280A6"), "..."  ),  # ellipsis
    @( (From-Hex "E280A2"), "*"   ),   # bullet
    @( (From-Hex "C2A0"),   " "   )    # non-breaking space
)

$totalFixed = 0
$totalReplacements = 0

foreach ($filePath in $files) {
    if (-not (Test-Path $filePath)) {
        Write-Host "SKIP (not found): $filePath" -ForegroundColor Yellow
        continue
    }

    $rawBytes = [System.IO.File]::ReadAllBytes($filePath)
    $content  = $latin1.GetString($rawBytes)
    $original = $content
    $fileCount = 0

    foreach ($pair in $pairs) {
        $moji  = $pair[0]
        $clean = $pair[1]
        if ($content.Contains($moji)) {
            $count   = ($content.Split($moji).Length - 1)
            $content = $content.Replace($moji, $clean)
            $fileCount += $count
        }
    }

    if ($content -ne $original) {
        $newBytes = $latin1.GetBytes($content)
        [System.IO.File]::WriteAllBytes($filePath, $newBytes)
        Write-Host ("FIXED  [{0,4} replacements] {1}" -f $fileCount, $filePath) -ForegroundColor Green
        $totalFixed++
        $totalReplacements += $fileCount
    } else {
        Write-Host "CLEAN  (no mojibake found) $filePath" -ForegroundColor Gray
    }
}

Write-Host ""
Write-Host ("Done. {0} file(s) fixed, {1} total replacements." -f $totalFixed, $totalReplacements) -ForegroundColor Cyan
