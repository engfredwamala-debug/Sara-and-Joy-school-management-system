<?php
require_once 'config.php';
check_role('director');

$database = new Database();
$db = $database->connect();

$type   = $_GET['type']   ?? '';
$term   = $_GET['term']   ?? '';
$year   = $_GET['year']   ?? '';
$format = $_GET['format'] ?? 'csv';

$allowed = ['financial_records','budget_income','budget_expense','fee_structure','students'];
if (!in_array($type, $allowed)) { die('Invalid export type.'); }

$table = in_array($type, ['financial_records','budget_income','budget_expense','fee_structure'])
    ? 'archive_' . $type
    : $type;

// Check if archive table exists (may not exist for 'students')
if ($table !== 'students') {
    try {
        $db->query("SELECT 1 FROM `$table` LIMIT 1");
    } catch (Exception $e) {
        // Fall back to live table
        $table = $type;
    }
}

$params = [];
$where  = '1=1';
if ($term && $type !== 'students') { $where .= " AND term = :term"; $params[':term'] = $term; }
if ($year && $type !== 'students') { $where .= " AND academic_year = :year"; $params[':year'] = $year; }
if ($type === 'students')          { $where = 'is_active = 1'; }

try {
    $stmt = $db->prepare("SELECT * FROM `$table` WHERE $where ORDER BY id");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    die('Export error: ' . $e->getMessage());
}

$label    = ucwords(str_replace('_', ' ', $type));
$filename = $type . ($term ? "_$term" : '') . ($year ? "_$year" : '') . '_' . date('Ymd_His');
$filename = preg_replace('/\s+/', '_', $filename);

// ── CSV ──────────────────────────────────────────────────────────────────────
if ($format === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header("Content-Disposition: attachment; filename=\"{$filename}.csv\"");
    header('Pragma: no-cache');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    if (!empty($rows)) {
        fputcsv($out, array_keys($rows[0]));
        foreach ($rows as $row) fputcsv($out, $row);
    } else {
        fputcsv($out, ['No data found for the selected filters']);
    }
    fclose($out);
    exit;
}

// ── Shared HTML builder for PDF / Word ──────────────────────────────────────
$print_js = $format === 'pdf' ? '<script>window.onload=function(){window.print();}</script>' : '';
$word_header = $format === 'word' ? 'application/vnd.ms-word' : 'text/html';

if ($format === 'word') {
    header("Content-Type: application/vnd.ms-word; charset=UTF-8");
    header("Content-Disposition: attachment; filename=\"{$filename}.doc\"");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title><?php echo htmlspecialchars($label); ?> Export</title>
<style>
  body{font-family:Arial,sans-serif;font-size:10pt;color:#222;padding:20px}
  .header{display:flex;align-items:center;border-bottom:3px solid #0d1b4b;padding-bottom:10px;margin-bottom:18px}
  .header img{width:70px;height:70px;object-fit:contain;margin-right:14px}
  .header h1{font-size:16pt;color:#0d1b4b;margin:0 0 3px}
  .header p{margin:0;color:#666;font-size:9pt}
  h2{font-size:13pt;color:#0d1b4b;border-bottom:1px solid #ccc;padding-bottom:4px;margin:16px 0 8px}
  table{width:100%;border-collapse:collapse;margin-bottom:14px;font-size:9pt}
  th{background:#1a3a8f;color:#fff;padding:5px 7px;text-align:left}
  td{padding:4px 7px;border-bottom:1px solid #e0e0e0}
  tr:nth-child(even) td{background:#f5f7ff}
  .no-data{color:#888;font-style:italic;padding:10px 0}
  .footer{margin-top:24px;border-top:1px solid #ccc;padding-top:6px;font-size:8pt;color:#aaa;text-align:center}
  @media print{body{padding:0}@page{margin:12mm;size:A4 landscape}}
</style>
<?php echo $print_js; ?>
</head>
<body>
<div class="header">
    <img src="assets/images/logo.jpeg" alt="Logo">
    <div>
        <h1>Sara and Joy Schools</h1>
        <p><?php echo htmlspecialchars($label); ?> Export<?php echo $term ? " &mdash; $term" : ''; ?><?php echo $year ? " / $year" : ''; ?></p>
        <p style="font-size:8.5pt;color:#999">Generated: <?php echo date('d M Y, h:i A'); ?></p>
    </div>
</div>

<h2><?php echo htmlspecialchars($label); ?> (<?php echo count($rows); ?> records)</h2>

<?php if (empty($rows)): ?>
    <p class="no-data">No data found for the selected filters.</p>
<?php else: ?>
<div style="overflow-x:auto">
<table>
    <thead>
        <tr><?php foreach (array_keys($rows[0]) as $col): ?><th><?php echo htmlspecialchars(ucwords(str_replace('_',' ',$col))); ?></th><?php endforeach; ?></tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <tr><?php foreach ($row as $val): ?><td><?php echo htmlspecialchars((string)($val ?? '')); ?></td><?php endforeach; ?></tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>

<div class="footer">Sara and Joy Schools Management System &mdash; <?php echo date('Y'); ?></div>
</body></html>

