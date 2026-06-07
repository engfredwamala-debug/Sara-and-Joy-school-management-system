# Fix UTF-8 mojibake in all PHP files
# Uses byte arrays to avoid encoding issues in the script itself

$folder = "c:\xampp\htdocs\school_management_system"

# Each entry: @{ Find = [byte[]](...) ; Replace = [byte[]](...) }
# UTF-8 sequences that appear as garbled text when file read as Latin-1:
# The .php files ARE valid UTF-8 - we just need to ensure PHP/browser serves them as UTF-8.
# But the issue here is the SOURCE CODE itself contains literal UTF-8 chars
# that PHP/editors are misreading. We replace them with ASCII equivalents.

$pairs = @(
    # em dash U+2014 (E2 80 94) -> "--"
    @{ F = [byte[]](0xE2,0x80,0x94); R = [byte[]](0x2D,0x2D) }
    # en dash U+2013 (E2 80 93) -> "-"
    @{ F = [byte[]](0xE2,0x80,0x93); R = [byte[]](0x2D) }
    # left double quote U+201C (E2 80 9C) -> '"'
    @{ F = [byte[]](0xE2,0x80,0x9C); R = [byte[]](0x22) }
    # right double quote U+201D (E2 80 9D) -> '"'
    @{ F = [byte[]](0xE2,0x80,0x9D); R = [byte[]](0x22) }
    # left single quote U+2018 (E2 80 98) -> "'"
    @{ F = [byte[]](0xE2,0x80,0x98); R = [byte[]](0x27) }
    # right single quote U+2019 (E2 80 99) -> "'"
    @{ F = [byte[]](0xE2,0x80,0x99); R = [byte[]](0x27) }
    # box drawing horizontal U+2500 (E2 94 80) -> "-"
    @{ F = [byte[]](0xE2,0x94,0x80); R = [byte[]](0x2D) }
    # minus sign U+2212 (E2 88 92) -> "-"
    @{ F = [byte[]](0xE2,0x88,0x92); R = [byte[]](0x2D) }
    # horizontal ellipsis U+2026 (E2 80 A6) -> "..."
    @{ F = [byte[]](0xE2,0x80,0xA6); R = [byte[]](0x2E,0x2E,0x2E) }
    # bullet U+2022 (E2 80 A2) -> "*"
    @{ F = [byte[]](0xE2,0x80,0xA2); R = [byte[]](0x2A) }
    # non-breaking space U+00A0 (C2 A0) -> space
    @{ F = [byte[]](0xC2,0xA0); R = [byte[]](0x20) }
    # trademark U+2122 (E2 84 A2) -> "(TM)"
    @{ F = [byte[]](0xE2,0x84,0xA2); R = [byte[]](0x28,0x54,0x4D,0x29) }
    # copyright U+00A9 (C2 A9) -> "(c)"
    @{ F = [byte[]](0xC2,0xA9); R = [byte[]](0x28,0x63,0x29) }
    # registered U+00AE (C2 AE) -> "(R)"
    @{ F = [byte[]](0xC2,0xAE); R = [byte[]](0x28,0x52,0x29) }
    # BOM EF BB BF -> remove
    @{ F = [byte[]](0xEF,0xBB,0xBF); R = [byte[]]@() }
)

function Replace-Bytes {
    param([byte[]]$data, [byte[]]$find, [byte[]]$replace)
    $result = New-Object System.Collections.Generic.List[byte]
    $i = 0
    $flen = $find.Length
    while ($i -lt $data.Length) {
        if ($i + $flen -le $data.Length) {
            $match = $true
            for ($j = 0; $j -lt $flen; $j++) {
                if ($data[$i + $j] -ne $find[$j]) { $match = $false; break }
            }
            if ($match) {
                foreach ($b in $replace) { $result.Add($b) }
                $i += $flen
                continue
            }
        }
        $result.Add($data[$i])
        $i++
    }
    return $result.ToArray()
}

$fixed = 0
$skipped = 0

Get-ChildItem "$folder\*.php" | ForEach-Object {
    $file = $_.FullName
    $original = [System.IO.File]::ReadAllBytes($file)
    $current = $original

    foreach ($pair in $pairs) {
        # Quick check: does the byte pattern exist?
        $hex = ($pair.F | ForEach-Object { $_.ToString("X2") }) -join ""
        $dataHex = ($current | ForEach-Object { $_.ToString("X2") }) -join ""
        if ($dataHex.Contains($hex)) {
            $current = Replace-Bytes -data $current -find $pair.F -replace $pair.R
        }
    }

    if ($null -ne (Compare-Object $original $current)) {
        [System.IO.File]::WriteAllBytes($file, $current)
        Write-Host "Fixed: $($_.Name)"
        $fixed++
    } else {
        $skipped++
    }
}

Write-Host ""
Write-Host "Done. Fixed: $fixed   Skipped: $skipped"
