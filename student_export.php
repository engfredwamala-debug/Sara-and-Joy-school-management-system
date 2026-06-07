<?php
require_once 'config.php';
check_role('director');

$database = new Database();
$db = $database->connect();

// â”€â”€ Handle export requests â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if (isset($_GET['export']) && isset($_GET['student_id'])) {
    $sid    = (int)$_GET['student_id'];
    $format = $_GET['format'] ?? 'csv';
    $parts  = $_GET['parts']  ?? [];

    // Load student
    $s = $db->prepare("SELECT s.*,b.name as branch_name FROM students s JOIN branches b ON s.branch_id=b.id WHERE s.id=:id");
    $s->execute([':id'=>$sid]);
    $student = $s->fetch(PDO::FETCH_ASSOC);
    if (!$student) die('Student not found.');

    // Load requested data sections
    $data = ['student' => $student];

    if (empty($parts) || in_array('payments', $parts)) {
        $ps = $db->prepare("SELECT * FROM financial_records WHERE student_id=:id ORDER BY transaction_date DESC");
        $ps->execute([':id'=>$sid]);
        $data['payments'] = $ps->fetchAll(PDO::FETCH_ASSOC);
    }
    if (empty($parts) || in_array('academic', $parts)) {
        $as = $db->prepare("SELECT ar.*,u.full_name as teacher_name FROM academic_records ar LEFT JOIN users u ON ar.teacher_id=u.id WHERE ar.student_id=:id ORDER BY ar.academic_year DESC,ar.term,ar.subject");
        $as->execute([':id'=>$sid]);
        $data['academic'] = $as->fetchAll(PDO::FETCH_ASSOC);
    }

    $name_slug = preg_replace('/[^a-z0-9]+/i', '_', $student['full_name']);

    // â”€â”€ CSV export â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"student_{$name_slug}.csv\"");
        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

        fputcsv($out, ['=== STUDENT PROFILE ===']);
        fputcsv($out, array_keys($student));
        fputcsv($out, array_values($student));
        fputcsv($out, []);

        if (!empty($data['payments'])) {
            fputcsv($out, ['=== PAYMENT RECORDS ===']);
            fputcsv($out, array_keys($data['payments'][0]));
            foreach ($data['payments'] as $r) fputcsv($out, array_values($r));
            fputcsv($out, []);
        }
        if (!empty($data['academic'])) {
            fputcsv($out, ['=== ACADEMIC RECORDS ===']);
            fputcsv($out, array_keys($data['academic'][0]));
            foreach ($data['academic'] as $r) fputcsv($out, array_values($r));
        }
        fclose($out); exit;
    }

    // â”€â”€ HTML â†’ PDF / Word â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    // Build the HTML content shared by both PDF and Word
    $html = buildStudentHTML($student, $data, $format);

    if ($format === 'pdf') {
        header('Content-Type: text/html; charset=UTF-8');
        // Output printable HTML â€” browser prints as PDF via Ctrl+P / print dialog
        echo $html; exit;
    }

    if ($format === 'word') {
        header('Content-Type: application/vnd.ms-word; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"student_{$name_slug}.doc\"");
        echo $html; exit;
    }
}

