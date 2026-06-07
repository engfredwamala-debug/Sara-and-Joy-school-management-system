<?php
require_once 'config.php';
check_role('director');
$database = new Database();
$db = $database->connect();

$branch_id = (int)($_GET['id'] ?? 0);
if (!$branch_id) redirect('branches.php');

$branch_stmt = $db->prepare("SELECT * FROM branches WHERE id=?");
$branch_stmt->execute([$branch_id]);
$branch = $branch_stmt->fetch(PDO::FETCH_ASSOC);
if (!$branch) redirect('branches.php');

$message=''; $error='';
if (isset($_SESSION['message'])){$message=$_SESSION['message'];unset($_SESSION['message']);}
if (isset($_SESSION['error'])){$error=$_SESSION['error'];unset($_SESSION['error']);}

$current_term = get_current_term();
$current_academic_year = get_current_academic_year();
$active_tab = sanitize_input($_GET['tab'] ?? 'overview');

// â”€â”€ Fee rates for this branch â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$fee_rates_stmt = $db->prepare("SELECT * FROM fee_requirements WHERE branch_id=? ORDER BY sort_order");
$fee_rates_stmt->execute([$branch_id]);
$branch_fee_rates = [];
foreach ($fee_rates_stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $branch_fee_rates[$r['fee_key']] = $r;
}

// â”€â”€ Fee helper functions â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function normalize_class($v){ return strtolower(trim((string)$v)); }
function is_boarding($s){ return ($s['student_type']??'') === 'boarding'; }
function primary_level($class){
    $c = preg_replace('/[^a-z0-9]+/',' ', normalize_class($class));
    $c = trim(preg_replace('/\s+/',' ',$c));
    $map = [1=>['primary one','primary 1','p1'],2=>['primary two','primary 2','p2'],
            3=>['primary three','primary 3','p3'],4=>['primary four','primary 4','p4'],
            5=>['primary five','primary 5','p5'],6=>['primary six','primary 6','p6'],
            7=>['primary seven','primary 7','p7']];
    foreach($map as $lvl=>$names) if(in_array($c,$names,true)) return $lvl;
    return null;
}
function student_term_fee($student, $rates){
    $class = normalize_class($student['class']??'');
    $boarding = is_boarding($student);
    $lvl = primary_level($class);
    $nursery = ['kinder one','kinder two','kinder three','nursery one','nursery two','nursery three'];
    $fee_keys = ['school_fees','development','library','medical','pocket_money'];
    if(in_array($class,$nursery,true)){
        $col = $boarding?'nursery_boarding':'nursery_day';
    } elseif($lvl!==null && $lvl>=1 && $lvl<=5){
        $col = $boarding?'p1_p5_boarding':'p1_p5_day';
    } elseif($lvl!==null && $lvl>=6 && $lvl<=7){
        $col = $boarding?'p6_p7_boarding':'p6_p7_day';
    } else { return 0; }
    $total = 0;
    foreach($fee_keys as $k) $total += (float)($rates[$k][$col]??0);
    return $total;
}

// â”€â”€ POST handlers â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $action = $_POST['action']??'';

    if ($action==='edit_branch') {
        $n=sanitize_input($_POST['name']??''); $a=sanitize_input($_POST['address']??'');
        $p=sanitize_input($_POST['phone']??''); $e=sanitize_input($_POST['email']??'');
        if(!$n){$_SESSION['error']='Name required.';}
        else{$db->prepare("UPDATE branches SET name=?,address=?,phone=?,email=? WHERE id=?")->execute([$n,$a,$p,$e,$branch_id]);$_SESSION['message']='Branch updated.';}
        redirect("branch_detail.php?id=$branch_id&tab=overview");
    }
    if ($action==='add_student') {
        $adm=sanitize_input($_POST['admission_number']??''); $fn=sanitize_input($_POST['full_name']??'');
        $cls=sanitize_input($_POST['class']??''); $gen=sanitize_input($_POST['gender']??'');
        $dob=$_POST['date_of_birth']??''; $stype=sanitize_input($_POST['student_type']??'day');
        $pn=sanitize_input($_POST['parent_name']??''); $pp=sanitize_input($_POST['parent_phone']??'');
        $pe=sanitize_input($_POST['parent_email']??''); $ad=$_POST['admission_date']??date('Y-m-d');
        if(!$adm||!$fn||!$cls){$_SESSION['error']='Admission number, name and class required.';}
        else{try{$db->prepare("INSERT INTO students (admission_number,full_name,gender,date_of_birth,branch_id,class,student_type,parent_name,parent_phone,parent_email,admission_date,is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?,1)")->execute([$adm,$fn,$gen,$dob?:null,$branch_id,$cls,$stype,$pn,$pp,$pe,$ad]);$_SESSION['message']="Student '$fn' registered.";}catch(PDOException $e){$_SESSION['error']=$e->getCode()==23000?'Admission number exists.':$e->getMessage();}}
        redirect("branch_detail.php?id=$branch_id&tab=students");
    }
    if ($action==='edit_student') {
        $sid=(int)$_POST['student_id']; $fn=sanitize_input($_POST['full_name']??'');
        $cls=sanitize_input($_POST['class']??''); $stype=sanitize_input($_POST['student_type']??'day');
        $pn=sanitize_input($_POST['parent_name']??''); $pp=sanitize_input($_POST['parent_phone']??'');
        if($sid&&$fn) $db->prepare("UPDATE students SET full_name=?,class=?,student_type=?,parent_name=?,parent_phone=? WHERE id=? AND branch_id=?")->execute([$fn,$cls,$stype,$pn,$pp,$sid,$branch_id]);
        $_SESSION['message']='Student updated.'; redirect("branch_detail.php?id=$branch_id&tab=students");
    }
    if ($action==='toggle_student') {
        $sid=(int)$_POST['student_id']; $active=(int)$_POST['is_active'];
        $db->prepare("UPDATE students SET is_active=? WHERE id=? AND branch_id=?")->execute([$active,$sid,$branch_id]);
        $_SESSION['message']=$active?'Student activated.':'Student deactivated.';
        redirect("branch_detail.php?id=$branch_id&tab=students");
    }
    if ($action==='add_payment') {
        $sid=(int)$_POST['student_id']; $ttype=sanitize_input($_POST['transaction_type']??'fee_payment');
        $amt=(float)$_POST['amount']; $desc=sanitize_input($_POST['description']??'');
        $meth=sanitize_input($_POST['payment_method']??''); $tdate=$_POST['transaction_date']??date('Y-m-d');
        $term=sanitize_input($_POST['term']??$current_term); $yr=sanitize_input($_POST['academic_year']??$current_academic_year);
        if($sid&&$amt>0){$db->prepare("INSERT INTO financial_records (student_id,bursar_id,transaction_type,amount,description,payment_method,transaction_date,term,academic_year) VALUES (?,?,?,?,?,?,?,?,?)")->execute([$sid,$_SESSION['user_id'],$ttype,$amt,$desc,$meth,$tdate,$term,$yr]);$_SESSION['message']='Payment recorded.';}
        else{$_SESSION['error']='Student and amount required.';}
        redirect("branch_detail.php?id=$branch_id&tab=finances");
    }
    if ($action==='add_income') {
        $cat=sanitize_input($_POST['category']??''); $amt=(float)$_POST['amount'];
        $desc=sanitize_input($_POST['description']??''); $edate=$_POST['entry_date']??date('Y-m-d');
        $term=sanitize_input($_POST['term']??$current_term); $yr=sanitize_input($_POST['academic_year']??$current_academic_year);
        if($cat&&$amt>0){$db->prepare("INSERT INTO budget_income (branch_id,term,academic_year,category,description,amount,entry_date,recorded_by) VALUES (?,?,?,?,?,?,?,?)")->execute([$branch_id,$term,$yr,$cat,$desc,$amt,$edate,$_SESSION['user_id']]);$_SESSION['message']='Income recorded.';}
        redirect("branch_detail.php?id=$branch_id&tab=budget");
    }
    if ($action==='add_expense') {
        $cat=sanitize_input($_POST['category']??''); $amt=(float)$_POST['amount'];
        $desc=sanitize_input($_POST['description']??''); $edate=$_POST['entry_date']??date('Y-m-d');
        $term=sanitize_input($_POST['term']??$current_term); $yr=sanitize_input($_POST['academic_year']??$current_academic_year);
        if($cat&&$amt>0){$db->prepare("INSERT INTO budget_expense (branch_id,term,academic_year,category,description,amount,entry_date,recorded_by) VALUES (?,?,?,?,?,?,?,?)")->execute([$branch_id,$term,$yr,$cat,$desc,$amt,$edate,$_SESSION['user_id']]);$_SESSION['message']='Expense recorded.';}
        redirect("branch_detail.php?id=$branch_id&tab=budget");
    }
    if ($action==='delete_income'){$db->prepare("DELETE FROM budget_income WHERE id=? AND branch_id=?")->execute([(int)$_POST['record_id'],$branch_id]);$_SESSION['message']='Deleted.';redirect("branch_detail.php?id=$branch_id&tab=budget");}
    if ($action==='delete_expense'){$db->prepare("DELETE FROM budget_expense WHERE id=? AND branch_id=?")->execute([(int)$_POST['record_id'],$branch_id]);$_SESSION['message']='Deleted.';redirect("branch_detail.php?id=$branch_id&tab=budget");}
}

