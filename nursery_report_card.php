<?php
require_once 'config.php';
check_role('director');

$database = new Database();
$db = $database->connect();

// â”€â”€ Grading scale table (auto-create) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$db->exec("CREATE TABLE IF NOT EXISTS nursery_grading_scale (
    id INT AUTO_INCREMENT PRIMARY KEY,
    min_score DECIMAL(5,2) NOT NULL,
    max_score DECIMAL(5,2) NOT NULL,
    comment VARCHAR(50) NOT NULL,
    sort_order INT DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");
// Seed defaults if empty
$cnt = $db->query("SELECT COUNT(*) FROM nursery_grading_scale")->fetchColumn();
if ($cnt == 0) {
    $db->exec("INSERT INTO nursery_grading_scale (min_score, max_score, comment, sort_order) VALUES
        (90, 100, 'Excellent', 1),
        (70,  89, 'Very Good', 2),
        (50,  69, 'Good',      3),
        (0,   49, 'Fair',      4)");
}

// â”€â”€ Learning Area config table â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$db->exec("CREATE TABLE IF NOT EXISTS nursery_learning_areas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    area_code VARCHAR(20) NOT NULL,
    area_name VARCHAR(150) NOT NULL,
    sub_items TEXT NOT NULL COMMENT 'JSON array of sub-item names',
    sort_order INT DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");
$la_cnt = $db->query("SELECT COUNT(*) FROM nursery_learning_areas")->fetchColumn();
if ($la_cnt == 0) {
    $defaults = [
        ['L/A 1', 'Social Development',
         json_encode(['Relating with others','Helping others','Attentive listening','Response to instructions','Sharing']), 1],
        ['L/A 2', 'Language Development I (English)',
         json_encode(['Relating with & knowing my environment','Spoken','Answering question','Rhymes and poems']), 2],
        ['L/A 3', 'Health Habits',
         json_encode(['Taking care of myself','Toilet habits','Smartness','Caring for my environment']), 3],
        ['L/A 4', 'Numeracy (Mathematics)',
         json_encode(['Reciting numbers','Recognizing numbers','Counting','Adding','Recognizing shape']), 4],
        ['L/A 5', 'Language Development II (Reading and Writing)',
         json_encode(['Sounds','Short words','Copying','Work neatness']), 5],
        ['PD',    'Personal Development',
         json_encode(['Games and sports','Dance and drama','Confidence']), 6],
        ['ST',    'School Time',
         json_encode(['Attendance','Punctuality']), 7],
    ];
    $ins = $db->prepare("INSERT INTO nursery_learning_areas (area_code, area_name, sub_items, sort_order) VALUES (?,?,?,?)");
    foreach ($defaults as $d) $ins->execute($d);
}

$message = ''; $error = '';
if (isset($_SESSION['message'])) { $message = $_SESSION['message']; unset($_SESSION['message']); }
if (isset($_SESSION['error']))   { $error   = $_SESSION['error'];   unset($_SESSION['error']); }

// â”€â”€ Handle POST â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_grading') {
        $db->exec("DELETE FROM nursery_grading_scale");
        $ins = $db->prepare("INSERT INTO nursery_grading_scale (min_score, max_score, comment, sort_order) VALUES (?,?,?,?)");
        $rows = $_POST['scale'] ?? [];
        foreach ($rows as $i => $row) {
            if (isset($row['min'], $row['max'], $row['comment']) && $row['comment'] !== '') {
                $ins->execute([(float)$row['min'], (float)$row['max'], sanitize_input($row['comment']), $i+1]);
            }
        }
        $_SESSION['message'] = 'Grading scale updated.';
        redirect($_SERVER['PHP_SELF']);
    }

    if ($action === 'save_learning_areas') {
        $areas = $_POST['areas'] ?? [];
        $upd = $db->prepare("UPDATE nursery_learning_areas SET area_name=?, sub_items=? WHERE id=?");
        foreach ($areas as $id => $data) {
            $name  = sanitize_input($data['name'] ?? '');
            $subs  = array_values(array_filter(array_map('trim', explode("\n", $data['sub_items'] ?? '')), fn($s) => $s !== ''));
            if ($name) $upd->execute([$name, json_encode($subs), (int)$id]);
        }
        $_SESSION['message'] = 'Learning areas updated.';
        redirect($_SERVER['PHP_SELF']);
    }
}

// â”€â”€ Load data â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$scale_rows = $db->query("SELECT * FROM nursery_grading_scale ORDER BY sort_order")->fetchAll(PDO::FETCH_ASSOC);
$la_rows    = $db->query("SELECT * FROM nursery_learning_areas ORDER BY sort_order")->fetchAll(PDO::FETCH_ASSOC);

