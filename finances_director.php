<?php
require_once 'config.php';

// Check if user is Director
check_role('director');

$database = new Database();
$db = $database->connect();

$message = '';
$error = '';

if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    unset($_SESSION['message']);
}

if (isset($_SESSION['error'])) {
    $error = $_SESSION['error'];
    unset($_SESSION['error']);
}

$fee_requirement_defaults = [
    'registration'  => ['name' => 'Registration',    'frequency' => 'Paid only on registration',       'nursery_day' => 25000,  'nursery_boarding' => 25000,  'p1_p5_day' => 25000,  'p1_p5_boarding' => 25000,  'p6_p7_day' => 25000,  'p6_p7_boarding' => 25000,  'sort_order' => 1],
    'school_fees'   => ['name' => 'School fees',      'frequency' => 'Paid each term',                  'nursery_day' => 250000, 'nursery_boarding' => 650000, 'p1_p5_day' => 320000, 'p1_p5_boarding' => 750000, 'p6_p7_day' => 370000, 'p6_p7_boarding' => 800000, 'sort_order' => 2],
    'development'   => ['name' => 'Development fee',  'frequency' => 'Paid each term',                  'nursery_day' => 35000,  'nursery_boarding' => 35000,  'p1_p5_day' => 35000,  'p1_p5_boarding' => 35000,  'p6_p7_day' => 35000,  'p6_p7_boarding' => 35000,  'sort_order' => 3],
    'library'       => ['name' => 'Library fee',      'frequency' => 'Paid each term',                  'nursery_day' => 30000,  'nursery_boarding' => 30000,  'p1_p5_day' => 30000,  'p1_p5_boarding' => 30000,  'p6_p7_day' => 30000,  'p6_p7_boarding' => 30000,  'sort_order' => 4],
    'medical'       => ['name' => 'Medical fee',      'frequency' => 'Paid each term, boarding only',   'nursery_day' => 0,      'nursery_boarding' => 30000,  'p1_p5_day' => 0,      'p1_p5_boarding' => 30000,  'p6_p7_day' => 0,      'p6_p7_boarding' => 30000,  'sort_order' => 5],
    'pocket_money'  => ['name' => 'Pocket money',     'frequency' => 'Paid each term, boarding only',   'nursery_day' => 0,      'nursery_boarding' => 30000,  'p1_p5_day' => 0,      'p1_p5_boarding' => 30000,  'p6_p7_day' => 0,      'p6_p7_boarding' => 30000,  'sort_order' => 6],
];

// â”€â”€ Create/migrate fee_class_rates table (per-class, per-branch, day+boarding) â”€â”€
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

// Keep fee_requirements working for payments.php (legacy, per-branch grouped columns)
$cols = array_column($db->query("SHOW COLUMNS FROM fee_requirements")->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('branch_id', $cols)) {
    $db->exec("ALTER TABLE fee_requirements ADD COLUMN branch_id INT NOT NULL DEFAULT 0 FIRST");
    $db->exec("ALTER TABLE fee_requirements DROP PRIMARY KEY");
    $db->exec("ALTER TABLE fee_requirements ADD PRIMARY KEY (branch_id, fee_key)");
    $db->exec("DELETE FROM fee_requirements WHERE branch_id = 0");
}

// Get all branches early
$branches_query = "SELECT * FROM branches ORDER BY name";
$branches_stmt = $db->prepare($branches_query);
$branches_stmt->execute();
$branches = $branches_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all classes per branch â€” sorted in school order
$all_classes_for_seed = $db->query("SELECT branch_id, class_name FROM classes ORDER BY branch_id, class_name")->fetchAll(PDO::FETCH_ASSOC);
$all_classes_for_seed = sort_rows_by_class($all_classes_for_seed);

// Helper: get default rate for a class + fee_key + day/boarding from the old grouped defaults
function get_default_class_rate($class_name, $fee_key, $type, $fee_requirement_defaults) {
    $cn = strtolower(trim($class_name));
    $is_nursery = strpos($cn, 'kinder') !== false || strpos($cn, 'nursery') !== false;
    $level = null;
    if (!$is_nursery) {
        $map = ['primary one'=>1,'primary two'=>2,'primary three'=>3,'primary four'=>4,'primary five'=>5,'primary six'=>6,'primary seven'=>7];
        $normalized = preg_replace('/[^a-z0-9]+/',' ',strtolower($class_name));
        $normalized = trim(preg_replace('/\s+/',' ',$normalized));
        $level = $map[$normalized] ?? null;
    }
    $d = $fee_requirement_defaults[$fee_key] ?? null;
    if (!$d) return 0;
    if ($is_nursery) {
        return $type === 'day' ? $d['nursery_day'] : $d['nursery_boarding'];
    }
    if ($level !== null && $level >= 6) {
        return $type === 'day' ? $d['p6_p7_day'] : $d['p6_p7_boarding'];
    }
    return $type === 'day' ? $d['p1_p5_day'] : $d['p1_p5_boarding'];
}

