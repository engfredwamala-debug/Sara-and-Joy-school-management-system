<?php
require_once 'config.php';
check_role('director');

$database = new Database();
$db = $database->connect();

// â”€â”€ Ensure discounts table exists â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$db->exec("CREATE TABLE IF NOT EXISTS student_fee_discounts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    fee_key VARCHAR(50) NOT NULL DEFAULT 'total',
    discount_type ENUM('percentage','fixed') NOT NULL DEFAULT 'percentage',
    discount_value DECIMAL(10,2) NOT NULL DEFAULT 0,
    scope ENUM('ongoing','term') NOT NULL DEFAULT 'ongoing',
    term VARCHAR(20) NULL,
    academic_year VARCHAR(20) NULL,
    reason TEXT,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
)");

// â”€â”€ Ensure fee_class_rates table exists (needed for fee calculations) â”€â”€â”€â”€â”€â”€â”€â”€
$db->exec("CREATE TABLE IF NOT EXISTS fee_class_rates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    branch_id INT NOT NULL,
    class_name VARCHAR(100) NOT NULL,
    fee_key VARCHAR(50) NOT NULL,
    fee_name VARCHAR(100) NOT NULL,
    frequency VARCHAR(255) NOT NULL DEFAULT '',
    day_rate DECIMAL(12,2) NOT NULL DEFAULT 0,
    boarding_rate DECIMAL(12,2) NOT NULL DEFAULT 0,
    sort_order INT DEFAULT 0,
    UNIQUE KEY unique_class_fee (branch_id, class_name, fee_key),
    FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE
)");

// â”€â”€ Handle POST actions (inline discount management) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$flash_message = '';
$flash_error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $back = $_SERVER['PHP_SELF'] . (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : '');

    switch ($_POST['action']) {

        case 'toggle_discount':
            $did = (int)$_POST['discount_id'];
            $db->prepare("UPDATE student_fee_discounts SET is_active = 1 - is_active WHERE id = :id")
               ->execute([':id' => $did]);
            $_SESSION['disc_message'] = 'Discount status updated.';
            redirect($back);
            break;

        case 'delete_discount':
            $did = (int)$_POST['discount_id'];
            $db->prepare("DELETE FROM student_fee_discounts WHERE id = :id")
               ->execute([':id' => $did]);
            $_SESSION['disc_message'] = 'Discount removed.';
            redirect($back);
            break;

        case 'add_discount':
            $sid    = (int)$_POST['student_id'];
            $fkey   = sanitize_input($_POST['fee_key']);
            $dtype  = $_POST['discount_type'] === 'fixed' ? 'fixed' : 'percentage';
            $dval   = max(0, (float)$_POST['discount_value']);
            $scope  = $_POST['scope'] === 'term' ? 'term' : 'ongoing';
            $dterm  = $scope === 'term' ? sanitize_input($_POST['discount_term'] ?? '') : null;
            $dyear  = $scope === 'term' ? sanitize_input($_POST['discount_year'] ?? '') : null;
            $reason = sanitize_input($_POST['reason'] ?? '');

            if ($dtype === 'percentage' && $dval > 100) $dval = 100;
            if ($sid <= 0 || $dval <= 0) {
                $_SESSION['disc_error'] = 'Invalid discount value.';
                redirect($back);
            }
            $db->prepare("INSERT INTO student_fee_discounts
                (student_id, fee_key, discount_type, discount_value, scope, term, academic_year, reason)
                VALUES (:sid,:fk,:dt,:dv,:sc,:tm,:yr,:re)")
               ->execute([':sid'=>$sid,':fk'=>$fkey,':dt'=>$dtype,':dv'=>$dval,
                          ':sc'=>$scope,':tm'=>$dterm,':yr'=>$dyear,':re'=>$reason]);
            $_SESSION['disc_message'] = 'Discount added successfully.';
            redirect($back);
            break;
    }
}

if (isset($_SESSION['disc_message'])) { $flash_message = $_SESSION['disc_message']; unset($_SESSION['disc_message']); }
if (isset($_SESSION['disc_error']))   { $flash_error   = $_SESSION['disc_error'];   unset($_SESSION['disc_error']); }

// â”€â”€ Filters â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$current_term          = get_current_term();
$current_academic_year = get_current_academic_year();

$filter_branch = $_GET['branch_filter']        ?? '';
$filter_term   = $_GET['term_filter']          ?? $current_term;
$filter_year   = $_GET['academic_year_filter'] ?? $current_academic_year;
$filter_class  = $_GET['class_filter']         ?? '';
$filter_scope  = $_GET['scope_filter']         ?? '';

// â”€â”€ Branches â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$branches_stmt = $db->prepare("SELECT * FROM branches ORDER BY name");
$branches_stmt->execute();
$branches = $branches_stmt->fetchAll(PDO::FETCH_ASSOC);

// â”€â”€ Fee defaults (mirrors finances_director.php) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$fee_requirement_defaults = [
    'registration'  => ['name' => 'Registration',    'frequency' => 'Paid only on registration',       'nursery_day' => 25000,  'nursery_boarding' => 25000,  'p1_p5_day' => 25000,  'p1_p5_boarding' => 25000,  'p6_p7_day' => 25000,  'p6_p7_boarding' => 25000,  'sort_order' => 1],
    'school_fees'   => ['name' => 'School fees',      'frequency' => 'Paid each term',                  'nursery_day' => 250000, 'nursery_boarding' => 650000, 'p1_p5_day' => 320000, 'p1_p5_boarding' => 750000, 'p6_p7_day' => 370000, 'p6_p7_boarding' => 800000, 'sort_order' => 2],
    'development'   => ['name' => 'Development fee',  'frequency' => 'Paid each term',                  'nursery_day' => 35000,  'nursery_boarding' => 35000,  'p1_p5_day' => 35000,  'p1_p5_boarding' => 35000,  'p6_p7_day' => 35000,  'p6_p7_boarding' => 35000,  'sort_order' => 3],
    'library'       => ['name' => 'Library fee',      'frequency' => 'Paid each term',                  'nursery_day' => 30000,  'nursery_boarding' => 30000,  'p1_p5_day' => 30000,  'p1_p5_boarding' => 30000,  'p6_p7_day' => 30000,  'p6_p7_boarding' => 30000,  'sort_order' => 4],
    'medical'       => ['name' => 'Medical fee',      'frequency' => 'Paid each term, boarding only',   'nursery_day' => 0,      'nursery_boarding' => 30000,  'p1_p5_day' => 0,      'p1_p5_boarding' => 30000,  'p6_p7_day' => 0,      'p6_p7_boarding' => 30000,  'sort_order' => 5],
    'pocket_money'  => ['name' => 'Pocket money',     'frequency' => 'Paid each term, boarding only',   'nursery_day' => 0,      'nursery_boarding' => 30000,  'p1_p5_day' => 0,      'p1_p5_boarding' => 30000,  'p6_p7_day' => 0,      'p6_p7_boarding' => 30000,  'sort_order' => 6],
];