// â”€â”€ Load all branch data â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

// Filter term/year from GET
$filter_term = sanitize_input($_GET['term_filter'] ?? $current_term);
$filter_year = sanitize_input($_GET['year_filter'] ?? $current_academic_year);

// Students
$students_stmt = $db->prepare("SELECT * FROM students WHERE branch_id=? ORDER BY class, full_name");
$students_stmt->execute([$branch_id]);
$all_students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);
$active_students   = array_values(array_filter($all_students, fn($s)=>$s['is_active']));
$inactive_students = array_values(array_filter($all_students, fn($s)=>!$s['is_active']));

// Classes
$classes_stmt = $db->prepare("SELECT class_name FROM classes WHERE branch_id=? ORDER BY class_name");
$classes_stmt->execute([$branch_id]);
$branch_classes = $classes_stmt->fetchAll(PDO::FETCH_COLUMN);
$branch_classes = sort_classes($branch_classes);

// Staff
$staff_stmt = $db->prepare("SELECT * FROM users WHERE branch_id=? AND is_active=1 ORDER BY role, full_name");
$staff_stmt->execute([$branch_id]);
$staff = $staff_stmt->fetchAll(PDO::FETCH_ASSOC);

// â”€â”€ Expected fees per student â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$expected_total = 0;
$expected_by_class = [];
foreach ($active_students as $s) {
    $fee = student_term_fee($s, $branch_fee_rates);
    $expected_total += $fee;
    $cls = $s['class'] ?: 'Unassigned';
    $expected_by_class[$cls] = ($expected_by_class[$cls] ?? 0) + $fee;
}

// â”€â”€ Fees collected â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$fees_stmt = $db->prepare("SELECT COALESCE(SUM(fr.amount),0) as total FROM financial_records fr INNER JOIN students s ON fr.student_id=s.id WHERE s.branch_id=? AND fr.transaction_type='fee_payment'");
$fees_stmt->execute([$branch_id]); $total_fees_collected = (float)$fees_stmt->fetchColumn();

