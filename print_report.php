<?php
/**
 * print_report.php
 * Universal period/date-range report printer.
 * Covers: budget, payments, finances, academic
 */
require_once 'config.php';
if (!is_logged_in()) { redirect('login.php'); }

$database = new Database();
$db = $database->connect();

// ── Input params ─────────────────────────────────────────────────────────────
$type      = $_GET['type']      ?? 'payments';   // budget|payments|finances|academic
$date_from = $_GET['date_from'] ?? '';
$date_to   = $_GET['date_to']   ?? date('Y-m-d');  // default = today
$od_term   = $_GET['od_term']   ?? '';
$od_year   = $_GET['od_year']   ?? '';
$od_branch = $_GET['od_branch'] ?? '';
$scope     = $_GET['scope']     ?? 'all';         // current|archive|all

$allowed_types = ['budget','payments','finances','academic'];
if (!in_array($type, $allowed_types)) { die('Invalid report type.'); }

// ── Helpers ───────────────────────────────────────────────────────────────────
function fmt($n) { return 'UGX ' . number_format((float)$n, 0); }
function tbl_exists($db, $t) {
    try { $db->query("SELECT 1 FROM `$t` LIMIT 1"); return true; }
    catch (Exception $e) { return false; }
}

// ── Branch list ───────────────────────────────────────────────────────────────
$branches_stmt = $db->prepare("SELECT * FROM branches ORDER BY name");
$branches_stmt->execute();
$all_branches = $branches_stmt->fetchAll(PDO::FETCH_ASSOC);
$branch_map = array_column($all_branches, 'name', 'id');

// ── Build WHERE clause — prefix used in BOTH the SQL placeholder and param key ──
function build_where($date_col, $date_from, $date_to, $term_col, $od_term, $year_col, $od_year, $branch_col, $od_branch, &$params, $prefix = '') {
    $w = '1=1';
    if ($date_from) { $w .= " AND $date_col >= :{$prefix}df";    $params[":{$prefix}df"]   = $date_from; }
    if ($date_to)   { $w .= " AND $date_col <= :{$prefix}dt";    $params[":{$prefix}dt"]   = $date_to;   }
    if ($od_term)   { $w .= " AND $term_col = :{$prefix}term";   $params[":{$prefix}term"] = $od_term;   }
    if ($od_year)   { $w .= " AND $year_col = :{$prefix}yr";     $params[":{$prefix}yr"]   = $od_year;   }
    if ($od_branch && $branch_col) {
                      $w .= " AND $branch_col = :{$prefix}br";   $params[":{$prefix}br"]   = $od_branch; }
    return $w;
}

// ── Fetch data depending on type ─────────────────────────────────────────────
$rows_live    = [];
$rows_archive = [];