$fee_term_keys = ['school_fees', 'development', 'library', 'medical', 'pocket_money'];

// â”€â”€ Load fee_class_rates â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$rates_stmt = $db->prepare("SELECT * FROM fee_class_rates");
$rates_stmt->execute();
$class_rates = []; // [branch_id][class_name][fee_key]
foreach ($rates_stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $class_rates[$r['branch_id']][$r['class_name']][$r['fee_key']] = $r;
}

// â”€â”€ Load legacy fee_requirements (fallback) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$legacy_fee_rates = [];
try {
    $lr_stmt = $db->query("SELECT * FROM fee_requirements");
    foreach ($lr_stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $legacy_fee_rates[$row['branch_id']][$row['fee_key']] = $row;
    }
} catch (Exception $e) { /* table may not exist yet */ }

// â”€â”€ Helper functions (mirrors finances_director.php) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function normalize_text($v) { return strtolower(trim((string)$v)); }

function is_boarding($student) {
    if (($student['student_type'] ?? '') === 'boarding') return true;
    if (($student['student_type'] ?? '') === 'day') return false;
    $text = normalize_text(($student['place_of_residence'] ?? '') . ' ' . ($student['additional_details'] ?? '') . ' ' . ($student['section'] ?? ''));
    return strpos($text, 'boarding') !== false || strpos($text, 'boarder') !== false || strpos($text, 'hostel') !== false;
}

function get_primary_level($class) {
    $n = trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9]+/', ' ', normalize_text($class))));
    $map = ['primary one'=>1,'primary 1'=>1,'p1'=>1,'primary two'=>2,'primary 2'=>2,'p2'=>2,'primary three'=>3,'primary 3'=>3,'p3'=>3,
            'primary four'=>4,'primary 4'=>4,'p4'=>4,'primary five'=>5,'primary 5'=>5,'p5'=>5,'primary six'=>6,'primary 6'=>6,'p6'=>6,
            'primary seven'=>7,'primary 7'=>7,'p7'=>7];
    return $map[$n] ?? null;
}

function get_default_rate($class_name, $fee_key, $type, $defs) {
    $cn = normalize_text($class_name);
    $is_nursery = strpos($cn,'kinder')!==false || strpos($cn,'nursery')!==false;
    $d = $defs[$fee_key] ?? null; if (!$d) return 0;
    if ($is_nursery) return $type==='day' ? $d['nursery_day'] : $d['nursery_boarding'];
    $lvl = get_primary_level($class_name);
    if ($lvl!==null && $lvl>=6) return $type==='day' ? $d['p6_p7_day'] : $d['p6_p7_boarding'];
    return $type==='day' ? $d['p1_p5_day'] : $d['p1_p5_boarding'];
}

function calc_base_fees($student, $class_rates, $legacy_fee_rates, $fee_term_keys, $defs) {
    $bid  = $student['branch_id'];
    $cls  = $student['class'] ?? '';
    $col  = is_boarding($student) ? 'boarding_rate' : 'day_rate';
    $rates = $class_rates[$bid][$cls] ?? null;
    $base_by_key = [];
    foreach ($fee_term_keys as $k) {
        if ($rates && isset($rates[$k])) {
            $base_by_key[$k] = (float)$rates[$k][$col];
        } elseif (isset($legacy_fee_rates[$bid][$k])) {
            $cn = normalize_text($cls);
            $nursery_list = ['kinder one','kinder two','kinder three','nursery one','nursery two','nursery three'];
            $lvl = get_primary_level($cls);
            $is_boarding_s = is_boarding($student);
            if (in_array($cn,$nursery_list,true)) $lcol = $is_boarding_s?'nursery_boarding':'nursery_day';
            elseif ($lvl!==null&&$lvl>=6) $lcol = $is_boarding_s?'p6_p7_boarding':'p6_p7_day';
            else $lcol = $is_boarding_s?'p1_p5_boarding':'p1_p5_day';
            $base_by_key[$k] = (float)($legacy_fee_rates[$bid][$k][$lcol] ?? 0);
        } else {
            $type = is_boarding($student) ? 'boarding' : 'day';
            $base_by_key[$k] = get_default_rate($cls, $k, $type, $defs);
        }
    }
    return $base_by_key;
}

function apply_discounts_to_fees(array $base_by_key, array $discounts, string $filter_term, string $filter_year): array {
    // Filter to applicable discounts for this term/year
    $applicable = array_filter($discounts, function($d) use ($filter_term, $filter_year) {
        if (!$d['is_active']) return false;
        if ($d['scope'] === 'ongoing') return true;
        return (!$d['term'] || $d['term'] === $filter_term)
            && (!$d['academic_year'] || $d['academic_year'] === $filter_year);
    });

    // Separate per-item discounts from total-level discounts
    $per_item_discounts = array_filter($applicable, fn($d) => $d['fee_key'] !== 'total');
    $total_discounts    = array_filter($applicable, fn($d) => $d['fee_key'] === 'total');

    // Step 1: apply per-item discounts to each fee key
    $result = [];
    foreach ($base_by_key as $k => $base) {
        $reduced = $base;
        foreach ($per_item_discounts as $d) {
            if ($d['fee_key'] !== $k) continue;
            if ($d['discount_type'] === 'percentage') {
                $reduced -= $base * ((float)$d['discount_value'] / 100);
            } else {
                $reduced -= (float)$d['discount_value'];
            }
        }
        $result[$k] = max(0, $reduced);
    }

    // Step 2: apply total-level discounts to the sum, then distribute proportionally
    if (!empty($total_discounts)) {
        $subtotal = array_sum($result);
        if ($subtotal > 0) {
            // Calculate the total reduction amount
            $total_reduction = 0;
            foreach ($total_discounts as $d) {
                if ($d['discount_type'] === 'percentage') {
                    $total_reduction += $subtotal * ((float)$d['discount_value'] / 100);
                } else {
                    $total_reduction += (float)$d['discount_value'];
                }
            }
            $total_reduction = min($total_reduction, $subtotal); // can't reduce below 0

            // Distribute reduction proportionally across fee items
            foreach ($result as $k => $val) {
                $proportion  = $val / $subtotal;
                $result[$k]  = max(0, $val - ($total_reduction * $proportion));
            }
        }
    }

    return $result;
}