function buildStudentHTML($student, $data, $format = 'pdf') {
    $logo = 'assets/images/logo.jpeg';
    $print_js = $format === 'pdf' ? '<script>window.onload=function(){window.print();}</script>' : '';
    ob_start(); ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Student Report - <?php echo htmlspecialchars($student['full_name']); ?></title>
<style>
  body{font-family:Arial,sans-serif;font-size:11pt;color:#222;margin:0;padding:20px}
  .header{display:flex;align-items:center;border-bottom:3px solid #0d1b4b;padding-bottom:12px;margin-bottom:20px}
  .header img{width:80px;height:80px;object-fit:contain;margin-right:18px}
  .header h1{font-size:18pt;color:#0d1b4b;margin:0 0 4px}
  .header p{margin:0;color:#555;font-size:10pt}
  .section-title{background:#0d1b4b;color:#fff;padding:6px 12px;font-size:12pt;font-weight:bold;margin:20px 0 8px;border-radius:4px}
  table{width:100%;border-collapse:collapse;margin-bottom:12px}
  th{background:#1a3a8f;color:#fff;padding:6px 8px;text-align:left;font-size:10pt}
  td{padding:5px 8px;border-bottom:1px solid #ddd;font-size:10pt}
  tr:nth-child(even) td{background:#f5f7ff}
  .profile-grid{display:grid;grid-template-columns:1fr 1fr;gap:4px 20px}
  .profile-grid .field{padding:4px 0;border-bottom:1px solid #eee}
  .field-label{font-weight:bold;color:#0d1b4b;font-size:9.5pt}
  .field-value{font-size:10pt}
  .footer{margin-top:30px;border-top:1px solid #ccc;padding-top:8px;font-size:9pt;color:#888;text-align:center}
  @media print{body{padding:0}@page{margin:15mm}}
</style>
<?php echo $print_js; ?>
</head>
<body>
<div class="header">
  <img src="<?php echo $logo; ?>" alt="Logo">
  <div>
    <h1>Sara and Joy Schools</h1>
    <p>"The Future Is Bright" &nbsp;|&nbsp; Student Report</p>
    <p style="font-size:9pt;color:#888">Generated: <?php echo date('d M Y, h:i A'); ?></p>
  </div>
</div>

<div class="section-title">Student Profile</div>
<div class="profile-grid">
<?php
$profile_fields = [
    'Admission No' => $student['admission_number'],
    'Full Name'    => $student['full_name'],
    'Other Names'  => $student['other_names'] ?? '',
    'Gender'       => ucfirst($student['gender'] ?? ''),
    'Date of Birth'=> $student['date_of_birth'] ?? '',
    'Branch'       => $student['branch_name'],
    'Class'        => $student['class'],
    'Section'      => $student['section'] ?? '',
    'Student Type' => ucfirst($student['student_type'] ?? ''),
    'Status'       => $student['is_active'] ? 'Active' : 'Inactive',
    'Admission Date'   => $student['admission_date'] ?? '',
    'Parent/Guardian'  => $student['parent_name'] ?? '',
    'Parent Phone'     => $student['parent_phone'] ?? '',
    'Parent Email'     => $student['parent_email'] ?? '',
    'Mother Name'      => $student['mother_name'] ?? '',
    'Mother Phone'     => $student['mother_phone'] ?? '',
    'Religion'         => $student['religion'] ?? '',
    'Place of Residence' => $student['place_of_residence'] ?? '',
    'Former School'    => $student['former_school'] ?? '',
    'Health Details'   => $student['health_problems_details'] ?? '',
];
foreach ($profile_fields as $label => $val):
    if ($val === '' || $val === null) continue; ?>
  <div class="field">
    <div class="field-label"><?php echo htmlspecialchars($label); ?></div>
    <div class="field-value"><?php echo nl2br(htmlspecialchars((string)$val)); ?></div>
  </div>
<?php endforeach; ?>
</div>

<?php if (!empty($data['payments'])): ?>
<div class="section-title">Payment Records (<?php echo count($data['payments']); ?> transactions)</div>
<?php
$total_paid = array_sum(array_column($data['payments'], 'amount'));
?>
<table>
  <thead><tr><th>Date</th><th>Type</th><th>Amount (UGX)</th><th>Method</th><th>Term</th><th>Year</th><th>Description</th></tr></thead>
  <tbody>
  <?php foreach ($data['payments'] as $p): ?>
    <tr>
      <td><?php echo htmlspecialchars($p['transaction_date']); ?></td>
      <td><?php echo ucwords(str_replace('_',' ',$p['transaction_type'])); ?></td>
      <td style="text-align:right"><?php echo number_format((float)$p['amount'],0); ?></td>
      <td><?php echo htmlspecialchars($p['payment_method'] ?? ''); ?></td>
      <td><?php echo htmlspecialchars($p['term'] ?? ''); ?></td>
      <td><?php echo htmlspecialchars($p['academic_year'] ?? ''); ?></td>
      <td><?php echo htmlspecialchars($p['description'] ?? ''); ?></td>
    </tr>
  <?php endforeach; ?>
  <tr style="background:#e8f0fe;font-weight:bold">
    <td colspan="2">Total Paid</td>
    <td style="text-align:right"><?php echo number_format($total_paid,0); ?></td>
    <td colspan="4"></td>
  </tr>
  </tbody>
</table>
<?php endif; ?>

<?php if (!empty($data['academic'])): ?>
<div class="section-title">Academic Records (<?php echo count($data['academic']); ?> entries)</div>
<table>
  <thead><tr><th>Subject</th><th>Type</th><th>Score</th><th>Max</th><th>%</th><th>Grade</th><th>Term</th><th>Year</th><th>Teacher</th><th>Remarks</th></tr></thead>
  <tbody>
  <?php foreach ($data['academic'] as $a):
      $pct = $a['max_score'] > 0 ? round($a['score']/$a['max_score']*100,1) : 0; ?>
    <tr>
      <td><?php echo htmlspecialchars($a['subject']); ?></td>
      <td><?php echo ucfirst($a['assessment_type']); ?></td>
      <td style="text-align:right"><?php echo $a['score']; ?></td>
      <td style="text-align:right"><?php echo $a['max_score']; ?></td>
      <td style="text-align:right"><?php echo $pct; ?>%</td>
      <td><strong><?php echo htmlspecialchars($a['grade'] ?? ''); ?></strong></td>
      <td><?php echo htmlspecialchars($a['term']); ?></td>
      <td><?php echo htmlspecialchars($a['academic_year']); ?></td>
      <td><?php echo htmlspecialchars($a['teacher_name'] ?? ''); ?></td>
      <td><?php echo htmlspecialchars($a['remarks'] ?? ''); ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<div class="footer">Sara and Joy Schools Management System &mdash; Confidential Student Record &mdash; <?php echo date('Y'); ?></div>
</body></html>
<?php
    return ob_get_clean();
}

// â”€â”€ Page: search & select student â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$search = sanitize_input($_GET['search'] ?? '');
$students = [];
if ($search !== '') {
    $st = $db->prepare("SELECT s.*,b.name as branch_name FROM students s JOIN branches b ON s.branch_id=b.id
        WHERE s.full_name LIKE :q OR s.admission_number LIKE :q ORDER BY s.full_name LIMIT 50");
    $st->execute([':q' => "%$search%"]);
    $students = $st->fetchAll(PDO::FETCH_ASSOC);
}
$branches_stmt = $db->prepare("SELECT * FROM branches ORDER BY name");
$branches_stmt->execute();
$branches = $branches_stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Export - <?php echo APP_NAME; ?></title>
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
        .student-row:hover{background:#f0f7ff;cursor:pointer}
        .format-btn{min-width:110px}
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
            <a href="data_transfer.php" class="text-white text-decoration-none me-2"><i class="fas fa-arrow-left"></i></a>
            <i class="fas fa-file-export me-2"></i> Student Data Export
        </span>
        <span class="navbar-text text-white"><i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
    </div>
</nav>

<div class="main-content">
<div class="container-fluid">

<!-- Search -->
<div class="card mb-4">
    <div class="card-header bg-primary text-white"><i class="fas fa-search me-2"></i>Find Student</div>
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-5">
                <input type="text" class="form-control" name="search"
                       value="<?php echo htmlspecialchars($search); ?>"
                       placeholder="Search by name or admission number...">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search me-1"></i> Search</button>
            </div>
        </form>
    </div>
</div>

<?php if ($search !== '' && empty($students)): ?>
    <div class="alert alert-warning">No students found matching "<?php echo htmlspecialchars($search); ?>".</div>
<?php endif; ?>

<?php if (!empty($students)): ?>
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center bg-dark text-white">
        <h6 class="mb-0"><i class="fas fa-users me-2"></i> Results (<?php echo count($students); ?>)</h6>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="table-dark">
                <tr><th>Adm#</th><th>Name</th><th>Class</th><th>Branch</th><th>Type</th><th>Status</th><th>Export Options</th></tr>
            </thead>
            <tbody>
            <?php foreach ($students as $st): ?>
            <tr class="student-row" onclick="selectStudent(<?php echo $st['id']; ?>, '<?php echo htmlspecialchars(addslashes($st['full_name'])); ?>')">
                <td><?php echo htmlspecialchars($st['admission_number']); ?></td>
                <td><strong><?php echo htmlspecialchars($st['full_name']); ?></strong></td>
                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($st['class']); ?></span></td>
                <td><?php echo htmlspecialchars($st['branch_name']); ?></td>
                <td><span class="badge bg-<?php echo $st['student_type']==='boarding'?'info':'secondary';?>"><?php echo ucfirst($st['student_type']); ?></span></td>
                <td><span class="badge bg-<?php echo $st['is_active']?'success':'warning';?>"><?php echo $st['is_active']?'Active':'Inactive';?></span></td>
                <td onclick="event.stopPropagation()">
                    <button class="btn btn-sm btn-outline-primary format-btn mb-1"
                            onclick="exportStudent(<?php echo $st['id']; ?>,'pdf',['profile','payments','academic'])">
                        <i class="fas fa-file-pdf me-1"></i> PDF (All)
                    </button>
                    <button class="btn btn-sm btn-outline-success format-btn mb-1"
                            onclick="exportStudent(<?php echo $st['id']; ?>,'csv',['profile','payments','academic'])">
                        <i class="fas fa-file-csv me-1"></i> CSV (All)
                    </button>
                    <button class="btn btn-sm btn-outline-info format-btn mb-1"
                            onclick="exportStudent(<?php echo $st['id']; ?>,'word',['profile','payments','academic'])">
                        <i class="fas fa-file-word me-1"></i> Word (All)
                    </button>
                    <button class="btn btn-sm btn-outline-secondary format-btn"
                            onclick="openCustomModal(<?php echo $st['id']; ?>,'<?php echo htmlspecialchars(addslashes($st['full_name'])); ?>')">
                        <i class="fas fa-sliders-h me-1"></i> Customâ€¦
                    </button>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>
<?php endif; ?>

</div>
</div>

<!-- Custom export modal -->
<div class="modal fade" id="customModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="fas fa-sliders-h me-2"></i> Custom Export</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Exporting: <strong id="customStudentName"></strong></p>
                <div class="mb-3">
                    <label class="form-label fw-bold">Sections to include:</label>
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="cp_profile" value="profile" checked><label class="form-check-label" for="cp_profile">Student Profile</label></div>
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="cp_payments" value="payments" checked><label class="form-check-label" for="cp_payments">Payment Records</label></div>
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="cp_academic" value="academic" checked><label class="form-check-label" for="cp_academic">Academic Records</label></div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold">Format:</label>
                    <div class="d-flex gap-2">
                        <button class="btn btn-danger flex-fill" onclick="doCustomExport('pdf')"><i class="fas fa-file-pdf me-1"></i> PDF</button>
                        <button class="btn btn-success flex-fill" onclick="doCustomExport('csv')"><i class="fas fa-file-csv me-1"></i> CSV</button>
                        <button class="btn btn-info flex-fill text-white" onclick="doCustomExport('word')"><i class="fas fa-file-word me-1"></i> Word</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>
<script>
let customSid = null;

function exportStudent(sid, format, parts) {
    const url = buildUrl(sid, format, parts);
    if (format === 'pdf') {
        window.open(url, '_blank');
    } else {
        window.location.href = url;
    }
}

function buildUrl(sid, format, parts) {
    let url = `student_export.php?export=1&student_id=${sid}&format=${format}`;
    parts.forEach(p => url += `&parts[]=${p}`);
    return url;
}

function openCustomModal(sid, name) {
    customSid = sid;
    document.getElementById('customStudentName').textContent = name;
    new bootstrap.Modal(document.getElementById('customModal')).show();
}

function doCustomExport(format) {
    const parts = [];
    ['profile','payments','academic'].forEach(p => {
        if (document.getElementById('cp_' + p).checked) parts.push(p);
    });
    if (!parts.length) { alert('Select at least one section.'); return; }
    bootstrap.Modal.getInstance(document.getElementById('customModal')).hide();
    exportStudent(customSid, format, parts);
}

function selectStudent(sid, name) {
    openCustomModal(sid, name);
}
</script>
</body>
</html>