// Seed fee_class_rates with one row per (branch, class, fee_key) â€” INSERT IGNORE preserves edits
$seed_class_rate_stmt = $db->prepare("INSERT IGNORE INTO fee_class_rates
    (branch_id, class_name, fee_key, fee_name, frequency, day_rate, boarding_rate, sort_order)
    VALUES (:branch_id, :class_name, :fee_key, :fee_name, :frequency, :day_rate, :boarding_rate, :sort_order)");
foreach ($all_classes_for_seed as $cls_row) {
    foreach ($fee_requirement_defaults as $fee_key => $fee) {
        $seed_class_rate_stmt->execute([
            ':branch_id'    => $cls_row['branch_id'],
            ':class_name'   => $cls_row['class_name'],
            ':fee_key'      => $fee_key,
            ':fee_name'     => $fee['name'],
            ':frequency'    => $fee['frequency'],
            ':day_rate'     => get_default_class_rate($cls_row['class_name'], $fee_key, 'day', $fee_requirement_defaults),
            ':boarding_rate'=> get_default_class_rate($cls_row['class_name'], $fee_key, 'boarding', $fee_requirement_defaults),
            ':sort_order'   => $fee['sort_order'],
        ]);
    }
}

// Also seed legacy fee_requirements for payments.php compatibility
$seed_fee_stmt = $db->prepare("INSERT IGNORE INTO fee_requirements
    (branch_id, fee_key, fee_name, frequency, nursery_day, nursery_boarding, p1_p5_day, p1_p5_boarding, p6_p7_day, p6_p7_boarding, sort_order)
    VALUES (:branch_id, :fee_key, :fee_name, :frequency, :nursery_day, :nursery_boarding, :p1_p5_day, :p1_p5_boarding, :p6_p7_day, :p6_p7_boarding, :sort_order)");
foreach ($branches as $branch) {
    foreach ($fee_requirement_defaults as $fee_key => $fee) {
        $seed_fee_stmt->execute([
            ':branch_id'        => $branch['id'],
            ':fee_key'          => $fee_key,
            ':fee_name'         => $fee['name'],
            ':frequency'        => $fee['frequency'],
            ':nursery_day'      => $fee['nursery_day'],
            ':nursery_boarding' => $fee['nursery_boarding'],
            ':p1_p5_day'        => $fee['p1_p5_day'],
            ':p1_p5_boarding'   => $fee['p1_p5_boarding'],
            ':p6_p7_day'        => $fee['p6_p7_day'],
            ':p6_p7_boarding'   => $fee['p6_p7_boarding'],
            ':sort_order'       => $fee['sort_order'],
        ]);
    }
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'update_fee_requirements':
                // POST: fees[branch_id][class_name][fee_key][day_rate|boarding_rate]
                try {
                    $upsert_stmt = $db->prepare("INSERT INTO fee_class_rates
                        (branch_id, class_name, fee_key, fee_name, frequency, day_rate, boarding_rate, sort_order)
                        VALUES (:bid, :cls, :fk, :fn, :freq, :dr, :br, :so)
                        ON DUPLICATE KEY UPDATE day_rate=VALUES(day_rate), boarding_rate=VALUES(boarding_rate)");

                    foreach ($_POST['fees'] as $bid => $classes) {
                        foreach ($classes as $cls_name => $fee_keys) {
                            foreach ($fee_keys as $fee_key => $vals) {
                                $def = $fee_requirement_defaults[$fee_key] ?? null;
                                if (!$def) continue;
                                $upsert_stmt->execute([
                                    ':bid'  => (int) $bid,
                                    ':cls'  => $cls_name,
                                    ':fk'   => $fee_key,
                                    ':fn'   => $def['name'],
                                    ':freq' => $def['frequency'],
                                    ':dr'   => max(0, (float)($vals['day_rate']     ?? 0)),
                                    ':br'   => max(0, (float)($vals['boarding_rate'] ?? 0)),
                                    ':so'   => $def['sort_order'],
                                ]);
                            }
                        }
                    }

                    // Sync back to legacy fee_requirements (use average of classes in each group)
                    foreach ($branches as $branch) {
                        $bid = $branch['id'];
                        foreach ($fee_requirement_defaults as $fee_key => $def) {
                            $sync = $db->prepare("SELECT class_name, day_rate, boarding_rate FROM fee_class_rates
                                WHERE branch_id=:bid AND fee_key=:fk");
                            $sync->execute([':bid'=>$bid,':fk'=>$fee_key]);
                            $rows = $sync->fetchAll(PDO::FETCH_ASSOC);
                            $nd=$nb=$p1d=$p1b=$p6d=$p6b=0; $nc=$p1c=$p6c=0;
                            foreach ($rows as $r) {
                                $cn = strtolower(trim($r['class_name']));
                                if (strpos($cn,'kinder')!==false||strpos($cn,'nursery')!==false) {
                                    $nd+=$r['day_rate']; $nb+=$r['boarding_rate']; $nc++;
                                } else {
                                    $lvl = null;
                                    $m=['primary one'=>1,'primary two'=>2,'primary three'=>3,'primary four'=>4,'primary five'=>5,'primary six'=>6,'primary seven'=>7];
                                    $norm=trim(preg_replace('/\s+/',' ',preg_replace('/[^a-z0-9]+/',' ',$cn)));
                                    $lvl=$m[$norm]??null;
                                    if ($lvl!==null&&$lvl<=5){$p1d+=$r['day_rate'];$p1b+=$r['boarding_rate'];$p1c++;}
                                    elseif($lvl!==null&&$lvl>=6){$p6d+=$r['day_rate'];$p6b+=$r['boarding_rate'];$p6c++;}
                                }
                            }
                            $db->prepare("UPDATE fee_requirements SET
                                nursery_day=:nd, nursery_boarding=:nb,
                                p1_p5_day=:p1d, p1_p5_boarding=:p1b,
                                p6_p7_day=:p6d, p6_p7_boarding=:p6b
                                WHERE branch_id=:bid AND fee_key=:fk")->execute([
                                ':nd'=>$nc?round($nd/$nc):0, ':nb'=>$nc?round($nb/$nc):0,
                                ':p1d'=>$p1c?round($p1d/$p1c):0,':p1b'=>$p1c?round($p1b/$p1c):0,
                                ':p6d'=>$p6c?round($p6d/$p6c):0,':p6b'=>$p6c?round($p6b/$p6c):0,
                                ':bid'=>$bid,':fk'=>$fee_key,
                            ]);
                        }
                    }

                    $_SESSION['message'] = 'Fee requirements updated successfully!';
                    redirect($_SERVER['PHP_SELF']);
                } catch(PDOException $e) {
                    $error = 'Error updating fee requirements: ' . $e->getMessage();
                }
                break;

            case 'add_fee':
                $branch_id    = $_POST['branch_id'];
                $class        = sanitize_input($_POST['class']);
                $fee_type     = sanitize_input($_POST['fee_type']);
                $amount       = $_POST['amount'];
                $term         = sanitize_input($_POST['term']);
                $academic_year = sanitize_input($_POST['academic_year']);

                if (empty($branch_id) || empty($class) || empty($fee_type) || empty($amount)) {
                    $error = 'Branch, class, fee type, and amount are required.';
                } elseif (!is_numeric($amount) || $amount <= 0) {
                    $error = 'Amount must be a positive number.';
                } else {
                    try {
                        $query = "INSERT INTO fee_structure (branch_id, class, fee_type, amount, term, academic_year)
                                 VALUES (:branch_id, :class, :fee_type, :amount, :term, :academic_year)";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':branch_id',     $branch_id);
                        $stmt->bindParam(':class',         $class);
                        $stmt->bindParam(':fee_type',      $fee_type);
                        $stmt->bindParam(':amount',        $amount);
                        $stmt->bindParam(':term',          $term);
                        $stmt->bindParam(':academic_year', $academic_year);
                        $stmt->execute();
                        $_SESSION['message'] = 'Fee structure added successfully!';
                        redirect($_SERVER['PHP_SELF']);
                    } catch(PDOException $e) {
                        $error = 'Error adding fee: ' . $e->getMessage();
                    }
                }
                break;

            case 'delete_archived_financials_period':
                $term      = sanitize_input($_POST['od_term'] ?? '');
                $academic_year = sanitize_input($_POST['od_year'] ?? '');
                $branch_id = isset($_POST['od_branch']) && $_POST['od_branch'] !== '' ? (int)$_POST['od_branch'] : null;
                if (empty($term) || empty($academic_year)) {
                    $_SESSION['error'] = 'Term and academic year are required to delete archived payment records.';
                } else {
                    if ($branch_id) {
                        $stmt = $db->prepare("DELETE afr FROM archive_financial_records afr INNER JOIN students s ON afr.student_id = s.id WHERE afr.term = :term AND afr.academic_year = :academic_year AND s.branch_id = :branch_id");
                        $stmt->execute([':term' => $term, ':academic_year' => $academic_year, ':branch_id' => $branch_id]);
                    } else {
                        $stmt = $db->prepare("DELETE FROM archive_financial_records WHERE term = :term AND academic_year = :academic_year");
                        $stmt->execute([':term' => $term, ':academic_year' => $academic_year]);
                    }
                    $_SESSION['message'] = 'Archived payment records deleted for selected period.';
                }
                redirect($_SERVER['PHP_SELF'] . "?od_term=" . urlencode($_POST['od_term'] ?? '') . "&od_year=" . urlencode($_POST['od_year'] ?? '') . "&od_branch=" . urlencode($_POST['od_branch'] ?? '') . "&show_old=1");
                break;
        }
    }
}

$current_term         = get_current_term();
$current_academic_year = get_current_academic_year();
$filter_branch        = isset($_GET['branch_filter']) ? sanitize_input($_GET['branch_filter']) : '';
$filter_term          = isset($_GET['term_filter'])   && $_GET['term_filter']   !== '' ? sanitize_input($_GET['term_filter'])   : $current_term;
$filter_year          = isset($_GET['academic_year_filter']) && $_GET['academic_year_filter'] !== '' ? sanitize_input($_GET['academic_year_filter']) : $current_academic_year;

// â”€â”€ Load fee_class_rates: $class_rates[branch_id][class_name][fee_key] = row â”€â”€
$class_rates_stmt = $db->prepare("SELECT * FROM fee_class_rates ORDER BY branch_id, class_name, sort_order");
$class_rates_stmt->execute();
$class_rates = []; // [branch_id][class_name][fee_key]
foreach ($class_rates_stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $class_rates[$r['branch_id']][$r['class_name']][$r['fee_key']] = $r;
}

// Also keep legacy fee_rates for any code that still needs it
$fee_rates = [];
$branch_fee_requirements = [];
$legacy_stmt = $db->prepare("SELECT fr.*, b.name as branch_name
    FROM fee_requirements fr INNER JOIN branches b ON fr.branch_id = b.id
    ORDER BY b.name, fr.sort_order");
$legacy_stmt->execute();
foreach ($legacy_stmt->fetchAll(PDO::FETCH_ASSOC) as $fee) {
    $fee_rates[$fee['branch_id']][$fee['fee_key']] = $fee;
    $branch_fee_requirements[$fee['branch_id']][] = $fee;
}
$fee_requirements = !empty($branches) ? ($branch_fee_requirements[$branches[0]['id']] ?? []) : [];

// Build classes per branch map â€” sorted in school order
$branch_classes_map = [];
$all_classes_stmt = $db->prepare("SELECT branch_id, class_name FROM classes ORDER BY branch_id, class_name");
$all_classes_stmt->execute();
$all_classes_rows = $all_classes_stmt->fetchAll(PDO::FETCH_ASSOC);
$all_classes_rows = sort_rows_by_class($all_classes_rows);
foreach ($all_classes_rows as $row) {
    $branch_classes_map[(string)$row['branch_id']][] = $row['class_name'];
}

// branch_class_types still used for display decisions
$branch_class_types = [];
foreach ($all_classes_rows as $row) {
    $cn = strtolower(trim($row['class_name']));
    $bid = $row['branch_id'];
    if (!isset($branch_class_types[$bid])) $branch_class_types[$bid] = ['nursery'=>false,'primary'=>false];
    if (strpos($cn,'kinder')!==false||strpos($cn,'nursery')!==false) $branch_class_types[$bid]['nursery']=true;
    if (strpos($cn,'primary')!==false) $branch_class_types[$bid]['primary']=true;
}

function fee_amount($fee_rates, $branch_id, $fee_key, $column) {
    return (float)($fee_rates[$branch_id][$fee_key][$column] ?? 0);
}

function get_branch_fee_columns($branch_id, $branch_class_types) {
    $types = $branch_class_types[$branch_id] ?? ['nursery'=>true,'primary'=>true];
    $cols = [];
    if ($types['nursery']) {
        $cols[] = ['key'=>'nursery_day',     'label'=>'Nursery Day'];
        $cols[] = ['key'=>'nursery_boarding', 'label'=>'Nursery Boarding'];
    }
    if ($types['primary']) {
        $cols[] = ['key'=>'p1_p5_day',        'label'=>'P1â€“P5 Day'];
        $cols[] = ['key'=>'p1_p5_boarding',   'label'=>'P1â€“P5 Boarding'];
        $cols[] = ['key'=>'p6_p7_day',        'label'=>'P6â€“P7 Day'];
        $cols[] = ['key'=>'p6_p7_boarding',   'label'=>'P6â€“P7 Boarding'];
    }
    return $cols;
}

// Money accumulated as fees from all student payments â€” respects term/year/branch filters
$fee_where_clauses = ["fr.transaction_type = 'fee_payment'"];
$fee_params = [];
if (!empty($filter_branch)) {
    $fee_where_clauses[] = "s.branch_id = :fbranch";
    $fee_params[':fbranch'] = $filter_branch;
}
if (!empty($filter_term)) {
    $fee_where_clauses[] = "(fr.term = :fterm OR fr.term IS NULL OR fr.term = '')";
    $fee_params[':fterm'] = $filter_term;
}
if (!empty($filter_year)) {
    $fee_where_clauses[] = "(fr.academic_year = :fyear OR fr.academic_year IS NULL OR fr.academic_year = '')";
    $fee_params[':fyear'] = $filter_year;
}
$fee_collected_query = "SELECT COALESCE(SUM(fr.amount), 0) as total
                        FROM financial_records fr
                        INNER JOIN students s ON fr.student_id = s.id
                        WHERE " . implode(' AND ', $fee_where_clauses);
$fee_collected_stmt = $db->prepare($fee_collected_query);
$fee_collected_stmt->execute($fee_params);
$total_fee_collected = (float) $fee_collected_stmt->fetch(PDO::FETCH_ASSOC)['total'];

// â”€â”€ Load per-student discounts for fee calculation â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$discounts_stmt = $db->prepare("SELECT * FROM student_fee_discounts WHERE is_active = 1 ORDER BY student_id, fee_key");
$discounts_stmt->execute();
$all_student_discounts = []; // [student_id] => [rows...]
foreach ($discounts_stmt->fetchAll(PDO::FETCH_ASSOC) as $d) {
    $all_student_discounts[$d['student_id']][] = $d;
}

$student_columns_stmt = $db->prepare("SHOW COLUMNS FROM students");
$student_columns_stmt->execute();
$student_columns = array_column($student_columns_stmt->fetchAll(PDO::FETCH_ASSOC), 'Field');
$optional_student_columns = array_values(array_intersect(['student_type', 'place_of_residence', 'additional_details', 'section'], $student_columns));
$optional_student_select = '';
foreach ($optional_student_columns as $column) {
    $optional_student_select .= ", s.$column";
}

$student_fee_query = "SELECT s.id, s.branch_id, s.class, b.name as branch_name $optional_student_select
                      FROM students s
                      INNER JOIN branches b ON s.branch_id = b.id
                      WHERE s.is_active = 1";
$student_fee_stmt = $db->prepare($student_fee_query);
$student_fee_stmt->execute();
$students_for_fee_expectations = $student_fee_stmt->fetchAll(PDO::FETCH_ASSOC);

function normalize_fee_text($value) {
    return strtolower(trim((string) $value));
}

function is_boarding_student($student) {
    if (($student['student_type'] ?? '') === 'boarding') {
        return true;
    }
    if (($student['student_type'] ?? '') === 'day') {
        return false;
    }

    $text = normalize_fee_text(($student['place_of_residence'] ?? '') . ' ' . ($student['additional_details'] ?? '') . ' ' . ($student['section'] ?? ''));
    return strpos($text, 'boarding') !== false || strpos($text, 'boarder') !== false || strpos($text, 'hostel') !== false;
}

function get_primary_class_level($class) {
    $class = normalize_fee_text($class);
    $normalized = preg_replace('/[^a-z0-9]+/', ' ', $class);
    $normalized = trim(preg_replace('/\s+/', ' ', $normalized));

    $levels = [
        1 => ['primary one', 'primary 1', 'p 1', 'p1'],
        2 => ['primary two', 'primary 2', 'p 2', 'p2'],
        3 => ['primary three', 'primary 3', 'p 3', 'p3'],
        4 => ['primary four', 'primary 4', 'p 4', 'p4'],
        5 => ['primary five', 'primary 5', 'p 5', 'p5'],
        6 => ['primary six', 'primary 6', 'p 6', 'p6'],
        7 => ['primary seven', 'primary 7', 'p 7', 'p7'],
    ];

    foreach ($levels as $level => $names) {
        if (in_array($normalized, $names, true)) {
            return $level;
        }
    }

    return null;
}

function get_student_term_fee($student) {
    global $class_rates, $fee_rates, $fee_requirement_defaults, $all_student_discounts, $filter_term, $filter_year;

    $branch_id   = $student['branch_id'];
    $class_name  = $student['class'] ?? '';
    $is_boarding = is_boarding_student($student);
    $col         = $is_boarding ? 'boarding_rate' : 'day_rate';
    $fee_cols    = ['school_fees','development','library','medical','pocket_money'];

    // Per-fee-item base amounts
    $base_by_key = [];
    $rates = $class_rates[$branch_id][$class_name] ?? null;
    if ($rates) {
        foreach ($fee_cols as $k) {
            $base_by_key[$k] = (float)($rates[$k][$col] ?? 0);
        }
    } else {
        // Fallback to legacy grouped rates
        $class         = normalize_fee_text($class_name);
        $primary_level = get_primary_class_level($class);
        $lr            = $fee_rates[$branch_id] ?? [];
        $nursery_classes = ['kinder one','kinder two','kinder three','nursery one','nursery two','nursery three'];
        if (in_array($class, $nursery_classes, true)) {
            $lcol = $is_boarding ? 'nursery_boarding' : 'nursery_day';
        } elseif ($primary_level !== null && $primary_level >= 6) {
            $lcol = $is_boarding ? 'p6_p7_boarding' : 'p6_p7_day';
        } elseif ($primary_level !== null) {
            $lcol = $is_boarding ? 'p1_p5_boarding' : 'p1_p5_day';
        } else {
            return 0;
        }
        foreach ($fee_cols as $k) {
            $base_by_key[$k] = (float)($lr[$k][$lcol] ?? 0);
        }
    }

    // Apply per-item and total discounts
    $discounts = $all_student_discounts[$student['id']] ?? [];
    // Filter to applicable discounts for this term/year
    $applicable = array_filter($discounts, function($d) use ($filter_term, $filter_year) {
        if ($d['scope'] === 'ongoing') return true;
        return (!$d['term'] || $d['term'] === $filter_term)
            && (!$d['academic_year'] || $d['academic_year'] === $filter_year);
    });

    $total = 0;
    foreach ($fee_cols as $k) {
        $base = $base_by_key[$k];
        // Per-item discount
        foreach ($applicable as $d) {
            if ($d['fee_key'] !== $k && $d['fee_key'] !== 'total') continue;
            if ($d['discount_type'] === 'percentage') {
                $base -= $base * ((float)$d['discount_value'] / 100);
            } else {
                $base -= (float)$d['discount_value'];
            }
        }
        $total += max(0, $base);
    }
    return $total;
}

function get_student_registration_fee($student) {
    global $class_rates, $fee_rates, $all_student_discounts, $filter_term, $filter_year;

    $branch_id   = $student['branch_id'];
    $class_name  = $student['class'] ?? '';
    $is_boarding = is_boarding_student($student);
    $col         = $is_boarding ? 'boarding_rate' : 'day_rate';

    $rates = $class_rates[$branch_id][$class_name] ?? null;
    if ($rates) {
        $base = (float)($rates['registration'][$col] ?? 0);
    } else {
        $class         = normalize_fee_text($class_name);
        $primary_level = get_primary_class_level($class);
        $lr            = $fee_rates[$branch_id] ?? [];
        $nursery_classes = ['kinder one','kinder two','kinder three','nursery one','nursery two','nursery three'];
        if (in_array($class, $nursery_classes, true)) {
            $lcol = $is_boarding ? 'nursery_boarding' : 'nursery_day';
        } elseif ($primary_level !== null && $primary_level >= 6) {
            $lcol = $is_boarding ? 'p6_p7_boarding' : 'p6_p7_day';
        } elseif ($primary_level !== null) {
            $lcol = $is_boarding ? 'p1_p5_boarding' : 'p1_p5_day';
        } else {
            return 0;
        }
        $base = (float)($lr['registration'][$lcol] ?? 0);
    }

    // Apply registration-specific discounts
    $discounts = $all_student_discounts[$student['id']] ?? [];
    foreach ($discounts as $d) {
        if ($d['fee_key'] !== 'registration' && $d['fee_key'] !== 'total') continue;
        if ($d['scope'] === 'term') {
            if (($d['term'] && $d['term'] !== $filter_term) ||
                ($d['academic_year'] && $d['academic_year'] !== $filter_year)) continue;
        }
        if ($d['discount_type'] === 'percentage') {
            $base -= $base * ((float)$d['discount_value'] / 100);
        } else {
            $base -= (float)$d['discount_value'];
        }
    }
    return max(0, $base);
}

$expected_term_fees = 0;
$registration_fees = 0;
$branch_expected_totals = [];
$branch_registration_totals = [];
// Separate all-branches totals used by the print report (never filtered by branch).
$all_branch_expected_totals = [];
$all_branch_registration_totals = [];
foreach ($students_for_fee_expectations as $student) {
    $student_expected_fee = get_student_term_fee($student);
    $student_registration_fee = get_student_registration_fee($student);

    $branch_id = $student['branch_id'];
    // Always accumulate into the all-branches arrays for the print report.
    $all_branch_expected_totals[$branch_id] = ($all_branch_expected_totals[$branch_id] ?? 0) + $student_expected_fee;
    $all_branch_registration_totals[$branch_id] = ($all_branch_registration_totals[$branch_id] ?? 0) + $student_registration_fee;

    // Only accumulate into the page-display arrays when branch filter matches.
    if ($filter_branch !== '' && (string) $branch_id !== (string) $filter_branch) {
        continue;
    }
    $expected_term_fees += $student_expected_fee;
    $registration_fees += $student_registration_fee;
    $branch_expected_totals[$branch_id] = ($branch_expected_totals[$branch_id] ?? 0) + $student_expected_fee;
    $branch_registration_totals[$branch_id] = ($branch_registration_totals[$branch_id] ?? 0) + $student_registration_fee;
}

$balance_expected = $expected_term_fees - $total_fee_collected;

// Branch-wise summary for student payment totals.
$branch_summary_query = "SELECT b.id, b.name,
                         COUNT(DISTINCT s.id) as active_students,
                         (
                            SELECT COALESCE(SUM(fr.amount), 0)
                            FROM financial_records fr
                            INNER JOIN students ps ON fr.student_id = ps.id
                            WHERE ps.branch_id = b.id
                            AND fr.transaction_type = 'fee_payment'
                         ) as fee_collected
                         FROM branches b
                         LEFT JOIN students s ON b.id = s.branch_id AND s.is_active = 1
                         WHERE (:selected_branch_empty = '' OR b.id = :selected_branch_id)
                         GROUP BY b.id, b.name
                         ORDER BY b.name";
$branch_summary_stmt = $db->prepare($branch_summary_query);
$branch_summary_stmt->bindValue(':selected_branch_empty', $filter_branch);
$branch_summary_stmt->bindValue(':selected_branch_id', $filter_branch);
$branch_summary_stmt->execute();
$branch_summaries = $branch_summary_stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($branch_summaries as &$summary) {
    $branch_id = $summary['id'];
    $summary['expected_term_fees'] = $branch_expected_totals[$branch_id] ?? 0;
    $summary['registration_fees'] = $branch_registration_totals[$branch_id] ?? 0;
}
unset($summary);

$fee_structure_query = "SELECT fs.*, b.name as branch_name
                        FROM fee_structure fs
                        LEFT JOIN branches b ON fs.branch_id = b.id
                        WHERE fs.is_active = 1
                        ORDER BY b.name, fs.class, fs.fee_type";
$fee_structure_stmt = $db->prepare($fee_structure_query);
$fee_structure_stmt->execute();
$fee_structure_rows = $fee_structure_stmt->fetchAll(PDO::FETCH_ASSOC);

$paid_students_query = "SELECT s.id, s.admission_number, s.full_name, s.class, s.student_type,
                               s.branch_id, b.name as branch_name,
                               COALESCE(SUM(fr.amount), 0) as paid_amount
                        FROM students s
                        INNER JOIN branches b ON s.branch_id = b.id
                        INNER JOIN financial_records fr ON fr.student_id = s.id
                            AND fr.transaction_type = 'fee_payment'
                        WHERE s.is_active = 1
                        GROUP BY s.id, s.admission_number, s.full_name, s.class, s.student_type, s.branch_id, b.name
                        HAVING paid_amount > 0
                        ORDER BY b.name, s.full_name";
$paid_students_stmt = $db->prepare($paid_students_query);
$paid_students_stmt->execute();
$paid_student_rows = $paid_students_stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($paid_student_rows as &$student) {
    $student['expected_fee'] = get_student_term_fee($student);
    $student['balance'] = $student['expected_fee'] - (float) $student['paid_amount'];
}
unset($student);

// Fetch unfiltered all-branches summary for the print report so the modal's
// own branch selector can filter client-side regardless of the page filter.
$report_summary_query = "SELECT b.id, b.name,
                         COUNT(DISTINCT s.id) as active_students,
                         (
                            SELECT COALESCE(SUM(fr.amount), 0)
                            FROM financial_records fr
                            INNER JOIN students ps ON fr.student_id = ps.id
                            WHERE ps.branch_id = b.id
                            AND fr.transaction_type = 'fee_payment'
                         ) as fee_collected
                         FROM branches b
                         LEFT JOIN students s ON b.id = s.branch_id AND s.is_active = 1
                         GROUP BY b.id, b.name
                         ORDER BY b.name";
$report_summary_stmt = $db->prepare($report_summary_query);
$report_summary_stmt->execute();
$report_summaries = $report_summary_stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($report_summaries as &$rs) {
    $rs['expected_term_fees'] = $all_branch_expected_totals[$rs['id']] ?? 0;
    $rs['registration_fees'] = $all_branch_registration_totals[$rs['id']] ?? 0;
}
unset($rs);

// Fetch all paid students unfiltered by branch OR term/year for the print report.
// The report shows total payments ever made per student vs expected term fee.
$report_paid_query = "SELECT s.id, s.admission_number, s.full_name, s.class, s.student_type,
                             s.branch_id, b.name as branch_name,
                             COALESCE(SUM(fr.amount), 0) as paid_amount
                      FROM students s
                      INNER JOIN branches b ON s.branch_id = b.id
                      INNER JOIN financial_records fr ON fr.student_id = s.id
                          AND fr.transaction_type = 'fee_payment'
                      WHERE s.is_active = 1
                      GROUP BY s.id, s.admission_number, s.full_name, s.class, s.student_type, s.branch_id, b.name
                      HAVING paid_amount > 0
                      ORDER BY b.name, s.full_name";
$report_paid_stmt = $db->prepare($report_paid_query);
$report_paid_stmt->execute();
$report_paid_rows = $report_paid_stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($report_paid_rows as &$rp) {
    $rp['expected_fee'] = get_student_term_fee($rp);
    $rp['balance'] = $rp['expected_fee'] - (float) $rp['paid_amount'];
}
unset($rp);

// Build branch â†’ classes map from the classes table (authoritative, includes empty classes).
$branch_classes_map = [];
$classes_table_stmt = $db->prepare("SELECT branch_id, class_name FROM classes ORDER BY branch_id, class_name");
$classes_table_stmt->execute();
foreach (sort_rows_by_class($classes_table_stmt->fetchAll(PDO::FETCH_ASSOC)) as $row) {
    $branch_classes_map[(string) $row['branch_id']][] = $row['class_name'];
}

// All active students with expected fees for the class-level finance summary report.
$all_students_report = [];
foreach ($students_for_fee_expectations as $s) {
    $all_students_report[] = [
        'branch_id'    => $s['branch_id'],
        'branch_name'  => $s['branch_name'],
        'class'        => $s['class'] ?? '',
        'expected_fee' => get_student_term_fee($s),
    ];
}

// Build branchClassFees for the print report â€” per class, per branch, day+boarding
$branch_class_fees_for_report = [];
foreach ($branches as $branch) {
    $bid = $branch['id'];
    $bclasses = $branch_classes_map[(string)$bid] ?? [];
    $class_fee_rows = [];
    foreach ($bclasses as $cls) {
        $fee_cols_term = ['school_fees','development','library','medical','pocket_money'];
        $day_total = 0; $boarding_total = 0;
        $items = [];
        foreach ($fee_requirement_defaults as $fee_key => $def) {
            $r  = $class_rates[$bid][$cls][$fee_key] ?? null;
            $dr = $r ? (float)$r['day_rate']      : get_default_class_rate($cls,$fee_key,'day',$fee_requirement_defaults);
            $br = $r ? (float)$r['boarding_rate'] : get_default_class_rate($cls,$fee_key,'boarding',$fee_requirement_defaults);
            $items[] = ['key'=>$fee_key,'name'=>$def['name'],'frequency'=>$def['frequency'],'day'=>$dr,'boarding'=>$br];
            if (in_array($fee_key,$fee_cols_term)) { $day_total+=$dr; $boarding_total+=$br; }
        }
        $reg_r   = $class_rates[$bid][$cls]['registration'] ?? null;
        $reg_day = $reg_r ? (float)$reg_r['day_rate']      : get_default_class_rate($cls,'registration','day',$fee_requirement_defaults);
        $reg_brd = $reg_r ? (float)$reg_r['boarding_rate'] : get_default_class_rate($cls,'registration','boarding',$fee_requirement_defaults);
        $class_fee_rows[] = ['class_name'=>$cls,'items'=>$items,'day_total'=>$day_total,'boarding_total'=>$boarding_total,'reg_day'=>$reg_day,'reg_boarding'=>$reg_brd];
    }
    $branch_class_fees_for_report[] = ['branch_id'=>$bid,'branch_name'=>$branch['name'],'classes'=>$class_fee_rows];
}

$finance_report_data = [
    'appName' => APP_NAME,
    'term' => $filter_term,
    'academicYear' => $filter_year,
    'generatedAt' => date('M d, Y h:i A'),
    'branches' => $branches,
    'summary' => $report_summaries,
    'feeStructure' => $fee_structure_rows,
    'paidStudents' => $report_paid_rows,
    'allStudents' => $all_students_report,
    'feeRequirements' => $fee_requirements,
    'branchClasses' => $branch_classes_map,
    'branchClassFees' => $branch_class_fees_for_report,
    'branchFeeRequirements' => array_map(fn($bid) => [
        'branch_id'   => $bid,
        'branch_name' => array_values(array_filter($branches, fn($b) => $b['id'] == $bid))[0]['name'] ?? '',
        'has_nursery' => $branch_class_types[$bid]['nursery'] ?? false,
        'has_primary' => $branch_class_types[$bid]['primary'] ?? false,
        'fees'        => array_values($branch_fee_requirements[$bid] ?? []),
    ], array_keys($branch_fee_requirements)),
];

// Per-branch, per-class fee display for view modals
// Build: $display_class_rates[branch_id] = [ [class_name, fee_items[], day_total, boarding_total], ... ]
$display_class_rates = [];
foreach ($branches as $branch) {
    $bid = $branch['id'];
    $classes = $branch_classes_map[(string)$bid] ?? [];
    $branch_display = [];
    foreach ($classes as $cls) {
        $fee_cols_term = ['school_fees','development','library','medical','pocket_money'];
        $day_total = 0; $boarding_total = 0;
        $items = [];
        foreach ($fee_requirement_defaults as $fee_key => $def) {
            $r = $class_rates[$bid][$cls][$fee_key] ?? null;
            $dr = $r ? (float)$r['day_rate']      : get_default_class_rate($cls, $fee_key, 'day', $fee_requirement_defaults);
            $br = $r ? (float)$r['boarding_rate'] : get_default_class_rate($cls, $fee_key, 'boarding', $fee_requirement_defaults);
            $items[] = ['key'=>$fee_key,'name'=>$def['name'],'frequency'=>$def['frequency'],'day'=>$dr,'boarding'=>$br];
            if (in_array($fee_key, $fee_cols_term)) { $day_total += $dr; $boarding_total += $br; }
        }
        $reg_r = $class_rates[$bid][$cls]['registration'] ?? null;
        $reg_day = $reg_r ? (float)$reg_r['day_rate'] : get_default_class_rate($cls,'registration','day',$fee_requirement_defaults);
        $reg_brd = $reg_r ? (float)$reg_r['boarding_rate'] : get_default_class_rate($cls,'registration','boarding',$fee_requirement_defaults);
        $branch_display[] = [
            'class_name'      => $cls,
            'items'           => $items,
            'day_total'       => $day_total,
            'boarding_total'  => $boarding_total,
            'reg_day'         => $reg_day,
            'reg_boarding'    => $reg_brd,
        ];
    }
    $display_class_rates[$bid] = $branch_display;
}

// Legacy vars still used by payments.php compatibility and report data
$ref_branch_id = !empty($filter_branch) ? (int)$filter_branch : (!empty($branches) ? $branches[0]['id'] : 0);
$ref_rates     = $fee_rates[$ref_branch_id] ?? (!empty($branches) ? ($fee_rates[$branches[0]['id']] ?? []) : []);
$nursery_fee_items = [];
$primary_fee_items = [];
foreach ($fee_requirement_defaults as $fee_key => $defaults) {
    $row = $ref_rates[$fee_key] ?? $defaults;
    $nursery_fee_items[] = ['key'=>$fee_key,'name'=>$row['fee_name']??$defaults['name'],'day'=>(float)($row['nursery_day']??0),'boarding'=>(float)($row['nursery_boarding']??0),'frequency'=>$row['frequency']??$defaults['frequency']];
    $primary_fee_items[] = ['key'=>$fee_key,'name'=>$row['fee_name']??$defaults['name'],'p1_p5_day'=>(float)($row['p1_p5_day']??0),'p1_p5_boarding'=>(float)($row['p1_p5_boarding']??0),'p6_p7_day'=>(float)($row['p6_p7_day']??0),'p6_p7_boarding'=>(float)($row['p6_p7_boarding']??0),'frequency'=>$row['frequency']??$defaults['frequency']];
}
$fee_cols_legacy = ['school_fees','development','library','medical','pocket_money'];
$nursery_day_term_total            = array_sum(array_map(fn($k)=>(float)($ref_rates[$k]['nursery_day']??0),$fee_cols_legacy));
$nursery_boarding_term_total       = array_sum(array_map(fn($k)=>(float)($ref_rates[$k]['nursery_boarding']??0),$fee_cols_legacy));
$nursery_registration_fee          = (float)($ref_rates['registration']['nursery_day']??0);
$primary_p1_p5_day_term_total      = array_sum(array_map(fn($k)=>(float)($ref_rates[$k]['p1_p5_day']??0),$fee_cols_legacy));
$primary_p1_p5_boarding_term_total = array_sum(array_map(fn($k)=>(float)($ref_rates[$k]['p1_p5_boarding']??0),$fee_cols_legacy));
$primary_p6_p7_day_term_total      = array_sum(array_map(fn($k)=>(float)($ref_rates[$k]['p6_p7_day']??0),$fee_cols_legacy));
$primary_p6_p7_boarding_term_total = array_sum(array_map(fn($k)=>(float)($ref_rates[$k]['p6_p7_boarding']??0),$fee_cols_legacy));
$primary_registration_fee          = (float)($ref_rates['registration']['p1_p5_day']??0);
$nursery_fee_scope = 'Applies to Kinder Craze Campus and Nursery classes in Paradise Campus.';
$primary_fee_scope = 'Applies to Primary classes in all branches.';

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Financial Management - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: 250px;
            background-color: #343a40;
            padding-top: 0;
            z-index: 1000;
            overflow-y: auto;
        }
        .sidebar-brand {
            display: flex; flex-direction: column; align-items: center;
            padding: 18px 12px 14px;
            background: linear-gradient(160deg, #0d1b4b, #1a3a8f);
            border-bottom: 3px solid #f0c040; text-decoration: none;
        }
        .sidebar-brand img { width:72px;height:72px;object-fit:contain;mix-blend-mode:lighten;margin-bottom:8px; }
        .sidebar-brand .school-name { color:#fff;font-size:.78rem;font-weight:700;text-align:center;letter-spacing:.5px;line-height:1.3; }
        .sidebar-brand .school-motto { color:#f0c040;font-size:.65rem;font-style:italic;text-align:center;margin-top:3px; }
        .sidebar .nav-link {
            color: #fff;
            padding: 12px 20px;
            border-radius: 0;
            transition: all 0.3s;
        }
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background-color: #007bff;
            color: #fff;
        }
        .sidebar .nav-link i {
            width: 20px;
            margin-right: 10px;
        }
        .main-content {
            margin-left: 250px;
            padding: 76px 20px 20px 20px;
            min-height: 100vh;
        }
        .navbar-custom {
            background-color: #007bff !important;
            position: fixed;
            top: 0;
            left: 250px;
            right: 0;
            z-index: 999;
        }
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .main-content {
                margin-left: 0;
            }
            .navbar-custom {
                left: 0;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <nav class="sidebar">
        <a class="sidebar-brand" href="dashboard_director.php">
            <img src="assets/images/logo.jpeg" alt="School Logo">
            <span class="school-name">Sara and Joy Schools</span>
            <span class="school-motto">"The Future Is Bright"</span>
        </a>
        <div class="nav flex-column pt-2">
            <a class="nav-link" href="dashboard_director.php">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
            <a class="nav-link" href="users.php">
                <i class="fas fa-users"></i> Users
            </a>
            <a class="nav-link" href="branches.php">
                <i class="fas fa-building"></i> Branches
            </a>
            <a class="nav-link" href="students_director.php">
                <i class="fas fa-graduation-cap"></i> Students
            </a>
            <a class="nav-link active" href="finances_director.php">
                <i class="fas fa-money-bill-wave"></i> Finances
            </a>
            <a class="nav-link ms-3" href="student_discounts.php" style="font-size:.9rem;">
                <i class="fas fa-tags fa-sm"></i> Discounts
            </a>
            <a class="nav-link" href="payments.php">
                <i class="fas fa-receipt"></i> Payments
            </a>
            <a class="nav-link" href="budget.php">
                <i class="fas fa-chart-pie"></i> Budget
            </a>
            <a class="nav-link" href="academic_director.php">
                <i class="fas fa-chart-line"></i> Academic
            </a>
            <div class="mt-auto">
                <a class="nav-link text-danger" href="logout.php">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
    </nav>

    <!-- Top Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
        <div class="container-fluid">
            <button class="btn btn-outline-light d-lg-none me-2 mobile-menu-btn" type="button" onclick="toggleMobileSidebar()" aria-label="Open navigation"><i class="fas fa-bars"></i></button>
            <span class="navbar-brand mb-0 h1">Financial Management</span>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text text-white">
                    <i class="fas fa-user"></i> <?php echo $_SESSION['full_name']; ?>
                </span>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <div class="container-fluid">
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                <h2>Financial Overview</h2>
                <div class="d-flex flex-wrap gap-2">
                    <button class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#printReportModal_finances">
                        <i class="fas fa-file-alt"></i> Period Report
                    </button>
                    <button class="btn btn-dark" data-bs-toggle="modal" data-bs-target="#printFinanceReportModal">
                        <i class="fas fa-print"></i> Print Reports
                    </button>
                    <button class="btn btn-info" data-bs-toggle="modal" data-bs-target="#studentStatementModal">
                        <i class="fas fa-file-invoice"></i> Student Statement
                    </button>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#nurseryFeesModal">
                        <i class="fas fa-list-check"></i> Fee Requirements
                    </button>
                    <button class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#editFeeRequirementsModal">
                        <i class="fas fa-edit"></i> Edit Fees
                    </button>
                    <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addFeeModal">
                        <i class="fas fa-plus"></i> Add Fee Structure
                    </button>
                    <a href="term_reset.php" class="btn btn-danger">
                        <i class="fas fa-rotate-left"></i> New Term Reset
                    </a>
                </div>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php echo $message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="alert alert-info">
                Expected totals are calculated from active students using the Kinder/Nursery and Primary fee requirements. The student registration form's Day Scholar or Boarding Student choice determines which fee rate is used.
            </div>

            <!-- Term Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-4">
                            <label for="branch_filter" class="form-label">Branch</label>
                            <select class="form-control" id="branch_filter" name="branch_filter">
                                <option value="">All Branches</option>
                                <?php foreach ($branches as $branch): ?>
                                    <option value="<?php echo $branch['id']; ?>" <?php echo ($filter_branch == $branch['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($branch['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="term_filter" class="form-label">Term</label>
                            <select class="form-control" id="term_filter" name="term_filter">
                                <option value="First Term" <?php echo ($filter_term == 'First Term') ? 'selected' : ''; ?>>First Term</option>
                                <option value="Second Term" <?php echo ($filter_term == 'Second Term') ? 'selected' : ''; ?>>Second Term</option>
                                <option value="Third Term" <?php echo ($filter_term == 'Third Term') ? 'selected' : ''; ?>>Third Term</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="academic_year_filter" class="form-label">Academic Year</label>
                            <input type="text" class="form-control" id="academic_year_filter" name="academic_year_filter" value="<?php echo htmlspecialchars($filter_year); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">&nbsp;</label>
                            <div>
                                <a href="finances_director.php" class="btn btn-outline-secondary">Clear</a>
                                <button type="submit" class="btn btn-primary">Apply</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Summary Cards -->
            <div class="row mb-4">
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card bg-success text-white">
                        <div class="card-body">
                            <div class="d-flex justify-content-between">
                                <div>
                                    <h4 class="card-title">Fees Collected</h4>
                                    <h2><?php echo format_currency($total_fee_collected); ?></h2>
                                </div>
                                <div class="align-self-center">
                                    <i class="fas fa-money-bill-wave fa-3x opacity-75"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card bg-primary text-white">
                        <div class="card-body">
                            <div class="d-flex justify-content-between">
                                <div>
                                    <h4 class="card-title">Expected This Term</h4>
                                    <h2><?php echo format_currency($expected_term_fees); ?></h2>
                                </div>
                                <div class="align-self-center">
                                    <i class="fas fa-file-invoice-dollar fa-3x opacity-75"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card bg-warning text-dark">
                        <div class="card-body">
                            <div class="d-flex justify-content-between">
                                <div>
                                    <h4 class="card-title">Balance Expected</h4>
                                    <h2><?php echo format_currency($balance_expected); ?></h2>
                                </div>
                                <div class="align-self-center">
                                    <i class="fas fa-scale-balanced fa-3x opacity-75"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card bg-info text-white">
                        <div class="card-body">
                            <div class="d-flex justify-content-between">
                                <div>
                                    <h4 class="card-title">Registration Fees</h4>
                                    <h2><?php echo format_currency($registration_fees); ?></h2>
                                </div>
                                <div class="align-self-center">
                                    <i class="fas fa-id-card fa-3x opacity-75"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Branch-wise Summary -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Branch Fee Summary</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped">
                                    <thead>
                                        <tr>
                                            <th>Branch</th>
                                            <th>Active Students</th>
                                            <th>Fees Collected</th>
                                            <th>Expected This Term</th>
                                            <th>Balance Expected</th>
                                            <th>Registration Fees</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($branch_summaries as $summary): ?>
                                            <?php $branch_balance = $summary['expected_term_fees'] - $summary['fee_collected']; ?>
                                            <tr>
                                                <td><strong><?php echo htmlspecialchars($summary['name']); ?></strong></td>
                                                <td>
                                                    <span class="badge bg-secondary"><?php echo number_format($summary['active_students']); ?></span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-success"><?php echo format_currency($summary['fee_collected']); ?></span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-primary"><?php echo format_currency($summary['expected_term_fees']); ?></span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-warning text-dark"><?php echo format_currency($branch_balance); ?></span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-info"><?php echo format_currency($summary['registration_fees']); ?></span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

    <!-- â”€â”€ Old Data Panel â”€â”€ -->
    <?php $panel_type = 'finances'; include 'old_data_panel.php'; ?>

        </div><!-- /container-fluid -->
    </div><!-- /main-content -->

    <!-- Student Financial Statement Modal -->
    <div class="modal fade" id="studentStatementModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-file-invoice"></i> Student Financial Statement</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">

                    <!-- Step 1: Search -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Branch</label>
                            <select class="form-control" id="stmt_branch" onchange="stmtLoadStudents()">
                                <option value="">All Branches</option>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?php echo $b['id']; ?>"><?php echo htmlspecialchars($b['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Search Student (name or admission number)</label>
                            <input type="text" class="form-control" id="stmt_search"
                                   placeholder="Type to search..." oninput="stmtFilterStudents()">
                        </div>
                    </div>

                    <!-- Student dropdown -->
                    <div class="mb-3" id="stmt_student_row" style="display:none;">
                        <label class="form-label">Select Student</label>
                        <select class="form-control" id="stmt_student_id" onchange="stmtSelectStudent()">
                            <option value="">-- Select a student --</option>
                        </select>
                    </div>

                    <!-- Student details card -->
                    <div id="stmt_details_card" style="display:none;" class="card border-primary mb-3">
                        <div class="card-header bg-primary text-white py-2">
                            <strong id="stmt_student_name"></strong>
                        </div>
                        <div class="card-body py-2">
                            <div class="row">
                                <div class="col-md-4"><small class="text-muted">Admission No.</small><br><strong id="stmt_admission"></strong></div>
                                <div class="col-md-4"><small class="text-muted">Class</small><br><strong id="stmt_class"></strong></div>
                                <div class="col-md-4"><small class="text-muted">Branch</small><br><strong id="stmt_branch_name"></strong></div>
                            </div>
                            <div class="row mt-2">
                                <div class="col-md-4"><small class="text-muted">Type</small><br><strong id="stmt_type"></strong></div>
                                <div class="col-md-4"><small class="text-muted">Parent</small><br><strong id="stmt_parent"></strong></div>
                                <div class="col-md-4"><small class="text-muted">Parent Phone</small><br><strong id="stmt_phone"></strong></div>
                            </div>
                        </div>
                    </div>

                    <!-- Date range -->
                    <div id="stmt_date_row" style="display:none;" class="row g-3 mb-2">
                        <div class="col-md-5">
                            <label class="form-label">From Date <small class="text-muted">(optional)</small></label>
                            <input type="date" class="form-control" id="stmt_date_from">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">To Date <small class="text-muted">(optional)</small></label>
                            <input type="date" class="form-control" id="stmt_date_to">
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button class="btn btn-outline-secondary w-100" onclick="stmtClearDates()">Clear</button>
                        </div>
                    </div>

                    <!-- Transaction preview -->
                    <div id="stmt_preview" style="display:none;" class="mt-3">
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered" id="stmt_table">
                                <thead class="table-dark">
                                    <tr>
                                        <th>#</th>
                                        <th>Date</th>
                                        <th>Type</th>
                                        <th>Description</th>
                                        <th>Term</th>
                                        <th>Method</th>
                                        <th class="text-end">Amount (UGX)</th>
                                        <th class="text-end">Balance (UGX)</th>
                                    </tr>
                                </thead>
                                <tbody id="stmt_tbody"></tbody>
                                <tfoot id="stmt_tfoot"></tfoot>
                            </table>
                        </div>
                        <div id="stmt_no_records" class="text-center text-muted py-3" style="display:none;">
                            No transactions found for the selected date range.
                        </div>
                    </div>

                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="stmt_print_btn" style="display:none;" onclick="stmtPrint()">
                        <i class="fas fa-print"></i> Print Statement
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Print Finance Reports Modal -->
    <div class="modal fade" id="printFinanceReportModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Print Finance Reports</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="finance_report_type" class="form-label">Report Type</label>
                                <select class="form-control" id="finance_report_type">
                                    <option value="branch_summary">Finance Report</option>
                                    <option value="fee_structure">School Fees Structure</option>
                                    <option value="paid_students">Students Paid and Balances</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="finance_report_branch" class="form-label">Branch</label>
                                <select class="form-control" id="finance_report_branch" onchange="updateReportClassDropdown()">
                                    <option value="">All Branches</option>
                                    <?php foreach ($branches as $branch): ?>
                                        <option value="<?php echo $branch['id']; ?>">
                                            <?php echo htmlspecialchars($branch['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="row" id="report_class_row" style="display:none;">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="finance_report_class" class="form-label">Class <small class="text-muted">(optional)</small></label>
                                <select class="form-control" id="finance_report_class">
                                    <option value="">All Classes</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="alert alert-info mb-0">
                        Reports use the selected term and academic year currently shown on this page:
                        <strong><?php echo htmlspecialchars($filter_term); ?></strong>,
                        <strong><?php echo htmlspecialchars($filter_year); ?></strong>.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-dark" onclick="printFinanceReport()">
                        <i class="fas fa-print"></i> Print Report
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Nursery Fee Requirements Modal -->
    <!-- Fee Requirements Modal (per-class view, branch tabs) -->
    <div class="modal fade" id="nurseryFeesModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-list-check me-2"></i>Fee Requirements by Class</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <ul class="nav nav-tabs mb-3" id="viewFeesTabs">
                        <?php foreach ($branches as $i => $branch): ?>
                            <li class="nav-item">
                                <button class="nav-link <?php echo $i===0?'active':''; ?>"
                                    data-bs-toggle="tab"
                                    data-bs-target="#vfee-pane-<?php echo $branch['id']; ?>"
                                    type="button"><?php echo htmlspecialchars($branch['name']); ?></button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="tab-content">
                        <?php foreach ($branches as $i => $branch):
                            $bid = $branch['id'];
                            $bclasses = $display_class_rates[$bid] ?? [];
                        ?>
                        <div class="tab-pane fade <?php echo $i===0?'show active':''; ?>" id="vfee-pane-<?php echo $bid; ?>">
                            <?php if (empty($bclasses)): ?>
                                <p class="text-muted">No classes found for this branch.</p>
                            <?php else: ?>
                                <?php foreach ($bclasses as $cls_data): ?>
                                <div class="mb-4">
                                    <h6 class="fw-bold text-primary border-bottom pb-1"><?php echo htmlspecialchars($cls_data['class_name']); ?></h6>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-striped align-middle mb-0">
                                            <thead class="table-dark">
                                                <tr><th>Fee Item</th><th>Day Scholar</th><th>Boarding</th><th>When Paid</th></tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($cls_data['items'] as $item): ?>
                                                <tr>
                                                    <td><strong><?php echo htmlspecialchars($item['name']); ?></strong></td>
                                                    <td><?php echo $item['day'] > 0 ? format_currency($item['day']) : '<span class="text-muted">N/A</span>'; ?></td>
                                                    <td><?php echo $item['boarding'] > 0 ? format_currency($item['boarding']) : '<span class="text-muted">N/A</span>'; ?></td>
                                                    <td><small><?php echo htmlspecialchars($item['frequency']); ?></small></td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                            <tfoot class="table-light fw-bold">
                                                <tr>
                                                    <td>Term Total</td>
                                                    <td><?php echo format_currency($cls_data['day_total']); ?></td>
                                                    <td><?php echo format_currency($cls_data['boarding_total']); ?></td>
                                                    <td><small>Excludes registration</small></td>
                                                </tr>
                                                <tr>
                                                    <td>First Term Total <small class="text-muted">(incl. registration)</small></td>
                                                    <td><?php echo format_currency($cls_data['day_total'] + $cls_data['reg_day']); ?></td>
                                                    <td><?php echo format_currency($cls_data['boarding_total'] + $cls_data['reg_boarding']); ?></td>
                                                    <td></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Primary Fee Requirements Modal â€” kept for backward compat, redirects to above -->
    <div class="modal fade" id="primaryFeesModal" tabindex="-1">
        <div class="modal-dialog"><div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Primary Fee Requirements</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center py-4">
                <i class="fas fa-info-circle fa-2x text-info mb-3 d-block"></i>
                <p>Fee requirements are now shown per individual class.<br>Click the button below to view all classes.</p>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#nurseryFeesModal" data-bs-dismiss="modal">
                    <i class="fas fa-list-check me-1"></i> View All Class Fees
                </button>
            </div>
        </div></div>
    </div>

    <!-- Edit Fee Requirements Modal (per-class, branch tabs) -->
    <div class="modal fade" id="editFeeRequirementsModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Edit Fee Requirements â€” Per Class</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="update_fee_requirements">
                    <div class="modal-body">
                        <p class="text-muted small mb-3">Set the <strong>Day Scholar</strong> and <strong>Boarding</strong> rates for each fee item per individual class. Changes apply immediately after saving.</p>

                        <ul class="nav nav-tabs mb-3" id="editFeesTabs" role="tablist">
                            <?php foreach ($branches as $i => $branch): ?>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link <?php echo $i===0?'active':''; ?>"
                                            id="fee-tab-<?php echo $branch['id']; ?>"
                                            data-bs-toggle="tab"
                                            data-bs-target="#fee-pane-<?php echo $branch['id']; ?>"
                                            type="button" role="tab">
                                        <?php echo htmlspecialchars($branch['name']); ?>
                                    </button>
                                </li>
                            <?php endforeach; ?>
                        </ul>

                        <div class="tab-content" id="editFeesTabContent">
                            <?php foreach ($branches as $i => $branch):
                                $bid     = $branch['id'];
                                $bclasses = $branch_classes_map[(string)$bid] ?? [];
                            ?>
                            <div class="tab-pane fade <?php echo $i===0?'show active':''; ?>"
                                 id="fee-pane-<?php echo $bid; ?>" role="tabpanel">
                                <?php if (empty($bclasses)): ?>
                                    <p class="text-muted">No classes configured for this branch.</p>
                                <?php else: ?>
                                    <?php foreach ($bclasses as $cls_name):
                                        $cls_fees = $class_rates[$bid][$cls_name] ?? [];
                                    ?>
                                    <div class="mb-4">
                                        <h6 class="fw-bold text-primary bg-light px-2 py-1 rounded">
                                            <i class="fas fa-chalkboard me-1"></i><?php echo htmlspecialchars($cls_name); ?>
                                        </h6>
                                        <div class="table-responsive">
                                            <table class="table table-sm table-bordered align-middle mb-0">
                                                <thead class="table-secondary">
                                                    <tr>
                                                        <th style="min-width:160px">Fee Item</th>
                                                        <th>Day Scholar (UGX)</th>
                                                        <th>Boarding (UGX)</th>
                                                        <th class="text-muted small">When Paid</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($fee_requirement_defaults as $fee_key => $def):
                                                        $r  = $cls_fees[$fee_key] ?? null;
                                                        $dr = $r ? (int)(float)$r['day_rate']      : (int)get_default_class_rate($cls_name,$fee_key,'day',$fee_requirement_defaults);
                                                        $br = $r ? (int)(float)$r['boarding_rate'] : (int)get_default_class_rate($cls_name,$fee_key,'boarding',$fee_requirement_defaults);
                                                    ?>
                                                    <tr>
                                                        <td>
                                                            <strong><?php echo htmlspecialchars($def['name']); ?></strong>
                                                        </td>
                                                        <td>
                                                            <input type="number"
                                                                   class="form-control form-control-sm"
                                                                   name="fees[<?php echo $bid; ?>][<?php echo htmlspecialchars($cls_name); ?>][<?php echo $fee_key; ?>][day_rate]"
                                                                   value="<?php echo $dr; ?>"
                                                                   min="0" step="1">
                                                        </td>
                                                        <td>
                                                            <input type="number"
                                                                   class="form-control form-control-sm"
                                                                   name="fees[<?php echo $bid; ?>][<?php echo htmlspecialchars($cls_name); ?>][<?php echo $fee_key; ?>][boarding_rate]"
                                                                   value="<?php echo $br; ?>"
                                                                   min="0" step="1">
                                                        </td>
                                                        <td class="text-muted small"><?php echo htmlspecialchars($def['frequency']); ?></td>
                                                    </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i>Save Fee Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Add Fee Modal -->
    <div class="modal fade" id="addFeeModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add Fee Structure</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add_fee">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="fee_branch_id" class="form-label">Branch *</label>
                                    <select class="form-control" id="fee_branch_id" name="branch_id" required>
                                        <option value="">Select Branch</option>
                                        <?php foreach ($branches as $branch): ?>
                                            <option value="<?php echo $branch['id']; ?>"><?php echo htmlspecialchars($branch['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="class" class="form-label">Class *</label>
                                    <input type="text" class="form-control" id="class" name="class" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="fee_type" class="form-label">Fee Type *</label>
                                    <input type="text" class="form-control" id="fee_type" name="fee_type" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="amount" class="form-label">Amount *</label>
                                    <input type="number" class="form-control" id="amount" name="amount" step="0.01" min="0" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="term" class="form-label">Term</label>
                                    <select class="form-control" id="term" name="term">
                                        <option value="">All Terms</option>
                                        <option value="First Term">First Term</option>
                                        <option value="Second Term">Second Term</option>
                                        <option value="Third Term">Third Term</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="academic_year" class="form-label">Academic Year</label>
                                    <input type="text" class="form-control" id="academic_year" name="academic_year" placeholder="<?php echo $current_academic_year; ?>">
                                    <small class="text-muted">Current: <?php echo $current_academic_year; ?></small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Fee</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>
    <script>
        const FINANCE_REPORT_DATA = <?php echo json_encode($finance_report_data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;

        function escapeReportHtml(value) {
            const div = document.createElement('div');
            div.textContent = value == null || value === '' ? 'N/A' : String(value);
            return div.innerHTML;
        }

        function reportCurrency(value) {
            return 'UGX ' + Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 0 });
        }

        function reportBranchName(branchId) {
            if (!branchId) {
                return 'All Branches';
            }
            const branch = FINANCE_REPORT_DATA.branches.find(item => String(item.id) === String(branchId));
            return branch ? branch.name : 'Selected Branch';
        }

        function filterByBranch(rows, branchId) {
            if (!branchId) {
                return rows;
            }
            return rows.filter(row => String(row.branch_id || row.id) === String(branchId));
        }

        function updateReportClassDropdown() {
            const branchId = document.getElementById('finance_report_branch').value;
            const classRow = document.getElementById('report_class_row');
            const classSelect = document.getElementById('finance_report_class');

            // Reset
            classSelect.innerHTML = '<option value="">All Classes</option>';

            if (!branchId) {
                classRow.style.display = 'none';
                return;
            }

            // Use the pre-built branchClasses map (all active students, not just paid ones)
            const classes = (FINANCE_REPORT_DATA.branchClasses || {})[branchId] || [];

            classes.forEach(cls => {
                const opt = document.createElement('option');
                opt.value = cls;
                opt.textContent = cls;
                classSelect.appendChild(opt);
            });

            classRow.style.display = classes.length > 0 ? '' : 'none';
        }

        function reportRowsHtml(rows, emptyMessage, rowTemplate) {
            if (!rows.length) {
                return `<tr><td colspan="10" class="empty">${escapeReportHtml(emptyMessage)}</td></tr>`;
            }
            return rows.map(rowTemplate).join('');
        }

        function buildSummaryReport(branchId, className) {
            const classTitle = className ? ` â€” ${escapeReportHtml(className)}` : '';

            // When a class is selected, compute summary from allStudents (all enrolled)
            // cross-referenced with paidStudents for collected amounts.
            if (className) {
                // Build a paid lookup: student branch+class â†’ collected amount
                // (paidStudents is per-student; we aggregate by branch for this class)
                const paidByBranch = {};
                (FINANCE_REPORT_DATA.paidStudents || []).forEach(s => {
                    if (s.class !== className) return;
                    if (branchId && String(s.branch_id) !== String(branchId)) return;
                    if (!paidByBranch[s.branch_id]) paidByBranch[s.branch_id] = { collected: 0 };
                    paidByBranch[s.branch_id].collected += Number(s.paid_amount || 0);
                });

                // Aggregate all students in this class by branch
                const branchMap = {};
                (FINANCE_REPORT_DATA.allStudents || []).forEach(s => {
                    if (s.class !== className) return;
                    if (branchId && String(s.branch_id) !== String(branchId)) return;
                    if (!branchMap[s.branch_id]) {
                        branchMap[s.branch_id] = {
                            name: s.branch_name,
                            total_students: 0,
                            expected: 0,
                        };
                    }
                    branchMap[s.branch_id].total_students++;
                    branchMap[s.branch_id].expected += Number(s.expected_fee || 0);
                });

                const rows = Object.entries(branchMap).map(([bid, r]) => ({
                    ...r,
                    collected: (paidByBranch[bid] || {}).collected || 0,
                }));

                const totals = rows.reduce((acc, r) => {
                    acc.students  += r.total_students;
                    acc.collected += r.collected;
                    acc.expected  += r.expected;
                    return acc;
                }, { students: 0, collected: 0, expected: 0 });
                totals.balance = totals.expected - totals.collected;

                if (!rows.length) {
                    return `<h2>Finance Summary${classTitle}</h2><p>No students found for ${escapeReportHtml(className)}.</p>`;
                }

                return `
                    <h2>Finance Summary${classTitle}</h2>
                    <table>
                        <thead>
                            <tr>
                                <th>Branch</th>
                                <th>Total Students</th>
                                <th>Fees Collected</th>
                                <th>Expected This Term</th>
                                <th>Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${rows.map(r => {
                                const bal = r.expected - r.collected;
                                return `<tr>
                                    <td>${escapeReportHtml(r.name)}</td>
                                    <td>${r.total_students.toLocaleString()}</td>
                                    <td>${reportCurrency(r.collected)}</td>
                                    <td>${reportCurrency(r.expected)}</td>
                                    <td>${reportCurrency(bal)}</td>
                                </tr>`;
                            }).join('')}
                        </tbody>
                        <tfoot>
                            <tr>
                                <th>Total</th>
                                <th>${totals.students.toLocaleString()}</th>
                                <th>${reportCurrency(totals.collected)}</th>
                                <th>${reportCurrency(totals.expected)}</th>
                                <th>${reportCurrency(totals.balance)}</th>
                            </tr>
                        </tfoot>
                    </table>`;
            }

            // No class selected â€” use branch-level summary as before
            let rows = filterByBranch(FINANCE_REPORT_DATA.summary, branchId);
            const totals = rows.reduce((acc, row) => {
                acc.students    += Number(row.active_students || 0);
                acc.collected   += Number(row.fee_collected || 0);
                acc.expected    += Number(row.expected_term_fees || 0);
                acc.registration += Number(row.registration_fees || 0);
                return acc;
            }, { students: 0, collected: 0, expected: 0, registration: 0 });
            totals.balance = totals.expected - totals.collected;

            return `
                <h2>Finance Summary</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Branch</th>
                            <th>Active Students</th>
                            <th>Fees Collected</th>
                            <th>Expected This Term</th>
                            <th>Balance Expected</th>
                            <th>Registration Fees</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${reportRowsHtml(rows, 'No branch finance records found.', row => {
                            const balance = Number(row.expected_term_fees || 0) - Number(row.fee_collected || 0);
                            return `<tr>
                                <td>${escapeReportHtml(row.name)}</td>
                                <td>${Number(row.active_students || 0).toLocaleString()}</td>
                                <td>${reportCurrency(row.fee_collected)}</td>
                                <td>${reportCurrency(row.expected_term_fees)}</td>
                                <td>${reportCurrency(balance)}</td>
                                <td>${reportCurrency(row.registration_fees)}</td>
                            </tr>`;
                        })}
                    </tbody>
                    <tfoot>
                        <tr>
                            <th>Total</th>
                            <th>${totals.students.toLocaleString()}</th>
                            <th>${reportCurrency(totals.collected)}</th>
                            <th>${reportCurrency(totals.expected)}</th>
                            <th>${reportCurrency(totals.balance)}</th>
                            <th>${reportCurrency(totals.registration)}</th>
                        </tr>
                    </tfoot>
                </table>`;
        }

        function buildFeeStructureReport(branchId, className) {
            // Uses per-class fee data (branchClassFees)
            const branchClassFees = FINANCE_REPORT_DATA.branchClassFees || [];
            const filteredBranches = branchId
                ? branchClassFees.filter(b => String(b.branch_id) === String(branchId))
                : branchClassFees;

            let branchFeeHtml = '';

            filteredBranches.forEach(b => {
                const classRows = className
                    ? b.classes.filter(c => c.class_name === className)
                    : b.classes;
                if (!classRows.length) return;

                branchFeeHtml += `<h3 style="margin:18px 0 4px;">${escapeReportHtml(b.branch_name)} â€” Fee Requirements</h3>`;

                classRows.forEach(cls => {
                    branchFeeHtml += `
                    <h4 style="margin:10px 0 3px;color:#1a3a8f;font-size:13px;">${escapeReportHtml(cls.class_name)}</h4>
                    <table style="margin-bottom:12px;">
                        <thead>
                            <tr>
                                <th>Fee Item</th>
                                <th>Day Scholar</th>
                                <th>Boarding</th>
                                <th>When Paid</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${cls.items.map(fee => `<tr>
                                <td><strong>${escapeReportHtml(fee.name)}</strong></td>
                                <td>${Number(fee.day) > 0 ? reportCurrency(fee.day) : '<span style="color:#aaa;">N/A</span>'}</td>
                                <td>${Number(fee.boarding) > 0 ? reportCurrency(fee.boarding) : '<span style="color:#aaa;">N/A</span>'}</td>
                                <td><small>${escapeReportHtml(fee.frequency)}</small></td>
                            </tr>`).join('')}
                        </tbody>
                        <tfoot>
                            <tr>
                                <th>Term Total <small>(excl. registration)</small></th>
                                <th>${reportCurrency(cls.day_total)}</th>
                                <th>${reportCurrency(cls.boarding_total)}</th>
                                <th></th>
                            </tr>
                            <tr>
                                <th>First Term Total <small>(incl. registration)</small></th>
                                <th>${reportCurrency(Number(cls.day_total) + Number(cls.reg_day || 0))}</th>
                                <th>${reportCurrency(Number(cls.boarding_total) + Number(cls.reg_boarding || 0))}</th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>`;
                });
            });

            const classTitle = className ? ` â€” ${escapeReportHtml(className)}` : '';
            return `<h2>School Fees Structure${classTitle}</h2>${branchFeeHtml || '<p>No fee structure found for this selection.</p>'}`;
        }

        function buildPaidStudentsReport(branchId, className) {
            let rows = filterByBranch(FINANCE_REPORT_DATA.paidStudents, branchId);
            if (className) {
                rows = rows.filter(row => row.class === className);
            }
            const totals = rows.reduce((acc, row) => {
                acc.expected += Number(row.expected_fee || 0);
                acc.paid += Number(row.paid_amount || 0);
                acc.balance += Number(row.balance || 0);
                return acc;
            }, { expected: 0, paid: 0, balance: 0 });

            const subtitle = className ? ` &mdash; ${escapeReportHtml(className)}` : '';
            return `
                <h2>Students Who Have Paid and Balances${subtitle}</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Branch</th>
                            <th>Admission No.</th>
                            <th>Student</th>
                            <th>Class</th>
                            <th>Type</th>
                            <th>Expected Term Fee</th>
                            <th>Paid</th>
                            <th>Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${reportRowsHtml(rows, 'No students with payments found for this selection.', row => `<tr>
                            <td>${escapeReportHtml(row.branch_name)}</td>
                            <td>${escapeReportHtml(row.admission_number)}</td>
                            <td>${escapeReportHtml(row.full_name)}</td>
                            <td>${escapeReportHtml(row.class)}</td>
                            <td>${row.student_type === 'boarding' ? 'Boarding' : 'Day Scholar'}</td>
                            <td>${reportCurrency(row.expected_fee)}</td>
                            <td>${reportCurrency(row.paid_amount)}</td>
                            <td>${reportCurrency(row.balance)}</td>
                        </tr>`)}
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="5">Total</th>
                            <th>${reportCurrency(totals.expected)}</th>
                            <th>${reportCurrency(totals.paid)}</th>
                            <th>${reportCurrency(totals.balance)}</th>
                        </tr>
                    </tfoot>
                </table>`;
        }

        function printFinanceReport() {
            const reportType = document.getElementById('finance_report_type').value;
            const branchId = document.getElementById('finance_report_branch').value;
            const classEl = document.getElementById('finance_report_class');
            const className = classEl ? classEl.value : '';
            const branchName = reportBranchName(branchId);
            const classLabel = className ? ` â€” ${className}` : '';
            const reportTitles = {
                branch_summary: 'Finance Report',
                fee_structure: 'School Fees Structure',
                paid_students: 'Students Paid and Balances',
            };
            const bodyHtml = reportType === 'fee_structure'
                ? buildFeeStructureReport(branchId, className)
                : (reportType === 'paid_students' ? buildPaidStudentsReport(branchId, className) : buildSummaryReport(branchId, className));

            const html = `<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>${escapeReportHtml(reportTitles[reportType])} - ${escapeReportHtml(branchName)}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 24px; line-height: 1.35; }
        .header { border-bottom: 2px solid #111; padding-bottom: 12px; margin-bottom: 18px; }
        h1 { margin: 0 0 6px; font-size: 22px; }
        h2 { font-size: 17px; margin: 18px 0 8px; }
        h3 { font-size: 14px; margin: 16px 0 8px; }
        p { margin: 3px 0; color: #444; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        th, td { border: 1px solid #bbb; padding: 7px 8px; text-align: left; vertical-align: top; font-size: 12px; }
        th { background: #f0f0f0; font-weight: 700; }
        tfoot th { background: #e8eef8; }
        .empty { text-align: center; color: #666; padding: 18px; }
        @media print { body { margin: 10mm; } }
    </style>
</head>
<body>
    <div class="header">
        <h1>${escapeReportHtml(FINANCE_REPORT_DATA.appName)}</h1>
        <p><strong>${escapeReportHtml(reportTitles[reportType])}</strong></p>
        <p>Branch: ${escapeReportHtml(branchName)}${classLabel ? ` | Class: ${escapeReportHtml(classLabel.replace(' â€” ', ''))}` : ''}</p>
        <p>Term: ${escapeReportHtml(FINANCE_REPORT_DATA.term)} | Academic Year: ${escapeReportHtml(FINANCE_REPORT_DATA.academicYear)}</p>
        <p>Generated: ${escapeReportHtml(FINANCE_REPORT_DATA.generatedAt)}</p>
    </div>
    ${bodyHtml}
    <script>
        window.onload = function() {
            window.print();
            window.onafterprint = function() { window.close(); };
        };
    <\/script>
</body>
</html>`;

            const printWindow = window.open('', '_blank', 'width=1100,height=750');
            if (!printWindow) {
                alert('Please allow pop-ups to print finance reports.');
                return;
            }
            printWindow.document.open();
            printWindow.document.write(html);
            printWindow.document.close();
            printWindow.focus();
        }

        // â”€â”€â”€ Student Financial Statement â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

        // All students embedded for the statement modal (branch_id, id, full_name, admission_number, class, student_type, parent_name, parent_phone, branch_name)
        const ALL_STUDENTS = <?php
            $stmt_students_q = $db->prepare("SELECT s.id, s.admission_number, s.full_name, s.class,
                s.student_type, s.parent_name, s.parent_phone, s.branch_id, b.name as branch_name
                FROM students s INNER JOIN branches b ON s.branch_id = b.id
                WHERE s.is_active = 1 ORDER BY b.name, s.full_name");
            $stmt_students_q->execute();
            echo json_encode($stmt_students_q->fetchAll(PDO::FETCH_ASSOC), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
        ?>;

        // All financial records embedded for the statement modal
        const ALL_TRANSACTIONS = <?php
            $stmt_tx_q = $db->prepare("SELECT fr.id, fr.student_id, fr.transaction_type, fr.amount,
                fr.description, fr.payment_method, fr.transaction_date, fr.term, fr.academic_year
                FROM financial_records fr ORDER BY fr.transaction_date ASC, fr.id ASC");
            $stmt_tx_q->execute();
            echo json_encode($stmt_tx_q->fetchAll(PDO::FETCH_ASSOC), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
        ?>;

        let stmtFilteredStudents = [];
        let stmtCurrentStudent   = null;

        function stmtLoadStudents() {
            stmtFilterStudents();
        }

        function stmtFilterStudents() {
            const branchId = document.getElementById('stmt_branch').value;
            const search   = document.getElementById('stmt_search').value.trim().toLowerCase();

            stmtFilteredStudents = ALL_STUDENTS.filter(s => {
                const branchMatch = !branchId || String(s.branch_id) === String(branchId);
                const searchMatch = !search
                    || s.full_name.toLowerCase().includes(search)
                    || (s.admission_number || '').toLowerCase().includes(search);
                return branchMatch && searchMatch;
            });

            const sel = document.getElementById('stmt_student_id');
            sel.innerHTML = '<option value="">-- Select a student --</option>';
            stmtFilteredStudents.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s.id;
                opt.textContent = `${s.full_name} (${s.admission_number}) â€” ${s.class || 'N/A'}`;
                sel.appendChild(opt);
            });

            const row = document.getElementById('stmt_student_row');
            row.style.display = stmtFilteredStudents.length > 0 ? '' : 'none';

            // Reset details if search changed
            stmtCurrentStudent = null;
            document.getElementById('stmt_details_card').style.display = 'none';
            document.getElementById('stmt_date_row').style.display = 'none';
            document.getElementById('stmt_preview').style.display = 'none';
            document.getElementById('stmt_print_btn').style.display = 'none';
        }

        function stmtSelectStudent() {
            const studentId = document.getElementById('stmt_student_id').value;
            if (!studentId) {
                stmtCurrentStudent = null;
                document.getElementById('stmt_details_card').style.display = 'none';
                document.getElementById('stmt_date_row').style.display = 'none';
                document.getElementById('stmt_preview').style.display = 'none';
                document.getElementById('stmt_print_btn').style.display = 'none';
                return;
            }

            stmtCurrentStudent = ALL_STUDENTS.find(s => String(s.id) === String(studentId));
            if (!stmtCurrentStudent) return;

            // Populate details card
            document.getElementById('stmt_student_name').textContent = stmtCurrentStudent.full_name;
            document.getElementById('stmt_admission').textContent    = stmtCurrentStudent.admission_number || 'N/A';
            document.getElementById('stmt_class').textContent        = stmtCurrentStudent.class || 'N/A';
            document.getElementById('stmt_branch_name').textContent  = stmtCurrentStudent.branch_name || 'N/A';
            document.getElementById('stmt_type').textContent         = stmtCurrentStudent.student_type === 'boarding' ? 'Boarding' : 'Day Scholar';
            document.getElementById('stmt_parent').textContent       = stmtCurrentStudent.parent_name || 'N/A';
            document.getElementById('stmt_phone').textContent        = stmtCurrentStudent.parent_phone || 'N/A';

            document.getElementById('stmt_details_card').style.display = '';
            document.getElementById('stmt_date_row').style.display = '';

            stmtRefreshPreview();
        }

        function stmtClearDates() {
            document.getElementById('stmt_date_from').value = '';
            document.getElementById('stmt_date_to').value   = '';
            stmtRefreshPreview();
        }

        // Refresh preview whenever dates change
        document.addEventListener('DOMContentLoaded', () => {
            document.getElementById('stmt_date_from').addEventListener('change', stmtRefreshPreview);
            document.getElementById('stmt_date_to').addEventListener('change',   stmtRefreshPreview);
        });

        function stmtRefreshPreview() {
            if (!stmtCurrentStudent) return;

            const studentId   = stmtCurrentStudent.id;
            const dateFrom    = document.getElementById('stmt_date_from').value;
            const dateTo      = document.getElementById('stmt_date_to').value;

            let txns = ALL_TRANSACTIONS.filter(t => String(t.student_id) === String(studentId));
            if (dateFrom) txns = txns.filter(t => t.transaction_date >= dateFrom);
            if (dateTo)   txns = txns.filter(t => t.transaction_date <= dateTo);
            txns.sort((a, b) => a.transaction_date.localeCompare(b.transaction_date) || a.id - b.id);

            const preview  = document.getElementById('stmt_preview');
            const tbody    = document.getElementById('stmt_tbody');
            const tfoot    = document.getElementById('stmt_tfoot');
            const noRec    = document.getElementById('stmt_no_records');
            const printBtn = document.getElementById('stmt_print_btn');

            preview.style.display = '';

            if (!txns.length) {
                tbody.innerHTML = '';
                tfoot.innerHTML = '';
                noRec.style.display = '';
                document.getElementById('stmt_table').style.display = 'none';
                printBtn.style.display = 'none';
                return;
            }

            noRec.style.display = 'none';
            document.getElementById('stmt_table').style.display = '';
            printBtn.style.display = '';

            // Get expected fee for this student from allStudents data
            const studentData = (FINANCE_REPORT_DATA.allStudents || []).find(s => String(s.branch_id) === String(stmtCurrentStudent.branch_id) && s.class === stmtCurrentStudent.class);
            const expectedFee = studentData ? Number(studentData.expected_fee || 0) : 0;

            let cumulativePaid = 0;
            let totalFines     = 0;
            let totalRefunds   = 0;

            // Update table header to reflect correct columns
            document.querySelector('#stmt_table thead tr').innerHTML = `
                <th>#</th>
                <th>Date</th>
                <th>Type</th>
                <th>Description</th>
                <th>Term</th>
                <th>Method</th>
                <th class="text-end">Amount (UGX)</th>
                <th class="text-end">Cumulative Paid (UGX)</th>
            `;

            tbody.innerHTML = txns.map((t, i) => {
                const amt = Number(t.amount || 0);
                if (t.transaction_type === 'fee_payment') { cumulativePaid += amt; }
                else if (t.transaction_type === 'fine')   { totalFines += amt; }
                else if (t.transaction_type === 'refund') { cumulativePaid -= amt; totalRefunds += amt; }
                else                                       { cumulativePaid += amt; }

                const typeLabel = {
                    fee_payment: '<span class="badge bg-success">Payment</span>',
                    fine:        '<span class="badge bg-danger">Fine</span>',
                    refund:      '<span class="badge bg-warning text-dark">Refund</span>',
                    other:       '<span class="badge bg-secondary">Other</span>',
                }[t.transaction_type] || t.transaction_type;

                return `<tr>
                    <td>${i + 1}</td>
                    <td>${escapeReportHtml(t.transaction_date)}</td>
                    <td>${typeLabel}</td>
                    <td>${escapeReportHtml(t.description || 'â€”')}</td>
                    <td>${escapeReportHtml(t.term || 'â€”')}</td>
                    <td>${escapeReportHtml(t.payment_method || 'â€”')}</td>
                    <td class="text-end">${Number(amt).toLocaleString()}</td>
                    <td class="text-end text-success fw-bold">${Number(cumulativePaid).toLocaleString()}</td>
                </tr>`;
            }).join('');

            const remainingBalance = expectedFee - cumulativePaid;
            const balClass = remainingBalance <= 0 ? 'text-success' : 'text-danger';

            tfoot.innerHTML = `
                <tr class="table-secondary">
                    <th colspan="6">Total Paid</th>
                    <th class="text-end text-success" colspan="2">UGX ${Number(cumulativePaid).toLocaleString()}</th>
                </tr>
                ${expectedFee > 0 ? `
                <tr class="table-secondary">
                    <th colspan="6">Expected Term Fee</th>
                    <th class="text-end" colspan="2">UGX ${Number(expectedFee).toLocaleString()}</th>
                </tr>
                <tr class="table-dark">
                    <th colspan="6">Remaining Balance (Expected âˆ’ Paid)</th>
                    <th class="text-end ${balClass}" colspan="2">UGX ${Number(remainingBalance).toLocaleString()}</th>
                </tr>` : `
                <tr class="table-dark">
                    <th colspan="6">Total Paid</th>
                    <th class="text-end text-success" colspan="2">UGX ${Number(cumulativePaid).toLocaleString()}</th>
                </tr>`}
            `;
        }

        function stmtPrint() {
            if (!stmtCurrentStudent) return;

            const s        = stmtCurrentStudent;
            const dateFrom = document.getElementById('stmt_date_from').value;
            const dateTo   = document.getElementById('stmt_date_to').value;
            const dateRange = (dateFrom || dateTo)
                ? `${dateFrom || 'Beginning'} to ${dateTo || 'Today'}`
                : 'All Dates';

            let txns = ALL_TRANSACTIONS.filter(t => String(t.student_id) === String(s.id));
            if (dateFrom) txns = txns.filter(t => t.transaction_date >= dateFrom);
            if (dateTo)   txns = txns.filter(t => t.transaction_date <= dateTo);
            txns.sort((a, b) => a.transaction_date.localeCompare(b.transaction_date) || a.id - b.id);

            let cumulativePaid = 0;
            let totalFines    = 0;
            let totalRefunds  = 0;

            // Get expected fee for this student
            const studentData = (FINANCE_REPORT_DATA.allStudents || []).find(sd => String(sd.branch_id) === String(s.branch_id) && sd.class === s.class);
            const expectedFee = studentData ? Number(studentData.expected_fee || 0) : 0;

            const rows = txns.map((t, i) => {
                const amt = Number(t.amount || 0);
                if (t.transaction_type === 'fee_payment') { cumulativePaid += amt; }
                else if (t.transaction_type === 'fine')   { totalFines += amt; }
                else if (t.transaction_type === 'refund') { cumulativePaid -= amt; totalRefunds += amt; }
                else                                       { cumulativePaid += amt; }

                const typeLabel = {
                    fee_payment: 'Payment',
                    fine:        'Fine',
                    refund:      'Refund',
                    other:       'Other',
                }[t.transaction_type] || t.transaction_type;

                return `<tr>
                    <td>${i + 1}</td>
                    <td>${escapeReportHtml(t.transaction_date)}</td>
                    <td>${escapeReportHtml(typeLabel)}</td>
                    <td>${escapeReportHtml(t.description || 'â€”')}</td>
                    <td>${escapeReportHtml(t.term || 'â€”')}</td>
                    <td>${escapeReportHtml(t.payment_method || 'â€”')}</td>
                    <td style="text-align:right;">${Number(amt).toLocaleString()}</td>
                    <td style="text-align:right;font-weight:700;color:#1a7a1a;">${Number(cumulativePaid).toLocaleString()}</td>
                </tr>`;
            }).join('');

            const remainingBalance = expectedFee - cumulativePaid;
            const remStyle = remainingBalance <= 0 ? 'color:#1a7a1a;' : 'color:#c0392b;';

            const tfootRows = `
                <tr style="background:#e8eef8;">
                    <th colspan="6">Total Paid</th>
                    <th style="text-align:right;color:#1a7a1a;" colspan="2">UGX ${Number(cumulativePaid).toLocaleString()}</th>
                </tr>
                ${expectedFee > 0 ? `
                <tr style="background:#e8eef8;">
                    <th colspan="6">Expected Term Fee</th>
                    <th style="text-align:right;" colspan="2">UGX ${Number(expectedFee).toLocaleString()}</th>
                </tr>
                <tr style="background:#1a252f;color:#fff;">
                    <th colspan="6">Remaining Balance (Expected &minus; Paid)</th>
                    <th style="text-align:right;${remStyle}" colspan="2">UGX ${Number(remainingBalance).toLocaleString()}</th>
                </tr>` : `
                <tr style="background:#1a252f;color:#fff;">
                    <th colspan="6">Total Paid</th>
                    <th style="text-align:right;color:#4caf50;" colspan="2">UGX ${Number(cumulativePaid).toLocaleString()}</th>
                </tr>`}
            `;

            const summaryHtml = `
                <div class="summary-box">
                    <div class="summary-item">
                        <div class="s-label">Total Paid</div>
                        <div class="s-value s-green">UGX ${Number(cumulativePaid).toLocaleString()}</div>
                    </div>
                    ${expectedFee > 0 ? `
                    <div class="summary-item">
                        <div class="s-label">Expected Term Fee</div>
                        <div class="s-value">UGX ${Number(expectedFee).toLocaleString()}</div>
                    </div>
                    <div class="summary-item">
                        <div class="s-label">Remaining Balance</div>
                        <div class="s-value ${remainingBalance <= 0 ? 's-green' : 's-red'}">UGX ${Number(remainingBalance).toLocaleString()}</div>
                    </div>` : `
                    <div class="summary-item">
                        <div class="s-label">Total Fines</div>
                        <div class="s-value s-red">UGX ${Number(totalFines).toLocaleString()}</div>
                    </div>
                    <div class="summary-item">
                        <div class="s-label">Total Refunds</div>
                        <div class="s-value">UGX ${Number(totalRefunds).toLocaleString()}</div>
                    </div>`}
                </div>`;

            const noTxMsg = txns.length === 0
                ? '<tr><td colspan="8" style="text-align:center;color:#888;padding:18px;">No transactions found for the selected date range.</td></tr>'
                : rows;

            const html = `<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Financial Statement â€” ${escapeReportHtml(s.full_name)}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 24px; font-size: 12px; line-height: 1.4; }
        .header { border-bottom: 2px solid #111; padding-bottom: 10px; margin-bottom: 16px; }
        .header h1 { margin: 0 0 4px; font-size: 20px; }
        .header p  { margin: 2px 0; color: #444; }
        .student-info { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; background: #f5f5f5; padding: 10px 14px; border-radius: 4px; margin-bottom: 16px; border: 1px solid #ddd; }
        .student-info div { }
        .student-info .label { font-size: 10px; color: #666; text-transform: uppercase; letter-spacing: 0.5px; }
        .student-info .value { font-weight: 700; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        th, td { border: 1px solid #ccc; padding: 6px 8px; text-align: left; font-size: 11px; }
        th { background: #2c3e50; color: #fff; font-weight: 700; }
        tfoot th { background: #1a252f; color: #fff; }
        tr:nth-child(even) { background: #f9f9f9; }
        .summary-box { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-top: 14px; }
        .summary-item { border: 1px solid #ddd; border-radius: 4px; padding: 8px 12px; text-align: center; }
        .summary-item .s-label { font-size: 10px; color: #666; text-transform: uppercase; }
        .summary-item .s-value { font-size: 15px; font-weight: 700; margin-top: 2px; }
        .s-green { color: #1a7a1a; }
        .s-red   { color: #c0392b; }
        @media print { body { margin: 8mm; } }
    </style>
</head>
<body>
    <div class="header">
        <h1>${escapeReportHtml(FINANCE_REPORT_DATA.appName)}</h1>
        <p><strong>Student Financial Statement</strong></p>
        <p>Period: ${escapeReportHtml(dateRange)}</p>
        <p>Generated: ${escapeReportHtml(FINANCE_REPORT_DATA.generatedAt)}</p>
    </div>

    <div class="student-info">
        <div><div class="label">Student Name</div><div class="value">${escapeReportHtml(s.full_name)}</div></div>
        <div><div class="label">Admission No.</div><div class="value">${escapeReportHtml(s.admission_number || 'N/A')}</div></div>
        <div><div class="label">Class</div><div class="value">${escapeReportHtml(s.class || 'N/A')}</div></div>
        <div><div class="label">Branch</div><div class="value">${escapeReportHtml(s.branch_name || 'N/A')}</div></div>
        <div><div class="label">Student Type</div><div class="value">${s.student_type === 'boarding' ? 'Boarding' : 'Day Scholar'}</div></div>
        <div><div class="label">Parent / Guardian</div><div class="value">${escapeReportHtml(s.parent_name || 'N/A')}</div></div>
        <div><div class="label">Parent Phone</div><div class="value">${escapeReportHtml(s.parent_phone || 'N/A')}</div></div>
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Date</th>
                <th>Type</th>
                <th>Description</th>
                <th>Term</th>
                <th>Method</th>
                <th style="text-align:right;">Amount (UGX)</th>
                <th style="text-align:right;">Cumulative Paid (UGX)</th>
            </tr>
        </thead>
        <tbody>${noTxMsg}</tbody>
        <tfoot>${tfootRows}</tfoot>
    </table>

    ${summaryHtml}

    <script>
        window.onload = function() { window.print(); window.onafterprint = function() { window.close(); }; };
    <\/script>
</body>
</html>`;

            const win = window.open('', '_blank', 'width=1100,height=750');
            if (!win) { alert('Please allow pop-ups to print the statement.'); return; }
            win.document.open();
            win.document.write(html);
            win.document.close();
            win.focus();
        }
    </script>
</body>
</html>