// â”€â”€ Load all active discounts â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$disc_stmt = $db->prepare("SELECT * FROM student_fee_discounts ORDER BY student_id, fee_key, id");
$disc_stmt->execute();
$all_discounts_raw = $disc_stmt->fetchAll(PDO::FETCH_ASSOC);

// Group discounts by student_id
$discounts_by_student = []; // [student_id] => [rows]
foreach ($all_discounts_raw as $d) {
    $discounts_by_student[$d['student_id']][] = $d;
}

// â”€â”€ Fetch students who have discounts, with filters applied directly in SQL â”€â”€â”€
$cols_stmt = $db->prepare("SHOW COLUMNS FROM students");
$cols_stmt->execute();
$student_cols = array_column($cols_stmt->fetchAll(PDO::FETCH_ASSOC), 'Field');
$optional     = array_values(array_intersect(['student_type','place_of_residence','additional_details','section'], $student_cols));
$opt_select   = $optional ? ', s.' . implode(', s.', $optional) : '';

// JOIN students with discounts directly â€” guarantees only students WITH discounts appear
$sq_where  = 's.is_active = 1 AND EXISTS (SELECT 1 FROM student_fee_discounts d2 WHERE d2.student_id = s.id)';
$sq_params = [];

if ($filter_branch !== '') {
    $sq_where           .= ' AND s.branch_id = :branch_id';
    $sq_params[':branch_id'] = (int)$filter_branch;
}
if ($filter_class !== '') {
    $sq_where           .= ' AND s.class = :class_name';
    $sq_params[':class_name'] = $filter_class;
}

$sq = "SELECT DISTINCT s.id, s.admission_number, s.full_name, s.class,
              s.branch_id, b.name AS branch_name $opt_select
       FROM students s
       INNER JOIN branches b ON s.branch_id = b.id
       WHERE $sq_where
       ORDER BY b.name, s.class, s.full_name";

$sq_stmt = $db->prepare($sq);
$sq_stmt->execute($sq_params);
$discounted_students = $sq_stmt->fetchAll(PDO::FETCH_ASSOC);

// â”€â”€ Build distinct classes for filter dropdown â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
// Always load all classes; JS will filter the dropdown client-side when branch changes
$all_classes_stmt = $db->prepare("SELECT branch_id, class_name FROM classes ORDER BY class_name");
$all_classes_stmt->execute();
$all_classes_raw = $all_classes_stmt->fetchAll(PDO::FETCH_ASSOC);
$all_classes_raw = sort_rows_by_class($all_classes_raw);

// Classes for the current branch filter (used to populate dropdown on load)
$dropdown_classes = [];
foreach ($all_classes_raw as $cr) {
    if ($filter_branch === '' || (string)$cr['branch_id'] === (string)$filter_branch) {
        $dropdown_classes[] = $cr['class_name'];
    }
}
// Deduplicate while preserving sort order
$dropdown_classes = array_values(array_unique($dropdown_classes));

// All classes grouped by branch_id â€” passed to JS for dynamic update
$classes_by_branch = [];
foreach ($all_classes_raw as $cr) {
    $classes_by_branch[$cr['branch_id']][] = $cr['class_name'];
}
// All classes (no branch filter) for the "All Branches" state
$all_classes_flat = array_values(array_unique(array_column($all_classes_raw, 'class_name')));

// â”€â”€ Per-student computation â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$fee_key_labels = [
    'school_fees'  => 'School Fees',
    'development'  => 'Development',
    'library'      => 'Library',
    'medical'      => 'Medical',
    'pocket_money' => 'Pocket Money',
    'total'        => 'All Fees (total)',
];

$rows = []; // data for the table + summary
$grand_original  = 0;
$grand_discount  = 0;
$grand_final     = 0;

foreach ($discounted_students as $student) {
    $sid       = $student['id'];
    $s_discounts = $discounts_by_student[$sid] ?? [];

    // Apply scope filter â€” only keep discounts matching the selected scope
    if ($filter_scope !== '') {
        $s_discounts_display = array_values(array_filter($s_discounts, fn($d) => $d['scope'] === $filter_scope));
    } else {
        $s_discounts_display = $s_discounts;
    }
    // Skip this student entirely if no discounts match the scope filter
    if (empty($s_discounts_display)) continue;

    // Base fees per key
    $base_by_key    = calc_base_fees($student, $class_rates, $legacy_fee_rates, $fee_term_keys, $fee_requirement_defaults);
    $original_total = array_sum($base_by_key);

    // Apply only the displayed/matching discounts (respects scope + term/year)
    $after_by_key   = apply_discounts_to_fees($base_by_key, $s_discounts_display, $filter_term, $filter_year);
    $final_total    = array_sum($after_by_key);
    $total_discount = $original_total - $final_total;

    $grand_original += $original_total;
    $grand_discount += $total_discount;
    $grand_final    += $final_total;

    $rows[] = [
        'student'        => $student,
        'discounts'      => $s_discounts_display,
        'base_by_key'    => $base_by_key,
        'after_by_key'   => $after_by_key,
        'original_total' => $original_total,
        'total_discount' => $total_discount,
        'final_total'    => $final_total,
    ];
}

