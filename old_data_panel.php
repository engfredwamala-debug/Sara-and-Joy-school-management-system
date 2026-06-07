<?php
/**
 * old_data_panel.php
 * Reusable "Old Data" panel — included by budget, payments, finances and academic modules.
 *
 * Expects:
 *   $db          — active PDO connection
 *   $branches    — array of branch rows (id, name)
 *   $panel_type  — 'budget' | 'payments' | 'finances' | 'academic'
 */

$od_term   = $_GET['od_term']   ?? '';
$od_year   = $_GET['od_year']   ?? '';
$od_branch = $_GET['od_branch'] ?? '';

// ── Detect which archive tables exist ────────────────────────────────────────
if (!function_exists('old_table_exists')) {
    function old_table_exists($db, $table) {
        try { $db->query("SELECT 1 FROM `$table` LIMIT 1"); return true; }
        catch (Exception $e) { return false; }
    }
}
if (!function_exists('old_get_term_years')) {
    function old_get_term_years($db, $tables) {
        $rows = [];
        foreach ($tables as $tbl) {
            try {
                $r = $db->query("SELECT DISTINCT term, academic_year FROM `$tbl` ORDER BY academic_year DESC, term")->fetchAll(PDO::FETCH_ASSOC);
                $rows = array_merge($rows, $r);
            } catch (Exception $e) {}
        }
        $seen = []; $unique = [];
        foreach ($rows as $r) {
            $key = $r['term'].'|'.$r['academic_year'];
            if (!isset($seen[$key])) { $seen[$key] = 1; $unique[] = $r; }
        }
        return $unique;
    }
}

if (!function_exists('old_short_term_label')) {
    function old_short_term_label($term) {
        switch ($term) {
            case 'First Term': return 'T1';
            case 'Second Term': return 'T2';
            case 'Third Term': return 'T3';
            default: return $term ?: '—';
        }
    }
}

$has_arch_fin = old_table_exists($db, 'archive_financial_records');
$has_arch_inc = old_table_exists($db, 'archive_budget_income');
$has_arch_exp = old_table_exists($db, 'archive_budget_expense');

$arch_tables_for_panel = [];
if ($panel_type === 'budget')   $arch_tables_for_panel = ['archive_budget_income','archive_budget_expense'];
if ($panel_type === 'payments') $arch_tables_for_panel = ['archive_financial_records'];
if ($panel_type === 'finances') $arch_tables_for_panel = ['archive_financial_records'];
if ($panel_type === 'academic') $arch_tables_for_panel = [];

if ($panel_type === 'academic') {
    $available_periods = [];
    try {
        $available_periods = $db->query("SELECT DISTINCT term, academic_year FROM academic_records ORDER BY academic_year DESC, term")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}
} else {
    $available_periods = old_get_term_years($db, $arch_tables_for_panel);
}
?>

<!-- ═══════════════════════════════════════════
     PERIOD REPORT MODAL  (outside collapse so
     the page-header "Period Report" button works)