// ────────────────────────── BUDGET ──────────────────────────────────────────
if ($type === 'budget') {

    // INCOME — live
    $p = [];
    $w = build_where('bi.entry_date',$date_from,$date_to,'bi.term',$od_term,'bi.academic_year',$od_year,'bi.branch_id',$od_branch,$p,'li_');
    $br_join = $od_branch ? '' : '';
    $stmt = $db->prepare("SELECT bi.*, b.name AS branch_name, 'income' AS rtype, 'current' AS source
        FROM budget_income bi LEFT JOIN branches b ON bi.branch_id=b.id WHERE $w ORDER BY bi.entry_date DESC");
    $stmt->execute($p); $inc_live = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // INCOME — archive
    $inc_arch = [];
    if (tbl_exists($db,'archive_budget_income') && in_array($scope,['archive','all'])) {
        $p2 = [];
        $w2 = build_where('abi.entry_date',$date_from,$date_to,'abi.term',$od_term,'abi.academic_year',$od_year,'abi.branch_id',$od_branch,$p2,'ai_');
        $stmt = $db->prepare("SELECT abi.*, b.name AS branch_name, 'income' AS rtype, 'archive' AS source
            FROM archive_budget_income abi LEFT JOIN branches b ON abi.branch_id=b.id WHERE $w2 ORDER BY abi.entry_date DESC");
        $stmt->execute($p2); $inc_arch = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // EXPENSE — live
    $p3 = [];
    $w3 = build_where('be.entry_date',$date_from,$date_to,'be.term',$od_term,'be.academic_year',$od_year,'be.branch_id',$od_branch,$p3,'le_');
    $stmt = $db->prepare("SELECT be.*, b.name AS branch_name, 'expense' AS rtype, 'current' AS source
        FROM budget_expense be LEFT JOIN branches b ON be.branch_id=b.id WHERE $w3 ORDER BY be.entry_date DESC");
    $stmt->execute($p3); $exp_live = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // EXPENSE — archive
    $exp_arch = [];
    if (tbl_exists($db,'archive_budget_expense') && in_array($scope,['archive','all'])) {
        $p4 = [];
        $w4 = build_where('abe.entry_date',$date_from,$date_to,'abe.term',$od_term,'abe.academic_year',$od_year,'abe.branch_id',$od_branch,$p4,'ae_');
        $stmt = $db->prepare("SELECT abe.*, b.name AS branch_name, 'expense' AS rtype, 'archive' AS source
            FROM archive_budget_expense abe LEFT JOIN branches b ON abe.branch_id=b.id WHERE $w4 ORDER BY abe.entry_date DESC");
        $stmt->execute($p4); $exp_arch = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $inc_rows = $scope === 'current' ? $inc_live : ($scope === 'archive' ? $inc_arch : array_merge($inc_live, $inc_arch));
    $exp_rows = $scope === 'current' ? $exp_live : ($scope === 'archive' ? $exp_arch : array_merge($exp_live, $exp_arch));
    usort($inc_rows, fn($a,$b) => strcmp($b['entry_date'],$a['entry_date']));
    usort($exp_rows, fn($a,$b) => strcmp($b['entry_date'],$a['entry_date']));
    $inc_total = array_sum(array_column($inc_rows,'amount'));
    $exp_total = array_sum(array_column($exp_rows,'amount'));
    $net       = $inc_total - $exp_total;
}

// ──────────────────── PAYMENTS / FINANCES ────────────────────────────────────
if ($type === 'payments' || $type === 'finances') {

    // LIVE payments
    $p = [];
    $fr_branch_clause = $od_branch ? ' AND s.branch_id = :br ' : '';
    if ($od_branch) $p[':br'] = $od_branch;
    $fr_where = '1=1';
    if ($date_from) { $fr_where .= ' AND fr.transaction_date >= :df';   $p[':df']   = $date_from; }
    if ($date_to)   { $fr_where .= ' AND fr.transaction_date <= :dt';   $p[':dt']   = $date_to;   }
    if ($od_term)   { $fr_where .= ' AND fr.term = :term';              $p[':term'] = $od_term;   }
    if ($od_year)   { $fr_where .= ' AND fr.academic_year = :yr';       $p[':yr']   = $od_year;   }

    $stmt = $db->prepare("SELECT fr.*, s.full_name AS student_name, s.admission_number,
                          s.class, b.name AS branch_name, 'current' AS source
                   FROM financial_records fr
                   LEFT JOIN students s ON fr.student_id = s.id
                   LEFT JOIN branches b ON s.branch_id = b.id
                   WHERE $fr_where $fr_branch_clause
                   ORDER BY fr.transaction_date DESC");
    $stmt->execute($p); $rows_live = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ARCHIVE payments
    $rows_archive = [];
    if (tbl_exists($db,'archive_financial_records') && in_array($scope,['archive','all'])) {
        $p2 = [];
        $afr_branch = $od_branch ? ' AND s.branch_id = :br2 ' : '';
        if ($od_branch) $p2[':br2'] = $od_branch;
        $afr_where = '1=1';
        if ($date_from) { $afr_where .= ' AND afr.transaction_date >= :df2';   $p2[':df2']   = $date_from; }
        if ($date_to)   { $afr_where .= ' AND afr.transaction_date <= :dt2';   $p2[':dt2']   = $date_to;   }
        if ($od_term)   { $afr_where .= ' AND afr.term = :term2';              $p2[':term2'] = $od_term;   }
        if ($od_year)   { $afr_where .= ' AND afr.academic_year = :yr2';       $p2[':yr2']   = $od_year;   }

        $stmt = $db->prepare("SELECT afr.*, s.full_name AS student_name, s.admission_number,
                              s.class, b.name AS branch_name, 'archive' AS source
                       FROM archive_financial_records afr
                       LEFT JOIN students s ON afr.student_id = s.id
                       LEFT JOIN branches b ON s.branch_id = b.id
                       WHERE $afr_where $afr_branch
                       ORDER BY afr.transaction_date DESC");
        $stmt->execute($p2); $rows_archive = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $pay_rows = $scope === 'current' ? $rows_live :
               ($scope === 'archive' ? $rows_archive :
                array_merge($rows_live, $rows_archive));
    usort($pay_rows, fn($a,$b) => strcmp($b['transaction_date'],$a['transaction_date']));
    $pay_total = array_sum(array_column($pay_rows,'amount'));
}

// ──────────────────── ACADEMIC ────────────────────────────────────────────────
if ($type === 'academic') {
    $p = [];
    $ac_where = '1=1';
    if ($date_from) { $ac_where .= ' AND ar.created_at >= :df';            $p[':df']   = $date_from; }
    if ($date_to)   { $ac_where .= ' AND DATE(ar.created_at) <= :dt';      $p[':dt']   = $date_to;   }
    if ($od_term)   { $ac_where .= ' AND ar.term = :term';                 $p[':term'] = $od_term;   }
    if ($od_year)   { $ac_where .= ' AND ar.academic_year = :yr';          $p[':yr']   = $od_year;   }
    if ($od_branch) { $ac_where .= ' AND s.branch_id = :br';               $p[':br']   = $od_branch; }

    $stmt = $db->prepare("SELECT ar.*, s.full_name AS student_name, s.admission_number,
                          s.class, b.name AS branch_name, u.full_name AS teacher_name
                   FROM academic_records ar
                   LEFT JOIN students s ON ar.student_id = s.id
                   LEFT JOIN branches b ON s.branch_id = b.id
                   LEFT JOIN users u ON ar.teacher_id = u.id
                   WHERE $ac_where
                   ORDER BY ar.academic_year DESC, ar.term, s.full_name");
    $stmt->execute($p);
    $ac_rows   = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $ac_total  = count($ac_rows);
    $tot_score = array_sum(array_column($ac_rows,'score'));
    $tot_max   = array_sum(array_column($ac_rows,'max_score'));
    $avg_pct   = $tot_max > 0 ? round($tot_score / $tot_max * 100, 1) : 0;
}

// ── Labels ────────────────────────────────────────────────────────────────────
$type_labels = ['budget'=>'Budget Report','payments'=>'Payments Report','finances'=>'Finance Report','academic'=>'Academic Records Report'];
$report_title = $type_labels[$type];
$branch_label = $od_branch ? ($branch_map[$od_branch] ?? 'Unknown Branch') : 'All Branches';
$period_label = '';
if ($date_from && $date_to) $period_label = date('d M Y', strtotime($date_from)) . ' — ' . date('d M Y', strtotime($date_to));
elseif ($date_from)         $period_label = 'From ' . date('d M Y', strtotime($date_from));
elseif ($date_to)           $period_label = 'Up to ' . date('d M Y', strtotime($date_to));
else                        $period_label = 'All dates';
if ($od_term) $period_label .= ' | ' . $od_term;
if ($od_year) $period_label .= ' / ' . $od_year;
$scope_label = ['current'=>'Current Term Only','archive'=>'Archive Only','all'=>'Current + Archive'][$scope] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title><?php echo htmlspecialchars($report_title); ?> — <?php echo htmlspecialchars($period_label); ?></title>
<style>
  *{box-sizing:border-box;margin:0;padding:0}
  body{font-family:'Segoe UI',Arial,sans-serif;font-size:10pt;color:#1a1a2e;background:#fff;padding:16px}

  /* ── Header ── */
  .rpt-header{display:flex;align-items:center;gap:16px;border-bottom:3px solid #1a3a8f;padding-bottom:12px;margin-bottom:18px}
  .rpt-header img{width:72px;height:72px;object-fit:contain;border-radius:50%;border:3px solid #f0c040;padding:2px;background:#fff}
  .rpt-header-text h1{font-size:16pt;color:#1a3a8f;margin-bottom:2px}
  .rpt-header-text p{font-size:9pt;color:#555;margin:1px 0}
  .rpt-header-text .badge-scope{display:inline-block;background:#6f42c1;color:#fff;font-size:7.5pt;padding:2px 8px;border-radius:10px;margin-top:3px}

  /* ── Summary cards ── */
  .summary-row{display:flex;gap:12px;margin-bottom:18px;flex-wrap:wrap}
  .summary-card{flex:1;min-width:150px;border-radius:8px;padding:10px 14px;background:#f4f6ff;border-left:4px solid #1a3a8f}
  .summary-card.green{border-color:#28a745;background:#f0fff4}
  .summary-card.red{border-color:#dc3545;background:#fff5f5}
  .summary-card.blue{border-color:#007bff;background:#f0f8ff}
  .summary-card.purple{border-color:#6f42c1;background:#f8f4ff}
  .summary-card label{display:block;font-size:7.5pt;color:#888;text-transform:uppercase;letter-spacing:.5px;margin-bottom:3px}
  .summary-card .val{font-size:13pt;font-weight:700;color:#1a1a2e}
  .summary-card .val.green{color:#28a745}.summary-card .val.red{color:#dc3545}.summary-card .val.blue{color:#1a3a8f}.summary-card .val.purple{color:#6f42c1}

  /* ── Section heading ── */
  .section-title{font-size:11pt;font-weight:700;color:#1a3a8f;border-bottom:2px solid #e0e6ff;padding-bottom:4px;margin:16px 0 8px}

  /* ── Table ── */
  table{width:100%;border-collapse:collapse;font-size:8.5pt;margin-bottom:14px}
  thead th{background:#1a3a8f;color:#fff;padding:6px 8px;text-align:left;white-space:nowrap}
  thead th.r{text-align:right}
  tbody td{padding:5px 8px;border-bottom:1px solid #eef0f8}
  tbody tr:nth-child(even) td{background:#f9faff}
  tfoot td,tfoot th{padding:6px 8px;font-weight:700;background:#e8ecff;border-top:2px solid #1a3a8f}
  tfoot .r{text-align:right}
  .badge{display:inline-block;padding:2px 7px;border-radius:10px;font-size:7.5pt;font-weight:600;color:#fff}
  .badge-success{background:#28a745}.badge-danger{background:#dc3545}.badge-info{background:#17a2b8}
  .badge-secondary{background:#6c757d}.badge-primary{background:#007bff}.badge-warning{background:#ffc107;color:#000}
  .badge-archive{background:#6f42c1}
  .r{text-align:right}

  /* ── No data ── */
  .no-data{text-align:center;color:#aaa;padding:20px;font-style:italic}

  /* ── Footer ── */
  .rpt-footer{margin-top:24px;border-top:1px solid #ccc;padding-top:8px;font-size:7.5pt;color:#aaa;text-align:center}

  /* ── Print controls (hidden when printing) ── */
  .no-print{margin-bottom:14px}
  @media print{
    .no-print{display:none!important}
    body{padding:6mm}
    @page{margin:12mm;size:A4 landscape}
  }
</style>
</head>
<body>

<!-- ── Print / Back controls ── -->
<div class="no-print" style="display:flex;gap:8px;align-items:center">
  <button onclick="window.print()" style="background:#1a3a8f;color:#fff;border:none;padding:8px 20px;border-radius:6px;cursor:pointer;font-size:10pt">
    🖨️ Print / Save PDF
  </button>
  <button onclick="window.close()" style="background:#6c757d;color:#fff;border:none;padding:8px 16px;border-radius:6px;cursor:pointer;font-size:10pt">
    ✕ Close
  </button>
  <span style="color:#888;font-size:9pt;margin-left:8px">Tip: Use your browser's <strong>Print → Save as PDF</strong> to save a copy.</span>
</div>

<!-- ── Report header ── -->
<div class="rpt-header">
  <img src="assets/images/logo.jpeg" alt="Logo">
  <div class="rpt-header-text">
    <h1><?php echo htmlspecialchars(APP_NAME); ?></h1>
    <p><strong><?php echo htmlspecialchars($report_title); ?></strong></p>
    <p>Period: <strong><?php echo htmlspecialchars($period_label); ?></strong></p>
    <p>Branch: <strong><?php echo htmlspecialchars($branch_label); ?></strong>
       &nbsp;&nbsp; Generated: <strong><?php echo date('d M Y, h:i A'); ?></strong>
       &nbsp;&nbsp; By: <strong><?php echo htmlspecialchars($_SESSION['full_name'] ?? 'System'); ?></strong>
    </p>
    <span class="badge-scope"><?php echo htmlspecialchars($scope_label); ?></span>
  </div>
</div>

<?php /* ════════════════════════════════════════════════════════════
   BUDGET REPORT
═══════════════════════════════════════════════════════════ */ ?>
<?php if ($type === 'budget'): ?>

<div class="summary-row">
  <div class="summary-card green"><label>Total Income</label><div class="val green"><?php echo fmt($inc_total); ?></div></div>
  <div class="summary-card red"><label>Total Expenses</label><div class="val red"><?php echo fmt($exp_total); ?></div></div>
  <div class="summary-card <?php echo $net>=0?'blue':'red'; ?>"><label>Net Balance</label><div class="val <?php echo $net>=0?'blue':'red'; ?>"><?php echo fmt($net); ?></div></div>
  <div class="summary-card"><label>Income Entries</label><div class="val"><?php echo count($inc_rows); ?></div></div>
  <div class="summary-card"><label>Expense Entries</label><div class="val"><?php echo count($exp_rows); ?></div></div>
</div>

<!-- Income -->
<div class="section-title">📥 Income Records</div>
<?php if (empty($inc_rows)): ?>
  <p class="no-data">No income records for the selected period.</p>
<?php else: ?>
<table>
  <thead><tr>
    <th>Date</th><th>Branch</th><th>Term</th><th>Year</th><th>Category</th><th>Description</th><th>Source</th><th class="r">Amount</th>
  </tr></thead>
  <tbody>
  <?php foreach ($inc_rows as $r): ?>
  <tr>
    <td><?php echo htmlspecialchars($r['entry_date']); ?></td>
    <td><?php echo htmlspecialchars($r['branch_name'] ?? '—'); ?></td>
    <td><?php echo htmlspecialchars($r['term']); ?></td>
    <td><?php echo htmlspecialchars($r['academic_year']); ?></td>
    <td><span class="badge badge-success"><?php echo htmlspecialchars($r['category']); ?></span></td>
    <td><?php echo htmlspecialchars($r['description'] ?: '—'); ?></td>
    <td><?php if ($r['source']==='archive'): ?><span class="badge badge-archive">Archive</span><?php else: ?><span class="badge badge-info">Current</span><?php endif; ?></td>
    <td class="r"><?php echo fmt($r['amount']); ?></td>
  </tr>
  <?php endforeach; ?>
  </tbody>
  <tfoot><tr><td colspan="7" class="r">Total Income</td><td class="r"><?php echo fmt($inc_total); ?></td></tr></tfoot>
</table>
<?php endif; ?>

<!-- Expenses -->
<div class="section-title">📤 Expense Records</div>
<?php if (empty($exp_rows)): ?>
  <p class="no-data">No expense records for the selected period.</p>
<?php else: ?>
<table>
  <thead><tr>
    <th>Date</th><th>Branch</th><th>Term</th><th>Year</th><th>Category</th><th>Description</th><th>Source</th><th class="r">Amount</th>
  </tr></thead>
  <tbody>
  <?php foreach ($exp_rows as $r): ?>
  <tr>
    <td><?php echo htmlspecialchars($r['entry_date']); ?></td>
    <td><?php echo htmlspecialchars($r['branch_name'] ?? '—'); ?></td>
    <td><?php echo htmlspecialchars($r['term']); ?></td>
    <td><?php echo htmlspecialchars($r['academic_year']); ?></td>
    <td><span class="badge badge-danger"><?php echo htmlspecialchars($r['category']); ?></span></td>
    <td><?php echo htmlspecialchars($r['description'] ?: '—'); ?></td>
    <td><?php if ($r['source']==='archive'): ?><span class="badge badge-archive">Archive</span><?php else: ?><span class="badge badge-info">Current</span><?php endif; ?></td>
    <td class="r"><?php echo fmt($r['amount']); ?></td>
  </tr>
  <?php endforeach; ?>
  </tbody>
  <tfoot><tr><td colspan="7" class="r">Total Expenses</td><td class="r"><?php echo fmt($exp_total); ?></td></tr></tfoot>
</table>
<?php endif; ?>

<?php /* ════════════════════════════════════════════════════════════
   PAYMENTS / FINANCES REPORT
═══════════════════════════════════════════════════════════ */ ?>
<?php elseif ($type === 'payments' || $type === 'finances'): ?>

<?php
// Group totals
$by_branch = [];
foreach ($pay_rows as $r) {
    $bn = $r['branch_name'] ?? 'Unknown';
    $by_branch[$bn] = ($by_branch[$bn] ?? 0) + (float)$r['amount'];
}
arsort($by_branch);
?>

<div class="summary-row">
  <div class="summary-card green"><label>Total Collected</label><div class="val green"><?php echo fmt($pay_total); ?></div></div>
  <div class="summary-card"><label>Transactions</label><div class="val"><?php echo count($pay_rows); ?></div></div>
  <div class="summary-card"><label>Students</label><div class="val"><?php echo count(array_unique(array_column($pay_rows,'student_id'))); ?></div></div>
  <div class="summary-card"><label>Branches</label><div class="val"><?php echo count($by_branch); ?></div></div>
</div>

<?php if (!empty($by_branch)): ?>
<div class="section-title">🏫 Collection by Branch</div>
<table style="max-width:420px">
  <thead><tr><th>Branch</th><th class="r">Total Collected</th></tr></thead>
  <tbody>
  <?php foreach ($by_branch as $bn => $amt): ?>
  <tr><td><?php echo htmlspecialchars($bn); ?></td><td class="r"><?php echo fmt($amt); ?></td></tr>
  <?php endforeach; ?>
  </tbody>
  <tfoot><tr><td class="r">Grand Total</td><td class="r"><?php echo fmt($pay_total); ?></td></tr></tfoot>
</table>
<?php endif; ?>

<div class="section-title">💰 Payment Transactions</div>
<?php if (empty($pay_rows)): ?>
  <p class="no-data">No payment records for the selected period.</p>
<?php else: ?>
<table>
  <thead><tr>
    <th>Date</th><th>Student</th><th>Adm. No.</th><th>Class</th><th>Branch</th>
    <th>Type</th><th>Method</th><th>Term</th><th>Year</th><th>Source</th><th class="r">Amount</th>
  </tr></thead>
  <tbody>
  <?php foreach ($pay_rows as $r): ?>
  <tr>
    <td><?php echo htmlspecialchars($r['transaction_date']); ?></td>
    <td><?php echo htmlspecialchars($r['student_name'] ?? '—'); ?></td>
    <td><?php echo htmlspecialchars($r['admission_number'] ?? '—'); ?></td>
    <td><?php echo htmlspecialchars($r['class'] ?? '—'); ?></td>
    <td><?php echo htmlspecialchars($r['branch_name'] ?? '—'); ?></td>
    <td><span class="badge badge-<?php echo $r['transaction_type']==='fee_payment'?'success':'info'; ?>">
        <?php echo htmlspecialchars(ucwords(str_replace('_',' ',$r['transaction_type']))); ?></span></td>
    <td><?php echo htmlspecialchars(ucfirst($r['payment_method'] ?? '—')); ?></td>
    <td><?php echo htmlspecialchars($r['term'] ?? '—'); ?></td>
    <td><?php echo htmlspecialchars($r['academic_year'] ?? '—'); ?></td>
    <td><?php if ($r['source']==='archive'): ?><span class="badge badge-archive">Archive</span><?php else: ?><span class="badge badge-info">Current</span><?php endif; ?></td>
    <td class="r"><?php echo fmt($r['amount']); ?></td>
  </tr>
  <?php endforeach; ?>
  </tbody>
  <tfoot><tr><td colspan="10" class="r">Total Collected</td><td class="r"><?php echo fmt($pay_total); ?></td></tr></tfoot>
</table>
<?php endif; ?>

<?php /* ════════════════════════════════════════════════════════════
   ACADEMIC REPORT
═══════════════════════════════════════════════════════════ */ ?>
<?php elseif ($type === 'academic'): ?>

<?php
$grade_dist = [];
foreach ($ac_rows as $r) { $grade_dist[$r['grade']] = ($grade_dist[$r['grade']] ?? 0) + 1; }
krsort($grade_dist);
?>

<div class="summary-row">
  <div class="summary-card"><label>Total Records</label><div class="val"><?php echo $ac_total; ?></div></div>
  <div class="summary-card green"><label>Average Score</label><div class="val green"><?php echo $avg_pct; ?>%</div></div>
  <div class="summary-card blue"><label>Students</label><div class="val blue"><?php echo count(array_unique(array_column($ac_rows,'student_id'))); ?></div></div>
  <div class="summary-card purple"><label>Subjects</label><div class="val purple"><?php echo count(array_unique(array_column($ac_rows,'subject'))); ?></div></div>
</div>

<?php if (!empty($grade_dist)): ?>
<div class="section-title">📊 Grade Distribution</div>
<table style="max-width:360px">
  <thead><tr><th>Grade</th><th>Count</th><th class="r">% of Total</th></tr></thead>
  <tbody>
  <?php foreach ($grade_dist as $g => $cnt): ?>
  <tr>
    <td><?php echo htmlspecialchars($g); ?></td>
    <td><?php echo $cnt; ?></td>
    <td class="r"><?php echo $ac_total > 0 ? round($cnt/$ac_total*100,1) : 0; ?>%</td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<div class="section-title">📝 Academic Records</div>
<?php if (empty($ac_rows)): ?>
  <p class="no-data">No academic records for the selected period.</p>
<?php else: ?>
<table>
  <thead><tr>
    <th>Student</th><th>Adm. No.</th><th>Class</th><th>Branch</th>
    <th>Subject</th><th>Type</th><th>Score</th><th>%</th><th>Grade</th>
    <th>Term</th><th>Year</th><th>Teacher</th>
  </tr></thead>
  <tbody>
  <?php foreach ($ac_rows as $r):
    $pct = $r['max_score'] > 0 ? round($r['score']/$r['max_score']*100,1) : 0;
    $gc  = in_array($r['grade'],['A+','A']) ? 'success' :
          (in_array($r['grade'],['B+','B']) ? 'primary' :
          (in_array($r['grade'],['C+','C']) ? 'info' :
          (in_array($r['grade'],['D+','D']) ? 'warning' : 'danger')));
  ?>
  <tr>
    <td><?php echo htmlspecialchars($r['student_name'] ?? '—'); ?></td>
    <td><?php echo htmlspecialchars($r['admission_number'] ?? '—'); ?></td>
    <td><?php echo htmlspecialchars($r['class'] ?? '—'); ?></td>
    <td><?php echo htmlspecialchars($r['branch_name'] ?? '—'); ?></td>
    <td><?php echo htmlspecialchars($r['subject']); ?></td>
    <td><span class="badge badge-secondary"><?php echo htmlspecialchars(ucfirst($r['assessment_type'])); ?></span></td>
    <td><?php echo $r['score'].'/'.$r['max_score']; ?></td>
    <td><?php echo $pct; ?>%</td>
    <td><span class="badge badge-<?php echo $gc; ?>"><?php echo htmlspecialchars($r['grade']); ?></span></td>
    <td><?php echo htmlspecialchars($r['term']); ?></td>
    <td><?php echo htmlspecialchars($r['academic_year']); ?></td>
    <td><?php echo htmlspecialchars($r['teacher_name'] ?? '—'); ?></td>
  </tr>
  <?php endforeach; ?>
  </tbody>
  <tfoot><tr><td colspan="11" class="r">Total Records</td><td><?php echo $ac_total; ?></td></tr></tfoot>
</table>
<?php endif; ?>

<?php endif; // type switch ?>

<div class="rpt-footer">
  Sara and Joy Schools Management System &mdash; Report generated on <?php echo date('d M Y, h:i A'); ?> &mdash; <?php echo date('Y'); ?>
</div>

</body>
</html>