$branches_stmt = $db->prepare("SELECT * FROM branches ORDER BY name");
$branches_stmt->execute();
$branches = $branches_stmt->fetchAll(PDO::FETCH_ASSOC);

$current_term         = get_current_term();
$current_academic_year = get_current_academic_year();

// Kinder classes across all branches
$kinder_classes_stmt = $db->prepare("SELECT DISTINCT class_name FROM classes WHERE LOWER(class_name) LIKE '%kinder%' OR LOWER(class_name) LIKE '%nursery%' ORDER BY class_name");
$kinder_classes_stmt->execute();
$kinder_classes = $kinder_classes_stmt->fetchAll(PDO::FETCH_COLUMN);
$kinder_classes = sort_classes($kinder_classes);

// All kinder students
$kinder_students_stmt = $db->prepare("SELECT s.id, s.full_name, s.admission_number, s.class,
    s.branch_id, b.name as branch_name, s.student_type, s.parent_name, s.parent_phone
    FROM students s INNER JOIN branches b ON s.branch_id = b.id
    WHERE s.is_active = 1 AND (LOWER(s.class) LIKE '%kinder%' OR LOWER(s.class) LIKE '%nursery%')
    ORDER BY b.name, s.class, s.full_name");
$kinder_students_stmt->execute();
$kinder_students = $kinder_students_stmt->fetchAll(PDO::FETCH_ASSOC);

// Academic records for kinder students
$kinder_ids = array_column($kinder_students, 'id');
$kinder_records = [];
if (!empty($kinder_ids)) {
    $placeholders = implode(',', array_fill(0, count($kinder_ids), '?'));
    $rec_stmt = $db->prepare("SELECT ar.student_id, ar.subject, ar.assessment_type,
        ar.score, ar.max_score, ar.grade, ar.term, ar.academic_year, ar.remarks
        FROM academic_records ar WHERE ar.student_id IN ($placeholders)
        ORDER BY ar.student_id, ar.subject");
    $rec_stmt->execute($kinder_ids);
    $kinder_records = $rec_stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nursery Report Cards - <?php echo APP_NAME; ?></title>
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
        .student-card-row:hover{background:#f0f7ff;cursor:pointer}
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
            Nursery / Kinder Report Cards
        </span>
        <span class="navbar-text text-white"><i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
    </div>
</nav>

<div class="main-content">
<div class="container-fluid">

    <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show mt-2">
            <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show mt-2">
            <?php echo htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Top action bar -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-id-card text-success me-2"></i>Nursery / Kinder Report Cards</h2>
        <div>
            <button class="btn btn-warning me-2" data-bs-toggle="modal" data-bs-target="#editGradingModal">
                <i class="fas fa-sliders-h"></i> Edit Grading Scale
            </button>
            <button class="btn btn-info me-2" data-bs-toggle="modal" data-bs-target="#editLearningAreasModal">
                <i class="fas fa-edit"></i> Edit Learning Areas
            </button>
        </div>
    </div>

    <!-- Grading scale display -->
    <div class="card mb-4">
        <div class="card-header bg-warning text-dark">
            <h6 class="mb-0"><i class="fas fa-star"></i> Current Grading Scale</h6>
        </div>
        <div class="card-body py-2">
            <div class="d-flex flex-wrap gap-3">
                <?php foreach ($scale_rows as $s): ?>
                    <span class="badge bg-secondary fs-6 px-3 py-2">
                        <?php echo (int)$s['min_score']; ?>â€“<?php echo (int)$s['max_score']; ?>: <strong><?php echo htmlspecialchars($s['comment']); ?></strong>
                    </span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Branch</label>
                    <select class="form-control" id="f_branch" onchange="filterStudents()">
                        <option value="">All Branches</option>
                        <?php foreach ($branches as $b): ?>
                            <option value="<?php echo $b['id']; ?>"><?php echo htmlspecialchars($b['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Class</label>
                    <select class="form-control" id="f_class" onchange="filterStudents()">
                        <option value="">All Kinder Classes</option>
                        <?php foreach ($kinder_classes as $kc): ?>
                            <option value="<?php echo htmlspecialchars($kc); ?>"><?php echo htmlspecialchars($kc); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Term</label>
                    <select class="form-control" id="f_term" onchange="filterStudents()">
                        <option value="Third Term" <?php echo $current_term === 'Third Term' ? 'selected' : ''; ?>>Third Term</option>
                        <option value="First Term" <?php echo $current_term === 'First Term' ? 'selected' : ''; ?>>First Term</option>
                        <option value="Second Term" <?php echo $current_term === 'Second Term' ? 'selected' : ''; ?>>Second Term</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Academic Year</label>
                    <input type="text" class="form-control" id="f_year" value="<?php echo htmlspecialchars($current_academic_year); ?>" oninput="filterStudents()">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Search</label>
                    <input type="text" class="form-control" id="f_search" placeholder="Name / Adm. No." oninput="filterStudents()">
                </div>
            </div>
        </div>
    </div>

    <!-- Student list -->
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h6 class="mb-0">Students <span id="student_count_badge" class="badge bg-primary ms-2">0</span></h6>
            <div>
                <button class="btn btn-sm btn-outline-success me-1" onclick="selectAll()"><i class="fas fa-check-double"></i> Select All</button>
                <button class="btn btn-sm btn-outline-secondary me-2" onclick="deselectAll()">Deselect All</button>
                <button class="btn btn-success" id="print_selected_btn" onclick="printSelected()" style="display:none">
                    <i class="fas fa-print"></i> Print Selected
                </button>
                <button class="btn btn-primary ms-1" id="print_all_btn" onclick="printAll()" style="display:none">
                    <i class="fas fa-print"></i> Print All Filtered
                </button>
                <button class="btn btn-danger ms-1" id="pdf_selected_btn" onclick="pdfSelected()" style="display:none">
                    <i class="fas fa-file-pdf"></i> PDF (Selected)
                </button>
                <button class="btn btn-dark ms-1" id="pdf_all_btn" onclick="pdfAll()" style="display:none">
                    <i class="fas fa-file-pdf"></i> PDF (All)
                </button>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th style="width:36px"><input type="checkbox" id="chk_all" onchange="toggleAll(this)"></th>
                            <th>Student</th>
                            <th>Admission No.</th>
                            <th>Class</th>
                            <th>Branch</th>
                            <th>Type</th>
                            <th>Records</th>
                            <th>PDF</th>
                        </tr>
                    </thead>
                    <tbody id="student_tbody"></tbody>
                </table>
            </div>
            <div id="no_students_msg" class="text-center text-muted py-4" style="display:none">No students match the current filters.</div>
        </div>
    </div>

</div><!-- /container -->
</div><!-- /main-content -->

<!-- â”€â”€ Edit Grading Scale Modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="modal fade" id="editGradingModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title"><i class="fas fa-sliders-h"></i> Edit Grading Scale</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="save_grading">
                <div class="modal-body">
                    <p class="text-muted small">Define score ranges and the comment automatically assigned to each sub-item.</p>
                    <table class="table table-sm" id="grading_table">
                        <thead><tr><th>Min Score</th><th>Max Score</th><th>Comment</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($scale_rows as $i => $s): ?>
                            <tr>
                                <td><input type="number" class="form-control form-control-sm" name="scale[<?php echo $i; ?>][min]" value="<?php echo (int)$s['min_score']; ?>" min="0" max="100" required></td>
                                <td><input type="number" class="form-control form-control-sm" name="scale[<?php echo $i; ?>][max]" value="<?php echo (int)$s['max_score']; ?>" min="0" max="100" required></td>
                                <td><input type="text" class="form-control form-control-sm" name="scale[<?php echo $i; ?>][comment]" value="<?php echo htmlspecialchars($s['comment']); ?>" required></td>
                                <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()"><i class="fas fa-trash"></i></button></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <button type="button" class="btn btn-sm btn-outline-success" onclick="addGradeRow()"><i class="fas fa-plus"></i> Add Row</button>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning"><i class="fas fa-save"></i> Save Scale</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- â”€â”€ Edit Learning Areas Modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="modal fade" id="editLearningAreasModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title"><i class="fas fa-edit"></i> Edit Learning Areas & Sub-Items</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="save_learning_areas">
                <div class="modal-body">
                    <p class="text-muted small">Edit the name of each learning area and its sub-items (one per line).</p>
                    <?php foreach ($la_rows as $la):
                        $subs = json_decode($la['sub_items'], true) ?? [];
                    ?>
                    <div class="card mb-3">
                        <div class="card-header py-2 bg-light">
                            <strong><?php echo htmlspecialchars($la['area_code']); ?></strong>
                            <input type="text" class="form-control form-control-sm d-inline-block ms-2" style="width:60%"
                                   name="areas[<?php echo $la['id']; ?>][name]"
                                   value="<?php echo htmlspecialchars($la['area_name']); ?>">
                        </div>
                        <div class="card-body py-2">
                            <label class="form-label small text-muted">Sub-items (one per line)</label>
                            <textarea class="form-control form-control-sm" rows="<?php echo max(3, count($subs)); ?>"
                                      name="areas[<?php echo $la['id']; ?>][sub_items]"><?php echo htmlspecialchars(implode("\n", $subs)); ?></textarea>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-info text-white"><i class="fas fa-save"></i> Save Learning Areas</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>
<script>
// â”€â”€ Data from PHP â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
const ALL_KINDER_STUDENTS = <?php echo json_encode($kinder_students, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE); ?>;
const ALL_KINDER_RECORDS  = <?php echo json_encode($kinder_records,  JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE); ?>;
const LEARNING_AREAS      = <?php echo json_encode(array_map(function($la){ return ['id'=>$la['id'],'code'=>$la['area_code'],'name'=>$la['area_name'],'subs'=>json_decode($la['sub_items'],true)??[]]; }, $la_rows), JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE); ?>;
const GRADING_SCALE       = <?php echo json_encode(array_map(fn($s)=>['min'=>(float)$s['min_score'],'max'=>(float)$s['max_score'],'comment'=>$s['comment']], $scale_rows), JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE); ?>;
const APP_NAME_NRC        = <?php echo json_encode(APP_NAME); ?>;

let filteredStudents = [];

function esc(v){ const d=document.createElement('div'); d.textContent=(v==null||v==='')?'':String(v); return d.innerHTML; }

function getComment(score) {
    if (score === null || score === undefined || score === '') return '';
    const n = Number(score);
    for (const s of GRADING_SCALE) {
        if (n >= s.min && n <= s.max) return s.comment;
    }
    return '';
}

function filterStudents() {
    const branchId = document.getElementById('f_branch').value;
    const cls      = document.getElementById('f_class').value;
    const term     = document.getElementById('f_term').value;
    const year     = document.getElementById('f_year').value.trim();
    const search   = document.getElementById('f_search').value.trim().toLowerCase();

    filteredStudents = ALL_KINDER_STUDENTS.filter(s => {
        if (branchId && String(s.branch_id) !== String(branchId)) return false;
        if (cls && s.class !== cls) return false;
        if (search && !s.full_name.toLowerCase().includes(search) && !(s.admission_number||'').toLowerCase().includes(search)) return false;
        return true;
    });

    renderStudentList(term, year);
}

function countRecords(studentId, term, year) {
    return ALL_KINDER_RECORDS.filter(r =>
        String(r.student_id) === String(studentId) &&
        (!term || r.term === term) &&
        (!year || r.academic_year === year)
    ).length;
}

function renderStudentList(term, year) {
    const tbody  = document.getElementById('student_tbody');
    const noMsg  = document.getElementById('no_students_msg');
    const badge  = document.getElementById('student_count_badge');
    const pAll   = document.getElementById('print_all_btn');
    const pSel   = document.getElementById('print_selected_btn');
    const pdAll  = document.getElementById('pdf_all_btn');
    const pdSel  = document.getElementById('pdf_selected_btn');

    badge.textContent = filteredStudents.length;

    if (!filteredStudents.length) {
        tbody.innerHTML = '';
        noMsg.style.display = '';
        pAll.style.display = 'none';
        pSel.style.display = 'none';
        pdAll.style.display = 'none';
        pdSel.style.display = 'none';
        return;
    }
    noMsg.style.display = 'none';
    pAll.style.display = '';
    pdAll.style.display = '';

    tbody.innerHTML = filteredStudents.map(s => {
        const cnt = countRecords(s.id, term, year);
        return `<tr class="student-card-row">
            <td><input type="checkbox" class="nrc-chk" value="${s.id}" onchange="updateSelBtn()"></td>
            <td><strong>${esc(s.full_name)}</strong></td>
            <td>${esc(s.admission_number)}</td>
            <td>${esc(s.class)}</td>
            <td>${esc(s.branch_name)}</td>
            <td>${s.student_type === 'boarding' ? 'Boarding' : 'Day Scholar'}</td>
            <td><span class="badge bg-${cnt>0?'success':'secondary'}">${cnt} record${cnt!==1?'s':''}</span></td>
            <td>
                <button class="btn btn-xs btn-outline-danger py-0 px-1" style="font-size:.75rem"
                    onclick="pdfSingle(${s.id})" title="Download PDF report card">
                    <i class="fas fa-file-pdf"></i>
                </button>
            </td>
        </tr>`;
    }).join('');
    updateSelBtn();
}

function updateSelBtn() {
    const cnt = document.querySelectorAll('.nrc-chk:checked').length;
    document.getElementById('print_selected_btn').style.display = cnt > 0 ? '' : 'none';
    document.getElementById('pdf_selected_btn').style.display   = cnt > 0 ? '' : 'none';
}
function selectAll()   { document.querySelectorAll('.nrc-chk').forEach(c=>c.checked=true);  updateSelBtn(); document.getElementById('chk_all').checked=true; }
function deselectAll() { document.querySelectorAll('.nrc-chk').forEach(c=>c.checked=false); updateSelBtn(); document.getElementById('chk_all').checked=false; }
function toggleAll(cb) { document.querySelectorAll('.nrc-chk').forEach(c=>c.checked=cb.checked); updateSelBtn(); }

function printAll()      { doPrint(filteredStudents); }
function printSelected() {
    const ids = new Set([...document.querySelectorAll('.nrc-chk:checked')].map(c=>c.value));
    doPrint(filteredStudents.filter(s=>ids.has(String(s.id))));
}

// â”€â”€ PDF download functions â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function getCurrentFilters() {
    const term = document.getElementById('f_term')?.value || '';
    const year = document.getElementById('f_year')?.value.trim() || '';
    return { term, year };
}
function pdfSingle(sid) {
    const { term, year } = getCurrentFilters();
    window.open(`report_card_pdf.php?type=nursery&student_id=${sid}&term=${encodeURIComponent(term)}&year=${encodeURIComponent(year)}`, '_blank');
}
function pdfSelected() {
    const { term, year } = getCurrentFilters();
    const ids = [...document.querySelectorAll('.nrc-chk:checked')].map(c=>c.value).join(',');
    if (!ids) return;
    window.open(`report_card_pdf.php?type=nursery&bulk=1&student_ids=${encodeURIComponent(ids)}&term=${encodeURIComponent(term)}&year=${encodeURIComponent(year)}`, '_blank');
}
function pdfAll() {
    const { term, year } = getCurrentFilters();
    const ids = filteredStudents.map(s=>s.id).join(',');
    if (!ids) return;
    window.open(`report_card_pdf.php?type=nursery&bulk=1&student_ids=${encodeURIComponent(ids)}&term=${encodeURIComponent(term)}&year=${encodeURIComponent(year)}`, '_blank');
}

// â”€â”€ Build one nursery report card booklet â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function buildNurseryCard(student, term, year) {

    function getScore(subName, filterTerm, filterYear) {
        const key = subName.trim().toLowerCase();
        const all = ALL_KINDER_RECORDS.filter(r =>
            String(r.student_id) === String(student.id) &&
            r.subject.trim().toLowerCase() === key &&
            (!filterTerm || r.term === filterTerm) &&
            (!filterYear || r.academic_year === filterYear)
        );
        if (!all.length) return null;
        return all.reduce((best, r) => {
            const pct = Number(r.max_score) > 0 ? Number(r.score)/Number(r.max_score)*100 : 0;
            return pct > (best ? best.pct : -1) ? {...r, pct} : best;
        }, null);
    }

    function laTable(la, filterTerm, filterYear) {
        const iconMap = {
            'L/A 1': 'ðŸ‘¥', 'L/A 2': 'ðŸ“–', 'L/A 3': 'ðŸ¥',
            'L/A 4': 'ðŸ”¢', 'L/A 5': 'âœï¸', 'PD': 'âš½', 'ST': 'ðŸ•'
        };
        const icon = iconMap[la.code] || 'ðŸ“‹';
        const rows = la.subs.map(sub => {
            const rec = getScore(sub, filterTerm, filterYear);
            const score   = rec ? Number(rec.score) : '';
            const comment = rec ? getComment(rec.pct) : '';
            return `<tr>
                <td style="padding:3px 5px;border:1px solid #bbb;font-size:9.5px;">${esc(sub)}</td>
                <td style="padding:3px 5px;border:1px solid #bbb;font-size:9.5px;text-align:center;width:38px;">${score !== '' ? score : ''}</td>
                <td style="padding:3px 5px;border:1px solid #bbb;font-size:9.5px;width:75px;">${esc(comment)}</td>
            </tr>`;
        }).join('');
        return `<table style="width:100%;border-collapse:collapse;margin-bottom:5px;">
            <thead>
                <tr style="background:#1a252f;color:#fff;">
                    <td style="padding:3px 5px;font-size:13px;width:28px;text-align:center;">${icon}</td>
                    <th colspan="2" style="padding:3px 5px;font-size:9.5px;text-align:left;font-weight:700;">${esc(la.code)}. ${esc(la.name).toUpperCase()}</th>
                </tr>
                <tr style="background:#ecf0f1;">
                    <th style="padding:3px 5px;border:1px solid #bbb;font-size:9px;text-align:left;" colspan="1">Sub-item</th>
                    <th style="padding:3px 5px;border:1px solid #bbb;font-size:9px;text-align:center;width:38px;">Score</th>
                    <th style="padding:3px 5px;border:1px solid #bbb;font-size:9px;width:75px;">Teacher's Remarks</th>
                </tr>
            </thead>
            <tbody>${rows}</tbody>
        </table>`;
    }

    // â”€â”€ one exam-period spread â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    function buildSpread(title, filterTerm, filterYear, showNextTerm) {
        const leftAreas  = LEARNING_AREAS.filter(la => ['L/A 1','L/A 2','L/A 3','L/A 4'].includes(la.code));
        const rightAreas = LEARNING_AREAS.filter(la => !['L/A 1','L/A 2','L/A 3','L/A 4'].includes(la.code));
        const gradeKey   = GRADING_SCALE.map(s => `${Math.round(s.min)}â€“${Math.round(s.max)}: <b>${esc(s.comment)}</b>`).join(' | ');

        const leftHtml  = leftAreas.map(la  => laTable(la,  filterTerm, filterYear)).join('');
        const rightHtml = rightAreas.map(la => laTable(la, filterTerm, filterYear)).join('');

        const nextTermBlock = showNextTerm ? `
            <p style="margin:3px 0;font-size:9px;"><b>Next term begins on:</b> â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦</p>
            <p style="margin:3px 0;font-size:8.5px;font-style:italic;">"Come along with all the requirements listed on the reporting day"</p>
            <div style="margin-top:5px;padding:5px;border:1px solid #ccc;border-radius:3px;font-size:8px;line-height:1.6;">
                <b>REQUIREMENTS</b><br>
                Bring all requirements as listed in the requirements form provided at end of term.<br>
                No child shall be allowed in school without the full requirements.<br>
                No child will be allowed in school without any school fees payments.<br>
                Make sure all requirements are checked and registered by the person concerned.
            </div>` : '';

        const leftPage = `<div style="width:148mm;min-height:210mm;padding:7mm;box-sizing:border-box;display:inline-block;vertical-align:top;border-right:1px dashed #aaa;">
            <div style="text-align:center;font-size:11px;font-weight:700;color:#1a252f;border-bottom:2px solid #1a252f;padding-bottom:3px;margin-bottom:5px;text-transform:uppercase;">${esc(title)} EXAMINATION RESULTS</div>
            <div style="font-size:8px;margin-bottom:4px;background:#f8f9fa;padding:3px 5px;border-radius:2px;">
                <b>Name:</b> ${esc(student.full_name)} &nbsp;|&nbsp; <b>Adm:</b> ${esc(student.admission_number)} &nbsp;|&nbsp; <b>Class:</b> ${esc(student.class)}
            </div>
            <table style="width:100%;border-collapse:collapse;margin-bottom:3px;">
                <tr style="background:#1a252f;color:#fff;">
                    <th style="padding:2px 4px;font-size:8.5px;text-align:left;width:28px;"></th>
                    <th style="padding:2px 4px;font-size:8.5px;text-align:left;">LEARNING AREA</th>
                    <th style="padding:2px 4px;font-size:8.5px;text-align:center;width:38px;">SCORE</th>
                    <th style="padding:2px 4px;font-size:8.5px;text-align:left;width:75px;">TEACHER'S REMARKS</th>
                </tr>
            </table>
            ${leftHtml}
            <div style="font-size:7.5px;color:#555;margin-top:3px;border-top:1px solid #ddd;padding-top:2px;"><b>Grading:</b> ${gradeKey}</div>
        </div>`;

        const rightPage = `<div style="width:148mm;min-height:210mm;padding:7mm;box-sizing:border-box;display:inline-block;vertical-align:top;">
            <div style="text-align:center;font-size:11px;font-weight:700;color:#1a252f;border-bottom:2px solid #1a252f;padding-bottom:3px;margin-bottom:5px;text-transform:uppercase;">${esc(title)} EXAMINATION RESULTS</div>
            ${rightHtml}
            <div style="margin-top:5px;font-size:9px;">
                <p style="margin:2px 0;"><b>Class teacher's comment:</b> â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦</p>
                <p style="margin:2px 0;">â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦</p>
                <p style="margin:2px 0;">â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦</p>
                <p style="margin:2px 0;">â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦ <b>Signature</b> â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦</p>
                <p style="margin:2px 0;"><b>Head teacher's report;</b> â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦</p>
                <p style="margin:2px 0;">â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦â€¦ <b>Signature</b> â€¦â€¦â€¦â€¦â€¦â€¦</p>
                ${nextTermBlock}
            </div>
            <div style="margin-top:5px;border:1px solid #ccc;border-radius:3px;padding:5px;font-size:9px;">
                <b>PARENT / GUARDIAN'S COMMENT AND SIGN</b>
                <p style="margin:4px 0;border-bottom:1px solid #ccc;padding-bottom:10px;">&nbsp;</p>
                <p style="margin:4px 0;border-bottom:1px solid #ccc;padding-bottom:10px;">&nbsp;</p>
            </div>
        </div>`;

        return `<div style="width:296mm;page-break-after:always;">${leftPage}${rightPage}</div>`;
    }

    // â”€â”€ COVER SPREAD â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    const coverLeft = `<div style="width:148mm;min-height:210mm;padding:7mm;box-sizing:border-box;display:inline-block;vertical-align:top;border-right:1px dashed #aaa;">
        <div style="text-align:center;font-size:13px;font-weight:700;color:#1a252f;border-bottom:2px solid #1a252f;padding-bottom:4px;margin-bottom:8px;letter-spacing:2px;">SCHOOL'S ANTHEM</div>
        <div style="font-size:9px;line-height:1.9;color:#222;font-weight:700;">
            ${esc(APP_NAME_NRC)}<br><br>
            In God we believe, by struggle we can<br>
            Together as a team, trust me we move<br>
            Let's fight for our future, fighting day and night<br>
            For tomorrow's Uganda survival.<br><br>
            Let your light shine girls, SARA AND JOY the future is bright<br>
            Let your light shine boys, SARA AND JOY the future is bright<br><br>
            Our teachers are great, your staff is a source.<br>
            Of knowledge we feed, only god to reward.<br>
            We are the starting point of knowledge<br>
            Supplying information and hope<br>
            To Africa and the rest of the world â€¦â€¦<br><br>
            Mmmmmm<br>
            Let the name sound wide, SARA AND JOY the future is bright<br>
            Let the name sound wide, SARA AND JOY the future is bright<br><br>
            Teaching a child, an asset today<br>
            Gifted we are â€¦. All God's plan.<br>
            Talents and fun â€¦.. At Sara and joy<br>
            Co-curricular activities, yes we can to be good leaders<br>
            Engineers, pilots and doctors, to build the pearl of Africa.<br><br>
            We are the rivers<br>
            We are the jungles' foundation<br>
            Stopping rovers, in every Tom, Dick and Harry<br>
            We cry out to our parents<br>
            You will never regret mummy<br>
            Neither daddy at SARA AND JOY,<br>
            It's the truth, The Future is Bright
        </div>
    </div>`;

    const coverRight = `<div style="width:148mm;min-height:210mm;padding:7mm;box-sizing:border-box;display:inline-block;vertical-align:top;">
        <div style="border:3px solid #27ae60;border-radius:8px;padding:8px;min-height:192mm;position:relative;">
            <div style="text-align:center;margin-bottom:10px;">
                <div style="width:80px;height:90px;border:2px solid #555;margin:0 auto;display:flex;align-items:center;justify-content:center;font-size:10px;color:#888;background:#f9f9f9;">Photo</div>
                <div style="font-size:8.5px;color:#444;margin-top:5px;line-height:1.6;">
                    <b>Name:</b> ${esc(student.full_name)}<br>
                    <b>Adm No:</b> ${esc(student.admission_number)}<br>
                    <b>Class:</b> ${esc(student.class)} &nbsp;|&nbsp; <b>Branch:</b> ${esc(student.branch_name)}<br>
                    <b>Parent:</b> ${esc(student.parent_name||'N/A')} &nbsp; <b>Tel:</b> ${esc(student.parent_phone||'N/A')}
                </div>
            </div>
            <div style="font-size:9.5px;line-height:1.8;color:#222;">
                <p style="font-size:11px;font-weight:700;margin:0 0 6px 0;text-align:center;">Note carefully</p>
                <ol style="margin:0;padding-left:16px;font-size:9px;">
                    <li>This report book must be returned to school at the beginning of every term and must be signed by the parent</li>
                    <li>Always check your child's academic progress with the teacher concerned.</li>
                    <li>In case of any grievances, discuss with the head teacher</li>
                    <li>Loss of this book will automatically lead to indefinite fine (buying a new one)</li>
                    <li>This report book is invalid without a stamp</li>
                </ol>
            </div>
            <div style="position:absolute;top:4px;right:4px;font-size:18px;">ðŸŒ¸</div>
            <div style="position:absolute;bottom:4px;left:4px;font-size:18px;">ðŸŒ»</div>
            <div style="position:absolute;bottom:4px;right:4px;font-size:18px;">ðŸ¦‹</div>
        </div>
    </div>`;

    const coverSpread = `<div style="width:296mm;page-break-after:always;">${coverLeft}${coverRight}</div>`;

    // â”€â”€ Parent comment spread (inner back pages) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    const parentCommentSpread = `<div style="width:296mm;page-break-after:always;">
        <div style="width:148mm;min-height:210mm;padding:7mm;box-sizing:border-box;display:inline-block;vertical-align:top;border-right:1px dashed #aaa;">
            <div style="text-align:center;font-size:12px;font-weight:700;color:#1a252f;border-bottom:2px solid #1a252f;padding-bottom:4px;margin-bottom:10px;">PARENT / GUARDIAN'S COMMENT AND SIGN</div>
            <div style="font-size:9.5px;line-height:2.2;">
                <p style="font-weight:700;margin:0 0 2px 0;">MID TERM I</p>
                <p style="border-bottom:1px solid #999;margin:0 0 4px 0;padding-bottom:10px;">&nbsp;</p>
                <p style="border-bottom:1px solid #999;margin:0 0 10px 0;padding-bottom:10px;">&nbsp;</p>
                <p style="font-weight:700;margin:0 0 2px 0;">END TERM I</p>
                <p style="border-bottom:1px solid #999;margin:0 0 4px 0;padding-bottom:10px;">&nbsp;</p>
                <p style="border-bottom:1px solid #999;margin:0 0 10px 0;padding-bottom:10px;">&nbsp;</p>
                <p style="font-weight:700;margin:0 0 2px 0;">MID TERM II</p>
                <p style="border-bottom:1px solid #999;margin:0 0 4px 0;padding-bottom:10px;">&nbsp;</p>
                <p style="border-bottom:1px solid #999;margin:0 0 10px 0;padding-bottom:10px;">&nbsp;</p>
            </div>
        </div>
        <div style="width:148mm;min-height:210mm;padding:7mm;box-sizing:border-box;display:inline-block;vertical-align:top;">
            <div style="font-size:9.5px;line-height:2.2;margin-top:30px;">
                <p style="font-weight:700;margin:0 0 2px 0;">END TERM II</p>
                <p style="border-bottom:1px solid #999;margin:0 0 4px 0;padding-bottom:10px;">&nbsp;</p>
                <p style="border-bottom:1px solid #999;margin:0 0 10px 0;padding-bottom:10px;">&nbsp;</p>
                <p style="font-weight:700;margin:0 0 2px 0;">MID TERM III</p>
                <p style="border-bottom:1px solid #999;margin:0 0 4px 0;padding-bottom:10px;">&nbsp;</p>
                <p style="border-bottom:1px solid #999;margin:0 0 10px 0;padding-bottom:10px;">&nbsp;</p>
                <p style="font-weight:700;margin:0 0 2px 0;">END TERM III</p>
                <p style="border-bottom:1px solid #999;margin:0 0 4px 0;padding-bottom:10px;">&nbsp;</p>
                <p style="border-bottom:1px solid #999;margin:0 0 10px 0;padding-bottom:10px;">&nbsp;</p>
            </div>
        </div>
    </div>`;

    // â”€â”€ All 6 exam spreads â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    const spreads = [
        buildSpread('MID TERM I',     'First Term',  year, false),
        buildSpread('END OF TERM I',  'First Term',  year, true),
        buildSpread('MID TERM II',    'Second Term', year, false),
        buildSpread('END OF TERM II', 'Second Term', year, true),
        buildSpread('MID TERM III',   'Third Term',  year, false),
        buildSpread('END OF TERM III','Third Term',  year, true),
    ];

    return coverSpread + parentCommentSpread + spreads.join('');
}

function doPrint(students) {
    if (!students.length) { alert('No students to print.'); return; }
    const year = document.getElementById('f_year').value.trim();
    const cards = students.map(s => buildNurseryCard(s, '', year)).join('');

    const html = `<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">
    <title>Nursery Report Cards â€” ${esc(year)}</title>
    <style>
        *{box-sizing:border-box;margin:0;padding:0}
        body{background:#fff;font-family:Arial,sans-serif}
        @media print{
            body{margin:0}
            @page{size:A4 landscape;margin:4mm}
            div[style*="page-break-after"]{page-break-after:always}
        }
    </style></head><body>
    ${cards}
    <script>window.onload=function(){window.print();window.onafterprint=function(){window.close();};};<\/script>
    </body></html>`;

    const w = window.open('','_blank','width=1300,height=900');
    if (!w){alert('Please allow pop-ups to print.');return;}
    w.document.open(); w.document.write(html); w.document.close(); w.focus();
}

function addGradeRow() {
    const tbody = document.querySelector('#grading_table tbody');
    const i = tbody.rows.length;
    const tr = document.createElement('tr');
    tr.innerHTML = `<td><input type="number" class="form-control form-control-sm" name="scale[${i}][min]" min="0" max="100" required></td>
        <td><input type="number" class="form-control form-control-sm" name="scale[${i}][max]" min="0" max="100" required></td>
        <td><input type="text" class="form-control form-control-sm" name="scale[${i}][comment]" required></td>
        <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()"><i class="fas fa-trash"></i></button></td>`;
    tbody.appendChild(tr);
}

// Init on load
filterStudents();
</script>
</body>
</html>