$total_students_with_discounts = count($rows);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Students with Discounts - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .sidebar { position:fixed;top:0;left:0;height:100vh;width:250px;background-color:#343a40;padding-top:0;z-index:1000;overflow-y:auto; }
        .sidebar-brand { display:flex;flex-direction:column;align-items:center;padding:18px 12px 14px;background:linear-gradient(160deg,#0d1b4b,#1a3a8f);border-bottom:3px solid #f0c040;text-decoration:none; }
        .sidebar-brand img { width:72px;height:72px;object-fit:contain;mix-blend-mode:lighten;margin-bottom:8px; }
        .sidebar-brand .school-name { color:#fff;font-size:.78rem;font-weight:700;text-align:center;letter-spacing:.5px;line-height:1.3; }
        .sidebar-brand .school-motto { color:#f0c040;font-size:.65rem;font-style:italic;text-align:center;margin-top:3px; }
        .sidebar .nav-link { color:#fff;padding:12px 20px;border-radius:0;transition:all .3s; }
        .sidebar .nav-link:hover,.sidebar .nav-link.active { background-color:#007bff;color:#fff; }
        .sidebar .nav-link i { width:20px;margin-right:10px; }
        .main-content { margin-left:250px;padding:76px 20px 20px 20px;min-height:100vh; }
        .navbar-custom { background-color:#007bff !important;position:fixed;top:0;left:250px;right:0;z-index:999; }
        @media(max-width:768px){.sidebar{transform:translateX(-100%)}.main-content{margin-left:0}.navbar-custom{left:0}}

        .discount-badge { font-size:.72rem;padding:2px 7px; }
        .fee-breakdown td { font-size:.82rem; }
        .summary-card { border-left:4px solid; border-radius:8px; }
        .summary-card.students  { border-color:#6f42c1; }
        .summary-card.original  { border-color:#0d6efd; }
        .summary-card.discount  { border-color:#fd7e14; }
        .summary-card.final     { border-color:#198754; }
        .student-row:hover { background:#f0f7ff; cursor:pointer; }
        .breakdown-row { display:none; background:#f8f9fa; }
        .breakdown-row.show { display:table-row; }
        .scope-ongoing { color:#198754; font-weight:600; }
        .scope-term    { color:#0d6efd; font-weight:600; }
        .inactive-badge { opacity:.55; }
        @media print {
            .sidebar,.navbar-custom,.no-print { display:none !important; }
            .main-content { margin-left:0 !important; padding:0 !important; }
            .breakdown-row { display:table-row !important; }
        }
    </style>
</head>
<body>

<!-- â”€â”€ Sidebar â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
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
        <a class="nav-link active" href="finances_director.php"><i class="fas fa-money-bill-wave"></i> Finances</a>
        <a class="nav-link ms-3 text-white-50" href="finances_director.php"><i class="fas fa-chart-bar fa-sm"></i> Overview</a>
        <a class="nav-link ms-3 fw-bold" href="student_discounts.php" style="color:#f0c040;"><i class="fas fa-tags fa-sm"></i> Discounts</a>
        <a class="nav-link" href="payments.php"><i class="fas fa-receipt"></i> Payments</a>
        <a class="nav-link" href="budget.php"><i class="fas fa-chart-pie"></i> Budget</a>
        <a class="nav-link" href="academic_director.php"><i class="fas fa-chart-line"></i> Academic</a>
        <div class="mt-auto">
            <a class="nav-link text-danger" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    </div>
</nav>

<!-- â”€â”€ Top Navbar â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
    <div class="container-fluid">
        <button class="btn btn-outline-light d-lg-none me-2 mobile-menu-btn" type="button" onclick="toggleMobileSidebar()" aria-label="Open navigation"><i class="fas fa-bars"></i></button>
        <span class="navbar-brand mb-0 h1"><i class="fas fa-tags me-2"></i>Students with Discounts</span>
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-sm btn-light no-print" onclick="printDiscountReport()">
                <i class="fas fa-print"></i> Print Report
            </button>
            <span class="navbar-text text-white"><i class="fas fa-user me-1"></i><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
        </div>
    </div>
</nav>

<!-- â”€â”€ Main Content â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="main-content">
<div class="container-fluid">

    <!-- Page heading -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="mb-0">Discount Overview</h4>
            <small class="text-muted">
                <?php echo htmlspecialchars($filter_term); ?> &bull; <?php echo htmlspecialchars($filter_year); ?>
                &bull; Shows fees after discount for the selected term
            </small>
        </div>
        <a href="finances_director.php" class="btn btn-outline-secondary btn-sm no-print">
            <i class="fas fa-arrow-left me-1"></i>Back to Finances
        </a>
    </div>

    <?php if ($flash_message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-1"></i><?php echo htmlspecialchars($flash_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($flash_error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle me-1"></i><?php echo htmlspecialchars($flash_error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- â”€â”€ Filters â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
    <div class="card mb-4 no-print">
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label">Branch</label>
                    <select class="form-control" name="branch_filter" id="branch_filter_select" onchange="updateClassDropdown(this.value)">
                        <option value="">All Branches</option>
                        <?php foreach ($branches as $b): ?>
                            <option value="<?php echo $b['id']; ?>" <?php echo $filter_branch == $b['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($b['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Term</label>
                    <select class="form-control" name="term_filter">
                        <?php foreach (['First Term','Second Term','Third Term'] as $t): ?>
                            <option value="<?php echo $t; ?>" <?php echo $filter_term === $t ? 'selected' : ''; ?>><?php echo $t; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Academic Year</label>
                    <input type="text" class="form-control" name="academic_year_filter" value="<?php echo htmlspecialchars($filter_year); ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Class</label>
                    <select class="form-control" name="class_filter" id="class_filter_select">
                        <option value="">All Classes</option>
                        <?php foreach ($dropdown_classes as $c): ?>
                            <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $filter_class === $c ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($c); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Discount Scope</label>
                    <select class="form-control" name="scope_filter">
                        <option value="">All</option>
                        <option value="ongoing" <?php echo $filter_scope==='ongoing'?'selected':''; ?>>Ongoing</option>
                        <option value="term"    <?php echo $filter_scope==='term'?'selected':''; ?>>This Term Only</option>
                    </select>
                </div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="submit" class="btn btn-primary">Go</button>
                    <a href="student_discounts.php" class="btn btn-outline-secondary">Clear</a>
                </div>
            </form>
        </div>
    </div>

    <!-- â”€â”€ Summary Cards â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
    <div class="row mb-4">
        <div class="col-sm-6 col-xl-3 mb-3">
            <div class="card summary-card students h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1 small">Students with Discounts</p>
                            <h3 class="text-purple mb-0" style="color:#6f42c1"><?php echo number_format($total_students_with_discounts); ?></h3>
                        </div>
                        <i class="fas fa-user-tag fa-3x text-secondary opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3 mb-3">
            <div class="card summary-card original h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1 small">Original Fees Due</p>
                            <h3 class="text-primary mb-0"><?php echo format_currency($grand_original); ?></h3>
                        </div>
                        <i class="fas fa-file-invoice-dollar fa-3x text-primary opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3 mb-3">
            <div class="card summary-card discount h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1 small">Total Discount Amount</p>
                            <h3 class="text-warning mb-0"><?php echo format_currency($grand_discount); ?></h3>
                        </div>
                        <i class="fas fa-percent fa-3x text-warning opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3 mb-3">
            <div class="card summary-card final h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1 small">Final Fees Payable</p>
                            <h3 class="text-success mb-0"><?php echo format_currency($grand_final); ?></h3>
                        </div>
                        <i class="fas fa-money-check-alt fa-3x text-success opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- â”€â”€ Main Table â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h6 class="mb-0">
                <i class="fas fa-list me-1"></i>
                Discounted Students
                <span class="badge bg-secondary ms-1"><?php echo $total_students_with_discounts; ?></span>
            </h6>
            <div class="d-flex gap-2 no-print">
                <input type="text" id="search_input" class="form-control form-control-sm" style="width:220px"
                       placeholder="Search name / admissionâ€¦" oninput="filterTable(this.value)">
                <button class="btn btn-sm btn-outline-primary" onclick="toggleAllBreakdowns()">
                    <i class="fas fa-expand-arrows-alt"></i> Expand All
                </button>
            </div>
        </div>
        <div class="card-body p-0">
            <?php if (empty($rows)): ?>
                <div class="text-center text-muted py-5">
                    <i class="fas fa-tags fa-3x mb-3 opacity-50"></i>
                    <p class="mb-0">No students with discounts found for the selected filters.</p>
                </div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0" id="discount_table">
                    <thead class="table-dark">
                        <tr>
                            <th>#</th>
                            <th>Student</th>
                            <th>Branch</th>
                            <th>Class</th>
                            <th>Type</th>
                            <th>Discounts Applied</th>
                            <th class="text-end">Original Fee</th>
                            <th class="text-end">Discount</th>
                            <th class="text-end">Final Payable</th>
                            <th class="no-print"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $i => $row):
                        $student  = $row['student'];
                        $discounts = $row['discounts'];
                        $sid      = $student['id'];
                        $row_id   = 'br_' . $sid;
                        $active_d = array_filter($discounts, fn($d) => $d['is_active']);
                        $inactive_d = array_filter($discounts, fn($d) => !$d['is_active']);
                    ?>
                    <!-- Main row -->
                    <tr class="student-row" onclick="toggleBreakdown('<?php echo $row_id; ?>')">
                        <td><?php echo $i + 1; ?></td>
                        <td>
                            <strong><?php echo htmlspecialchars($student['full_name']); ?></strong><br>
                            <small class="text-muted"><?php echo htmlspecialchars($student['admission_number']); ?></small>
                        </td>
                        <td><?php echo htmlspecialchars($student['branch_name']); ?></td>
                        <td><?php echo htmlspecialchars($student['class'] ?? 'â€”'); ?></td>
                        <td>
                            <span class="badge <?php echo is_boarding($student)?'bg-info':'bg-secondary'; ?>">
                                <?php echo is_boarding($student)?'Boarding':'Day Scholar'; ?>
                            </span>
                        </td>
                        <td>
                            <?php foreach ($active_d as $d):
                                $label = $fee_key_labels[$d['fee_key']] ?? ucfirst(str_replace('_',' ',$d['fee_key']));
                                $val   = $d['discount_type']==='percentage'
                                    ? number_format((float)$d['discount_value'],1).'%'
                                    : format_currency($d['discount_value']);
                                $scope_class = $d['scope']==='ongoing' ? 'bg-success' : 'bg-primary';
                            ?>
                            <span class="badge <?php echo $scope_class; ?> discount-badge me-1" title="<?php echo htmlspecialchars($d['reason']??''); ?>">
                                <?php echo htmlspecialchars($label); ?>: <?php echo $val; ?>
                                <small>(<?php echo $d['scope']==='ongoing'?'ongoing':'term'; ?>)</small>
                            </span>
                            <?php endforeach; ?>
                            <?php if (!empty($inactive_d)): ?>
                                <span class="badge bg-secondary discount-badge inactive-badge" title="Inactive discounts exist">
                                    +<?php echo count($inactive_d); ?> inactive
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end"><?php echo format_currency($row['original_total']); ?></td>
                        <td class="text-end text-warning fw-bold">
                            <?php if ($row['total_discount'] > 0): ?>
                                âˆ’ <?php echo format_currency($row['total_discount']); ?>
                            <?php else: ?>
                                <span class="text-muted small">none active</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-success fw-bold"><?php echo format_currency($row['final_total']); ?></td>
                        <td class="no-print text-center">
                            <i class="fas fa-chevron-down text-muted" id="icon_<?php echo $row_id; ?>"></i>
                        </td>
                    </tr>
                    <!-- Breakdown row -->
                    <tr class="breakdown-row" id="<?php echo $row_id; ?>">
                        <td colspan="10" class="p-0">
                            <div class="p-3">
                                <div class="row g-3">
                                    <!-- Fee breakdown -->
                                    <div class="col-md-5">
                                        <h6 class="text-secondary mb-2"><i class="fas fa-receipt me-1"></i>Fee Breakdown</h6>
                                        <table class="table table-sm fee-breakdown mb-0">
                                            <thead><tr><th>Fee Item</th><th class="text-end">Original Fee</th><th class="text-end">Discount</th><th class="text-end">Payable</th></tr></thead>
                                            <tbody>
                                            <?php foreach ($row['base_by_key'] as $k => $base):
                                                $after = $row['after_by_key'][$k] ?? $base;
                                                $saved = round($base - $after);
                                                $base  = round($base);
                                                $after = round($after);
                                            ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($fee_key_labels[$k] ?? $k); ?></td>
                                                <td class="text-end"><?php echo format_currency($base); ?></td>
                                                <td class="text-end <?php echo $saved > 0 ? 'text-warning fw-bold' : 'text-muted'; ?>">
                                                    <?php echo $saved > 0 ? 'âˆ’ ' . format_currency($saved) : 'â€”'; ?>
                                                </td>
                                                <td class="text-end <?php echo $saved > 0 ? 'text-success fw-bold' : ''; ?>">
                                                    <?php echo format_currency($after); ?>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                            <tfoot class="table-light fw-bold">
                                                <tr>
                                                    <td>Total</td>
                                                    <td class="text-end"><?php echo format_currency($row['original_total']); ?></td>
                                                    <td class="text-end text-warning">âˆ’ <?php echo format_currency($row['total_discount']); ?></td>
                                                    <td class="text-end text-success"><?php echo format_currency($row['final_total']); ?></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                    <!-- Discount details -->
                                    <div class="col-md-7">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <h6 class="text-secondary mb-0"><i class="fas fa-tags me-1"></i>Discount Details</h6>
                                            <button class="btn btn-sm btn-success no-print"
                                                    onclick="openAddDiscount(<?php echo $sid; ?>, <?php echo htmlspecialchars(json_encode($student['full_name'])); ?>)">
                                                <i class="fas fa-plus me-1"></i>Add Discount
                                            </button>
                                        </div>
                                        <table class="table table-sm fee-breakdown mb-0">
                                            <thead><tr><th>Applies To</th><th>Type</th><th>Value</th><th>Scope</th><th>Reason</th><th>Status</th><th class="no-print">Actions</th></tr></thead>
                                            <tbody>
                                            <?php foreach ($discounts as $d):
                                                $label = $fee_key_labels[$d['fee_key']] ?? ucfirst(str_replace('_',' ',$d['fee_key']));
                                                $val   = $d['discount_type']==='percentage'
                                                    ? number_format((float)$d['discount_value'],1).'%'
                                                    : format_currency($d['discount_value']);
                                                $scope_txt = $d['scope']==='ongoing'
                                                    ? '<span class="scope-ongoing">Ongoing</span>'
                                                    : '<span class="scope-term">'.htmlspecialchars($d['term']??'Term').' '.htmlspecialchars($d['academic_year']??'').'</span>';
                                                $is_active_bool = (bool)$d['is_active'];
                                            ?>
                                            <tr class="<?php echo !$is_active_bool ? 'text-muted' : ''; ?>">
                                                <td><?php echo htmlspecialchars($label); ?></td>
                                                <td><?php echo ucfirst($d['discount_type']); ?></td>
                                                <td class="fw-bold"><?php echo $val; ?></td>
                                                <td><?php echo $scope_txt; ?></td>
                                                <td><?php echo htmlspecialchars($d['reason'] ?: 'â€”'); ?></td>
                                                <td>
                                                    <?php if ($is_active_bool): ?>
                                                        <span class="badge bg-success">Active</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">Inactive</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="no-print">
                                                    <div class="d-flex gap-1">
                                                        <!-- Toggle active/inactive -->
                                                        <form method="POST" class="d-inline">
                                                            <?php foreach ($_GET as $gk => $gv): ?>
                                                                <input type="hidden" name="<?php echo htmlspecialchars($gk); ?>" value="<?php echo htmlspecialchars($gv); ?>">
                                                            <?php endforeach; ?>
                                                            <input type="hidden" name="action" value="toggle_discount">
                                                            <input type="hidden" name="discount_id" value="<?php echo $d['id']; ?>">
                                                            <button type="submit" class="btn btn-xs btn-sm <?php echo $is_active_bool ? 'btn-outline-warning' : 'btn-outline-success'; ?>"
                                                                    title="<?php echo $is_active_bool ? 'Deactivate' : 'Reactivate'; ?>"
                                                                    onclick="return confirm('<?php echo $is_active_bool ? 'Deactivate' : 'Reactivate'; ?> this discount?')">
                                                                <i class="fas <?php echo $is_active_bool ? 'fa-ban' : 'fa-check'; ?>"></i>
                                                            </button>
                                                        </form>
                                                        <!-- Delete -->
                                                        <form method="POST" class="d-inline">
                                                            <?php foreach ($_GET as $gk => $gv): ?>
                                                                <input type="hidden" name="<?php echo htmlspecialchars($gk); ?>" value="<?php echo htmlspecialchars($gv); ?>">
                                                            <?php endforeach; ?>
                                                            <input type="hidden" name="action" value="delete_discount">
                                                            <input type="hidden" name="discount_id" value="<?php echo $d['id']; ?>">
                                                            <button type="submit" class="btn btn-xs btn-sm btn-outline-danger"
                                                                    title="Delete permanently"
                                                                    onclick="return confirm('Permanently delete this discount? This cannot be undone.')">
                                                                <i class="fas fa-trash"></i>
                                                            </button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-success fw-bold">
                        <tr>
                            <td colspan="6" class="text-end">Grand Totals (<?php echo $total_students_with_discounts; ?> students)</td>
                            <td class="text-end"><?php echo format_currency($grand_original); ?></td>
                            <td class="text-end text-warning">âˆ’ <?php echo format_currency($grand_discount); ?></td>
                            <td class="text-end text-success"><?php echo format_currency($grand_final); ?></td>
                            <td class="no-print"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

</div><!-- /container-fluid -->
</div><!-- /main-content -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>
<script>
// â”€â”€ Dynamic class dropdown when branch changes â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
const CLASSES_BY_BRANCH = <?php echo json_encode($classes_by_branch); ?>;
const ALL_CLASSES_FLAT  = <?php echo json_encode($all_classes_flat); ?>;
const CURRENT_CLASS     = <?php echo json_encode($filter_class); ?>;

function updateClassDropdown(branchId) {
    const sel     = document.getElementById('class_filter_select');
    const classes = branchId ? (CLASSES_BY_BRANCH[branchId] || []) : ALL_CLASSES_FLAT;
    sel.innerHTML = '<option value="">All Classes</option>';
    classes.forEach(c => {
        const opt = document.createElement('option');
        opt.value       = c;
        opt.textContent = c;
        if (c === CURRENT_CLASS) opt.selected = true;
        sel.appendChild(opt);
    });
}

// â”€â”€ Toggle individual fee breakdown row â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function toggleBreakdown(rowId) {
    const row  = document.getElementById(rowId);
    const icon = document.getElementById('icon_' + rowId);
    if (!row) return;
    const visible = row.classList.contains('show');
    row.classList.toggle('show', !visible);
    row.style.display = visible ? 'none' : 'table-row';
    if (icon) icon.style.transform = visible ? '' : 'rotate(180deg)';
}

// â”€â”€ Toggle all breakdowns â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
let allExpanded = false;
function toggleAllBreakdowns() {
    allExpanded = !allExpanded;
    document.querySelectorAll('.breakdown-row').forEach(row => {
        row.classList.toggle('show', allExpanded);
        row.style.display = allExpanded ? 'table-row' : 'none';
    });
    document.querySelectorAll('[id^="icon_br_"]').forEach(icon => {
        icon.style.transform = allExpanded ? 'rotate(180deg)' : '';
    });
}

// â”€â”€ Search / filter table â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function filterTable(query) {
    const q = query.toLowerCase();
    document.querySelectorAll('#discount_table tbody .student-row').forEach(tr => {
        const match = tr.textContent.toLowerCase().includes(q);
        const sid   = tr.getAttribute('onclick').match(/br_\d+/)?.[0];
        tr.style.display = match ? '' : 'none';
        if (sid) {
            const br = document.getElementById(sid);
            if (br) br.style.display = 'none'; // collapse breakdown on search
        }
    });
}

// â”€â”€ Print Report â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function printDiscountReport() {
    const appName   = <?php echo json_encode(APP_NAME); ?>;
    const term      = <?php echo json_encode($filter_term); ?>;
    const year      = <?php echo json_encode($filter_year); ?>;
    const generated = <?php echo json_encode(date('M d, Y h:i A')); ?>;
    const branchName = <?php echo json_encode($filter_branch ? (array_values(array_filter($branches, fn($b)=>$b['id']==$filter_branch))[0]['name']??'All Branches') : 'All Branches'); ?>;
    const feeKeyLabels = <?php echo json_encode($fee_key_labels); ?>;

    const rows = <?php echo json_encode(array_map(function($row) use ($fee_key_labels) {
        return [
            'id'             => $row['student']['id'],
            'full_name'      => $row['student']['full_name'],
            'admission_number'=> $row['student']['admission_number'],
            'branch_name'    => $row['student']['branch_name'],
            'class'          => $row['student']['class'] ?? '',
            'student_type'   => is_boarding($row['student']) ? 'Boarding' : 'Day Scholar',
            'discounts'      => $row['discounts'],
            'base_by_key'    => $row['base_by_key'],
            'after_by_key'   => $row['after_by_key'],
            'original_total' => $row['original_total'],
            'total_discount' => $row['total_discount'],
            'final_total'    => $row['final_total'],
        ];
    }, $rows)); ?>;

    const grandOriginal = <?php echo json_encode($grand_original); ?>;
    const grandDiscount = <?php echo json_encode($grand_discount); ?>;
    const grandFinal    = <?php echo json_encode($grand_final); ?>;

    function fmt(n) { return 'UGX ' + Number(n||0).toLocaleString(undefined,{maximumFractionDigits:0}); }
    function esc(v) { const d=document.createElement('div');d.textContent=v==null||v===''?'â€”':String(v);return d.innerHTML; }

    const tableRows = rows.map((r, i) => {
        const discountBadges = r.discounts.filter(d=>d.is_active).map(d => {
            const lbl = feeKeyLabels[d.fee_key] || d.fee_key;
            const val = d.discount_type==='percentage'
                ? Number(d.discount_value).toFixed(1)+'%'
                : fmt(d.discount_value);
            return `${esc(lbl)}: ${val} (${d.scope})`;
        }).join('<br>');

        const breakdownRows = Object.entries(r.base_by_key).map(([k, base]) => {
            const after = r.after_by_key[k] ?? base;
            const saved = Math.round(base - after);
            const lbl = feeKeyLabels[k] || k;
            return `<tr>
                <td style="padding:2px 6px;">${esc(lbl)}</td>
                <td style="padding:2px 6px;text-align:right;">${fmt(Math.round(base))}</td>
                <td style="padding:2px 6px;text-align:right;color:${saved>0?'#e67e22':'#aaa'};">${saved>0?'âˆ’ '+fmt(saved):'â€”'}</td>
                <td style="padding:2px 6px;text-align:right;${saved>0?'color:#1a7a1a;font-weight:700;':''}">${fmt(Math.round(after))}</td>
            </tr>`;
        }).join('');

        return `
        <tr style="page-break-inside:avoid;">
            <td>${i+1}</td>
            <td><strong>${esc(r.full_name)}</strong><br><small>${esc(r.admission_number)}</small></td>
            <td>${esc(r.branch_name)}</td>
            <td>${esc(r.class)}</td>
            <td>${esc(r.student_type)}</td>
            <td style="font-size:11px;">${discountBadges || 'â€”'}</td>
            <td style="text-align:right;">${fmt(r.original_total)}</td>
            <td style="text-align:right;color:#e67e22;font-weight:700;">${r.total_discount>0?'âˆ’ '+fmt(r.total_discount):'â€”'}</td>
            <td style="text-align:right;color:#1a7a1a;font-weight:700;">${fmt(r.final_total)}</td>
        </tr>
        <tr style="background:#f9f9f9;">
            <td colspan="9" style="padding:6px 12px;">
                <table style="width:100%;font-size:11px;border-collapse:collapse;">
                    <thead><tr style="background:#e8eef8;">
                        <th style="padding:2px 6px;border:1px solid #ccc;">Fee Item</th>
                        <th style="padding:2px 6px;border:1px solid #ccc;text-align:right;">Original Fee</th>
                        <th style="padding:2px 6px;border:1px solid #ccc;text-align:right;">Discount</th>
                        <th style="padding:2px 6px;border:1px solid #ccc;text-align:right;">Payable</th>
                    </tr></thead>
                    <tbody>${breakdownRows}</tbody>
                </table>
            </td>
        </tr>`;
    }).join('');

    const html = `<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">
    <title>Students with Discounts â€” ${esc(term)} ${esc(year)}</title>
    <style>
        *{box-sizing:border-box}body{font-family:Arial,sans-serif;color:#111;margin:20px;font-size:12px;line-height:1.4}
        .header{border-bottom:2px solid #111;padding-bottom:10px;margin-bottom:14px}
        h1{margin:0 0 4px;font-size:20px}p{margin:2px 0;color:#444}
        .summary{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:16px}
        .scard{border:1px solid #ddd;border-radius:5px;padding:8px 12px;text-align:center}
        .scard .sl{font-size:10px;color:#666;text-transform:uppercase}.scard .sv{font-size:15px;font-weight:700;margin-top:3px}
        table{width:100%;border-collapse:collapse;margin-bottom:12px}
        th,td{border:1px solid #ccc;padding:5px 7px;text-align:left;font-size:11px;vertical-align:top}
        th{background:#2c3e50;color:#fff}tfoot th{background:#1a7a1a;color:#fff}
        tr:nth-child(4n+1){background:#fff}tr:nth-child(4n+3){background:#f9f9f9}
        @media print{body{margin:8mm}}
    </style></head><body>
    <div class="header">
        <h1>${esc(appName)}</h1>
        <p><strong>Students with Fee Discounts</strong></p>
        <p>Branch: ${esc(branchName)} &nbsp;|&nbsp; Term: ${esc(term)} &nbsp;|&nbsp; Year: ${esc(year)}</p>
        <p>Generated: ${esc(generated)}</p>
    </div>
    <div class="summary">
        <div class="scard"><div class="sl">Students</div><div class="sv" style="color:#6f42c1">${rows.length}</div></div>
        <div class="scard"><div class="sl">Original Fees</div><div class="sv" style="color:#0d6efd">${fmt(grandOriginal)}</div></div>
        <div class="scard"><div class="sl">Total Discount</div><div class="sv" style="color:#e67e22">âˆ’ ${fmt(grandDiscount)}</div></div>
        <div class="scard"><div class="sl">Final Payable</div><div class="sv" style="color:#1a7a1a">${fmt(grandFinal)}</div></div>
    </div>
    <table>
        <thead><tr>
            <th>#</th><th>Student</th><th>Branch</th><th>Class</th><th>Type</th>
            <th>Discounts</th><th style="text-align:right">Original</th>
            <th style="text-align:right">Discount</th><th style="text-align:right">Final Payable</th>
        </tr></thead>
        <tbody>${tableRows || '<tr><td colspan="9" style="text-align:center;color:#888;padding:16px;">No discounted students found.</td></tr>'}</tbody>
        <tfoot><tr>
            <th colspan="6">Grand Total (${rows.length} students)</th>
            <th style="text-align:right">${fmt(grandOriginal)}</th>
            <th style="text-align:right">âˆ’ ${fmt(grandDiscount)}</th>
            <th style="text-align:right">${fmt(grandFinal)}</th>
        </tr></tfoot>
    </table>
    <script>window.onload=function(){window.print();window.onafterprint=function(){window.close();};};<\/script>
    </body></html>`;

    const w = window.open('','_blank','width=1200,height=800');
    if (!w) { alert('Please allow pop-ups to print.'); return; }
    w.document.open(); w.document.write(html); w.document.close(); w.focus();
}

// â”€â”€ Open Add Discount modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function openAddDiscount(studentId, studentName) {
    document.getElementById('add_disc_student_id').value = studentId;
    document.getElementById('add_disc_student_name').textContent = studentName;
    document.getElementById('add_disc_value').value = '';
    document.getElementById('add_disc_reason').value = '';
    document.getElementById('add_disc_fee_key').value = 'total';
    document.getElementById('add_disc_type').value = 'percentage';
    document.getElementById('add_disc_scope').value = 'ongoing';
    toggleTermFields();
    new bootstrap.Modal(document.getElementById('addDiscountModal')).show();
}

function toggleTermFields() {
    const scope = document.getElementById('add_disc_scope').value;
    document.getElementById('add_disc_term_row').style.display = scope === 'term' ? '' : 'none';
}
</script>

<!-- â”€â”€ Add Discount Modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="modal fade" id="addDiscountModal" tabindex="-1" aria-labelledby="addDiscountModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-md">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="addDiscountModalLabel">
                    <i class="fas fa-plus-circle me-1"></i>Add Discount
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <!-- preserve current GET filters so POST redirect lands back on same filtered view -->
                <?php foreach ($_GET as $gk => $gv): ?>
                    <input type="hidden" name="<?php echo htmlspecialchars($gk); ?>" value="<?php echo htmlspecialchars($gv); ?>">
                <?php endforeach; ?>
                <input type="hidden" name="action" value="add_discount">
                <input type="hidden" name="student_id" id="add_disc_student_id" value="">

                <div class="modal-body">
                    <div class="alert alert-info py-2 mb-3">
                        <i class="fas fa-user me-1"></i>
                        Adding discount for: <strong id="add_disc_student_name"></strong>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Applies To *</label>
                            <select class="form-control" name="fee_key" id="add_disc_fee_key" required>
                                <option value="total">All Fees (total)</option>
                                <option value="school_fees">School Fees</option>
                                <option value="development">Development Fee</option>
                                <option value="library">Library Fee</option>
                                <option value="medical">Medical Fee</option>
                                <option value="pocket_money">Pocket Money</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Discount Type *</label>
                            <select class="form-control" name="discount_type" id="add_disc_type" required>
                                <option value="percentage">Percentage (%)</option>
                                <option value="fixed">Fixed Amount (UGX)</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Discount Value *</label>
                            <input type="number" class="form-control" name="discount_value" id="add_disc_value"
                                   min="0.01" step="0.01" required placeholder="e.g. 50 for 50% or 100000 for UGX 100,000">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Scope *</label>
                            <select class="form-control" name="scope" id="add_disc_scope"
                                    onchange="toggleTermFields()" required>
                                <option value="ongoing">Ongoing (all terms)</option>
                                <option value="term">This Term Only</option>
                            </select>
                        </div>
                        <div class="col-12" id="add_disc_term_row" style="display:none;">
                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label">Term</label>
                                    <select class="form-control" name="discount_term" id="add_disc_term">
                                        <?php foreach (['First Term','Second Term','Third Term'] as $t): ?>
                                            <option value="<?php echo $t; ?>" <?php echo $filter_term===$t?'selected':''; ?>><?php echo $t; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Academic Year</label>
                                    <input type="text" class="form-control" name="discount_year"
                                           value="<?php echo htmlspecialchars($filter_year); ?>"
                                           placeholder="e.g. 2025/2026">
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Reason / Note <small class="text-muted">(optional)</small></label>
                            <input type="text" class="form-control" name="reason" id="add_disc_reason"
                                   placeholder="e.g. Staff child, Scholarship, Sibling discountâ€¦">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-save me-1"></i>Save Discount
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

</body>
</html>

