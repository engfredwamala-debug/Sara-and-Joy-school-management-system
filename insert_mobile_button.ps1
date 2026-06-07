$root = Get-Item -Path .
$files = Get-ChildItem -Path $root -Filter *.php -Recurse | Where-Object { $_.FullName -notmatch '\\school_management_system\\school_management_system\\' }
$updated = @()
foreach ($file in $files) {
    $text = Get-Content $file.FullName -Raw
    if ($text.Contains('navbar-custom') -and $text.Contains('bootstrap.bundle.min.js') -and -not $text.Contains('mobile-menu-btn')) {
        $pattern = '<div class="container-fluid">\r?\n\s*<span class="navbar-brand mb-0 h1">'
        $replace = '<div class="container-fluid">' + "`r`n            <button class=\"btn btn-outline-light d-lg-none me-2 mobile-menu-btn\" type=\"button\" onclick=\"toggleMobileSidebar()\" aria-label=\"Open navigation\">" + "`r`n                <i class=\"fas fa-bars\"></i>" + "`r`n            </button>" + "`r`n            <span class=\"navbar-brand mb-0 h1\">"
        $newText = [regex]::Replace($text, $pattern, $replace, 1)
        if ($newText -ne $text) {
            Set-Content -Path $file.FullName -Value $newText -Encoding UTF8
            $updated += $file.FullName
        }
    }
}
Write-Host "Inserted button into $($updated.Count) files"
$updated | ForEach-Object { Write-Host $_ }