═══════════════════════════════════════════════ -->
<div class="modal fade" id="printReportModal_<?php echo $panel_type; ?>" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header text-white" style="background:linear-gradient(135deg,#1a3a8f,#0d1b4b)">
                <h5 class="modal-title"><i class="fas fa-print me-2"></i>Print / Export Period Report</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-3">
                    Select a date range to print. Leave dates blank to include <strong>all records ever</strong>.
                    <em>"To Date"</em> defaults to today — useful for an up-to-date report.
                </p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">📅 From Date</label>
                        <input type="date" class="form-control" id="rpt_from_<?php echo $panel_type; ?>">
                        <small class="text-muted">Leave blank = from the very beginning</small>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">📅 To Date</label>
                        <input type="date" class="form-control" id="rpt_to_<?php echo $panel_type; ?>" value="<?php echo date('Y-m-d'); ?>">
                        <small class="text-muted">Defaults to today</small>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Term <span class="text-muted fw-normal small">(optional)</span></label>
                        <select class="form-select" id="rpt_term_<?php echo $panel_type; ?>">
                            <option value="">All Terms</option>
                            <?php foreach (['First Term','Second Term','Third Term'] as $t): ?>
                                <option value="<?php echo $t; ?>" <?php echo $od_term===$t?'selected':''; ?>><?php echo $t; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Academic Year <span class="text-muted fw-normal small">(optional)</span></label>
                        <input type="text" class="form-control" id="rpt_year_<?php echo $panel_type; ?>"
                               placeholder="e.g. 2024/2025"
                               value="<?php echo htmlspecialchars($od_year); ?>">
                    </div>
                    <?php if (!empty($branches)): ?>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Branch</label>
                        <select class="form-select" id="rpt_branch_<?php echo $panel_type; ?>">
                            <option value="">All Branches</option>
                            <?php foreach ($branches as $b): ?>
                                <option value="<?php echo $b['id']; ?>" <?php echo $od_branch==$b['id']?'selected':''; ?>>
                                    <?php echo htmlspecialchars($b['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Data Source</label>
                        <div class="d-flex flex-wrap gap-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="rpt_scope_<?php echo $panel_type; ?>"
                                       value="all" id="scope_all_<?php echo $panel_type; ?>" checked>
                                <label class="form-check-label" for="scope_all_<?php echo $panel_type; ?>">
                                    <strong>All data</strong> <span class="text-muted small">(current + archived terms)</span>
                                </label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="rpt_scope_<?php echo $panel_type; ?>"
                                       value="current" id="scope_cur_<?php echo $panel_type; ?>">
                                <label class="form-check-label" for="scope_cur_<?php echo $panel_type; ?>">Current term only</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="rpt_scope_<?php echo $panel_type; ?>"
                                       value="archive" id="scope_arc_<?php echo $panel_type; ?>">
                                <label class="form-check-label" for="scope_arc_<?php echo $panel_type; ?>">Archive only</label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-dark"
                        onclick="openPrintReport('<?php echo $panel_type; ?>')">
                    <i class="fas fa-external-link-alt me-1"></i> Open Report
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════
     OLD DATA COLLAPSIBLE PANEL
═══════════════════════════════════════ -->
<div class="card mb-4" style="border:1px solid #6f42c1">
    <div class="card-header d-flex align-items-center gap-2"
         style="background:linear-gradient(135deg,#6f42c1,#4a1e8a);color:#fff;cursor:pointer"
         data-bs-toggle="collapse" data-bs-target="#oldDataCollapse_<?php echo $panel_type; ?>" aria-expanded="false">
        <i class="fas fa-history fa-lg"></i>
        <div>
            <span class="fw-bold fs-6">Previous Terms / Old Data</span>
            <span class="d-block small opacity-75">View archived records from past terms</span>
        </div>
        <span class="ms-auto badge bg-warning text-dark">
            <?php echo count($available_periods); ?> period<?php echo count($available_periods)!==1?'s':''; ?> available
        </span>
        <i class="fas fa-chevron-down ms-2"></i>
    </div>

    <div class="collapse" id="oldDataCollapse_<?php echo $panel_type; ?>">
        <div class="card-body" style="background:#faf7ff">

            <!-- Filter bar -->
            <form method="GET" class="row g-2 mb-3 align-items-end p-3 bg-white rounded border">
                <?php foreach ($_GET as $k => $v): if (in_array($k,['od_term','od_year','od_branch','show_old'])) continue; ?>
                    <input type="hidden" name="<?php echo htmlspecialchars($k); ?>" value="<?php echo htmlspecialchars($v); ?>">
                <?php endforeach; ?>

                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Term</label>
                    <select class="form-select form-select-sm" name="od_term">
                        <option value="">All Terms</option>
                        <?php foreach (['First Term','Second Term','Third Term'] as $t): ?>
                            <option value="<?php echo $t; ?>" <?php echo $od_term===$t?'selected':''; ?>><?php echo $t; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Academic Year</label>
                    <input type="text" class="form-control form-control-sm" name="od_year"
                           placeholder="e.g. 2023/2024" value="<?php echo htmlspecialchars($od_year); ?>">
                    <div class="form-text small">Leave blank to delete all archived payments for the selected branch or for all branches.</div>
                </div>
                <?php if (!empty($branches)): ?>
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Branch</label>
                    <select class="form-select form-select-sm" name="od_branch">
                        <option value="">All Branches</option>
                        <?php foreach ($branches as $b): ?>
                            <option value="<?php echo $b['id']; ?>" <?php echo $od_branch==$b['id']?'selected':''; ?>>
                                <?php echo htmlspecialchars($b['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="col-md-2 d-flex align-items-end gap-1">
                    <button type="submit" name="show_old" value="1" class="btn btn-sm w-100"
                            style="background:#6f42c1;border-color:#6f42c1;color:#fff">
                        <i class="fas fa-search me-1"></i> View
                    </button>
                </div>
                <?php if (!empty($available_periods)): ?>
                <div class="col-12 mt-1">
                    <small class="text-muted"><i class="fas fa-info-circle me-1"></i>Quick load:
                        <?php foreach ($available_periods as $p): ?>
                            <a href="?<?php
                                $qp = $_GET;
                                $qp['od_term']  = $p['term'];
                                $qp['od_year']  = $p['academic_year'];
                                $qp['show_old'] = '1';
                                echo htmlspecialchars(http_build_query($qp));
                            ?>" class="badge bg-secondary text-white text-decoration-none me-1">
                                <?php echo htmlspecialchars($p['term'].' / '.$p['academic_year']); ?>
                            </a>
                        <?php endforeach; ?>
                    </small>
                </div>
                <?php endif; ?>
            </form>

            <?php if (isset($_GET['show_old'])): ?>
            <div class="row mb-3">
                <div class="col-12 text-end">
                    <button type="button" class="btn btn-danger btn-sm" onclick="prepareDeleteArchivedPeriod('<?php echo $panel_type; ?>')">
                        <i class="fas fa-trash me-1"></i> Delete Archived Period
                    </button>
                </div>
            </div>
            <?php endif; ?>

            <form method="POST" id="deleteArchivedDataForm_<?php echo $panel_type; ?>" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
                <input type="hidden" name="action" value="<?php echo $panel_type === 'budget' ? 'delete_archived_budget_period' : 'delete_archived_financials_period'; ?>">
                <input type="hidden" name="od_term" id="delete_archived_term_<?php echo $panel_type; ?>">
                <input type="hidden" name="od_year" id="delete_archived_year_<?php echo $panel_type; ?>">
                <input type="hidden" name="od_branch" id="delete_archived_branch_<?php echo $panel_type; ?>">
            </form>

            <?php if (isset($_GET['show_old'])): ?>

            <?php
            // ── WHERE clauses ─────────────────────────────────────────────
            $od_where  = '1=1'; $od_params = [];
            if ($od_term)   { $od_where .= ' AND term = :od_term';          $od_params[':od_term']   = $od_term; }
            if ($od_year)   { $od_where .= ' AND academic_year = :od_year'; $od_params[':od_year']   = $od_year; }
            if ($od_branch) { $od_where .= ' AND branch_id = :od_branch';   $od_params[':od_branch'] = $od_branch; }

            // financial_records branch filter via JOIN
            $od_fr_where = '1=1'; $od_fr_params = [];
            if ($od_term)   { $od_fr_where .= ' AND afr.term = :od_term';          $od_fr_params[':od_term']   = $od_term; }
            if ($od_year)   { $od_fr_where .= ' AND afr.academic_year = :od_year'; $od_fr_params[':od_year']   = $od_year; }
            if ($od_branch) { $od_fr_where .= ' AND s.branch_id = :od_branch';     $od_fr_params[':od_branch'] = $od_branch; }
            ?>

            <!-- ─────────── BUDGET ─────────── -->
            <?php if ($panel_type === 'budget'): ?>
                <?php
                $inc_rows = [];
                if ($has_arch_inc) {
                    $s = $db->prepare("SELECT abi.*, b.name as branch_name
                        FROM archive_budget_income abi LEFT JOIN branches b ON abi.branch_id=b.id
                        WHERE $od_where ORDER BY abi.entry_date DESC");
                    $s->execute($od_params); $inc_rows = $s->fetchAll(PDO::FETCH_ASSOC);
                }
                $exp_rows = [];
                if ($has_arch_exp) {
                    $s = $db->prepare("SELECT abe.*, b.name as branch_name
                        FROM archive_budget_expense abe LEFT JOIN branches b ON abe.branch_id=b.id
                        WHERE $od_where ORDER BY abe.entry_date DESC");
                    $s->execute($od_params); $exp_rows = $s->fetchAll(PDO::FETCH_ASSOC);
                }
                $inc_total = array_sum(array_column($inc_rows,'amount'));
                $exp_total = array_sum(array_column($exp_rows,'amount'));
                $net = $inc_total - $exp_total;
                ?>
                <div class="row g-3 mb-4">
                    <div class="col-md-4"><div class="card border-success"><div class="card-body py-2 d-flex justify-content-between align-items-center">
                        <div><p class="text-muted mb-0 small">Total Income</p><h5 class="text-success mb-0"><?php echo format_currency($inc_total); ?></h5></div>
                        <i class="fas fa-arrow-trend-up fa-2x text-success opacity-50"></i>
                    </div></div></div>
                    <div class="col-md-4"><div class="card border-danger"><div class="card-body py-2 d-flex justify-content-between align-items-center">
                        <div><p class="text-muted mb-0 small">Total Expenses</p><h5 class="text-danger mb-0"><?php echo format_currency($exp_total); ?></h5></div>
                        <i class="fas fa-arrow-trend-down fa-2x text-danger opacity-50"></i>
                    </div></div></div>
                    <div class="col-md-4"><div class="card border-primary"><div class="card-body py-2 d-flex justify-content-between align-items-center">
                        <div><p class="text-muted mb-0 small">Net Balance</p><h5 class="<?php echo $net>=0?'text-primary':'text-danger'; ?> mb-0"><?php echo format_currency($net); ?></h5></div>
                        <i class="fas fa-scale-balanced fa-2x text-primary opacity-50"></i>
                    </div></div></div>
                </div>

                <div class="card mb-3">
                    <div class="card-header bg-success text-white py-2 d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="fas fa-plus-circle me-2"></i>Archived Income <span class="badge bg-light text-success ms-1"><?php echo count($inc_rows); ?></span></h6>
                    </div>
                    <div class="table-responsive"><table class="table table-sm table-striped mb-0">
                        <thead><tr><th>Date</th><th>Branch</th><th>Category</th><th>Description</th><th>Term</th><th>Year</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                        <?php if (empty($inc_rows)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-3">No archived income records found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($inc_rows as $r): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($r['entry_date']); ?></td>
                                <td><?php echo htmlspecialchars($r['branch_name']??'—'); ?></td>
                                <td><span class="badge bg-success"><?php echo htmlspecialchars($r['category']); ?></span></td>
                                <td><?php echo htmlspecialchars($r['description']?:'—'); ?></td>
                                <td><?php echo htmlspecialchars($r['term']); ?></td>
                                <td><?php echo htmlspecialchars($r['academic_year']); ?></td>
                                <td class="text-end fw-bold"><?php echo format_currency($r['amount']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                            <tr class="table-success fw-bold"><td colspan="6">Total</td><td class="text-end"><?php echo format_currency($inc_total); ?></td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table></div>
                </div>

                <div class="card">
                    <div class="card-header bg-danger text-white py-2 d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="fas fa-minus-circle me-2"></i>Archived Expenses <span class="badge bg-light text-danger ms-1"><?php echo count($exp_rows); ?></span></h6>
                    </div>
                    <div class="table-responsive"><table class="table table-sm table-striped mb-0">
                        <thead><tr><th>Date</th><th>Branch</th><th>Category</th><th>Description</th><th>Term</th><th>Year</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                        <?php if (empty($exp_rows)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-3">No archived expense records found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($exp_rows as $r): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($r['entry_date']); ?></td>
                                <td><?php echo htmlspecialchars($r['branch_name']??'—'); ?></td>
                                <td><span class="badge bg-danger"><?php echo htmlspecialchars($r['category']); ?></span></td>
                                <td><?php echo htmlspecialchars($r['description']?:'—'); ?></td>
                                <td><?php echo htmlspecialchars($r['term']); ?></td>
                                <td><?php echo htmlspecialchars($r['academic_year']); ?></td>
                                <td class="text-end fw-bold"><?php echo format_currency($r['amount']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                            <tr class="table-danger fw-bold"><td colspan="6">Total</td><td class="text-end"><?php echo format_currency($exp_total); ?></td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table></div>
                </div>
            <?php endif; // budget ?>

            <!-- ─────────── PAYMENTS / FINANCES ─────────── -->
            <?php if ($panel_type === 'payments' || $panel_type === 'finances'): ?>
                <?php
                $pay_rows = []; $pay_total = 0;
                if ($has_arch_fin) {
                    $s = $db->prepare("SELECT afr.*, s.full_name as student_name, s.admission_number,
                                       s.class, b.name as branch_name
                                FROM archive_financial_records afr
                                LEFT JOIN students s ON afr.student_id=s.id
                                LEFT JOIN branches b ON s.branch_id=b.id
                                WHERE $od_fr_where
                                ORDER BY afr.academic_year DESC,
                                         CASE afr.term
                                            WHEN 'First Term' THEN 1
                                            WHEN 'Second Term' THEN 2
                                            WHEN 'Third Term' THEN 3
                                            ELSE 4
                                         END,
                                         afr.transaction_date DESC");
                    $s->execute($od_fr_params);
                    $pay_rows  = $s->fetchAll(PDO::FETCH_ASSOC);
                    $pay_total = array_sum(array_column($pay_rows,'amount'));
                }
                ?>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="mb-0 fw-bold" style="color:#6f42c1">
                        <i class="fas fa-money-bill-wave me-2"></i>Archived Payments
                        <span class="badge ms-2" style="background:#6f42c1"><?php echo count($pay_rows); ?></span>
                    </h6>
                    <strong class="text-success">Total: <?php echo format_currency($pay_total); ?></strong>
                </div>
                <?php if (!$has_arch_fin): ?>
                    <div class="alert alert-info"><i class="fas fa-info-circle me-2"></i>No archive table found yet. Archives are created when a term reset is performed.</div>
                <?php else: ?>
                <div class="table-responsive"><table class="table table-sm table-striped mb-0">
                    <thead><tr>
                        <th>Date</th><th>Student</th><th>Adm. No.</th><th>Class</th>
                        <th>Branch</th><th>Type</th><th>Method</th><th>Academic Year</th><th>Term</th><th class="text-end">Amount</th>
                    </tr></thead>
                    <tbody>
                    <?php if (empty($pay_rows)): ?>
                        <tr><td colspan="10" class="text-center text-muted py-3">No archived payment records found for this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($pay_rows as $r): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($r['transaction_date']); ?></td>
                            <td><strong><?php echo htmlspecialchars($r['student_name']??'—'); ?></strong></td>
                            <td><?php echo htmlspecialchars($r['admission_number']??'—'); ?></td>
                            <td><?php echo htmlspecialchars($r['class']??'—'); ?></td>
                            <td><?php echo htmlspecialchars($r['branch_name']??'—'); ?></td>
                            <td><span class="badge bg-<?php echo $r['transaction_type']==='fee_payment'?'success':'info'; ?>">
                                <?php echo htmlspecialchars(ucwords(str_replace('_',' ',$r['transaction_type']))); ?></span></td>
                            <td><?php echo htmlspecialchars(ucfirst($r['payment_method']??'—')); ?></td>
                            <td><?php echo htmlspecialchars($r['academic_year']??'—'); ?></td>
                            <td><?php echo htmlspecialchars(old_short_term_label($r['term']??'')); ?></td>
                            <td class="text-end fw-bold text-success"><?php echo format_currency($r['amount']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <tr class="table-success fw-bold"><td colspan="9">Total Collected</td><td class="text-end"><?php echo format_currency($pay_total); ?></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table></div>
                <?php endif; ?>
            <?php endif; // payments/finances ?>

            <!-- ─────────── ACADEMIC ─────────── -->
            <?php if ($panel_type === 'academic'): ?>
                <?php
                $ac_where = '1=1'; $ac_params = [];
                if ($od_term)   { $ac_where .= ' AND ar.term = :od_term';          $ac_params[':od_term']   = $od_term; }
                if ($od_year)   { $ac_where .= ' AND ar.academic_year = :od_year'; $ac_params[':od_year']   = $od_year; }
                if ($od_branch) { $ac_where .= ' AND s.branch_id = :od_branch';    $ac_params[':od_branch'] = $od_branch; }

                $s = $db->prepare("SELECT ar.*, s.full_name as student_name, s.admission_number, s.class,
                                          b.name as branch_name, u.full_name as teacher_name
                            FROM academic_records ar
                            LEFT JOIN students s ON ar.student_id=s.id
                            LEFT JOIN branches b ON s.branch_id=b.id
                            LEFT JOIN users u ON ar.teacher_id=u.id
                            WHERE $ac_where ORDER BY ar.academic_year DESC, ar.term, s.full_name");
                $s->execute($ac_params);
                $ac_rows  = $s->fetchAll(PDO::FETCH_ASSOC);
                $tot_s    = array_sum(array_column($ac_rows,'score'));
                $tot_m    = array_sum(array_column($ac_rows,'max_score'));
                $avg_pct  = $tot_m > 0 ? round($tot_s/$tot_m*100,1) : 0;
                ?>
                <div class="row g-3 mb-3">
                    <div class="col-md-3"><div class="card border-primary text-center"><div class="card-body py-2"><p class="text-muted small mb-0">Total Records</p><h4 class="text-primary mb-0"><?php echo count($ac_rows); ?></h4></div></div></div>
                    <div class="col-md-3"><div class="card border-success text-center"><div class="card-body py-2"><p class="text-muted small mb-0">Avg Score</p><h4 class="text-success mb-0"><?php echo $avg_pct; ?>%</h4></div></div></div>
                    <div class="col-md-3"><div class="card border-info text-center"><div class="card-body py-2"><p class="text-muted small mb-0">Students</p><h4 class="text-info mb-0"><?php echo count(array_unique(array_column($ac_rows,'student_id'))); ?></h4></div></div></div>
                    <div class="col-md-3"><div class="card border-warning text-center"><div class="card-body py-2"><p class="text-muted small mb-0">Subjects</p><h4 class="text-warning mb-0"><?php echo count(array_unique(array_column($ac_rows,'subject'))); ?></h4></div></div></div>
                </div>
                <div class="table-responsive"><table class="table table-sm table-striped mb-0">
                    <thead><tr>
                        <th>Student</th><th>Adm No.</th><th>Class</th><th>Branch</th>
                        <th>Subject</th><th>Type</th><th>Score</th><th>Grade</th><th>Term</th><th>Year</th><th>Teacher</th>
                    </tr></thead>
                    <tbody>
                    <?php if (empty($ac_rows)): ?>
                        <tr><td colspan="11" class="text-center text-muted py-3">No academic records found for this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($ac_rows as $r):
                            $pct = $r['max_score']>0 ? round($r['score']/$r['max_score']*100,1) : 0;
                            $gc  = in_array($r['grade'],['A+','A']) ? 'success' :
                                  (in_array($r['grade'],['B+','B']) ? 'primary' :
                                  (in_array($r['grade'],['C+','C']) ? 'info' :
                                  (in_array($r['grade'],['D+','D']) ? 'warning' : 'danger')));
                        ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($r['student_name']??'—'); ?></strong></td>
                            <td><?php echo htmlspecialchars($r['admission_number']??'—'); ?></td>
                            <td><?php echo htmlspecialchars($r['class']??'—'); ?></td>
                            <td><?php echo htmlspecialchars($r['branch_name']??'—'); ?></td>
                            <td><?php echo htmlspecialchars($r['subject']); ?></td>
                            <td><span class="badge bg-secondary"><?php echo htmlspecialchars(ucfirst($r['assessment_type'])); ?></span></td>
                            <td><?php echo $r['score'].'/'.$r['max_score']; ?><br><small class="text-muted"><?php echo $pct; ?>%</small></td>
                            <td><span class="badge bg-<?php echo $gc; ?>"><?php echo htmlspecialchars($r['grade']); ?></span></td>
                            <td><?php echo htmlspecialchars($r['term']); ?></td>
                            <td><?php echo htmlspecialchars($r['academic_year']); ?></td>
                            <td><?php echo htmlspecialchars($r['teacher_name']??'—'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table></div>
            <?php endif; // academic ?>

            <?php else: // show_old not requested yet ?>
                <div class="text-center py-5 text-muted">
                    <i class="fas fa-history fa-3x mb-3 opacity-50"></i>
                    <p class="fw-semibold mb-1">Select filters above then click <strong>View</strong>.</p>
                    <p class="small">Old data is preserved automatically when a term reset is performed.</p>
                </div>
            <?php endif; ?>

        </div><!-- /.card-body -->
    </div><!-- /.collapse -->
</div><!-- /.card (old data) -->

<script>
if (typeof openPrintReport === 'undefined') {
    function openPrintReport(panelType) {
        const from   = document.getElementById('rpt_from_'   + panelType)?.value || '';
        const to     = document.getElementById('rpt_to_'     + panelType)?.value || '';
        const term   = document.getElementById('rpt_term_'   + panelType)?.value || '';
        const year   = document.getElementById('rpt_year_'   + panelType)?.value || '';
        const branch = document.getElementById('rpt_branch_' + panelType)?.value || '';
        const scope  = document.querySelector('input[name="rpt_scope_'+panelType+'"]:checked')?.value || 'all';

        const params = new URLSearchParams({ type: panelType, scope });
        if (from)   params.set('date_from', from);
        if (to)     params.set('date_to',   to);
        if (term)   params.set('od_term',   term);
        if (year)   params.set('od_year',   year);
        if (branch) params.set('od_branch', branch);

        window.open('print_report.php?' + params.toString(), '_blank', 'width=1200,height=820,scrollbars=yes');
    }
}

function prepareDeleteArchivedPeriod(panelType) {
    const term   = document.querySelector('select[name="od_term"]').value;
    const year   = document.querySelector('input[name="od_year"]').value.trim();
    const branch = document.querySelector('select[name="od_branch"]')?.value || '';

    const label = (term && year) ? term + ' / ' + year : (year ? year : 'all years');
    if (!confirm('Delete archived records for ' + label + (branch ? ' (branch selected)' : '') + '? This cannot be undone.')) {
        return;
    }

    const form = document.getElementById('deleteArchivedDataForm_' + panelType);
    document.getElementById('delete_archived_term_' + panelType).value   = term;
    document.getElementById('delete_archived_year_' + panelType).value   = year;
    document.getElementById('delete_archived_branch_' + panelType).value = branch;
    form.submit();
}
</script>
