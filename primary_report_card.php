<?php
require_once 'config.php';
check_role('director');
$database = new Database();
$db = $database->connect();

// â”€â”€ Create / migrate tables â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$db->exec("CREATE TABLE IF NOT EXISTS primary_subjects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    level ENUM('lower','upper') NOT NULL,
    subject_name VARCHAR(100) NOT NULL,
    sort_order INT DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1,
    UNIQUE KEY unique_level_subject (level, subject_name)
)");
$db->exec("CREATE TABLE IF NOT EXISTS school_settings (
    setting_key VARCHAR(100) PRIMARY KEY,
    setting_value TEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");
// Grading scales table: type = 'subject_remarks' | 'signature_avg' | 'paradise_total' | 'agg_lower' | 'agg_upper' | 'division'
$db->exec("CREATE TABLE IF NOT EXISTS grading_scales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    scale_type VARCHAR(50) NOT NULL,
    min_score DECIMAL(6,2) NOT NULL,
    max_score DECIMAL(6,2) NOT NULL,
    grade VARCHAR(20) NOT NULL,
    comment VARCHAR(100) DEFAULT '',
    sort_order INT DEFAULT 0
)");

// Seed subjects
$lower_defaults = ['Mathematics','English','Luganda','Science','Social Studies','Religious Education','Literacy 1','Literacy 2'];
$upper_defaults = ['English','Mathematics','Science','Social Studies'];
$ins_sub = $db->prepare("INSERT IGNORE INTO primary_subjects (level,subject_name,sort_order) VALUES (?,?,?)");
foreach ($lower_defaults as $i => $s) $ins_sub->execute(['lower',$s,$i+1]);
foreach ($upper_defaults as $i => $s) $ins_sub->execute(['upper',$s,$i+1]);

// Seed settings
foreach (['next_term_date'=>''] as $k=>$v)
    $db->prepare("INSERT IGNORE INTO school_settings (setting_key,setting_value) VALUES (?,?)")->execute([$k,$v]);

// Seed grading scales if empty
function seedScales($db) {
    $cnt = $db->query("SELECT COUNT(*) FROM grading_scales")->fetchColumn();
    if ($cnt > 0) return;
    $ins = $db->prepare("INSERT INTO grading_scales (scale_type,min_score,max_score,grade,comment,sort_order) VALUES (?,?,?,?,?,?)");
    // Subject remarks (all primary, all branches)
    foreach ([
        ['subject_remarks',90,100,'Excellent','',1],
        ['subject_remarks',80,89,'Very Good','',2],
        ['subject_remarks',50,79,'Good','',3],
        ['subject_remarks',40,49,'Fair','',4],
        ['subject_remarks',20,39,'Improve','',5],
        ['subject_remarks',0,19,'Poor','',6],
    ] as $r) $ins->execute($r);
    // Signature Campus P1-P3 (average marks)
    foreach ([
        ['signature_avg',90,100,'A+','Extra Ordinary',1],
        ['signature_avg',76,89,'A','Exceptional',2],
        ['signature_avg',61,75,'B','Outstanding',3],
        ['signature_avg',50,60,'C','Satisfactory',4],
        ['signature_avg',31,49,'D','Basic',5],
        ['signature_avg',0,30,'E','Elementary',6],
    ] as $r) $ins->execute($r);
    // Paradise Campus P1-P3 (total marks)
    foreach ([
        ['paradise_total',500,600,'A+','',1],
        ['paradise_total',400,499,'A','',2],
        ['paradise_total',300,399,'B','',3],
        ['paradise_total',200,299,'C','',4],
        ['paradise_total',100,199,'D','',5],
        ['paradise_total',50,99,'O','',6],
        ['paradise_total',0,49,'F','',7],
    ] as $r) $ins->execute($r);
    // AGG lower (P4-P5)
    foreach ([
        ['agg_lower',85,100,'D1','',1],['agg_lower',70,84,'D2','',2],
        ['agg_lower',65,69,'C3','',3],['agg_lower',61,64,'C4','',4],
        ['agg_lower',56,60,'C5','',5],['agg_lower',50,55,'C6','',6],
        ['agg_lower',40,49,'P7','',7],['agg_lower',30,39,'P8','',8],
        ['agg_lower',0,29,'F9','',9],
    ] as $r) $ins->execute($r);
    // AGG upper (P6-P7)
    foreach ([
        ['agg_upper',90,100,'D1','',1],['agg_upper',80,89,'D2','',2],
        ['agg_upper',70,79,'C3','',3],['agg_upper',60,69,'C4','',4],
        ['agg_upper',55,59,'C5','',5],['agg_upper',50,54,'C6','',6],
        ['agg_upper',45,49,'P7','',7],['agg_upper',40,44,'P8','',8],
        ['agg_upper',0,39,'F9','',9],
    ] as $r) $ins->execute($r);
    // Division
    foreach ([
        ['division',4,12,'Division I','',1],
        ['division',13,24,'Division II','',2],
        ['division',25,33,'Division III','',3],
        ['division',34,36,'Division IV','',4],
    ] as $r) $ins->execute($r);
}
seedScales($db);

$message=''; $error='';
if (isset($_SESSION['message'])){$message=$_SESSION['message'];unset($_SESSION['message']);}
if (isset($_SESSION['error'])){$error=$_SESSION['error'];unset($_SESSION['error']);}

// â”€â”€ POST handlers â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_subject') {
        $level = $_POST['level'] === 'upper' ? 'upper' : 'lower';
        $name  = sanitize_input($_POST['subject_name'] ?? '');
        if ($name) {
            $mo = $db->prepare("SELECT COALESCE(MAX(sort_order),0)+1 FROM primary_subjects WHERE level=?");
            $mo->execute([$level]); $next = $mo->fetchColumn();
            try { $db->prepare("INSERT INTO primary_subjects (level,subject_name,sort_order) VALUES (?,?,?)")->execute([$level,$name,$next]);
                $_SESSION['message'] = "Subject '$name' added.";
            } catch(PDOException $e) { $_SESSION['error'] = 'Subject already exists.'; }
        }
        redirect($_SERVER['PHP_SELF']);
    }
    if ($action === 'edit_subject') {
        $id = (int)$_POST['subject_id']; $name = sanitize_input($_POST['subject_name'] ?? '');
        if ($id && $name) { $db->prepare("UPDATE primary_subjects SET subject_name=? WHERE id=?")->execute([$name,$id]); $_SESSION['message']='Subject updated.'; }
        redirect($_SERVER['PHP_SELF']);
    }
    if ($action === 'delete_subject') {
        $id = (int)$_POST['subject_id'];
        if ($id) $db->prepare("DELETE FROM primary_subjects WHERE id=?")->execute([$id]);
        $_SESSION['message']='Subject deleted.'; redirect($_SERVER['PHP_SELF']);
    }
    if ($action === 'save_next_term_date') {
        $date = sanitize_input($_POST['next_term_date'] ?? '');
        $db->prepare("INSERT INTO school_settings (setting_key,setting_value) VALUES ('next_term_date',?) ON DUPLICATE KEY UPDATE setting_value=?")->execute([$date,$date]);
        $_SESSION['message']='Next term date saved.'; redirect($_SERVER['PHP_SELF']);
    }
    if ($action === 'save_grading_scale') {
        $type = sanitize_input($_POST['scale_type'] ?? '');
        $rows = $_POST['scale_rows'] ?? [];
        $allowed = ['subject_remarks','signature_avg','paradise_total','agg_lower','agg_upper','division'];
        if (in_array($type, $allowed)) {
            $db->prepare("DELETE FROM grading_scales WHERE scale_type=?")->execute([$type]);
            $ins = $db->prepare("INSERT INTO grading_scales (scale_type,min_score,max_score,grade,comment,sort_order) VALUES (?,?,?,?,?,?)");
            foreach ($rows as $i => $row) {
                if (isset($row['min'],$row['max'],$row['grade'])) {
                    $ins->execute([$type,(float)$row['min'],(float)$row['max'],sanitize_input($row['grade']),sanitize_input($row['comment']??''),$i+1]);
                }
            }
            $_SESSION['message'] = 'Grading scale updated.';
        }
        redirect($_SERVER['PHP_SELF']);
    }
}

