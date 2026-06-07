<?php
require_once 'config.php';
check_role('director');

$database = new Database();
$db = $database->connect();

$message = '';
$error   = '';

// â”€â”€ Handle CSV import â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import') {
    $import_type = $_POST['import_type'] ?? '';
    $file        = $_FILES['csv_file'] ?? null;

    $allowed_types = ['students','financial_records','budget_income','budget_expense','fee_structure'];
    if (!in_array($import_type, $allowed_types)) {
        $error = 'Invalid import type selected.';
    } elseif (!$file || $file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Please upload a valid CSV file.';
    } elseif (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'csv') {
        $error = 'Only CSV files are accepted.';
    } else {
        $handle = fopen($file['tmp_name'], 'r');
        $headers = fgetcsv($handle);
        $headers = array_map('trim', $headers);

        $inserted = 0;
        $skipped  = 0;

        // Define required columns per type
        $required = [
            'students'          => ['admission_number','full_name','branch_id','class','is_active'],
            'financial_records' => ['student_id','bursar_id','transaction_type','amount','transaction_date','term','academic_year'],
            'budget_income'     => ['branch_id','term','academic_year','category','amount','entry_date','recorded_by'],
            'budget_expense'    => ['branch_id','term','academic_year','category','amount','entry_date','recorded_by'],
            'fee_structure'     => ['branch_id','class','fee_type','amount','term','academic_year'],
        ];

        $missing = array_diff($required[$import_type], $headers);
        if (!empty($missing)) {
            $error = 'CSV is missing required columns: ' . implode(', ', $missing);
        } else {
            try {
                $db->beginTransaction();
                while (($row = fgetcsv($handle)) !== false) {
                    $data = array_combine($headers, $row);
                    if (empty(array_filter($data))) { $skipped++; continue; }

                    try {
                        if ($import_type === 'students') {
                            $s = $db->prepare("INSERT IGNORE INTO students
                                (admission_number,full_name,other_names,gender,branch_id,class,student_type,is_active,admission_date,parent_name,parent_phone)
                                VALUES(:an,:fn,:on,:g,:b,:c,:st,:ia,:ad,:pn,:pp)");
                            $s->execute([
                                ':an' => $data['admission_number'], ':fn' => $data['full_name'],
                                ':on' => $data['other_names'] ?? '', ':g' => $data['gender'] ?? 'male',
                                ':b'  => $data['branch_id'],        ':c' => $data['class'],
                                ':st' => $data['student_type'] ?? 'day', ':ia' => $data['is_active'] ?? 1,
                                ':ad' => $data['admission_date'] ?? date('Y-m-d'),
                                ':pn' => $data['parent_name'] ?? '', ':pp' => $data['parent_phone'] ?? '',
                            ]);
                        } elseif ($import_type === 'financial_records') {
                            $s = $db->prepare("INSERT INTO financial_records
                                (student_id,bursar_id,transaction_type,amount,description,payment_method,transaction_date,term,academic_year)
                                VALUES(:sid,:bid,:tt,:am,:desc,:pm,:td,:t,:y)");
                            $s->execute([
                                ':sid' => $data['student_id'], ':bid' => $data['bursar_id'],
                                ':tt'  => $data['transaction_type'], ':am' => $data['amount'],
                                ':desc'=> $data['description'] ?? '', ':pm' => $data['payment_method'] ?? 'cash',
                                ':td'  => $data['transaction_date'], ':t'  => $data['term'],
                                ':y'   => $data['academic_year'],
                            ]);
                        } elseif (in_array($import_type, ['budget_income','budget_expense'])) {
                            $s = $db->prepare("INSERT INTO `$import_type`
                                (branch_id,term,academic_year,category,description,amount,entry_date,recorded_by)
                                VALUES(:b,:t,:y,:c,:d,:a,:e,:r)");
                            $s->execute([
                                ':b' => $data['branch_id'], ':t' => $data['term'], ':y' => $data['academic_year'],
                                ':c' => $data['category'], ':d' => $data['description'] ?? '',
                                ':a' => $data['amount'], ':e' => $data['entry_date'],
                                ':r' => $data['recorded_by'] ?? $_SESSION['user_id'],
                            ]);
                        } elseif ($import_type === 'fee_structure') {
                            $s = $db->prepare("INSERT INTO fee_structure
                                (branch_id,class,fee_type,amount,term,academic_year,is_active)
                                VALUES(:b,:c,:ft,:a,:t,:y,1)");
                            $s->execute([
                                ':b' => $data['branch_id'], ':c' => $data['class'],
                                ':ft'=> $data['fee_type'], ':a' => $data['amount'],
                                ':t' => $data['term'], ':y' => $data['academic_year'],
                            ]);
                        }
                        $inserted++;
                    } catch (Exception $e) {
                        $skipped++;
                    }
                }
                $db->commit();
                $message = "Import complete: $inserted rows imported, $skipped rows skipped.";
            } catch (Exception $e) {
                $db->rollBack();
                $error = 'Import failed: ' . $e->getMessage();
            }
        }
        fclose($handle);
    }
}

$current_term = get_current_term();
$current_year = get_current_academic_year();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Transfer - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .sidebar{position:fixed;top:0;left:0;height:100vh;width:250px;background-color:#343a40;padding-top:0;z-index:1000;overflow-y:auto}
        .sidebar-brand{display:flex;flex-direction:column;align-items:center;padding:18px 12px 14px;background:linear-gradient(160deg,#0d1b4b,#1a3a8f);border-bottom:3px solid #f0c040;text-decoration:none}
        .sidebar-brand img{width:72px;height:72px;object-fit:contain;mix-blend-mode:lighten;margin-bottom:8px}
        .sidebar-brand .school-name{color:#fff;font-size:.78rem;font-weight:700;text-align:center;letter-spacing:.5px;line-height:1.3}
        .sidebar-brand .school-motto{color:#f0c040;font-size:.65rem;font-style:italic;text-align:center;margin-top:3px}
        .sidebar .nav-link{color:#fff;padding:12px 20px;border-radius:0;transition:all .3s}
        .sidebar .nav-link:hover,.sidebar .nav-link.active{background-color:#007bff;color:#fff}
        .sidebar .nav-link i{width:20px;margin-right:10px}
        .main-content{margin-left:250px;padding:76px 20px 20px 20px;min-height:100vh}
        .navbar-custom{background-color:#007bff !important;position:fixed;top:0;left:250px;right:0;z-index:999}
        @media(max-width:768px){.sidebar{transform:translateX(-100%)}.main-content{margin-left:0}.navbar-custom{left:0}}
        .export-card{border-left:4px solid #28a745;transition:transform .2s}
        .export-card:hover{transform:translateY(-2px)}
        .import-card{border-left:4px solid #007bff;transition:transform .2s}
        .import-card:hover{transform:translateY(-2px)}
        .drop-zone{border:2px dashed #007bff;border-radius:10px;padding:30px;text-align:center;cursor:pointer;transition:background .2s}
        .drop-zone:hover,.drop-zone.drag-over{background:#e8f0fe}
    </style>
</head>
<body>
<nav class="sidebar">
    <a class="sidebar-brand" href="dashboard_director.php">
        <img src="assets/images/logo.jpeg" alt="School Logo">
        <span class="school-name">Sara and Joy Schools</span>
        <span class="school-motto">"The Future Is Bright"</span>
    </a>
    <div class="nav flex-column pt-2">
        <a class="nav-link active" href="dashboard_director.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a class="nav-link" href="users.php"><i class="fas fa-users"></i> Users</a>
        <a class="nav-link" href="branches.php"><i class="fas fa-building"></i> Branches</a>
        <a class="nav-link" href="students_director.php"><i class="fas fa-graduation-cap"></i> Students</a>
        <a class="nav-link" href="finances_director.php"><i class="fas fa-money-bill-wave"></i> Finances</a>
        <a class="nav-link" href="payments.php"><i class="fas fa-receipt"></i> Payments</a>
        <a class="nav-link" href="budget.php"><i class="fas fa-chart-pie"></i> Budget</a>
        <a class="nav-link" href="academic_director.php"><i class="fas fa-chart-line"></i> Academic</a>
        <div class="mt-auto">
            <a class="nav-link text-danger" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    </div>
</nav>

<nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
    <div class="container-fluid">
        <button class="btn btn-outline-light d-lg-none me-2 mobile-menu-btn" type="button" onclick="toggleMobileSidebar()" aria-label="Open navigation"><i class="fas fa-bars"></i></button>
        <span class="navbar-brand mb-0 h1">
            <a href="dashboard_director.php" class="text-white text-decoration-none me-2"><i class="fas fa-arrow-left"></i></a>
            <i class="fas fa-exchange-alt me-2"></i> Data Export / Import
        </span>
        <span class="navbar-text text-white"><i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
    </div>
</nav>

<div class="main-content">
<div class="container-fluid">

<?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show"><i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($message); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show"><i class="fas fa-exclamation-triangle me-2"></i><?php echo htmlspecialchars($error); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<!-- â”€â”€ EXPORT SECTION â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="card mb-4">
    <div class="card-header d-flex align-items-center" style="background:linear-gradient(135deg,#28a745,#1a6e31);color:#fff">
        <i class="fas fa-download fa-lg me-3"></i>
        <div><h5 class="mb-0">Export Data</h5><small class="opacity-75">Download current or archived data as CSV, PDF or Word</small></div>
        <a href="student_export.php" class="btn btn-light ms-auto btn-sm">
            <i class="fas fa-file-export me-1"></i> Export Individual Student Report
        </a>
    </div>
    <div class="card-body">
        <!-- Filter bar for exports -->
        <div class="row g-2 mb-4 align-items-end p-3 bg-light rounded">
            <div class="col-md-3">
                <label class="form-label small fw-bold">Term</label>
                <select class="form-select form-select-sm" id="exp_term">
                    <option value="First Term" <?php echo $current_term==='First Term'?'selected':'';?>>First Term</option>
                    <option value="Second Term" <?php echo $current_term==='Second Term'?'selected':'';?>>Second Term</option>
                    <option value="Third Term" <?php echo $current_term==='Third Term'?'selected':'';?>>Third Term</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Academic Year</label>
                <input type="text" class="form-control form-control-sm" id="exp_year" value="<?php echo htmlspecialchars($current_year); ?>">
            </div>
            <div class="col-md-6 text-muted small pt-2">
                <i class="fas fa-info-circle me-1"></i> Select term &amp; year then click the export you want below.
            </div>
        </div>

        <div class="row g-3">
            <?php
            $exports = [
                ['icon'=>'fas fa-graduation-cap','color'=>'#0d6efd','label'=>'Students','sub'=>'All active students','type'=>'students','term'=>false],
                ['icon'=>'fas fa-money-bill-wave','color'=>'#198754','label'=>'Fee Payments','sub'=>'Financial records','type'=>'financial_records','term'=>true],
                ['icon'=>'fas fa-chart-pie','color'=>'#6f42c1','label'=>'Budget Income','sub'=>'Budget income entries','type'=>'budget_income','term'=>true],
                ['icon'=>'fas fa-chart-bar','color'=>'#dc3545','label'=>'Budget Expenses','sub'=>'Budget expense entries','type'=>'budget_expense','term'=>true],
                ['icon'=>'fas fa-coins','color'=>'#fd7e14','label'=>'Fee Structure','sub'=>'Fee structure entries','type'=>'fee_structure','term'=>true],
            ];
            foreach ($exports as $ex):
            ?>
            <div class="col-md-4 col-lg-3">
                <div class="card export-card h-100">
                    <div class="card-body text-center py-4">
                        <div class="mb-3"><i class="<?php echo $ex['icon']; ?> fa-3x" style="color:<?php echo $ex['color'];?>"></i></div>
                        <h6 class="fw-bold"><?php echo $ex['label']; ?></h6>
                        <p class="text-muted small mb-3"><?php echo $ex['sub']; ?></p>
                        <button class="btn btn-sm btn-success w-100" onclick="doExport('<?php echo $ex['type']; ?>','csv',<?php echo $ex['term']?'true':'false';?>)">
                            <i class="fas fa-file-csv me-1"></i> CSV
                        </button>
                        <div class="d-flex gap-1 mt-1">
                            <button class="btn btn-sm btn-danger flex-fill" onclick="doExport('<?php echo $ex['type']; ?>','pdf',<?php echo $ex['term']?'true':'false';?>)">
                                <i class="fas fa-file-pdf"></i> PDF
                            </button>
                            <button class="btn btn-sm btn-info text-white flex-fill" onclick="doExport('<?php echo $ex['type']; ?>','word',<?php echo $ex['term']?'true':'false';?>)">
                                <i class="fas fa-file-word"></i> Word
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>

            <!-- Archive exports -->
            <div class="col-12 mt-2">
                <h6 class="text-muted"><i class="fas fa-archive me-1"></i> Export from Archives (Old Terms)</h6>
                <div class="d-flex flex-wrap gap-2">
                    <?php
                    $arch_tables = ['archive_financial_records'=>'Archived Fee Payments','archive_budget_income'=>'Archived Budget Income','archive_budget_expense'=>'Archived Budget Expenses'];
                    foreach ($arch_tables as $tbl => $lbl):
                        $type_key = str_replace('archive_','',$tbl);
                    ?>
                    <button class="btn btn-sm btn-outline-purple" style="border-color:#6f42c1;color:#6f42c1"
                            onclick="doExportArchive('<?php echo $type_key; ?>')">
                        <i class="fas fa-download me-1"></i> <?php echo $lbl; ?>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- â”€â”€ IMPORT SECTION â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="card mb-4">
    <div class="card-header d-flex align-items-center" style="background:linear-gradient(135deg,#007bff,#0056b3);color:#fff">
        <i class="fas fa-upload fa-lg me-3"></i>
        <div><h5 class="mb-0">Import Data</h5><small class="opacity-75">Upload a CSV to bulk-import records</small></div>
    </div>
    <div class="card-body">
        <div class="row g-4">
            <div class="col-lg-5">
                <form method="POST" enctype="multipart/form-data" id="importForm">
                    <input type="hidden" name="action" value="import">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Data Type to Import</label>
                        <select class="form-select" name="import_type" id="importType" required onchange="updateTemplate()">
                            <option value="">-- Select type --</option>
                            <option value="students">Students</option>
                            <option value="financial_records">Fee Payments</option>
                            <option value="budget_income">Budget Income</option>
                            <option value="budget_expense">Budget Expenses</option>
                            <option value="fee_structure">Fee Structure</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">CSV File</label>
                        <div class="drop-zone" id="dropZone" onclick="document.getElementById('csvFile').click()">
                            <i class="fas fa-file-csv fa-3x text-primary mb-2"></i>
                            <p class="mb-1 fw-semibold">Click or drag &amp; drop CSV file here</p>
                            <p class="text-muted small mb-0" id="fileName">No file selected</p>
                        </div>
                        <input type="file" name="csv_file" id="csvFile" accept=".csv" class="d-none" onchange="updateFileName(this)">
                    </div>
                    <div class="alert alert-warning py-2 small" id="templateHint" style="display:none!important">
                        <i class="fas fa-info-circle me-1"></i> <span id="templateText"></span>
                        <a id="templateLink" href="#" class="ms-1 fw-bold">Download template</a>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-upload me-2"></i> Import CSV
                    </button>
                </form>
            </div>
            <div class="col-lg-7">
                <h6 class="fw-bold mb-3">Required CSV columns per import type:</h6>
                <div class="table-responsive">
                <table class="table table-sm table-bordered small">
                    <thead class="table-dark"><tr><th>Type</th><th>Required Columns</th></tr></thead>
                    <tbody>
                        <tr><td><strong>Students</strong></td><td><code>admission_number, full_name, branch_id, class, is_active</code></td></tr>
                        <tr><td><strong>Fee Payments</strong></td><td><code>student_id, bursar_id, transaction_type, amount, transaction_date, term, academic_year</code></td></tr>
                        <tr><td><strong>Budget Income</strong></td><td><code>branch_id, term, academic_year, category, amount, entry_date, recorded_by</code></td></tr>
                        <tr><td><strong>Budget Expenses</strong></td><td><code>branch_id, term, academic_year, category, amount, entry_date, recorded_by</code></td></tr>
                        <tr><td><strong>Fee Structure</strong></td><td><code>branch_id, class, fee_type, amount, term, academic_year</code></td></tr>
                    </tbody>
                </table>
                </div>
                <div class="alert alert-info small py-2">
                    <i class="fas fa-lightbulb me-1"></i> <strong>Tip:</strong> Export the data first using the Export section above â€” the downloaded CSV can be edited and re-imported after modifications.
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Template download links (hidden forms) -->
<?php
$templates = [
    'students'          => 'admission_number,full_name,other_names,gender,branch_id,class,student_type,is_active,admission_date,parent_name,parent_phone',
    'financial_records' => 'student_id,bursar_id,transaction_type,amount,description,payment_method,transaction_date,term,academic_year',
    'budget_income'     => 'branch_id,term,academic_year,category,description,amount,entry_date,recorded_by',
    'budget_expense'    => 'branch_id,term,academic_year,category,description,amount,entry_date,recorded_by',
    'fee_structure'     => 'branch_id,class,fee_type,amount,term,academic_year',
];
?>

</div><!-- /container-fluid -->
</div><!-- /main-content -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>
<script>
function doExport(type, format, useTermFilter) {
    const term = document.getElementById('exp_term').value;
    const year = document.getElementById('exp_year').value;
    let url = 'export_archive.php?type=' + encodeURIComponent(type) + '&format=' + encodeURIComponent(format || 'csv');
    if (useTermFilter) { url += '&term=' + encodeURIComponent(term) + '&year=' + encodeURIComponent(year); }
    if (format === 'pdf') { window.open(url, '_blank'); } else { window.location.href = url; }
}
function doExportArchive(type) {
    const term = prompt('Enter term to export from archive (e.g. First Term):');
    if (!term) return;
    const year = prompt('Enter academic year (e.g. 2024/2025):');
    if (!year) return;
    window.location.href = 'export_archive.php?type=' + encodeURIComponent(type) + '&term=' + encodeURIComponent(term) + '&year=' + encodeURIComponent(year);
}
function updateFileName(input) {
    document.getElementById('fileName').textContent = input.files[0]?.name || 'No file selected';
}
// Drag & drop
const dz = document.getElementById('dropZone');
dz.addEventListener('dragover', e => { e.preventDefault(); dz.classList.add('drag-over'); });
dz.addEventListener('dragleave', () => dz.classList.remove('drag-over'));
dz.addEventListener('drop', e => {
    e.preventDefault(); dz.classList.remove('drag-over');
    const f = e.dataTransfer.files[0];
    if (f) { document.getElementById('csvFile').files = e.dataTransfer.files; updateFileName({files:[f]}); }
});

const templates = <?php echo json_encode($templates); ?>;
function updateTemplate() {
    const type = document.getElementById('importType').value;
    const hint = document.getElementById('templateHint');
    if (type && templates[type]) {
        document.getElementById('templateText').textContent = 'Template headers: ' + templates[type];
        hint.style.cssText = '';
        document.getElementById('templateLink').href = 'download_template.php?type=' + encodeURIComponent(type);
    } else {
        hint.style.cssText = 'display:none!important';
    }
}
</script>
</body>
</html>