// Financial summary
$fin_stmt = $db->prepare("SELECT
    COALESCE(SUM(CASE WHEN fr.transaction_type='fee_payment' THEN fr.amount ELSE 0 END),0) as fees,
    COALESCE(SUM(CASE WHEN fr.transaction_type='fine' THEN fr.amount ELSE 0 END),0) as fines,
    COALESCE(SUM(CASE WHEN fr.transaction_type='refund' THEN fr.amount ELSE 0 END),0) as refunds,
    COALESCE(SUM(CASE WHEN fr.transaction_type='other' THEN fr.amount ELSE 0 END),0) as other_income,
    COUNT(fr.id) as total_tx
    FROM financial_records fr INNER JOIN students s ON fr.student_id=s.id WHERE s.branch_id=?");
$fin_stmt->execute([$branch_id]); $fin = $fin_stmt->fetch(PDO::FETCH_ASSOC);

// Per-student paid amounts
$paid_stmt = $db->prepare("SELECT s.id, s.full_name, s.admission_number, s.class, s.student_type,
    COALESCE(SUM(fr.amount),0) as paid_amount
    FROM students s LEFT JOIN financial_records fr ON fr.student_id=s.id AND fr.transaction_type='fee_payment'
    WHERE s.branch_id=? AND s.is_active=1 GROUP BY s.id ORDER BY s.class, s.full_name");
$paid_stmt->execute([$branch_id]); $students_paid = $paid_stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($students_paid as &$sp) {
    $sp['expected'] = student_term_fee($sp, $branch_fee_rates);
    $sp['balance']  = $sp['expected'] - (float)$sp['paid_amount'];
}
unset($sp);

// All payments
$payments_stmt = $db->prepare("SELECT fr.*, s.full_name as student_name, s.admission_number, s.class, u.full_name as recorded_by
    FROM financial_records fr INNER JOIN students s ON fr.student_id=s.id LEFT JOIN users u ON fr.bursar_id=u.id
    WHERE s.branch_id=? ORDER BY fr.transaction_date DESC, fr.id DESC");
$payments_stmt->execute([$branch_id]); $payments = $payments_stmt->fetchAll(PDO::FETCH_ASSOC);

// Budget income & expenses
$db->exec("CREATE TABLE IF NOT EXISTS budget_income (id INT AUTO_INCREMENT PRIMARY KEY, branch_id INT NOT NULL, term VARCHAR(20), academic_year VARCHAR(20), category VARCHAR(100), description TEXT, amount DECIMAL(12,2), entry_date DATE, recorded_by INT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE)");
$db->exec("CREATE TABLE IF NOT EXISTS budget_expense (id INT AUTO_INCREMENT PRIMARY KEY, branch_id INT NOT NULL, term VARCHAR(20), academic_year VARCHAR(20), category VARCHAR(100), description TEXT, amount DECIMAL(12,2), entry_date DATE, recorded_by INT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE)");

$inc_stmt = $db->prepare("SELECT bi.*, u.full_name as recorded_by_name FROM budget_income bi LEFT JOIN users u ON bi.recorded_by=u.id WHERE bi.branch_id=? ORDER BY bi.entry_date DESC");
$inc_stmt->execute([$branch_id]); $income_rows = $inc_stmt->fetchAll(PDO::FETCH_ASSOC);
$total_other_income = array_sum(array_column($income_rows,'amount'));

$exp_stmt = $db->prepare("SELECT be.*, u.full_name as recorded_by_name FROM budget_expense be LEFT JOIN users u ON be.recorded_by=u.id WHERE be.branch_id=? ORDER BY be.entry_date DESC");
$exp_stmt->execute([$branch_id]); $expense_rows = $exp_stmt->fetchAll(PDO::FETCH_ASSOC);
$total_expenses = array_sum(array_column($expense_rows,'amount'));

$total_income_all = $total_fees_collected + $total_other_income;
$net_balance = $total_income_all - $total_expenses;

// Income/expense by category
$income_by_cat = []; foreach($income_rows as $r) $income_by_cat[$r['category']] = ($income_by_cat[$r['category']]??0)+(float)$r['amount'];
if($total_fees_collected>0) $income_by_cat['School Fees'] = ($income_by_cat['School Fees']??0)+$total_fees_collected;
$expense_by_cat = []; foreach($expense_rows as $r) $expense_by_cat[$r['category']] = ($expense_by_cat[$r['category']]??0)+(float)$r['amount'];

// Academic records
$acad_stmt = $db->prepare("SELECT ar.*, s.full_name as student_name, s.class, u.full_name as teacher_name
    FROM academic_records ar INNER JOIN students s ON ar.student_id=s.id LEFT JOIN users u ON ar.teacher_id=u.id
    WHERE s.branch_id=? ORDER BY ar.created_at DESC");
$acad_stmt->execute([$branch_id]); $acad_records = $acad_stmt->fetchAll(PDO::FETCH_ASSOC);

$acad_summary_stmt = $db->prepare("SELECT COUNT(ar.id) as total, COUNT(DISTINCT ar.student_id) as students, COUNT(DISTINCT ar.subject) as subjects, ROUND(AVG(ar.score/ar.max_score*100),1) as avg_pct FROM academic_records ar INNER JOIN students s ON ar.student_id=s.id WHERE s.branch_id=?");
$acad_summary_stmt->execute([$branch_id]); $acad_sum = $acad_summary_stmt->fetch(PDO::FETCH_ASSOC);

// Fee requirements for this branch
$fee_req_stmt = $db->prepare("SELECT * FROM fee_requirements WHERE branch_id=? ORDER BY sort_order");
$fee_req_stmt->execute([$branch_id]); $fee_requirements = $fee_req_stmt->fetchAll(PDO::FETCH_ASSOC);

// Budget categories
$income_categories = ['School Fees'=>'School Fees','School Uniforms'=>'School Uniforms','School Van'=>'School Van / Transport','Scholastic Materials'=>'Scholastic Materials','Other Income'=>'Other Income'];
$expense_categories = ['Food'=>'Food & Provisions','Sanitation'=>'Sanitation & Hygiene','Salary'=>'Salary & Wages','Stationery'=>'Stationery','Power'=>'Power / Electricity / Water','Fuel'=>'Fuel & Transport','Communication'=>'Communication','Special Events'=>'Special Events','Advertisement'=>'Advertisement','Other Expense'=>'Other Expenses'];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($branch['name']); ?> â€” <?php echo APP_NAME; ?></title>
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
        .kpi-card{border-left:4px solid;border-radius:8px;transition:transform .2s}
        .kpi-card:hover{transform:translateY(-2px)}
        .kpi-card.blue{border-color:#007bff} .kpi-card.green{border-color:#28a745}
        .kpi-card.yellow{border-color:#ffc107} .kpi-card.red{border-color:#dc3545}
        .kpi-card.teal{border-color:#17a2b8} .kpi-card.purple{border-color:#6f42c1}
        .tab-nav .nav-link{font-weight:500;border-radius:0;border-bottom:3px solid transparent}
        .tab-nav .nav-link.active{border-bottom-color:#007bff;color:#007bff;background:transparent}
        .section-header{background:linear-gradient(135deg,#2c3e50,#3498db);color:#fff;padding:10px 16px;border-radius:6px 6px 0 0;font-weight:600}
        .balance-positive{color:#28a745;font-weight:700}
        .balance-negative{color:#dc3545;font-weight:700}
        .table thead th{background:#2c3e50;color:#fff;border:none;font-size:12px}
        .table tbody tr:hover{background:#f0f7ff}
        .badge-day{background:#6c757d} .badge-boarding{background:#17a2b8}
        .progress-thin{height:6px;border-radius:3px}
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
        <a class="nav-link active" href="branches.php"><i class="fas fa-building"></i> Branches</a>
        <a class="nav-link" href="users.php"><i class="fas fa-users"></i> Users</a>
        <a class="nav-link" href="students_director.php"><i class="fas fa-graduation-cap"></i> Students</a>
        <a class="nav-link" href="finances_director.php"><i class="fas fa-money-bill-wave"></i> Finances</a>
        <a class="nav-link" href="payments.php"><i class="fas fa-receipt"></i> Payments</a>
        <a class="nav-link" href="budget.php"><i class="fas fa-chart-pie"></i> Budget</a>
        <a class="nav-link" href="academic_director.php"><i class="fas fa-chart-line"></i> Academic</a>
        <div class="mt-auto"><a class="nav-link text-danger" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></div>
    </div>
</nav>
<nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
    <div class="container-fluid">
        <button class="btn btn-outline-light d-lg-none me-2 mobile-menu-btn" type="button" onclick="toggleMobileSidebar()" aria-label="Open navigation"><i class="fas fa-bars"></i></button>
        <span class="navbar-brand mb-0 h1">
            <a href="branches.php" class="text-white text-decoration-none me-2"><i class="fas fa-arrow-left"></i></a>
            <i class="fas fa-building me-2"></i><?php echo htmlspecialchars($branch['name']); ?>
        </span>
        <span class="navbar-text text-white small">
            <?php if($branch['phone']):?><i class="fas fa-phone me-1"></i><?php echo htmlspecialchars($branch['phone']);?> &nbsp;<?php endif;?>
            <?php if($branch['email']):?><i class="fas fa-envelope me-1"></i><?php echo htmlspecialchars($branch['email']);?><?php endif;?>
        </span>
    </div>
</nav>

<div class="main-content"><div class="container-fluid">

<?php if($message):?><div class="alert alert-success alert-dismissible fade show py-2"><?php echo htmlspecialchars($message);?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif;?>
<?php if($error):?><div class="alert alert-danger alert-dismissible fade show py-2"><?php echo htmlspecialchars($error);?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif;?>

<!-- â”€â”€ KPI Summary Row â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md-2">
        <div class="card kpi-card blue h-100">
            <div class="card-body py-2 px-3">
                <div class="text-muted" style="font-size:11px">Active Students</div>
                <div class="h4 mb-0 text-primary"><?php echo count($active_students);?></div>
                <div style="font-size:10px;color:#888"><?php echo count($inactive_students);?> inactive</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="card kpi-card green h-100">
            <div class="card-body py-2 px-3">
                <div class="text-muted" style="font-size:11px">Fees Collected</div>
                <div class="h5 mb-0 text-success" style="font-size:14px"><?php echo format_currency($total_fees_collected);?></div>
                <div style="font-size:10px;color:#888">of <?php echo format_currency($expected_total);?> expected</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="card kpi-card <?php echo ($expected_total-$total_fees_collected)>0?'red':'green';?> h-100">
            <div class="card-body py-2 px-3">
                <div class="text-muted" style="font-size:11px">Fee Balance</div>
                <div class="h5 mb-0 <?php echo ($expected_total-$total_fees_collected)>0?'text-danger':'text-success';?>" style="font-size:14px"><?php echo format_currency($expected_total-$total_fees_collected);?></div>
                <div style="font-size:10px;color:#888">outstanding</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="card kpi-card <?php echo $net_balance>=0?'green':'red';?> h-100">
            <div class="card-body py-2 px-3">
                <div class="text-muted" style="font-size:11px">Net Balance</div>
                <div class="h5 mb-0 <?php echo $net_balance>=0?'text-success':'text-danger';?>" style="font-size:14px"><?php echo format_currency($net_balance);?></div>
                <div style="font-size:10px;color:#888"><?php echo $net_balance>=0?'Surplus':'Deficit';?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="card kpi-card teal h-100">
            <div class="card-body py-2 px-3">
                <div class="text-muted" style="font-size:11px">Staff</div>
                <div class="h4 mb-0 text-info"><?php echo count($staff);?></div>
                <div style="font-size:10px;color:#888"><?php echo count(array_filter($staff,fn($s)=>$s['role']==='teacher'));?> teachers</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="card kpi-card purple h-100">
            <div class="card-body py-2 px-3">
                <div class="text-muted" style="font-size:11px">Academic Records</div>
                <div class="h4 mb-0" style="color:#6f42c1"><?php echo number_format($acad_sum['total']??0);?></div>
                <div style="font-size:10px;color:#888"><?php echo $acad_sum['avg_pct']??0;?>% avg score</div>
            </div>
        </div>
    </div>
</div>

<!-- â”€â”€ Tabs â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<ul class="nav tab-nav border-bottom mb-3">
    <?php
    $tabs = [
        'overview'  => ['icon'=>'fa-tachometer-alt','label'=>'Overview'],
        'students'  => ['icon'=>'fa-graduation-cap','label'=>'Students ('.count($active_students).')'],
        'register'  => ['icon'=>'fa-user-plus',     'label'=>'Register Student'],
        'staff'     => ['icon'=>'fa-chalkboard-teacher','label'=>'Staff ('.count($staff).')'],
        'finances'  => ['icon'=>'fa-money-bill-wave','label'=>'Finances'],
        'payments'  => ['icon'=>'fa-receipt',       'label'=>'Payments ('.count($payments).')'],
        'budget'    => ['icon'=>'fa-chart-pie',     'label'=>'Budget'],
        'academic'  => ['icon'=>'fa-chart-line',    'label'=>'Academic'],
        'fees'      => ['icon'=>'fa-file-invoice',  'label'=>'Fee Structure'],
    ];
    foreach($tabs as $key=>$tab):
    ?>
    <li class="nav-item">
        <a class="nav-link py-2 px-3 <?php echo $active_tab===$key?'active':'text-secondary';?>"
           href="?id=<?php echo $branch_id;?>&tab=<?php echo $key;?>">
            <i class="fas <?php echo $tab['icon'];?> me-1"></i><?php echo $tab['label'];?>
        </a>
    </li>
    <?php endforeach;?>
</ul>

<?php // â”€â”€ OVERVIEW TAB â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($active_tab === 'overview'): ?>
<div class="row g-3">
    <!-- Branch Info -->
    <div class="col-md-4">
        <div class="card h-100">
            <div class="section-header"><i class="fas fa-building me-2"></i>Branch Details
                <button class="btn btn-sm btn-light float-end" data-bs-toggle="modal" data-bs-target="#editBranchModal"><i class="fas fa-edit"></i> Edit</button>
            </div>
            <div class="card-body">
                <table class="table table-sm table-borderless mb-0">
                    <tr><th style="width:35%">Name</th><td><?php echo htmlspecialchars($branch['name']);?></td></tr>
                    <tr><th>Address</th><td><?php echo htmlspecialchars($branch['address']?:'N/A');?></td></tr>
                    <tr><th>Phone</th><td><?php echo htmlspecialchars($branch['phone']?:'N/A');?></td></tr>
                    <tr><th>Email</th><td><?php echo htmlspecialchars($branch['email']?:'N/A');?></td></tr>
                    <tr><th>Classes</th><td><?php echo implode(', ',array_map('htmlspecialchars',$branch_classes))?:'<em class="text-muted">None</em>';?></td></tr>
                    <tr><th>Since</th><td><?php echo date('M Y',strtotime($branch['created_at']));?></td></tr>
                </table>
            </div>
        </div>
    </div>
    <!-- Financial snapshot -->
    <div class="col-md-4">
        <div class="card h-100">
            <div class="section-header"><i class="fas fa-money-bill-wave me-2"></i>Financial Snapshot</div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2"><span class="text-muted">Expected Fees</span><strong><?php echo format_currency($expected_total);?></strong></div>
                <div class="d-flex justify-content-between mb-2"><span class="text-muted">Fees Collected</span><strong class="text-success"><?php echo format_currency($total_fees_collected);?></strong></div>
                <?php $fee_pct = $expected_total>0?min(100,round($total_fees_collected/$expected_total*100)):0;?>
                <div class="progress progress-thin mb-3"><div class="progress-bar bg-success" style="width:<?php echo $fee_pct;?>%"></div></div>
                <div class="d-flex justify-content-between mb-2"><span class="text-muted">Fee Balance</span><strong class="<?php echo ($expected_total-$total_fees_collected)>0?'text-danger':'text-success';?>"><?php echo format_currency($expected_total-$total_fees_collected);?></strong></div>
                <hr class="my-2">
                <div class="d-flex justify-content-between mb-2"><span class="text-muted">Other Income</span><strong class="text-success"><?php echo format_currency($total_other_income);?></strong></div>
                <div class="d-flex justify-content-between mb-2"><span class="text-muted">Total Expenses</span><strong class="text-danger"><?php echo format_currency($total_expenses);?></strong></div>
                <div class="d-flex justify-content-between"><span class="text-muted fw-bold">Net Balance</span><strong class="<?php echo $net_balance>=0?'text-success':'text-danger';?>"><?php echo format_currency($net_balance);?></strong></div>
            </div>
        </div>
    </div>
    <!-- Students snapshot -->
    <div class="col-md-4">
        <div class="card h-100">
            <div class="section-header"><i class="fas fa-graduation-cap me-2"></i>Students by Class</div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Class</th><th class="text-center">Day</th><th class="text-center">Boarding</th><th class="text-center">Total</th></tr></thead>
                    <tbody>
                    <?php
                    $by_class=[];
                    foreach($active_students as $s){
                        $c=$s['class']?:'Unassigned';
                        if(!isset($by_class[$c]))$by_class[$c]=['day'=>0,'boarding'=>0];
                        $by_class[$c][$s['student_type']==='boarding'?'boarding':'day']++;
                    }
                    ksort($by_class);
                    foreach($by_class as $c=>$cnt):?>
                    <tr><td><?php echo htmlspecialchars($c);?></td><td class="text-center"><?php echo $cnt['day'];?></td><td class="text-center"><?php echo $cnt['boarding'];?></td><td class="text-center fw-bold"><?php echo $cnt['day']+$cnt['boarding'];?></td></tr>
                    <?php endforeach;?>
                    <?php if(empty($by_class)):?><tr><td colspan="4" class="text-center text-muted py-2">No students</td></tr><?php endif;?>
                    </tbody>
                    <tfoot><tr class="table-dark"><th>Total</th><th class="text-center"><?php echo count(array_filter($active_students,fn($s)=>$s['student_type']!=='boarding'));?></th><th class="text-center"><?php echo count(array_filter($active_students,fn($s)=>$s['student_type']==='boarding'));?></th><th class="text-center"><?php echo count($active_students);?></th></tr></tfoot>
                </table>
            </div>
        </div>
    </div>
    <!-- Income by category -->
    <div class="col-md-6">
        <div class="card">
            <div class="section-header"><i class="fas fa-arrow-trend-up me-2"></i>Income by Category</div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Category</th><th class="text-end">Amount</th><th class="text-end">%</th></tr></thead>
                    <tbody>
                    <?php foreach($income_by_cat as $cat=>$amt):?>
                    <tr><td><?php echo htmlspecialchars($cat);?></td><td class="text-end text-success fw-bold"><?php echo format_currency($amt);?></td><td class="text-end"><?php echo $total_income_all>0?number_format($amt/$total_income_all*100,1).'%':'0%';?></td></tr>
                    <?php endforeach;?>
                    <?php if(empty($income_by_cat)):?><tr><td colspan="3" class="text-center text-muted py-2">No income recorded</td></tr><?php endif;?>
                    </tbody>
                    <?php if(!empty($income_by_cat)):?><tfoot><tr class="table-success"><th>Total</th><th class="text-end"><?php echo format_currency($total_income_all);?></th><th></th></tr></tfoot><?php endif;?>
                </table>
            </div>
        </div>
    </div>
    <!-- Expense by category -->
    <div class="col-md-6">
        <div class="card">
            <div class="section-header"><i class="fas fa-arrow-trend-down me-2"></i>Expenses by Category</div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Category</th><th class="text-end">Amount</th><th class="text-end">%</th></tr></thead>
                    <tbody>
                    <?php foreach($expense_by_cat as $cat=>$amt):?>
                    <tr><td><?php echo htmlspecialchars($cat);?></td><td class="text-end text-danger fw-bold"><?php echo format_currency($amt);?></td><td class="text-end"><?php echo $total_expenses>0?number_format($amt/$total_expenses*100,1).'%':'0%';?></td></tr>
                    <?php endforeach;?>
                    <?php if(empty($expense_by_cat)):?><tr><td colspan="3" class="text-center text-muted py-2">No expenses recorded</td></tr><?php endif;?>
                    </tbody>
                    <?php if(!empty($expense_by_cat)):?><tfoot><tr class="table-danger"><th>Total</th><th class="text-end"><?php echo format_currency($total_expenses);?></th><th></th></tr></tfoot><?php endif;?>
                </table>
            </div>
        </div>
    </div>
    <!-- Staff -->
    <div class="col-md-6">
        <div class="card">
            <div class="section-header"><i class="fas fa-users me-2"></i>Staff</div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Name</th><th>Role</th><th>Username</th></tr></thead>
                    <tbody>
                    <?php foreach($staff as $t):?>
                    <tr><td><strong><?php echo htmlspecialchars($t['full_name']);?></strong></td><td><span class="badge bg-<?php echo $t['role']==='teacher'?'info':($t['role']==='bursar'?'warning':'secondary');?>"><?php echo ucfirst($t['role']);?></span></td><td><?php echo htmlspecialchars($t['username']);?></td></tr>
                    <?php endforeach;?>
                    <?php if(empty($staff)):?><tr><td colspan="3" class="text-center text-muted py-2">No staff assigned</td></tr><?php endif;?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <!-- Academic snapshot -->
    <div class="col-md-6">
        <div class="card">
            <div class="section-header"><i class="fas fa-chart-line me-2"></i>Academic Snapshot</div>
            <div class="card-body">
                <div class="row text-center">
                    <div class="col-3"><div class="h4 text-primary mb-0"><?php echo number_format($acad_sum['total']??0);?></div><div class="text-muted small">Records</div></div>
                    <div class="col-3"><div class="h4 text-success mb-0"><?php echo number_format($acad_sum['students']??0);?></div><div class="text-muted small">Assessed</div></div>
                    <div class="col-3"><div class="h4 text-info mb-0"><?php echo number_format($acad_sum['subjects']??0);?></div><div class="text-muted small">Subjects</div></div>
                    <div class="col-3"><div class="h4 text-warning mb-0"><?php echo ($acad_sum['avg_pct']??0).'%';?></div><div class="text-muted small">Avg Score</div></div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php // â”€â”€ STUDENTS TAB â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
elseif ($active_tab === 'students'): ?>
<div class="card">
    <div class="section-header d-flex justify-content-between align-items-center">
        <span><i class="fas fa-graduation-cap me-2"></i>Students â€” <?php echo htmlspecialchars($branch['name']);?></span>
        <a href="?id=<?php echo $branch_id;?>&tab=register" class="btn btn-sm btn-light"><i class="fas fa-plus"></i> Register New</a>
    </div>
    <div class="card-body border-bottom py-2">
        <div class="row g-2">
            <div class="col-md-5"><input type="text" class="form-control form-control-sm" id="s_search" placeholder="Search name or admission number..." oninput="filterTable('stbl',this.value)"></div>
            <div class="col-md-3">
                <select class="form-control form-control-sm" onchange="filterByAttr('stbl','data-class',this.value)">
                    <option value="">All Classes</option>
                    <?php foreach($branch_classes as $c):?><option value="<?php echo htmlspecialchars($c);?>"><?php echo htmlspecialchars($c);?></option><?php endforeach;?>
                </select>
            </div>
            <div class="col-md-2">
                <select class="form-control form-control-sm" onchange="filterByAttr('stbl','data-type',this.value)">
                    <option value="">All Types</option>
                    <option value="day">Day Scholar</option>
                    <option value="boarding">Boarding</option>
                </select>
            </div>
            <div class="col-md-2">
                <select class="form-control form-control-sm" onchange="filterByAttr('stbl','data-active',this.value)">
                    <option value="">All Status</option>
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>
            </div>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0" id="stbl">
                <thead><tr><th>Adm. No.</th><th>Name</th><th>Class</th><th>Type</th><th>Parent</th><th>Phone</th><th>Admitted</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach($all_students as $s):?>
                <tr data-class="<?php echo htmlspecialchars($s['class']);?>" data-type="<?php echo $s['student_type'];?>" data-active="<?php echo $s['is_active'];?>">
                    <td><?php echo htmlspecialchars($s['admission_number']);?></td>
                    <td><strong><?php echo htmlspecialchars($s['full_name']);?></strong></td>
                    <td><?php echo htmlspecialchars($s['class']);?></td>
                    <td><?php echo $s['student_type']==='boarding'?'<span class="badge bg-info">Boarding</span>':'<span class="badge bg-secondary">Day</span>';?></td>
                    <td><?php echo htmlspecialchars($s['parent_name']?:'â€”');?></td>
                    <td><?php echo htmlspecialchars($s['parent_phone']?:'â€”');?></td>
                    <td><?php echo $s['admission_date']?date('d M Y',strtotime($s['admission_date'])):'â€”';?></td>
                    <td><?php echo $s['is_active']?'<span class="badge bg-success">Active</span>':'<span class="badge bg-danger">Inactive</span>';?></td>
                    <td class="text-nowrap">
                        <button class="btn btn-xs btn-sm btn-outline-primary" onclick='openEditStudent(<?php echo json_encode($s);?>)'><i class="fas fa-edit"></i></button>
                        <form method="POST" class="d-inline" onsubmit="return confirm('<?php echo $s['is_active']?'Deactivate':'Activate';?> this student?')">
                            <input type="hidden" name="action" value="toggle_student">
                            <input type="hidden" name="student_id" value="<?php echo $s['id'];?>">
                            <input type="hidden" name="is_active" value="<?php echo $s['is_active']?0:1;?>">
                            <button type="submit" class="btn btn-xs btn-sm <?php echo $s['is_active']?'btn-outline-warning':'btn-outline-success';?>"><i class="fas <?php echo $s['is_active']?'fa-user-slash':'fa-user-check';?>"></i></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach;?>
                <?php if(empty($all_students)):?><tr><td colspan="9" class="text-center text-muted py-3">No students in this branch.</td></tr><?php endif;?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php // â”€â”€ REGISTER TAB â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
elseif ($active_tab === 'register'): ?>
<div class="card">
    <div class="section-header"><i class="fas fa-user-plus me-2"></i>Register New Student â€” <?php echo htmlspecialchars($branch['name']);?></div>
    <div class="card-body">
        <form method="POST">
            <input type="hidden" name="action" value="add_student">
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label fw-bold">Admission Number *</label><input type="text" class="form-control" name="admission_number" required></div>
                <div class="col-md-4"><label class="form-label fw-bold">Full Name *</label><input type="text" class="form-control" name="full_name" required></div>
                <div class="col-md-4"><label class="form-label fw-bold">Class *</label>
                    <select class="form-control" name="class" required>
                        <option value="">Select Class</option>
                        <?php foreach($branch_classes as $c):?><option value="<?php echo htmlspecialchars($c);?>"><?php echo htmlspecialchars($c);?></option><?php endforeach;?>
                    </select>
                </div>
                <div class="col-md-3"><label class="form-label">Gender</label><select class="form-control" name="gender"><option value="">Select</option><option value="male">Male</option><option value="female">Female</option></select></div>
                <div class="col-md-3"><label class="form-label">Date of Birth</label><input type="date" class="form-control" name="date_of_birth"></div>
                <div class="col-md-3"><label class="form-label">Student Type</label><select class="form-control" name="student_type"><option value="day">Day Scholar</option><option value="boarding">Boarding</option></select></div>
                <div class="col-md-3"><label class="form-label">Admission Date</label><input type="date" class="form-control" name="admission_date" value="<?php echo date('Y-m-d');?>"></div>
                <div class="col-md-4"><label class="form-label">Parent / Guardian Name</label><input type="text" class="form-control" name="parent_name"></div>
                <div class="col-md-4"><label class="form-label">Parent Phone</label><input type="tel" class="form-control" name="parent_phone"></div>
                <div class="col-md-4"><label class="form-label">Parent Email</label><input type="email" class="form-control" name="parent_email"></div>
            </div>
            <div class="mt-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Register Student</button>
                <a href="?id=<?php echo $branch_id;?>&tab=students" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php // â”€â”€ STAFF TAB â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
elseif ($active_tab === 'staff'): ?>
<div class="card">
    <div class="section-header d-flex justify-content-between align-items-center">
        <span><i class="fas fa-chalkboard-teacher me-2"></i>Staff â€” <?php echo htmlspecialchars($branch['name']);?></span>
        <a href="users.php" class="btn btn-sm btn-light"><i class="fas fa-plus"></i> Add Staff</a>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead><tr><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>Global Bursar</th></tr></thead>
                <tbody>
                <?php foreach($staff as $t):?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($t['full_name']);?></strong></td>
                    <td><?php echo htmlspecialchars($t['username']);?></td>
                    <td><?php echo htmlspecialchars($t['email']);?></td>
                    <td><span class="badge bg-<?php echo $t['role']==='teacher'?'info':($t['role']==='bursar'?'warning':($t['role']==='admin'?'primary':'secondary'));?>"><?php echo ucfirst($t['role']);?></span></td>
                    <td><?php echo $t['is_global_bursar']?'<span class="badge bg-success">Yes</span>':'â€”';?></td>
                </tr>
                <?php endforeach;?>
                <?php if(empty($staff)):?><tr><td colspan="5" class="text-center text-muted py-3">No staff assigned to this branch.</td></tr><?php endif;?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php // â”€â”€ FINANCES TAB â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
elseif ($active_tab === 'finances'): ?>
<!-- Summary cards -->
<div class="row g-3 mb-3">
    <div class="col-md-3"><div class="card text-center py-3 border-success"><div class="text-muted small">Expected Fees</div><h5 class="text-primary mb-0"><?php echo format_currency($expected_total);?></h5></div></div>
    <div class="col-md-3"><div class="card text-center py-3 border-success"><div class="text-muted small">Fees Collected</div><h5 class="text-success mb-0"><?php echo format_currency($total_fees_collected);?></h5></div></div>
    <div class="col-md-3"><div class="card text-center py-3 border-danger"><div class="text-muted small">Outstanding Balance</div><h5 class="text-danger mb-0"><?php echo format_currency($expected_total-$total_fees_collected);?></h5></div></div>
    <div class="col-md-3"><div class="card text-center py-3"><div class="text-muted small">Total Transactions</div><h5 class="text-info mb-0"><?php echo number_format($fin['total_tx']);?></h5></div></div>
</div>

<!-- Record Payment -->
<div class="card mb-3">
    <div class="section-header"><i class="fas fa-plus-circle me-2"></i>Record Payment</div>
    <div class="card-body">
        <form method="POST">
            <input type="hidden" name="action" value="add_payment">
            <div class="row g-2">
                <div class="col-md-3">
                    <label class="form-label">Student *</label>
                    <select class="form-control form-control-sm" name="student_id" required>
                        <option value="">Select Student</option>
                        <?php foreach($active_students as $s):?><option value="<?php echo $s['id'];?>"><?php echo htmlspecialchars($s['full_name'].' ('.$s['admission_number'].')');?></option><?php endforeach;?>
                    </select>
                </div>
                <div class="col-md-2"><label class="form-label">Type</label>
                    <select class="form-control form-control-sm" name="transaction_type">
                        <option value="fee_payment">Fee Payment</option><option value="fine">Fine</option><option value="refund">Refund</option><option value="other">Other</option>
                    </select>
                </div>
                <div class="col-md-2"><label class="form-label">Amount (UGX) *</label><input type="number" class="form-control form-control-sm" name="amount" min="1" required></div>
                <div class="col-md-2"><label class="form-label">Date</label><input type="date" class="form-control form-control-sm" name="transaction_date" value="<?php echo date('Y-m-d');?>"></div>
                <div class="col-md-2"><label class="form-label">Term</label>
                    <select class="form-control form-control-sm" name="term">
                        <option value="First Term" <?php echo $current_term==='First Term'?'selected':'';?>>First Term</option>
                        <option value="Second Term" <?php echo $current_term==='Second Term'?'selected':'';?>>Second Term</option>
                        <option value="Third Term" <?php echo $current_term==='Third Term'?'selected':'';?>>Third Term</option>
                    </select>
                </div>
                <div class="col-md-1 d-flex align-items-end"><button type="submit" class="btn btn-success btn-sm w-100"><i class="fas fa-save"></i></button></div>
            </div>
            <div class="row g-2 mt-1">
                <div class="col-md-4"><input type="text" class="form-control form-control-sm" name="description" placeholder="Description (optional)"></div>
                <div class="col-md-3"><input type="text" class="form-control form-control-sm" name="payment_method" placeholder="Payment method"></div>
                <div class="col-md-3"><input type="text" class="form-control form-control-sm" name="academic_year" value="<?php echo htmlspecialchars($current_academic_year);?>" placeholder="Academic Year"></div>
            </div>
        </form>
    </div>
</div>

<!-- Students Paid & Balances -->
<div class="card">
    <div class="section-header d-flex justify-content-between align-items-center">
        <span><i class="fas fa-users me-2"></i>Students â€” Fees Paid &amp; Balances</span>
        <input type="text" class="form-control form-control-sm" style="width:200px" placeholder="Search..." oninput="filterTable('fin_stbl',this.value)">
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0" id="fin_stbl">
                <thead><tr><th>Adm. No.</th><th>Name</th><th>Class</th><th>Type</th><th class="text-end">Expected</th><th class="text-end">Paid</th><th class="text-end">Balance</th></tr></thead>
                <tbody>
                <?php foreach($students_paid as $sp):
                    $bal_class = $sp['balance']>0?'text-danger':($sp['balance']<0?'text-warning':'text-success');
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($sp['admission_number']);?></td>
                    <td><strong><?php echo htmlspecialchars($sp['full_name']);?></strong></td>
                    <td><?php echo htmlspecialchars($sp['class']);?></td>
                    <td><?php echo $sp['student_type']==='boarding'?'<span class="badge bg-info">Boarding</span>':'<span class="badge bg-secondary">Day</span>';?></td>
                    <td class="text-end"><?php echo format_currency($sp['expected']);?></td>
                    <td class="text-end text-success fw-bold"><?php echo format_currency($sp['paid_amount']);?></td>
                    <td class="text-end fw-bold <?php echo $bal_class;?>"><?php echo format_currency($sp['balance']);?></td>
                </tr>
                <?php endforeach;?>
                </tbody>
                <tfoot>
                    <tr class="table-dark">
                        <th colspan="4">Total</th>
                        <th class="text-end"><?php echo format_currency($expected_total);?></th>
                        <th class="text-end"><?php echo format_currency($total_fees_collected);?></th>
                        <th class="text-end"><?php echo format_currency($expected_total-$total_fees_collected);?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<?php // â”€â”€ PAYMENTS TAB â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
elseif ($active_tab === 'payments'): ?>
<div class="card">
    <div class="section-header d-flex justify-content-between align-items-center">
        <span><i class="fas fa-receipt me-2"></i>All Payment Records â€” <?php echo htmlspecialchars($branch['name']);?></span>
        <div class="d-flex gap-2">
            <select class="form-control form-control-sm" style="width:140px" onchange="filterByAttr('ptbl','data-type',this.value)">
                <option value="">All Types</option>
                <option value="fee_payment">Fee Payment</option>
                <option value="fine">Fine</option>
                <option value="refund">Refund</option>
                <option value="other">Other</option>
            </select>
            <input type="text" class="form-control form-control-sm" style="width:200px" placeholder="Search..." oninput="filterTable('ptbl',this.value)">
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive" style="max-height:600px;overflow-y:auto;">
            <table class="table table-sm table-hover mb-0" id="ptbl">
                <thead class="sticky-top"><tr><th>Date</th><th>Student</th><th>Class</th><th>Type</th><th class="text-end">Amount</th><th>Term</th><th>Year</th><th>Method</th><th>Description</th><th>Recorded By</th></tr></thead>
                <tbody>
                <?php foreach($payments as $p):
                    $badges=['fee_payment'=>'success','fine'=>'danger','refund'=>'warning','other'=>'secondary'];
                    $badge=$badges[$p['transaction_type']]??'secondary';
                ?>
                <tr data-type="<?php echo $p['transaction_type'];?>">
                    <td><?php echo htmlspecialchars($p['transaction_date']);?></td>
                    <td><strong><?php echo htmlspecialchars($p['student_name']);?></strong><br><small class="text-muted"><?php echo htmlspecialchars($p['admission_number']);?></small></td>
                    <td><?php echo htmlspecialchars($p['class']);?></td>
                    <td><span class="badge bg-<?php echo $badge;?>"><?php echo ucfirst(str_replace('_',' ',$p['transaction_type']));?></span></td>
                    <td class="text-end fw-bold"><?php echo format_currency($p['amount']);?></td>
                    <td><?php echo htmlspecialchars($p['term']?:'â€”');?></td>
                    <td><?php echo htmlspecialchars($p['academic_year']?:'â€”');?></td>
                    <td><?php echo htmlspecialchars($p['payment_method']?:'â€”');?></td>
                    <td><?php echo htmlspecialchars($p['description']?:'â€”');?></td>
                    <td><?php echo htmlspecialchars($p['recorded_by']?:'â€”');?></td>
                </tr>
                <?php endforeach;?>
                <?php if(empty($payments)):?><tr><td colspan="10" class="text-center text-muted py-3">No payment records.</td></tr><?php endif;?>
                </tbody>
                <tfoot>
                    <tr class="table-dark">
                        <th colspan="4">Totals</th>
                        <th class="text-end"><?php echo format_currency(array_sum(array_column($payments,'amount')));?></th>
                        <th colspan="5"></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<?php // â”€â”€ BUDGET TAB â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
elseif ($active_tab === 'budget'): ?>
<div class="row g-3 mb-3">
    <div class="col-md-3"><div class="card text-center py-3 border-success"><div class="text-muted small">Total Income</div><h5 class="text-success mb-0"><?php echo format_currency($total_income_all);?></h5><small class="text-muted">Fees + Other</small></div></div>
    <div class="col-md-3"><div class="card text-center py-3 border-danger"><div class="text-muted small">Total Expenses</div><h5 class="text-danger mb-0"><?php echo format_currency($total_expenses);?></h5></div></div>
    <div class="col-md-3"><div class="card text-center py-3 border-<?php echo $net_balance>=0?'success':'danger';?>"><div class="text-muted small">Net Balance</div><h5 class="<?php echo $net_balance>=0?'text-success':'text-danger';?> mb-0"><?php echo format_currency($net_balance);?></h5><small class="text-muted"><?php echo $net_balance>=0?'Surplus':'Deficit';?></small></div></div>
    <div class="col-md-3"><div class="card text-center py-3"><div class="text-muted small">Other Income Entries</div><h5 class="text-info mb-0"><?php echo count($income_rows);?></h5></div></div>
</div>
<div class="row g-3 mb-3">
    <!-- Record Income -->
    <div class="col-md-6">
        <div class="card h-100">
            <div class="section-header" style="background:linear-gradient(135deg,#1a7a1a,#28a745)"><i class="fas fa-plus-circle me-2"></i>Record Income</div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="action" value="add_income">
                    <div class="row g-2">
                        <div class="col-md-6"><label class="form-label">Category *</label>
                            <select class="form-control form-control-sm" name="category" required>
                                <option value="">Select</option>
                                <?php foreach($income_categories as $k=>$v):?><option value="<?php echo htmlspecialchars($k);?>"><?php echo htmlspecialchars($v);?></option><?php endforeach;?>
                            </select>
                        </div>
                        <div class="col-md-6"><label class="form-label">Amount (UGX) *</label><input type="number" class="form-control form-control-sm" name="amount" min="1" required></div>
                        <div class="col-md-6"><label class="form-label">Date</label><input type="date" class="form-control form-control-sm" name="entry_date" value="<?php echo date('Y-m-d');?>"></div>
                        <div class="col-md-6"><label class="form-label">Term</label>
                            <select class="form-control form-control-sm" name="term">
                                <option value="First Term" <?php echo $current_term==='First Term'?'selected':'';?>>First Term</option>
                                <option value="Second Term" <?php echo $current_term==='Second Term'?'selected':'';?>>Second Term</option>
                                <option value="Third Term" <?php echo $current_term==='Third Term'?'selected':'';?>>Third Term</option>
                            </select>
                        </div>
                        <div class="col-12"><input type="text" class="form-control form-control-sm" name="description" placeholder="Description (optional)"></div>
                        <div class="col-12"><input type="text" class="form-control form-control-sm" name="academic_year" value="<?php echo htmlspecialchars($current_academic_year);?>"></div>
                    </div>
                    <button type="submit" class="btn btn-success btn-sm mt-2 w-100"><i class="fas fa-save"></i> Save Income</button>
                </form>
            </div>
        </div>
    </div>
    <!-- Record Expense -->
    <div class="col-md-6">
        <div class="card h-100">
            <div class="section-header" style="background:linear-gradient(135deg,#c0392b,#e74c3c)"><i class="fas fa-minus-circle me-2"></i>Record Expense</div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="action" value="add_expense">
                    <div class="row g-2">
                        <div class="col-md-6"><label class="form-label">Category *</label>
                            <select class="form-control form-control-sm" name="category" required>
                                <option value="">Select</option>
                                <?php foreach($expense_categories as $k=>$v):?><option value="<?php echo htmlspecialchars($k);?>"><?php echo htmlspecialchars($v);?></option><?php endforeach;?>
                            </select>
                        </div>
                        <div class="col-md-6"><label class="form-label">Amount (UGX) *</label><input type="number" class="form-control form-control-sm" name="amount" min="1" required></div>
                        <div class="col-md-6"><label class="form-label">Date</label><input type="date" class="form-control form-control-sm" name="entry_date" value="<?php echo date('Y-m-d');?>"></div>
                        <div class="col-md-6"><label class="form-label">Term</label>
                            <select class="form-control form-control-sm" name="term">
                                <option value="First Term" <?php echo $current_term==='First Term'?'selected':'';?>>First Term</option>
                                <option value="Second Term" <?php echo $current_term==='Second Term'?'selected':'';?>>Second Term</option>
                                <option value="Third Term" <?php echo $current_term==='Third Term'?'selected':'';?>>Third Term</option>
                            </select>
                        </div>
                        <div class="col-12"><input type="text" class="form-control form-control-sm" name="description" placeholder="Description (optional)"></div>
                        <div class="col-12"><input type="text" class="form-control form-control-sm" name="academic_year" value="<?php echo htmlspecialchars($current_academic_year);?>"></div>
                    </div>
                    <button type="submit" class="btn btn-danger btn-sm mt-2 w-100"><i class="fas fa-save"></i> Save Expense</button>
                </form>
            </div>
        </div>
    </div>
</div>
<!-- Income records -->
<div class="card mb-3">
    <div class="section-header" style="background:linear-gradient(135deg,#1a7a1a,#28a745)"><i class="fas fa-list me-2"></i>Income Records <span class="badge bg-light text-success ms-2"><?php echo count($income_rows);?></span></div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead><tr><th>Date</th><th>Category</th><th>Description</th><th>Term</th><th>Year</th><th class="text-end">Amount</th><th>By</th><th></th></tr></thead>
                <tbody>
                <?php foreach($income_rows as $r):?>
                <tr>
                    <td><?php echo htmlspecialchars($r['entry_date']);?></td>
                    <td><span class="badge bg-success"><?php echo htmlspecialchars($r['category']);?></span></td>
                    <td><?php echo htmlspecialchars($r['description']?:'â€”');?></td>
                    <td><?php echo htmlspecialchars($r['term']?:'â€”');?></td>
                    <td><?php echo htmlspecialchars($r['academic_year']?:'â€”');?></td>
                    <td class="text-end fw-bold text-success"><?php echo format_currency($r['amount']);?></td>
                    <td><?php echo htmlspecialchars($r['recorded_by_name']?:'â€”');?></td>
                    <td><form method="POST" onsubmit="return confirm('Delete?')"><input type="hidden" name="action" value="delete_income"><input type="hidden" name="record_id" value="<?php echo $r['id'];?>"><button class="btn btn-xs btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button></form></td>
                </tr>
                <?php endforeach;?>
                <?php if(empty($income_rows)):?><tr><td colspan="8" class="text-center text-muted py-2">No income entries.</td></tr><?php endif;?>
                </tbody>
                <?php if(!empty($income_rows)):?><tfoot><tr class="table-success"><th colspan="5">Total</th><th class="text-end"><?php echo format_currency($total_other_income);?></th><th colspan="2"></th></tr></tfoot><?php endif;?>
            </table>
        </div>
    </div>
</div>
<!-- Expense records -->
<div class="card">
    <div class="section-header" style="background:linear-gradient(135deg,#c0392b,#e74c3c)"><i class="fas fa-list me-2"></i>Expense Records <span class="badge bg-light text-danger ms-2"><?php echo count($expense_rows);?></span></div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead><tr><th>Date</th><th>Category</th><th>Description</th><th>Term</th><th>Year</th><th class="text-end">Amount</th><th>By</th><th></th></tr></thead>
                <tbody>
                <?php foreach($expense_rows as $r):?>
                <tr>
                    <td><?php echo htmlspecialchars($r['entry_date']);?></td>
                    <td><span class="badge bg-danger"><?php echo htmlspecialchars($r['category']);?></span></td>
                    <td><?php echo htmlspecialchars($r['description']?:'â€”');?></td>
                    <td><?php echo htmlspecialchars($r['term']?:'â€”');?></td>
                    <td><?php echo htmlspecialchars($r['academic_year']?:'â€”');?></td>
                    <td class="text-end fw-bold text-danger"><?php echo format_currency($r['amount']);?></td>
                    <td><?php echo htmlspecialchars($r['recorded_by_name']?:'â€”');?></td>
                    <td><form method="POST" onsubmit="return confirm('Delete?')"><input type="hidden" name="action" value="delete_expense"><input type="hidden" name="record_id" value="<?php echo $r['id'];?>"><button class="btn btn-xs btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button></form></td>
                </tr>
                <?php endforeach;?>
                <?php if(empty($expense_rows)):?><tr><td colspan="8" class="text-center text-muted py-2">No expense entries.</td></tr><?php endif;?>
                </tbody>
                <?php if(!empty($expense_rows)):?><tfoot><tr class="table-danger"><th colspan="5">Total</th><th class="text-end"><?php echo format_currency($total_expenses);?></th><th colspan="2"></th></tr></tfoot><?php endif;?>
            </table>
        </div>
    </div>
</div>

<?php // â”€â”€ ACADEMIC TAB â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
elseif ($active_tab === 'academic'): ?>
<div class="row g-3 mb-3">
    <div class="col-md-3"><div class="card text-center py-3"><div class="text-muted small">Total Records</div><h4 class="text-primary mb-0"><?php echo number_format($acad_sum['total']??0);?></h4></div></div>
    <div class="col-md-3"><div class="card text-center py-3"><div class="text-muted small">Students Assessed</div><h4 class="text-success mb-0"><?php echo number_format($acad_sum['students']??0);?></h4></div></div>
    <div class="col-md-3"><div class="card text-center py-3"><div class="text-muted small">Subjects</div><h4 class="text-info mb-0"><?php echo number_format($acad_sum['subjects']??0);?></h4></div></div>
    <div class="col-md-3"><div class="card text-center py-3"><div class="text-muted small">Average Score</div><h4 class="text-warning mb-0"><?php echo ($acad_sum['avg_pct']??0).'%';?></h4></div></div>
</div>
<div class="card">
    <div class="section-header d-flex justify-content-between align-items-center">
        <span><i class="fas fa-chart-line me-2"></i>Academic Records â€” <?php echo htmlspecialchars($branch['name']);?></span>
        <div class="d-flex gap-2">
            <select class="form-control form-control-sm" style="width:140px" onchange="filterByAttr('atbl','data-class',this.value)">
                <option value="">All Classes</option>
                <?php foreach($branch_classes as $c):?><option value="<?php echo htmlspecialchars($c);?>"><?php echo htmlspecialchars($c);?></option><?php endforeach;?>
            </select>
            <input type="text" class="form-control form-control-sm" style="width:200px" placeholder="Search..." oninput="filterTable('atbl',this.value)">
            <a href="academic_director.php?branch_filter=<?php echo $branch_id;?>" class="btn btn-sm btn-outline-primary text-nowrap">Full View</a>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive" style="max-height:550px;overflow-y:auto;">
            <table class="table table-sm table-hover mb-0" id="atbl">
                <thead class="sticky-top"><tr><th>Student</th><th>Class</th><th>Subject</th><th>Assessment</th><th class="text-center">Score</th><th class="text-center">%</th><th class="text-center">Grade</th><th>Term</th><th>Year</th><th>Teacher</th></tr></thead>
                <tbody>
                <?php foreach($acad_records as $r):
                    $pct = $r['max_score']>0 ? round($r['score']/$r['max_score']*100,1) : 0;
                    $g=$r['grade'];
                    $gc=in_array($g,['A+','A'])?'success':(in_array($g,['B+','B'])?'primary':(in_array($g,['C+','C'])?'info':(in_array($g,['D+','D'])?'warning':'danger')));
                ?>
                <tr data-class="<?php echo htmlspecialchars($r['class']);?>">
                    <td><strong><?php echo htmlspecialchars($r['student_name']);?></strong></td>
                    <td><?php echo htmlspecialchars($r['class']);?></td>
                    <td><?php echo htmlspecialchars($r['subject']);?></td>
                    <td><?php echo htmlspecialchars(ucfirst(str_replace('_',' ',$r['assessment_type'])));?></td>
                    <td class="text-center fw-bold"><?php echo $r['score'].'/'.$r['max_score'];?></td>
                    <td class="text-center"><?php echo $pct;?>%</td>
                    <td class="text-center"><span class="badge bg-<?php echo $gc;?>"><?php echo htmlspecialchars($g);?></span></td>
                    <td><?php echo htmlspecialchars($r['term']);?></td>
                    <td><?php echo htmlspecialchars($r['academic_year']);?></td>
                    <td><?php echo htmlspecialchars($r['teacher_name']?:'â€”');?></td>
                </tr>
                <?php endforeach;?>
                <?php if(empty($acad_records)):?><tr><td colspan="10" class="text-center text-muted py-3">No academic records.</td></tr><?php endif;?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php // â”€â”€ FEE STRUCTURE TAB â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
elseif ($active_tab === 'fees'): ?>
<div class="card mb-3">
    <div class="section-header"><i class="fas fa-file-invoice me-2"></i>Fee Requirements â€” <?php echo htmlspecialchars($branch['name']);?></div>
    <div class="card-body p-0">
        <?php if(empty($fee_requirements)): ?>
            <div class="p-3 text-muted">No fee requirements configured for this branch. <a href="finances_director.php">Go to Finances</a> to set them up.</div>
        <?php else: ?>
        <?php
        // Determine columns for this branch
        $has_nursery = false; $has_primary = false;
        foreach($branch_classes as $c){
            $cn=strtolower($c);
            if(strpos($cn,'kinder')!==false||strpos($cn,'nursery')!==false) $has_nursery=true;
            if(strpos($cn,'primary')!==false) $has_primary=true;
        }
        $cols=[];
        if($has_nursery){$cols[]=[ 'key'=>'nursery_day','label'=>'Nursery Day'];$cols[]=['key'=>'nursery_boarding','label'=>'Nursery Boarding'];}
        if($has_primary){$cols[]=['key'=>'p1_p5_day','label'=>'P1â€“P5 Day'];$cols[]=['key'=>'p1_p5_boarding','label'=>'P1â€“P5 Boarding'];$cols[]=['key'=>'p6_p7_day','label'=>'P6â€“P7 Day'];$cols[]=['key'=>'p6_p7_boarding','label'=>'P6â€“P7 Boarding'];}
        if(empty($cols)) $cols=[['key'=>'p1_p5_day','label'=>'P1â€“P5 Day'],['key'=>'p1_p5_boarding','label'=>'P1â€“P5 Boarding']];
        ?>
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0">
                <thead>
                    <tr style="background:#2c3e50;color:#fff;">
                        <th>Fee Item</th>
                        <?php foreach($cols as $col):?><th class="text-end"><?php echo htmlspecialchars($col['label']);?></th><?php endforeach;?>
                        <th>When Paid</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $fee_cols_keys = array_column($cols,'key');
                $term_totals = array_fill_keys($fee_cols_keys, 0);
                $reg_row = null;
                foreach($fee_requirements as $fee):
                    if($fee['fee_key']==='registration'){$reg_row=$fee;continue;}
                ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($fee['fee_name']);?></strong><br><small class="text-muted"><?php echo htmlspecialchars($fee['frequency']);?></small></td>
                    <?php foreach($cols as $col):
                        $val=(float)($fee[$col['key']]??0);
                        $term_totals[$col['key']]+=$val;
                    ?>
                    <td class="text-end"><?php echo $val>0?format_currency($val):'<span class="text-muted">N/A</span>';?></td>
                    <?php endforeach;?>
                    <td><?php echo htmlspecialchars($fee['frequency']);?></td>
                </tr>
                <?php endforeach;?>
                </tbody>
                <tfoot>
                    <tr class="table-info fw-bold">
                        <td>Term Total (excl. registration)</td>
                        <?php foreach($cols as $col):?><td class="text-end"><?php echo format_currency($term_totals[$col['key']]);?></td><?php endforeach;?>
                        <td>Per term</td>
                    </tr>
                    <?php if($reg_row):?>
                    <tr class="table-warning fw-bold">
                        <td>First Term Total (incl. registration)</td>
                        <?php foreach($cols as $col):?><td class="text-end"><?php echo format_currency($term_totals[$col['key']]+(float)($reg_row[$col['key']]??0));?></td><?php endforeach;?>
                        <td>First term only</td>
                    </tr>
                    <?php endif;?>
                </tfoot>
            </table>
        </div>
        <?php endif;?>
    </div>
</div>
<!-- Expected fees by class -->
<div class="card">
    <div class="section-header"><i class="fas fa-calculator me-2"></i>Expected Fees by Class (Current Term)</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th>Class</th><th class="text-end">Expected Total</th><th class="text-end">Collected</th><th class="text-end">Balance</th></tr></thead>
                <tbody>
                <?php
                $class_collected=[];
                foreach($payments as $p){
                    if($p['transaction_type']!=='fee_payment') continue;
                    // find student class
                    $sc = $p['class']?:'Unassigned';
                    $class_collected[$sc]=($class_collected[$sc]??0)+(float)$p['amount'];
                }
                arsort($expected_by_class);
                foreach($expected_by_class as $cls=>$exp):
                    $coll=$class_collected[$cls]??0;
                    $bal=$exp-$coll;
                    $bc=$bal>0?'text-danger':($bal<0?'text-warning':'text-success');
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($cls);?></td>
                    <td class="text-end"><?php echo format_currency($exp);?></td>
                    <td class="text-end text-success fw-bold"><?php echo format_currency($coll);?></td>
                    <td class="text-end fw-bold <?php echo $bc;?>"><?php echo format_currency($bal);?></td>
                </tr>
                <?php endforeach;?>
                <?php if(empty($expected_by_class)):?><tr><td colspan="4" class="text-center text-muted py-2">No data</td></tr><?php endif;?>
                </tbody>
                <tfoot>
                    <tr class="table-dark">
                        <th>Total</th>
                        <th class="text-end"><?php echo format_currency($expected_total);?></th>
                        <th class="text-end"><?php echo format_currency($total_fees_collected);?></th>
                        <th class="text-end"><?php echo format_currency($expected_total-$total_fees_collected);?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<?php endif; // end tab if/elseif chain ?>
</div><!-- /container-fluid -->
</div><!-- /main-content -->

<!-- â”€â”€ Edit Branch Modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="modal fade" id="editBranchModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Edit Branch</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="edit_branch">
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label fw-bold">Branch Name *</label><input type="text" class="form-control" name="name" value="<?php echo htmlspecialchars($branch['name']);?>" required></div>
                    <div class="mb-3"><label class="form-label">Address</label><textarea class="form-control" name="address" rows="2"><?php echo htmlspecialchars($branch['address']??'');?></textarea></div>
                    <div class="row">
                        <div class="col-md-6 mb-3"><label class="form-label">Phone</label><input type="tel" class="form-control" name="phone" value="<?php echo htmlspecialchars($branch['phone']??'');?>"></div>
                        <div class="col-md-6 mb-3"><label class="form-label">Email</label><input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($branch['email']??'');?>"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- â”€â”€ Edit Student Modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="modal fade" id="editStudentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-user-edit me-2"></i>Edit Student</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="edit_student">
                <input type="hidden" name="student_id" id="es_id">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label fw-bold">Full Name *</label><input type="text" class="form-control" name="full_name" id="es_name" required></div>
                        <div class="col-md-6"><label class="form-label fw-bold">Class *</label>
                            <select class="form-control" name="class" id="es_class">
                                <?php foreach($branch_classes as $c):?><option value="<?php echo htmlspecialchars($c);?>"><?php echo htmlspecialchars($c);?></option><?php endforeach;?>
                            </select>
                        </div>
                        <div class="col-md-4"><label class="form-label">Student Type</label>
                            <select class="form-control" name="student_type" id="es_type">
                                <option value="day">Day Scholar</option>
                                <option value="boarding">Boarding</option>
                            </select>
                        </div>
                        <div class="col-md-4"><label class="form-label">Parent Name</label><input type="text" class="form-control" name="parent_name" id="es_parent"></div>
                        <div class="col-md-4"><label class="form-label">Parent Phone</label><input type="tel" class="form-control" name="parent_phone" id="es_phone"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>
<script>
// â”€â”€ Live table search â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function filterTable(tableId, query) {
    const q = query.toLowerCase();
    document.querySelectorAll('#' + tableId + ' tbody tr').forEach(tr => {
        tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
}

// â”€â”€ Filter by data attribute â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function filterByAttr(tableId, attr, value) {
    document.querySelectorAll('#' + tableId + ' tbody tr').forEach(tr => {
        const v = (tr.getAttribute(attr) || '').toLowerCase();
        tr.style.display = (!value || v === value.toLowerCase()) ? '' : 'none';
    });
}

// â”€â”€ Edit student modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function openEditStudent(s) {
    document.getElementById('es_id').value     = s.id;
    document.getElementById('es_name').value   = s.full_name;
    document.getElementById('es_parent').value = s.parent_name  || '';
    document.getElementById('es_phone').value  = s.parent_phone || '';

    const clsSel = document.getElementById('es_class');
    for (let i = 0; i < clsSel.options.length; i++) {
        if (clsSel.options[i].value === s.class) { clsSel.selectedIndex = i; break; }
    }
    const typeSel = document.getElementById('es_type');
    for (let i = 0; i < typeSel.options.length; i++) {
        if (typeSel.options[i].value === s.student_type) { typeSel.selectedIndex = i; break; }
    }
    new bootstrap.Modal(document.getElementById('editStudentModal')).show();
}
</script>
</body>
</html>