// â”€â”€ Load data â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$lower_subjects = $db->query("SELECT * FROM primary_subjects WHERE level='lower' AND is_active=1 ORDER BY sort_order,subject_name")->fetchAll(PDO::FETCH_ASSOC);
$upper_subjects = $db->query("SELECT * FROM primary_subjects WHERE level='upper' AND is_active=1 ORDER BY sort_order,subject_name")->fetchAll(PDO::FETCH_ASSOC);
$next_term_date = $db->query("SELECT setting_value FROM school_settings WHERE setting_key='next_term_date'")->fetchColumn() ?: '';

// Load all grading scales
$all_scales_raw = $db->query("SELECT * FROM grading_scales ORDER BY scale_type,sort_order")->fetchAll(PDO::FETCH_ASSOC);
$scales = [];
foreach ($all_scales_raw as $row) { $scales[$row['scale_type']][] = $row; }

$branches_stmt = $db->prepare("SELECT * FROM branches ORDER BY name");
$branches_stmt->execute(); $branches = $branches_stmt->fetchAll(PDO::FETCH_ASSOC);

$current_term = get_current_term(); $current_academic_year = get_current_academic_year();

// Primary classes per branch
$prim_cls_stmt = $db->prepare("SELECT branch_id, class_name FROM classes WHERE LOWER(class_name) LIKE '%primary%' ORDER BY branch_id, class_name");
$prim_cls_stmt->execute(); $prim_cls_raw = $prim_cls_stmt->fetchAll(PDO::FETCH_ASSOC);
$prim_cls_raw = sort_rows_by_class($prim_cls_raw);
$prim_branch_classes = [];
foreach ($prim_cls_raw as $row) $prim_branch_classes[$row['branch_id']][] = $row['class_name'];

// All primary students
$ps_stmt = $db->prepare("SELECT s.id,s.full_name,s.admission_number,s.class,s.branch_id,b.name as branch_name,s.student_type,s.parent_name,s.parent_phone FROM students s INNER JOIN branches b ON s.branch_id=b.id WHERE s.is_active=1 AND LOWER(s.class) LIKE '%primary%' ORDER BY b.name,s.class,s.full_name");
$ps_stmt->execute(); $prim_students = $ps_stmt->fetchAll(PDO::FETCH_ASSOC);

// Academic records for primary students
$prim_ids = array_column($prim_students,'id');
$prim_records = [];
if (!empty($prim_ids)) {
    $ph = implode(',',array_fill(0,count($prim_ids),'?'));
    $pr_stmt = $db->prepare("SELECT ar.student_id,ar.subject,ar.assessment_type,ar.score,ar.max_score,ar.grade,ar.term,ar.academic_year,ar.remarks,u.full_name as teacher_name FROM academic_records ar LEFT JOIN users u ON ar.teacher_id=u.id WHERE ar.student_id IN ($ph) ORDER BY ar.student_id,ar.term,ar.assessment_type,ar.subject");
    $pr_stmt->execute($prim_ids); $prim_records = $pr_stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Primary Report Cards - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .sidebar{position:fixed;top:0;left:0;height:100vh;width:250px;background:#343a40;padding-top:0;z-index:1000;overflow-y:auto}
        .sidebar-brand{display:flex;flex-direction:column;align-items:center;padding:18px 12px 14px;background:linear-gradient(160deg,#0d1b4b,#1a3a8f);border-bottom:3px solid #f0c040;text-decoration:none}
        .sidebar-brand img{width:72px;height:72px;object-fit:contain;mix-blend-mode:lighten;margin-bottom:8px}
        .sidebar-brand .school-name{color:#fff;font-size:.78rem;font-weight:700;text-align:center;letter-spacing:.5px;line-height:1.3}
        .sidebar-brand .school-motto{color:#f0c040;font-size:.65rem;font-style:italic;text-align:center;margin-top:3px}
        .sidebar .nav-link{color:#fff;padding:12px 20px;border-radius:0;transition:all .3s}
        .sidebar .nav-link:hover,.sidebar .nav-link.active{background:#007bff;color:#fff}
        .sidebar .nav-link i{width:20px;margin-right:10px}
        .main-content{margin-left:250px;padding:76px 20px 20px 20px;min-height:100vh}
        .navbar-custom{background:#007bff !important;position:fixed;top:0;left:250px;right:0;z-index:999}
        @media(max-width:768px){.sidebar{transform:translateX(-100%)}.main-content{margin-left:0}.navbar-custom{left:0}}
        .scale-table input{width:100%;font-size:12px}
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
        <a class="nav-link" href="dashboard_director.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a class="nav-link" href="users.php"><i class="fas fa-users"></i> Users</a>
        <a class="nav-link" href="branches.php"><i class="fas fa-building"></i> Branches</a>
        <a class="nav-link" href="students_director.php"><i class="fas fa-graduation-cap"></i> Students</a>
        <a class="nav-link" href="finances_director.php"><i class="fas fa-money-bill-wave"></i> Finances</a>
        <a class="nav-link" href="payments.php"><i class="fas fa-receipt"></i> Payments</a>
        <a class="nav-link" href="budget.php"><i class="fas fa-chart-pie"></i> Budget</a>
        <a class="nav-link active" href="academic_director.php"><i class="fas fa-chart-line"></i> Academic</a>
        <div class="mt-auto"><a class="nav-link text-danger" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></div>
    </div>
</nav>
<nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
    <div class="container-fluid">
        <button class="btn btn-outline-light d-lg-none me-2 mobile-menu-btn" type="button" onclick="toggleMobileSidebar()" aria-label="Open navigation"><i class="fas fa-bars"></i></button>
        <span class="navbar-brand mb-0 h1">
            <a href="academic_director.php" class="text-white text-decoration-none"><i class="fas fa-arrow-left me-2"></i></a>
            Primary Report Cards (P1â€“P7)
        </span>
        <span class="navbar-text text-white"><i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
    </div>
</nav>

<div class="main-content"><div class="container-fluid">

<?php if ($message): ?><div class="alert alert-success alert-dismissible fade show mt-2"><?php echo htmlspecialchars($message); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger alert-dismissible fade show mt-2"><?php echo htmlspecialchars($error); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2><i class="fas fa-id-card text-primary me-2"></i>Primary Report Cards</h2>
    <div class="d-flex gap-2 flex-wrap">
        <button class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#manageSubjectsModal"><i class="fas fa-book"></i> Subjects</button>
        <button class="btn btn-outline-warning btn-sm" data-bs-toggle="modal" data-bs-target="#gradingScalesModal"><i class="fas fa-sliders-h"></i> Grading Scales</button>
        <button class="btn btn-outline-info btn-sm" data-bs-toggle="modal" data-bs-target="#nextTermModal"><i class="fas fa-calendar"></i> Next Term Date</button>
        <button class="btn btn-outline-success btn-sm" data-bs-toggle="modal" data-bs-target="#studentRecordModal"><i class="fas fa-search"></i> View Student Record</button>
    </div>
</div>

<div class="alert alert-info py-2 mb-3">
    <i class="fas fa-calendar-alt me-2"></i><strong>Next Term Begins:</strong>
    <?php echo $next_term_date ? htmlspecialchars($next_term_date) : '<em class="text-muted">Not set</em>'; ?>
</div>

<!-- Filters -->
<div class="card mb-3">
    <div class="card-header bg-primary text-white py-2"><h6 class="mb-0"><i class="fas fa-print"></i> Generate Report Cards</h6></div>
    <div class="card-body">
        <div class="row g-2">
            <div class="col-md-2">
                <label class="form-label">Branch</label>
                <select class="form-control form-control-sm" id="prc_branch" onchange="prcUpdateClasses()">
                    <option value="">All Branches</option>
                    <?php foreach ($branches as $b): ?>
                        <option value="<?php echo $b['id']; ?>"><?php echo htmlspecialchars($b['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Class</label>
                <select class="form-control form-control-sm" id="prc_class" onchange="prcFilterStudents()">
                    <option value="">All Primary</option>
                    <?php $all_pc=[];foreach($prim_branch_classes as $bid=>$cl)foreach($cl as $c)if(!in_array($c,$all_pc))$all_pc[]=$c;sort($all_pc);foreach($all_pc as $c):?>
                        <option value="<?php echo htmlspecialchars($c);?>"><?php echo htmlspecialchars($c);?></option>
                    <?php endforeach;?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Report Type</label>
                <select class="form-control form-control-sm" id="prc_report_type">
                    <option value="end_of_term">End of Term</option>
                    <option value="mid_term">Mid Term</option>
                    <option value="beginning_of_term">Beginning of Term</option>
                    <option value="combined">Combined (All)</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Term</label>
                <select class="form-control form-control-sm" id="prc_term">
                    <option value="First Term" <?php echo $current_term==='First Term'?'selected':'';?>>First Term</option>
                    <option value="Second Term" <?php echo $current_term==='Second Term'?'selected':'';?>>Second Term</option>
                    <option value="Third Term" <?php echo $current_term==='Third Term'?'selected':'';?>>Third Term</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Academic Year</label>
                <input type="text" class="form-control form-control-sm" id="prc_year" value="<?php echo htmlspecialchars($current_academic_year);?>">
            </div>
            <div class="col-md-2">
                <label class="form-label">Search</label>
                <input type="text" class="form-control form-control-sm" id="prc_search" placeholder="Name / Adm No." oninput="prcFilterStudents()">
            </div>
        </div>
        <div class="d-flex gap-2 mt-2 flex-wrap">
            <button class="btn btn-sm btn-outline-success" onclick="prcSelectAll()"><i class="fas fa-check-double"></i> Select All</button>
            <button class="btn btn-sm btn-outline-secondary" onclick="prcDeselectAll()">Deselect All</button>
            <button class="btn btn-sm btn-primary" id="prc_print_all_btn" onclick="prcPrint(true)" style="display:none"><i class="fas fa-print"></i> Print All Filtered</button>
            <button class="btn btn-sm btn-success" id="prc_print_sel_btn" onclick="prcPrint(false)" style="display:none"><i class="fas fa-print"></i> Print Selected</button>
            <button class="btn btn-sm btn-danger" id="prc_pdf_all_btn" onclick="prcPdfAll()" style="display:none"><i class="fas fa-file-pdf"></i> PDF All Filtered</button>
            <button class="btn btn-sm btn-dark" id="prc_pdf_sel_btn" onclick="prcPdfSelected()" style="display:none"><i class="fas fa-file-pdf"></i> PDF Selected</button>
        </div>
    </div>
</div>

<!-- Student list -->
<div class="card">
    <div class="card-header py-2 d-flex justify-content-between align-items-center">
        <h6 class="mb-0">Students <span id="prc_count_badge" class="badge bg-primary ms-1">0</span></h6>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead class="table-dark">
                    <tr>
                        <th style="width:36px"><input type="checkbox" id="prc_chk_all" onchange="prcToggleAll(this)"></th>
                        <th>Student</th><th>Adm. No.</th><th>Class</th><th>Branch</th><th>Type</th><th>Records</th><th>PDF</th>
                    </tr>
                </thead>
                <tbody id="prc_tbody"></tbody>
            </table>
        </div>
        <div id="prc_no_msg" class="text-center text-muted py-4" style="display:none">Select filters to load students.</div>
    </div>
</div>

<!-- â”€â”€ Manage Subjects Modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="modal fade" id="manageSubjectsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title"><i class="fas fa-book"></i> Manage Subjects</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6">
                        <h6 class="fw-bold text-primary border-bottom pb-2">Lower Primary (P1â€“P5)</h6>
                        <table class="table table-sm table-bordered">
                            <thead class="table-light"><tr><th>#</th><th>Subject</th><th>Action</th></tr></thead>
                            <tbody>
                            <?php foreach ($lower_subjects as $i => $s): ?>
                                <tr>
                                    <td><?php echo $i+1;?></td>
                                    <td>
                                        <span id="sn_<?php echo $s['id'];?>"><?php echo htmlspecialchars($s['subject_name']);?></span>
                                        <input type="text" class="form-control form-control-sm d-none" id="se_<?php echo $s['id'];?>" value="<?php echo htmlspecialchars($s['subject_name']);?>">
                                    </td>
                                    <td class="text-nowrap">
                                        <button class="btn btn-sm btn-outline-primary" onclick="startEdit(<?php echo $s['id'];?>)"><i class="fas fa-edit"></i></button>
                                        <button class="btn btn-sm btn-success d-none" id="sv_<?php echo $s['id'];?>" onclick="saveSubj(<?php echo $s['id'];?>)"><i class="fas fa-check"></i></button>
                                        <button class="btn btn-sm btn-outline-danger" onclick="delSubj(<?php echo $s['id'];?>,'<?php echo htmlspecialchars($s['subject_name']);?>')"><i class="fas fa-trash"></i></button>
                                    </td>
                                </tr>
                            <?php endforeach;?>
                            </tbody>
                        </table>
                        <form method="POST" class="d-flex gap-2">
                            <input type="hidden" name="action" value="add_subject">
                            <input type="hidden" name="level" value="lower">
                            <input type="text" class="form-control form-control-sm" name="subject_name" placeholder="New subject" required>
                            <button type="submit" class="btn btn-sm btn-primary text-nowrap"><i class="fas fa-plus"></i> Add</button>
                        </form>
                    </div>
                    <div class="col-md-6">
                        <h6 class="fw-bold text-danger border-bottom pb-2">Upper Primary (P6â€“P7)</h6>
                        <table class="table table-sm table-bordered">
                            <thead class="table-light"><tr><th>#</th><th>Subject</th><th>Action</th></tr></thead>
                            <tbody>
                            <?php foreach ($upper_subjects as $i => $s): ?>
                                <tr>
                                    <td><?php echo $i+1;?></td>
                                    <td>
                                        <span id="sn_<?php echo $s['id'];?>"><?php echo htmlspecialchars($s['subject_name']);?></span>
                                        <input type="text" class="form-control form-control-sm d-none" id="se_<?php echo $s['id'];?>" value="<?php echo htmlspecialchars($s['subject_name']);?>">
                                    </td>
                                    <td class="text-nowrap">
                                        <button class="btn btn-sm btn-outline-primary" onclick="startEdit(<?php echo $s['id'];?>)"><i class="fas fa-edit"></i></button>
                                        <button class="btn btn-sm btn-success d-none" id="sv_<?php echo $s['id'];?>" onclick="saveSubj(<?php echo $s['id'];?>)"><i class="fas fa-check"></i></button>
                                        <button class="btn btn-sm btn-outline-danger" onclick="delSubj(<?php echo $s['id'];?>,'<?php echo htmlspecialchars($s['subject_name']);?>')"><i class="fas fa-trash"></i></button>
                                    </td>
                                </tr>
                            <?php endforeach;?>
                            </tbody>
                        </table>
                        <form method="POST" class="d-flex gap-2">
                            <input type="hidden" name="action" value="add_subject">
                            <input type="hidden" name="level" value="upper">
                            <input type="text" class="form-control form-control-sm" name="subject_name" placeholder="New subject" required>
                            <button type="submit" class="btn btn-sm btn-danger text-nowrap"><i class="fas fa-plus"></i> Add</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button></div>
        </div>
    </div>
</div>

<!-- â”€â”€ Grading Scales Modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="modal fade" id="gradingScalesModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title"><i class="fas fa-sliders-h"></i> Edit Grading Scales</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <ul class="nav nav-tabs mb-3" id="scaleTabs">
                    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab_subj_rem">Subject Remarks</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab_sig_avg">Signature P1â€“P3 (Avg)</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab_par_tot">Paradise P1â€“P3 (Total)</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab_agg_low">AGG P4â€“P5</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab_agg_up">AGG P6â€“P7</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab_div">Division</button></li>
                </ul>
                <div class="tab-content">
                    <?php
                    $scale_tabs = [
                        'subject_remarks' => ['id'=>'tab_subj_rem','title'=>'Subject Remarks (all branches, all classes)','has_comment'=>false],
                        'signature_avg'   => ['id'=>'tab_sig_avg','title'=>'Signature Campus P1â€“P3 â€” Grade by Average Marks','has_comment'=>true],
                        'paradise_total'  => ['id'=>'tab_par_tot','title'=>'Paradise Campus P1â€“P3 â€” Grade by Total Marks','has_comment'=>false],
                        'agg_lower'       => ['id'=>'tab_agg_low','title'=>'AGG Scale â€” P4â€“P5','has_comment'=>false],
                        'agg_upper'       => ['id'=>'tab_agg_up','title'=>'AGG Scale â€” P6â€“P7','has_comment'=>false],
                        'division'        => ['id'=>'tab_div','title'=>'Division Scale (Total AGG â†’ Division)','has_comment'=>false],
                    ];
                    $first = true;
                    foreach ($scale_tabs as $type => $meta):
                        $rows = $scales[$type] ?? [];
                    ?>
                    <div class="tab-pane fade <?php echo $first?'show active':'';?>" id="<?php echo $meta['id'];?>">
                        <p class="text-muted small"><?php echo htmlspecialchars($meta['title']);?></p>
                        <form method="POST">
                            <input type="hidden" name="action" value="save_grading_scale">
                            <input type="hidden" name="scale_type" value="<?php echo $type;?>">
                            <table class="table table-sm table-bordered scale-table">
                                <thead class="table-dark">
                                    <tr>
                                        <th>Min Score</th><th>Max Score</th>
                                        <th><?php echo $type==='division'?'Division':'Grade';?></th>
                                        <?php if($meta['has_comment']):?><th>Comment</th><?php endif;?>
                                        <th style="width:40px"></th>
                                    </tr>
                                </thead>
                                <tbody id="scale_body_<?php echo $type;?>">
                                <?php foreach ($rows as $i => $row): ?>
                                    <tr>
                                        <td><input type="number" class="form-control form-control-sm" name="scale_rows[<?php echo $i;?>][min]" value="<?php echo (float)$row['min_score'];?>" step="0.01" required></td>
                                        <td><input type="number" class="form-control form-control-sm" name="scale_rows[<?php echo $i;?>][max]" value="<?php echo (float)$row['max_score'];?>" step="0.01" required></td>
                                        <td><input type="text" class="form-control form-control-sm" name="scale_rows[<?php echo $i;?>][grade]" value="<?php echo htmlspecialchars($row['grade']);?>" required></td>
                                        <?php if($meta['has_comment']):?>
                                        <td><input type="text" class="form-control form-control-sm" name="scale_rows[<?php echo $i;?>][comment]" value="<?php echo htmlspecialchars($row['comment']??'');?>"></td>
                                        <?php endif;?>
                                        <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()"><i class="fas fa-trash"></i></button></td>
                                    </tr>
                                <?php endforeach;?>
                                </tbody>
                            </table>
                            <button type="button" class="btn btn-sm btn-outline-success mb-2" onclick="addScaleRow('<?php echo $type;?>',<?php echo $meta['has_comment']?'true':'false';?>)"><i class="fas fa-plus"></i> Add Row</button>
                            <div class="text-end">
                                <button type="submit" class="btn btn-warning"><i class="fas fa-save"></i> Save This Scale</button>
                            </div>
                        </form>
                    </div>
                    <?php $first=false; endforeach;?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- â”€â”€ Next Term Date Modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="modal fade" id="nextTermModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title"><i class="fas fa-calendar"></i> Next Term Date</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="save_next_term_date">
                <div class="modal-body">
                    <label class="form-label">Next Term Begins On</label>
                    <input type="text" class="form-control" name="next_term_date" value="<?php echo htmlspecialchars($next_term_date);?>" placeholder="e.g. 3rd February 2026">
                    <small class="text-muted">Appears on all report cards. Any text format accepted.</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning"><i class="fas fa-save"></i> Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- â”€â”€ View Student Record Modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="modal fade" id="studentRecordModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-search"></i> View Student Academic Record</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <label class="form-label">Branch</label>
                        <select class="form-control form-control-sm" id="sr_branch" onchange="srFilter()">
                            <option value="">All Branches</option>
                            <?php foreach ($branches as $b):?>
                                <option value="<?php echo $b['id'];?>"><?php echo htmlspecialchars($b['name']);?></option>
                            <?php endforeach;?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Search Student</label>
                        <input type="text" class="form-control form-control-sm" id="sr_search" placeholder="Name or admission number..." oninput="srFilter()">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Select Student</label>
                        <select class="form-control form-control-sm" id="sr_student" onchange="srShowRecord()">
                            <option value="">-- Select --</option>
                        </select>
                    </div>
                </div>
                <div id="sr_record_area"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button></div>
        </div>
    </div>
</div>

<!-- Hidden forms -->
<form method="POST" id="edit_subj_form" style="display:none">
    <input type="hidden" name="action" value="edit_subject">
    <input type="hidden" name="subject_id" id="esf_id">
    <input type="hidden" name="subject_name" id="esf_name">
</form>
<form method="POST" id="del_subj_form" style="display:none">
    <input type="hidden" name="action" value="delete_subject">
    <input type="hidden" name="subject_id" id="dsf_id">
</form>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>
<script>
// â”€â”€ Embedded data â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
const PRC_STUDENTS  = <?php echo json_encode($prim_students,  JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE); ?>;
const PRC_RECORDS   = <?php echo json_encode($prim_records,   JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE); ?>;
const PRC_BR_CLS    = <?php echo json_encode($prim_branch_classes, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE); ?>;
const LOWER_SUBJS   = <?php echo json_encode(array_column($lower_subjects,'subject_name'), JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP); ?>;
const UPPER_SUBJS   = <?php echo json_encode(array_column($upper_subjects,'subject_name'), JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP); ?>;
const NEXT_TERM_DATE = <?php echo json_encode($next_term_date); ?>;
const APP_NAME_PRC  = <?php echo json_encode(APP_NAME); ?>;
const BRANCHES_MAP  = <?php echo json_encode(array_column($branches,null,'id'), JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE); ?>;

// Grading scales from PHP
const SCALES = <?php echo json_encode($scales, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE); ?>;

// â”€â”€ Assessment ordering â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
const ASSESS_ORDER = ['beginning_of_term','set_1','set_2','set_3','set_4','set_5','set_6','mid_term','end_of_term'];
const ASSESS_LABEL = {beginning_of_term:'BOT',set_1:'Set 1',set_2:'Set 2',set_3:'Set 3',set_4:'Set 4',set_5:'Set 5',set_6:'Set 6',mid_term:'Mid Term',end_of_term:'End Term'};
function aLabel(v){ return ASSESS_LABEL[v]||v; }

// â”€â”€ Helpers â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function prcEsc(v){ const d=document.createElement('div'); d.textContent=(v==null||v==='')?'':String(v); return d.innerHTML; }
function teacherInit(name){ if(!name)return ''; return name.split(' ').map(w=>w[0]?w[0].toUpperCase():'').join('.'); }

function classLevel(cls){
    if(!cls) return null;
    const cn=cls.toLowerCase().replace(/[^a-z0-9]+/g,' ').trim();
    if(['primary six','primary 6','primary seven','primary 7'].some(x=>cn.includes(x))) return 'upper';
    if(['primary four','primary 4','primary five','primary 5'].some(x=>cn.includes(x))) return 'mid_lower';
    if(['primary one','primary 1','primary two','primary 2','primary three','primary 3'].some(x=>cn.includes(x))) return 'p1p3';
    return 'lower';
}

// â”€â”€ Scale lookup â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function lookupScale(scaleType, value){
    const rows = SCALES[scaleType] || [];
    for(const r of rows){
        if(Number(value) >= Number(r.min_score) && Number(value) <= Number(r.max_score))
            return r;
    }
    return null;
}

function subjectRemark(score){ const r=lookupScale('subject_remarks',score); return r?r.grade:''; }

function calcAgg(score, level){
    const type = level==='upper' ? 'agg_upper' : 'agg_lower';
    const r = lookupScale(type, score);
    return r ? r.grade : 'F9';
}

function aggNum(aggStr){
    const map={'D1':1,'D2':2,'C3':3,'C4':4,'C5':5,'C6':6,'P7':7,'P8':8,'F9':9};
    return map[aggStr]||9;
}

function calcDivision(totalAggNum){
    const r = lookupScale('division', totalAggNum);
    return r ? r.grade : 'Ungraded';
}

function divColor(div){
    if(div==='Division I')  return '#1a7a1a';
    if(div==='Division II') return '#1a4fa0';
    if(div==='Division III')return '#b07800';
    return '#c0392b';
}

// P1-P3 grade by branch
function p1p3Grade(student, totalMarks, subjectCount){
    const branchName = (student.branch_name||'').toLowerCase();
    if(branchName.includes('signature')){
        const avg = subjectCount>0 ? totalMarks/subjectCount : 0;
        const r = lookupScale('signature_avg', avg);
        return r ? {grade:r.grade, comment:r.comment||''} : {grade:'â€”',comment:''};
    } else {
        // Paradise and others: use total marks
        const r = lookupScale('paradise_total', totalMarks);
        return r ? {grade:r.grade, comment:''} : {grade:'â€”',comment:''};
    }
}

// â”€â”€ Filter / render student list â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
let prcFiltered = [];

function prcUpdateClasses(){
    const bid = document.getElementById('prc_branch').value;
    const sel = document.getElementById('prc_class');
    const prev = sel.value;
    sel.innerHTML = '<option value="">All Primary</option>';
    const cls = bid ? (PRC_BR_CLS[bid]||[]) : [...new Set(Object.values(PRC_BR_CLS).flat())].sort();
    cls.forEach(c=>{ const o=document.createElement('option'); o.value=c; o.textContent=c; if(c===prev)o.selected=true; sel.appendChild(o); });
    prcFilterStudents();
}

function prcFilterStudents(){
    const bid    = document.getElementById('prc_branch').value;
    const cls    = document.getElementById('prc_class').value;
    const search = document.getElementById('prc_search').value.trim().toLowerCase();
    const term   = document.getElementById('prc_term').value;
    const year   = document.getElementById('prc_year').value.trim();

    prcFiltered = PRC_STUDENTS.filter(s=>{
        if(bid && String(s.branch_id)!==String(bid)) return false;
        if(cls && s.class!==cls) return false;
        if(search && !s.full_name.toLowerCase().includes(search) && !(s.admission_number||'').toLowerCase().includes(search)) return false;
        return true;
    });

    const tbody = document.getElementById('prc_tbody');
    const noMsg = document.getElementById('prc_no_msg');
    const badge = document.getElementById('prc_count_badge');
    badge.textContent = prcFiltered.length;

    if(!prcFiltered.length){ tbody.innerHTML=''; noMsg.style.display=''; document.getElementById('prc_print_all_btn').style.display='none'; document.getElementById('prc_pdf_all_btn').style.display='none'; return; }
    noMsg.style.display='none';
    document.getElementById('prc_print_all_btn').style.display='';
    document.getElementById('prc_pdf_all_btn').style.display='';

    tbody.innerHTML = prcFiltered.map(s=>{
        const cnt = PRC_RECORDS.filter(r=>String(r.student_id)===String(s.id)&&(!term||r.term===term)&&(!year||r.academic_year===year)).length;
        return `<tr>
            <td><input type="checkbox" class="prc-chk" value="${s.id}" onchange="prcUpdateSelBtn()"></td>
            <td><strong>${prcEsc(s.full_name)}</strong></td>
            <td>${prcEsc(s.admission_number)}</td>
            <td>${prcEsc(s.class)}</td>
            <td>${prcEsc(s.branch_name)}</td>
            <td>${s.student_type==='boarding'?'Boarding':'Day Scholar'}</td>
            <td><span class="badge bg-${cnt>0?'success':'secondary'}">${cnt} record${cnt!==1?'s':''}</span></td>
            <td><button class="btn btn-xs btn-outline-danger py-0 px-1" style="font-size:.75rem" onclick="prcPdfSingle(${s.id})" title="Download PDF"><i class="fas fa-file-pdf"></i></button></td>
        </tr>`;
    }).join('');
    prcUpdateSelBtn();
}

function prcUpdateSelBtn(){
    const cnt = document.querySelectorAll('.prc-chk:checked').length;
    document.getElementById('prc_print_sel_btn').style.display = cnt>0?'':'none';
    document.getElementById('prc_pdf_sel_btn').style.display   = cnt>0?'':'none';
}
function prcSelectAll()  { document.querySelectorAll('.prc-chk').forEach(c=>c.checked=true);  prcUpdateSelBtn(); document.getElementById('prc_chk_all').checked=true; }
function prcDeselectAll(){ document.querySelectorAll('.prc-chk').forEach(c=>c.checked=false); prcUpdateSelBtn(); document.getElementById('prc_chk_all').checked=false; }
function prcToggleAll(cb){ document.querySelectorAll('.prc-chk').forEach(c=>c.checked=cb.checked); prcUpdateSelBtn(); }

function prcPrint(all){
    const term=document.getElementById('prc_term').value;
    const year=document.getElementById('prc_year').value.trim();
    const rtype=document.getElementById('prc_report_type').value;
    let students = all ? prcFiltered : prcFiltered.filter(s=>document.querySelector(`.prc-chk[value="${s.id}"]:checked`));
    if(!students.length){ alert('No students selected.'); return; }
    const cards = students.map(s=>buildPrimaryCard(s,term,year,rtype)).join('');
    const html=`<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Report Cards</title>
    <style>*{box-sizing:border-box;margin:0;padding:0}body{font-family:Arial,sans-serif;font-size:11px}
    .rc{page-break-after:always;padding:12px 16px;max-width:780px;margin:0 auto}.rc:last-child{page-break-after:avoid}
    table{width:100%;border-collapse:collapse}th,td{border:1px solid #bbb;padding:4px 5px;font-size:10px}
    th{background:#2c3e50;color:#fff}.th2{background:#ecf0f1;color:#111;font-weight:700}
    tfoot td{background:#e8eef8;font-weight:700}
    @media print{body{margin:0}@page{size:A4;margin:7mm}}</style></head><body>
    ${cards}<script>window.onload=function(){window.print();window.onafterprint=function(){window.close();};};<\/script></body></html>`;
    const w=window.open('','_blank','width=1000,height=800');
    if(!w){alert('Allow pop-ups.');return;}
    w.document.open(); w.document.write(html); w.document.close(); w.focus();
}

// â”€â”€ PDF functions (server-side rendered, printable as PDF) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function prcGetFilters() {
    return {
        term: document.getElementById('prc_term')?.value || '',
        year: document.getElementById('prc_year')?.value?.trim() || ''
    };
}
function prcPdfSingle(sid) {
    const { term, year } = prcGetFilters();
    window.open(`report_card_pdf.php?type=primary&student_id=${sid}&term=${encodeURIComponent(term)}&year=${encodeURIComponent(year)}`, '_blank');
}
function prcPdfSelected() {
    const { term, year } = prcGetFilters();
    const ids = [...document.querySelectorAll('.prc-chk:checked')].map(c=>c.value).join(',');
    if (!ids) { alert('Select at least one student.'); return; }
    window.open(`report_card_pdf.php?type=primary&bulk=1&student_ids=${encodeURIComponent(ids)}&term=${encodeURIComponent(term)}&year=${encodeURIComponent(year)}`, '_blank');
}
function prcPdfAll() {
    const { term, year } = prcGetFilters();
    const ids = prcFiltered.map(s=>s.id).join(',');
    if (!ids) { alert('No students to export.'); return; }
    window.open(`report_card_pdf.php?type=primary&bulk=1&student_ids=${encodeURIComponent(ids)}&term=${encodeURIComponent(term)}&year=${encodeURIComponent(year)}`, '_blank');
}

// â”€â”€ Build one primary report card â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function buildPrimaryCard(student, term, year, reportType) {
    const level    = classLevel(student.class);
    const isUpper  = level === 'upper';
    const isMidLow = level === 'mid_lower'; // P4-P5
    const isP1P3   = level === 'p1p3';
    const subjects = isUpper ? UPPER_SUBJS : LOWER_SUBJS;

    // Terms to include
    const termOrder = ['First Term','Second Term','Third Term'];
    const termIdx   = termOrder.indexOf(term);
    const termsToShow = (reportType==='combined' && termIdx>=0) ? termOrder.slice(0,termIdx+1) : [term];

    const allRecs = PRC_RECORDS.filter(r=>String(r.student_id)===String(student.id));

    // Which assessment types to show
    const filterTypes = reportType==='beginning_of_term' ? ['beginning_of_term']
                      : reportType==='mid_term'          ? ['mid_term']
                      : reportType==='end_of_term'       ? ['end_of_term']
                      : null; // combined = all

    // â”€â”€ Build one term section â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    function buildTermSection(t) {
        const recs = allRecs.filter(r=>
            r.term===t &&
            (!year||r.academic_year===year) &&
            (!filterTypes||filterTypes.includes(r.assessment_type))
        );

        const typesPresent = [...new Set(recs.map(r=>r.assessment_type))]
            .sort((a,b)=>(ASSESS_ORDER.indexOf(a)===-1?99:ASSESS_ORDER.indexOf(a))-(ASSESS_ORDER.indexOf(b)===-1?99:ASSESS_ORDER.indexOf(b)));

        if(!typesPresent.length) return `<div style="padding:6px;background:#fff8e1;border:1px solid #ffe082;border-radius:3px;font-size:10px;color:#888;margin-bottom:8px;">No records for ${prcEsc(t)}${filterTypes?' â€” '+filterTypes.map(aLabel).join(', '):''}.</div>`;

        // Build lookup: subject â†’ assessType â†’ best record
        const lk = {};
        recs.forEach(r=>{
            if(!lk[r.subject]) lk[r.subject]={};
            const ex=lk[r.subject][r.assessment_type];
            const np=Number(r.max_score)>0?Number(r.score)/Number(r.max_score)*100:-1;
            const ep=ex&&Number(ex.max_score)>0?Number(ex.score)/Number(ex.max_score)*100:-2;
            if(!ex||np>ep) lk[r.subject][r.assessment_type]=r;
        });

        // Header columns
        const typeHdrs = typesPresent.map(at=>`<th style="text-align:center;min-width:42px;">${prcEsc(aLabel(at))}<br><small style="font-weight:400;font-size:8px;">/100</small></th>`).join('');

        // P1-P3 tracking
        let p1p3TotalMarks=0, p1p3SubjCount=0;
        // P4-P7 AGG tracking
        let totalAggNum=0, aggSubjCount=0;

        const subjectRows = subjects.map(subj=>{
            const scoreCells = typesPresent.map(at=>{
                const rec=lk[subj]?.[at];
                if(!rec) return `<td style="text-align:center;color:#bbb;">â€”</td>`;
                return `<td style="text-align:center;font-weight:600;">${Number(rec.score)}</td>`;
            }).join('');

            // Best record for this subject (prefer end_of_term > mid_term > bot > first available)
            const bestRec = lk[subj]?.['end_of_term']||lk[subj]?.['mid_term']||lk[subj]?.['beginning_of_term']||Object.values(lk[subj]||{})[0];

            let remarkCell='', aggCell='', teacherCell='';

            if(bestRec){
                const score = Number(bestRec.score);
                const max   = Number(bestRec.max_score)||100;
                const pct   = max>0 ? score/max*100 : 0;
                const remark = subjectRemark(pct);
                remarkCell = prcEsc(remark);
                teacherCell = prcEsc(teacherInit(bestRec.teacher_name||''));

                if(isP1P3){
                    // P1-P3: skip Science and Social Studies for Signature Campus
                    const branchName=(student.branch_name||'').toLowerCase();
                    const skipSubjs = branchName.includes('signature') ? ['science','social studies'] : [];
                    if(!skipSubjs.includes(subj.toLowerCase())){
                        p1p3TotalMarks += score;
                        p1p3SubjCount++;
                    }
                } else {
                    // P4-P7: AGG
                    const aggStr = calcAgg(pct, isUpper?'upper':'lower');
                    const an = aggNum(aggStr);
                    totalAggNum += an; aggSubjCount++;
                    const aggColor = an<=2?'#1a7a1a':an<=4?'#1a4fa0':an<=6?'#b07800':'#c0392b';
                    aggCell = `<td style="text-align:center;font-weight:700;color:${aggColor};">${prcEsc(aggStr)}</td>`;
                }
            } else {
                aggCell = `<td style="text-align:center;color:#bbb;">â€”</td>`;
            }

            if(isP1P3){
                return `<tr>
                    <td style="font-weight:600;">${prcEsc(subj)}</td>
                    ${scoreCells}
                    <td style="font-size:9px;">${remarkCell}</td>
                    <td style="text-align:center;font-size:9px;">${teacherCell}</td>
                </tr>`;
            } else {
                return `<tr>
                    <td style="font-weight:600;">${prcEsc(subj)}</td>
                    ${scoreCells}
                    ${aggCell}
                    <td style="font-size:9px;">${remarkCell}</td>
                    <td style="text-align:center;font-size:9px;">${teacherCell}</td>
                </tr>`;
            }
        }).join('');

        // Total / summary row
        let summaryRow='', divisionRow='';
        if(isP1P3){
            const gradeResult = p1p3Grade(student, p1p3TotalMarks, p1p3SubjCount);
            const branchName=(student.branch_name||'').toLowerCase();
            const isSignature = branchName.includes('signature');
            const avgDisplay = isSignature && p1p3SubjCount>0 ? (p1p3TotalMarks/p1p3SubjCount).toFixed(1) : '';
            summaryRow = `<tr style="background:#e8eef8;font-weight:700;">
                <td>TOTAL</td>
                ${typesPresent.map(at=>{
                    let tot=0,cnt=0;
                    subjects.forEach(s=>{const r=lk[s]?.[at];if(r){tot+=Number(r.score);cnt++;}});
                    return `<td style="text-align:center;">${cnt>0?tot:'â€”'}</td>`;
                }).join('')}
                <td style="font-size:9px;">${isSignature?'Avg: '+avgDisplay:''}</td>
                <td></td>
            </tr>
            <tr style="background:#d4edda;">
                <td colspan="${typesPresent.length+1}" style="font-weight:700;">
                    ${isSignature?'Total Marks: '+p1p3TotalMarks+' | Average: '+avgDisplay:'Total Marks: '+p1p3TotalMarks}
                </td>
                <td colspan="2" style="font-weight:700;font-size:11px;">
                    Grade: <span style="font-size:13px;color:#1a4fa0;">${prcEsc(gradeResult.grade)}</span>
                    ${gradeResult.comment?` â€” ${prcEsc(gradeResult.comment)}`:''}
                </td>
            </tr>`;
        } else {
            const division = aggSubjCount>0 ? calcDivision(totalAggNum) : 'â€”';
            const dc = divColor(division);
            summaryRow = `<tr style="background:#e8eef8;font-weight:700;">
                <td>TOTAL</td>
                ${typesPresent.map(at=>{
                    let tot=0,cnt=0;
                    subjects.forEach(s=>{const r=lk[s]?.[at];if(r){tot+=Number(r.score);cnt++;}});
                    return `<td style="text-align:center;">${cnt>0?tot:'â€”'}</td>`;
                }).join('')}
                <td style="text-align:center;">${aggSubjCount>0?totalAggNum:'â€”'}</td>
                <td colspan="2"></td>
            </tr>`;
            divisionRow = `<tr style="background:#d4edda;">
                <td colspan="${typesPresent.length+2}" style="font-weight:700;">
                    Total AGG: ${aggSubjCount>0?totalAggNum:'â€”'}
                </td>
                <td colspan="2" style="font-weight:700;font-size:11px;color:${dc};">
                    ${prcEsc(division)}
                </td>
            </tr>`;
        }

        // P6-P7 sets summary
        let setsSummary='';
        if(isUpper && typesPresent.length>1 && (reportType==='combined'||reportType==='end_of_term')){
            const setRows = typesPresent.map(at=>{
                let setAggTotal=0, setCnt=0, setScore=0;
                subjects.forEach(subj=>{
                    const rec=lk[subj]?.[at];
                    if(!rec) return;
                    const pct=Number(rec.max_score)>0?Number(rec.score)/Number(rec.max_score)*100:0;
                    setAggTotal += aggNum(calcAgg(pct,'upper'));
                    setScore += Number(rec.score);
                    setCnt++;
                });
                if(!setCnt) return '';
                const setDiv = calcDivision(setAggTotal);
                const sdc = divColor(setDiv);
                return `<tr><td>${prcEsc(aLabel(at))}</td><td style="text-align:center;">${setScore}</td><td style="text-align:center;font-weight:700;">${setAggTotal}</td><td style="font-weight:700;color:${sdc};">${prcEsc(setDiv)}</td></tr>`;
            }).filter(Boolean).join('');
            if(setRows) setsSummary=`<div style="margin-top:6px;"><div style="font-size:10px;font-weight:700;background:#2c3e50;color:#fff;padding:3px 6px;">Sets Summary â€” ${prcEsc(t)}</div><table style="width:50%;border-collapse:collapse;"><thead><tr class="th2"><th>Set</th><th style="text-align:center;">Total Score</th><th style="text-align:center;">Total AGG</th><th>Division</th></tr></thead><tbody>${setRows}</tbody></table></div>`;
        }

        const aggHeader = isP1P3 ? '' : `<th style="text-align:center;min-width:38px;">AGG</th>`;
        return `<div style="margin-bottom:10px;">
            <div style="font-size:10px;font-weight:700;text-transform:uppercase;background:#2c3e50;color:#fff;padding:4px 7px;border-radius:3px 3px 0 0;">${prcEsc(t)} â€” ${prcEsc(filterTypes?filterTypes.map(aLabel).join(' / '):'All Assessments')}</div>
            <table style="width:100%;border-collapse:collapse;">
                <thead><tr style="background:#34495e;color:#fff;">
                    <th style="text-align:left;min-width:100px;">Subject</th>
                    ${typeHdrs}
                    ${aggHeader}
                    <th style="min-width:70px;">Remarks</th>
                    <th style="text-align:center;min-width:32px;">Tchr</th>
                </tr></thead>
                <tbody>${subjectRows}</tbody>
                <tfoot>${summaryRow}${divisionRow}</tfoot>
            </table>
            ${setsSummary}
        </div>`;
    }

    const termSections = termsToShow.map(t=>buildTermSection(t)).join('');

    return `<div class="rc">
        <div style="border-bottom:3px solid #2c3e50;padding-bottom:8px;margin-bottom:10px;display:flex;justify-content:space-between;align-items:flex-end;">
            <div><div style="font-size:17px;font-weight:700;color:#2c3e50;">${prcEsc(APP_NAME_PRC)}</div><div style="font-size:11px;color:#555;">${prcEsc(student.branch_name)}</div></div>
            <div style="text-align:right;"><div style="font-size:13px;font-weight:700;color:#2c3e50;">STUDENT REPORT CARD</div><div style="font-size:10px;color:#666;">${prcEsc(term)} | ${prcEsc(year)}</div></div>
        </div>
        <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:5px;background:#f5f7fa;border:1px solid #dde;border-radius:4px;padding:6px 10px;margin-bottom:10px;">
            <div><div style="font-size:8px;color:#888;text-transform:uppercase;">Name</div><div style="font-weight:700;font-size:10px;">${prcEsc(student.full_name)}</div></div>
            <div><div style="font-size:8px;color:#888;text-transform:uppercase;">Adm. No.</div><div style="font-weight:700;font-size:10px;">${prcEsc(student.admission_number)}</div></div>
            <div><div style="font-size:8px;color:#888;text-transform:uppercase;">Class</div><div style="font-weight:700;font-size:10px;">${prcEsc(student.class)}</div></div>
            <div><div style="font-size:8px;color:#888;text-transform:uppercase;">Type</div><div style="font-weight:700;font-size:10px;">${student.student_type==='boarding'?'Boarding':'Day Scholar'}</div></div>
            <div><div style="font-size:8px;color:#888;text-transform:uppercase;">Parent</div><div style="font-weight:700;font-size:10px;">${prcEsc(student.parent_name||'N/A')}</div></div>
            <div><div style="font-size:8px;color:#888;text-transform:uppercase;">Phone</div><div style="font-weight:700;font-size:10px;">${prcEsc(student.parent_phone||'N/A')}</div></div>
        </div>
        ${termSections}
        <div style="margin-bottom:7px;">
            <div style="font-size:10px;font-weight:700;margin-bottom:2px;">Class Teacher's Comment:</div>
            <div style="border-bottom:1px solid #999;padding-bottom:9px;margin-bottom:5px;">&nbsp;</div>
            <div style="border-bottom:1px solid #999;padding-bottom:9px;margin-bottom:5px;">&nbsp;</div>
            <div style="display:flex;justify-content:space-between;font-size:10px;">
                <span>Date: â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦</span><span>Signature: â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦</span>
            </div>
        </div>
        <div style="margin-bottom:7px;">
            <div style="font-size:10px;font-weight:700;margin-bottom:2px;">Head Teacher's Report:</div>
            <div style="border-bottom:1px solid #999;padding-bottom:9px;margin-bottom:5px;">&nbsp;</div>
            <div style="display:flex;justify-content:space-between;font-size:10px;">
                <span>Date: â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦</span><span>Signature: â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦</span>
            </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:6px;">
            <div style="border:1px solid #ccc;border-radius:3px;padding:5px;font-size:10px;">
                <strong>Next Term Begins On:</strong><br>
                <span style="font-size:11px;font-weight:700;">${prcEsc(NEXT_TERM_DATE||'â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦')}</span>
            </div>
            <div style="border:1px solid #ccc;border-radius:3px;padding:5px;font-size:10px;">
                <strong>Parent / Guardian Signature:</strong>
                <div style="border-bottom:1px solid #ccc;margin-top:12px;padding-bottom:6px;">&nbsp;</div>
            </div>
        </div>
    </div>`;
}

// â”€â”€ Student Record Viewer â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function srFilter(){
    const bid    = document.getElementById('sr_branch').value;
    const search = document.getElementById('sr_search').value.trim().toLowerCase();
    const sel    = document.getElementById('sr_student');
    sel.innerHTML = '<option value="">-- Select --</option>';
    PRC_STUDENTS.filter(s=>{
        if(bid && String(s.branch_id)!==String(bid)) return false;
        if(search && !s.full_name.toLowerCase().includes(search) && !(s.admission_number||'').toLowerCase().includes(search)) return false;
        return true;
    }).forEach(s=>{
        const o=document.createElement('option');
        o.value=s.id;
        o.textContent=`${s.full_name} (${s.admission_number}) â€” ${s.class}`;
        sel.appendChild(o);
    });
    document.getElementById('sr_record_area').innerHTML='';
}

function srShowRecord(){
    const sid = document.getElementById('sr_student').value;
    const area = document.getElementById('sr_record_area');
    if(!sid){ area.innerHTML=''; return; }
    const student = PRC_STUDENTS.find(s=>String(s.id)===String(sid));
    if(!student){ area.innerHTML=''; return; }

    const recs = PRC_RECORDS.filter(r=>String(r.student_id)===String(sid));
    if(!recs.length){
        area.innerHTML=`<div class="alert alert-warning">No academic records found for ${prcEsc(student.full_name)}.</div>`;
        return;
    }

    // Group by term â†’ assessment_type â†’ subject
    const grouped={};
    recs.forEach(r=>{
        const key=r.term+'||'+r.academic_year;
        if(!grouped[key]) grouped[key]={term:r.term,year:r.academic_year,recs:[]};
        grouped[key].recs.push(r);
    });

    let html=`<div style="background:#f5f7fa;border:1px solid #dde;border-radius:4px;padding:8px 12px;margin-bottom:10px;font-size:11px;">
        <strong>${prcEsc(student.full_name)}</strong> &nbsp;|&nbsp; Adm: ${prcEsc(student.admission_number)} &nbsp;|&nbsp; Class: ${prcEsc(student.class)} &nbsp;|&nbsp; Branch: ${prcEsc(student.branch_name)}
    </div>`;

    Object.values(grouped).sort((a,b)=>{
        const to=['First Term','Second Term','Third Term'];
        return to.indexOf(a.term)-to.indexOf(b.term);
    }).forEach(g=>{
        html+=`<div class="mb-3"><div style="font-weight:700;background:#2c3e50;color:#fff;padding:4px 8px;border-radius:3px 3px 0 0;font-size:11px;">${prcEsc(g.term)} â€” ${prcEsc(g.year)}</div>
        <table class="table table-sm table-bordered mb-0">
            <thead class="table-dark"><tr><th>Subject</th><th>Assessment</th><th style="text-align:center">Score</th><th style="text-align:center">Max</th><th style="text-align:center">%</th><th>Remarks</th><th>Teacher</th></tr></thead>
            <tbody>`;
        g.recs.sort((a,b)=>a.subject.localeCompare(b.subject)||(ASSESS_ORDER.indexOf(a.assessment_type)-ASSESS_ORDER.indexOf(b.assessment_type))).forEach(r=>{
            const pct=Number(r.max_score)>0?(Number(r.score)/Number(r.max_score)*100).toFixed(1):0;
            html+=`<tr>
                <td>${prcEsc(r.subject)}</td>
                <td>${prcEsc(aLabel(r.assessment_type))}</td>
                <td style="text-align:center;font-weight:600;">${r.score}</td>
                <td style="text-align:center;">${r.max_score}</td>
                <td style="text-align:center;">${pct}%</td>
                <td style="font-size:9px;">${prcEsc(r.remarks||'â€”')}</td>
                <td style="font-size:9px;">${prcEsc(teacherInit(r.teacher_name||''))}</td>
            </tr>`;
        });
        html+=`</tbody></table></div>`;
    });
    area.innerHTML=html;
}

// â”€â”€ Subject management â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function startEdit(id){
    document.getElementById('sn_'+id).classList.add('d-none');
    document.getElementById('se_'+id).classList.remove('d-none');
    document.getElementById('sv_'+id).classList.remove('d-none');
}
function saveSubj(id){
    const name=document.getElementById('se_'+id).value.trim();
    if(!name) return;
    document.getElementById('esf_id').value=id;
    document.getElementById('esf_name').value=name;
    document.getElementById('edit_subj_form').submit();
}
function delSubj(id,name){
    if(!confirm('Delete subject "'+name+'"? Existing records are not deleted.')) return;
    document.getElementById('dsf_id').value=id;
    document.getElementById('del_subj_form').submit();
}

// â”€â”€ Grading scale row addition â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function addScaleRow(type, hasComment){
    const tbody=document.getElementById('scale_body_'+type);
    const i=tbody.rows.length;
    const commentCell=hasComment?`<td><input type="text" class="form-control form-control-sm" name="scale_rows[${i}][comment]"></td>`:'';
    const tr=document.createElement('tr');
    tr.innerHTML=`
        <td><input type="number" class="form-control form-control-sm" name="scale_rows[${i}][min]" step="0.01" required></td>
        <td><input type="number" class="form-control form-control-sm" name="scale_rows[${i}][max]" step="0.01" required></td>
        <td><input type="text" class="form-control form-control-sm" name="scale_rows[${i}][grade]" required></td>
        ${commentCell}
        <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()"><i class="fas fa-trash"></i></button></td>`;
    tbody.appendChild(tr);
}

// Init
prcFilterStudents();
</script>
</body>
</html>

