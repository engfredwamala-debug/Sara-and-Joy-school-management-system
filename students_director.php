<?php
require_once 'config.php';

// Check if user is Director
check_role('director');

$database = new Database();
$db = $database->connect();

function ensure_student_detail_columns($db) {
    $required_columns = [
        'other_names' => "VARCHAR(100) NULL AFTER full_name",
        'parent_occupation' => "VARCHAR(100) NULL AFTER parent_email",
        'mother_name' => "VARCHAR(100) NULL AFTER parent_occupation",
        'mother_phone' => "VARCHAR(20) NULL AFTER mother_name",
        'mother_occupation' => "VARCHAR(100) NULL AFTER mother_phone",
        'emergency_contact' => "VARCHAR(100) NULL AFTER mother_occupation",
        'emergency_contact_phone' => "VARCHAR(20) NULL AFTER emergency_contact",
        'emergency_contact_relationship' => "VARCHAR(100) NULL AFTER emergency_contact_phone",
        'introduced_by_someone' => "ENUM('yes','no') DEFAULT 'no' AFTER emergency_contact_relationship",
        'introducer_name' => "VARCHAR(100) NULL AFTER introduced_by_someone",
        'introducer_contact' => "VARCHAR(100) NULL AFTER introducer_name",
        'religion' => "VARCHAR(50) NULL AFTER introducer_contact",
        'religion_other' => "VARCHAR(100) NULL AFTER religion",
        'health_problems_details' => "TEXT NULL AFTER admission_date",
        'additional_details' => "TEXT NULL AFTER health_problems_details",
        'school_relatives' => "TEXT NULL AFTER additional_details",
        'place_of_residence' => "VARCHAR(150) NULL AFTER school_relatives",
        'tribe_nationality' => "VARCHAR(100) NULL AFTER place_of_residence",
        'former_school' => "VARCHAR(150) NULL AFTER tribe_nationality",
        'student_type' => "ENUM('day','boarding') NOT NULL DEFAULT 'day' AFTER former_school",
    ];

    $existing_columns = [];
    $columns_stmt = $db->query("SHOW COLUMNS FROM students");
    foreach ($columns_stmt->fetchAll(PDO::FETCH_ASSOC) as $column) {
        $existing_columns[$column['Field']] = true;
    }

    foreach ($required_columns as $column => $definition) {
        if (!isset($existing_columns[$column])) {
            $db->exec("ALTER TABLE students ADD COLUMN `$column` $definition");
        }
    }
}

ensure_student_detail_columns($db);

// â”€â”€ Create fee discounts table â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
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

// Helper â€” fetch all discounts for a student as [fee_key => row]
function get_student_discounts($db, $student_id, $term = null, $year = null) {
    $sql = "SELECT * FROM student_fee_discounts WHERE student_id = :sid AND is_active = 1
            AND (scope = 'ongoing' OR (scope = 'term'" .
        ($term ? " AND term = :term" : "") .
        ($year ? " AND academic_year = :yr"  : "") .
        ")) ORDER BY fee_key, id";
    $s = $db->prepare($sql);
    $s->bindValue(':sid', $student_id, PDO::PARAM_INT);
    if ($term) $s->bindValue(':term', $term);
    if ($year) $s->bindValue(':yr',   $year);
    $s->execute();
    return $s->fetchAll(PDO::FETCH_ASSOC);
}

// Helper â€” apply discounts to a base fee total
function apply_student_discounts(float $base, array $discounts, string $fee_key): float {
    $total_reduction = 0;
    foreach ($discounts as $d) {
        if ($d['fee_key'] !== $fee_key && $d['fee_key'] !== 'total') continue;
        if ($d['discount_type'] === 'percentage') {
            $total_reduction += $base * ((float)$d['discount_value'] / 100);
        } else {
            $total_reduction += (float)$d['discount_value'];
        }
    }
    return max(0, $base - $total_reduction);
}

$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {

            case 'save_discount':
                $sid        = (int)$_POST['student_id'];
                $fee_key    = sanitize_input($_POST['fee_key']);
                $dtype      = $_POST['discount_type'] === 'fixed' ? 'fixed' : 'percentage';
                $dvalue     = max(0, (float)$_POST['discount_value']);
                $scope      = $_POST['scope'] === 'term' ? 'term' : 'ongoing';
                $dterm      = $scope === 'term' ? sanitize_input($_POST['discount_term'] ?? '') : null;
                $dyear      = $scope === 'term' ? sanitize_input($_POST['discount_year'] ?? '') : null;
                $reason     = sanitize_input($_POST['reason'] ?? '');
                if ($dtype === 'percentage' && $dvalue > 100) $dvalue = 100;
                try {
                    $db->prepare("INSERT INTO student_fee_discounts
                        (student_id, fee_key, discount_type, discount_value, scope, term, academic_year, reason)
                        VALUES (:sid,:fk,:dt,:dv,:sc,:tm,:yr,:re)")
                       ->execute([':sid'=>$sid,':fk'=>$fee_key,':dt'=>$dtype,':dv'=>$dvalue,
                                  ':sc'=>$scope,':tm'=>$dterm,':yr'=>$dyear,':re'=>$reason]);
                    $_SESSION['message'] = 'Discount/exemption saved.';
                } catch(PDOException $e) {
                    $_SESSION['error'] = 'Error saving discount: '.$e->getMessage();
                }
                redirect($_SERVER['PHP_SELF'] . (isset($_GET['branch_filter']) ? '?'.http_build_query($_GET) : ''));
                break;

            case 'delete_discount':
                $did = (int)$_POST['discount_id'];
                try {
                    $db->prepare("DELETE FROM student_fee_discounts WHERE id = :id")->execute([':id'=>$did]);
                    $_SESSION['message'] = 'Discount removed.';
                } catch(PDOException $e) {
                    $_SESSION['error'] = 'Error removing discount.';
                }
                redirect($_SERVER['PHP_SELF'] . (isset($_GET['branch_filter']) ? '?'.http_build_query($_GET) : ''));
                break;

            case 'toggle_discount':
                $did = (int)$_POST['discount_id'];
                $db->prepare("UPDATE student_fee_discounts SET is_active = 1 - is_active WHERE id = :id")->execute([':id'=>$did]);
                $_SESSION['message'] = 'Discount status toggled.';
                redirect($_SERVER['PHP_SELF'] . (isset($_GET['branch_filter']) ? '?'.http_build_query($_GET) : ''));
                break;

            case 'add_student':
                $admission_number = sanitize_input($_POST['admission_number']);
                $full_name = sanitize_input($_POST['full_name']);
                $date_of_birth = $_POST['date_of_birth'];
                $gender = sanitize_input($_POST['gender']);
                $address = sanitize_input($_POST['address']);
                $parent_name = sanitize_input($_POST['parent_name']);
                $parent_phone = sanitize_input($_POST['parent_phone']);
                $parent_email = sanitize_input($_POST['parent_email'] ?? '');
                $class = sanitize_input($_POST['class']);
                $section = sanitize_input($_POST['section']);
                $admission_date = $_POST['admission_date'];
                $branch_id = $_POST['branch_id'];
                
                $other_names = sanitize_input($_POST['other_names'] ?? '');
                $religion = sanitize_input($_POST['religion'] ?? '');
                $religion_other = sanitize_input($_POST['religion_other'] ?? '');
                $parent_occupation = sanitize_input($_POST['parent_occupation'] ?? '');
                $mother_name = sanitize_input($_POST['mother_name'] ?? '');
                $mother_phone = sanitize_input($_POST['mother_phone'] ?? '');
                $mother_occupation = sanitize_input($_POST['mother_occupation'] ?? '');
                $emergency_contact = sanitize_input($_POST['emergency_contact'] ?? '');
                $emergency_contact_phone = sanitize_input($_POST['emergency_contact_phone'] ?? '');
                $emergency_contact_relationship = sanitize_input($_POST['emergency_contact_relationship'] ?? '');
                $introduced_by_someone = sanitize_input($_POST['introduced_by_someone'] ?? 'no');
                $introducer_name = sanitize_input($_POST['introducer_name'] ?? '');
                $introducer_contact = sanitize_input($_POST['introducer_contact'] ?? '');
                $health_problems_details = sanitize_input($_POST['health_problems_details'] ?? '');
                $additional_details = sanitize_input($_POST['additional_details'] ?? '');
                $school_relatives = sanitize_input($_POST['school_relatives'] ?? '');
                $place_of_residence = sanitize_input($_POST['place_of_residence'] ?? '');
                $tribe_nationality = sanitize_input($_POST['tribe_nationality'] ?? '');
                $former_school = sanitize_input($_POST['former_school'] ?? '');
                $student_type = ($_POST['student_type'] ?? 'day') === 'boarding' ? 'boarding' : 'day';

                if (empty($admission_number) || empty($full_name) || empty($class) || empty($branch_id)) {
                    $error = 'Admission number, full name, class, and branch are required.';
                } else {
                    try {
                        // Check if admission number already exists
                        $check_query = "SELECT COUNT(*) as count FROM students WHERE admission_number = :admission_number";
                        $check_stmt = $db->prepare($check_query);
                        $check_stmt->bindParam(':admission_number', $admission_number);
                        $check_stmt->execute();
                        
                        if ($check_stmt->fetch(PDO::FETCH_ASSOC)['count'] > 0) {
                            $error = 'Admission number already exists.';
                        } else {
                            // Insert student with all collected fields
                            $query = "INSERT INTO students (admission_number, full_name, other_names, date_of_birth, gender, address, 
                                     parent_name, parent_phone, parent_email, parent_occupation, mother_name, mother_phone, 
                                     mother_occupation, emergency_contact, emergency_contact_phone, emergency_contact_relationship,
                                     introduced_by_someone, introducer_name, introducer_contact, religion, religion_other,
                                     branch_id, class, section, admission_date, health_problems_details, additional_details, 
                                     school_relatives, place_of_residence, tribe_nationality, former_school, student_type) 
                                     VALUES (:admission_number, :full_name, :other_names, :date_of_birth, :gender, :address, 
                                     :parent_name, :parent_phone, :parent_email, :parent_occupation, :mother_name, :mother_phone, 
                                     :mother_occupation, :emergency_contact, :emergency_contact_phone, :emergency_contact_relationship,
                                     :introduced_by_someone, :introducer_name, :introducer_contact, :religion, :religion_other,
                                     :branch_id, :class, :section, :admission_date, :health_problems_details, :additional_details, 
                                     :school_relatives, :place_of_residence, :tribe_nationality, :former_school, :student_type)";
                            $stmt = $db->prepare($query);
                            $stmt->bindParam(':admission_number', $admission_number);
                            $stmt->bindParam(':full_name', $full_name);
                            $stmt->bindParam(':other_names', $other_names);
                            $stmt->bindParam(':date_of_birth', $date_of_birth);
                            $stmt->bindParam(':gender', $gender);
                            $stmt->bindParam(':address', $address);
                            $stmt->bindParam(':parent_name', $parent_name);
                            $stmt->bindParam(':parent_phone', $parent_phone);
                            $stmt->bindParam(':parent_email', $parent_email);
                            $stmt->bindParam(':parent_occupation', $parent_occupation);
                            $stmt->bindParam(':mother_name', $mother_name);
                            $stmt->bindParam(':mother_phone', $mother_phone);
                            $stmt->bindParam(':mother_occupation', $mother_occupation);
                            $stmt->bindParam(':emergency_contact', $emergency_contact);
                            $stmt->bindParam(':emergency_contact_phone', $emergency_contact_phone);
                            $stmt->bindParam(':emergency_contact_relationship', $emergency_contact_relationship);
                            $stmt->bindParam(':introduced_by_someone', $introduced_by_someone);
                            $stmt->bindParam(':introducer_name', $introducer_name);
                            $stmt->bindParam(':introducer_contact', $introducer_contact);
                            $stmt->bindParam(':religion', $religion);
                            $stmt->bindParam(':religion_other', $religion_other);
                            $stmt->bindParam(':branch_id', $branch_id);
                            $stmt->bindParam(':class', $class);
                            $stmt->bindParam(':section', $section);
                            $stmt->bindParam(':admission_date', $admission_date);
                            $stmt->bindParam(':health_problems_details', $health_problems_details);
                            $stmt->bindParam(':additional_details', $additional_details);
                            $stmt->bindParam(':school_relatives', $school_relatives);
                            $stmt->bindParam(':place_of_residence', $place_of_residence);
                            $stmt->bindParam(':tribe_nationality', $tribe_nationality);
                            $stmt->bindParam(':former_school', $former_school);
                            $stmt->bindParam(':student_type', $student_type);
                            $stmt->execute();
                            $new_student_id = (int)$db->lastInsertId();

                            // Save registration-time discounts if any
                            if (!empty($_POST['reg_discount_fee_key']) && is_array($_POST['reg_discount_fee_key'])) {
                                $ins_d = $db->prepare("INSERT INTO student_fee_discounts
                                    (student_id,fee_key,discount_type,discount_value,scope,term,academic_year,reason)
                                    VALUES(:sid,:fk,:dt,:dv,:sc,:tm,:yr,:re)");
                                foreach ($_POST['reg_discount_fee_key'] as $i => $fk) {
                                    $fk   = sanitize_input($fk);
                                    $dt   = ($_POST['reg_discount_type'][$i]??'percentage') === 'fixed' ? 'fixed' : 'percentage';
                                    $dv   = max(0,(float)($_POST['reg_discount_value'][$i]??0));
                                    $sc   = ($_POST['reg_discount_scope'][$i]??'ongoing') === 'term' ? 'term' : 'ongoing';
                                    $tm   = $sc==='term' ? sanitize_input($_POST['reg_discount_term'][$i]??'') : null;
                                    $yr   = $sc==='term' ? sanitize_input($_POST['reg_discount_year'][$i]??'') : null;
                                    $re   = sanitize_input($_POST['reg_discount_reason'][$i]??'');
                                    if ($dt==='percentage' && $dv>100) $dv=100;
                                    if ($fk && $dv>0) {
                                        $ins_d->execute([':sid'=>$new_student_id,':fk'=>$fk,':dt'=>$dt,':dv'=>$dv,
                                                         ':sc'=>$sc,':tm'=>$tm,':yr'=>$yr,':re'=>$re]);
                                    }
                                }
                            }

                            $message = 'Student added successfully!';
                        }
                    } catch(PDOException $e) {
                        $error = 'Error adding student: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'edit_student':
                $id = $_POST['student_id'];
                $admission_number = sanitize_input($_POST['admission_number']);
                $full_name = sanitize_input($_POST['full_name']);
                $other_names = sanitize_input($_POST['other_names'] ?? '');
                $date_of_birth = $_POST['date_of_birth'];
                $gender = sanitize_input($_POST['gender']);
                $address = sanitize_input($_POST['address']);
                $parent_name = sanitize_input($_POST['parent_name']);
                $parent_phone = sanitize_input($_POST['parent_phone']);
                $parent_email = sanitize_input($_POST['parent_email'] ?? '');
                $parent_occupation = sanitize_input($_POST['parent_occupation'] ?? '');
                $mother_name = sanitize_input($_POST['mother_name'] ?? '');
                $mother_phone = sanitize_input($_POST['mother_phone'] ?? '');
                $mother_occupation = sanitize_input($_POST['mother_occupation'] ?? '');
                $emergency_contact = sanitize_input($_POST['emergency_contact'] ?? '');
                $emergency_contact_phone = sanitize_input($_POST['emergency_contact_phone'] ?? '');
                $emergency_contact_relationship = sanitize_input($_POST['emergency_contact_relationship'] ?? '');
                $introduced_by_someone = sanitize_input($_POST['introduced_by_someone'] ?? 'no');
                $introducer_name = sanitize_input($_POST['introducer_name'] ?? '');
                $introducer_contact = sanitize_input($_POST['introducer_contact'] ?? '');
                $religion = sanitize_input($_POST['religion'] ?? '');
                $religion_other = sanitize_input($_POST['religion_other'] ?? '');
                $class = sanitize_input($_POST['class']);
                $section = sanitize_input($_POST['section']);
                $branch_id = $_POST['branch_id'];
                $health_problems_details = sanitize_input($_POST['health_problems_details'] ?? '');
                $additional_details = sanitize_input($_POST['additional_details'] ?? '');
                $school_relatives = sanitize_input($_POST['school_relatives'] ?? '');
                $place_of_residence = sanitize_input($_POST['place_of_residence'] ?? '');
                $tribe_nationality = sanitize_input($_POST['tribe_nationality'] ?? '');
                $former_school = sanitize_input($_POST['former_school'] ?? '');
                $student_type = ($_POST['student_type'] ?? 'day') === 'boarding' ? 'boarding' : 'day';
                $is_active = isset($_POST['is_active']) ? 1 : 0;
                
                if (empty($admission_number) || empty($full_name) || empty($class) || empty($branch_id)) {
                    $error = 'Admission number, full name, class, and branch are required.';
                } else {
                    try {
                        // Check if admission number already exists (excluding current record)
                        $check_query = "SELECT COUNT(*) as count FROM students WHERE admission_number = :admission_number AND id != :id";
                        $check_stmt = $db->prepare($check_query);
                        $check_stmt->bindParam(':admission_number', $admission_number);
                        $check_stmt->bindParam(':id', $id);
                        $check_stmt->execute();
                        
                        if ($check_stmt->fetch(PDO::FETCH_ASSOC)['count'] > 0) {
                            $error = 'Admission number already exists.';
                        } else {
                            $query = "UPDATE students SET admission_number = :admission_number, full_name = :full_name, 
                                     other_names = :other_names, date_of_birth = :date_of_birth, gender = :gender, address = :address, 
                                     parent_name = :parent_name, parent_phone = :parent_phone, parent_email = :parent_email, 
                                     parent_occupation = :parent_occupation, mother_name = :mother_name, mother_phone = :mother_phone,
                                     mother_occupation = :mother_occupation, emergency_contact = :emergency_contact, 
                                     emergency_contact_phone = :emergency_contact_phone, emergency_contact_relationship = :emergency_contact_relationship,
                                     introduced_by_someone = :introduced_by_someone, introducer_name = :introducer_name, 
                                     introducer_contact = :introducer_contact, religion = :religion, religion_other = :religion_other,
                                     branch_id = :branch_id, class = :class, section = :section, is_active = :is_active,
                                     health_problems_details = :health_problems_details, additional_details = :additional_details,
                                     school_relatives = :school_relatives, place_of_residence = :place_of_residence,
                                     tribe_nationality = :tribe_nationality, former_school = :former_school,
                                     student_type = :student_type WHERE id = :id";
                            $stmt = $db->prepare($query);
                            $stmt->bindParam(':admission_number', $admission_number);
                            $stmt->bindParam(':full_name', $full_name);
                            $stmt->bindParam(':other_names', $other_names);
                            $stmt->bindParam(':date_of_birth', $date_of_birth);
                            $stmt->bindParam(':gender', $gender);
                            $stmt->bindParam(':address', $address);
                            $stmt->bindParam(':parent_name', $parent_name);
                            $stmt->bindParam(':parent_phone', $parent_phone);
                            $stmt->bindParam(':parent_email', $parent_email);
                            $stmt->bindParam(':parent_occupation', $parent_occupation);
                            $stmt->bindParam(':mother_name', $mother_name);
                            $stmt->bindParam(':mother_phone', $mother_phone);
                            $stmt->bindParam(':mother_occupation', $mother_occupation);
                            $stmt->bindParam(':emergency_contact', $emergency_contact);
                            $stmt->bindParam(':emergency_contact_phone', $emergency_contact_phone);
                            $stmt->bindParam(':emergency_contact_relationship', $emergency_contact_relationship);
                            $stmt->bindParam(':introduced_by_someone', $introduced_by_someone);
                            $stmt->bindParam(':introducer_name', $introducer_name);
                            $stmt->bindParam(':introducer_contact', $introducer_contact);
                            $stmt->bindParam(':religion', $religion);
                            $stmt->bindParam(':religion_other', $religion_other);
                            $stmt->bindParam(':branch_id', $branch_id);
                            $stmt->bindParam(':class', $class);
                            $stmt->bindParam(':section', $section);
                            $stmt->bindParam(':is_active', $is_active);
                            $stmt->bindParam(':health_problems_details', $health_problems_details);
                            $stmt->bindParam(':additional_details', $additional_details);
                            $stmt->bindParam(':school_relatives', $school_relatives);
                            $stmt->bindParam(':place_of_residence', $place_of_residence);
                            $stmt->bindParam(':tribe_nationality', $tribe_nationality);
                            $stmt->bindParam(':former_school', $former_school);
                            $stmt->bindParam(':student_type', $student_type);
                            $stmt->bindParam(':id', $id);
                            $stmt->execute();
                            $message = 'Student updated successfully!';
                        }
                    } catch(PDOException $e) {
                        $error = 'Error updating student: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'delete_student':
                $id = $_POST['student_id'];
                try {
                    $query = "DELETE FROM students WHERE id = :id";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':id', $id);
                    $stmt->execute();
                    $message = 'Student deleted successfully!';
                } catch(PDOException $e) {
                    $error = 'Error deleting student: ' . $e->getMessage();
                }
                break;
        }
    }
}

// Get all branches
$branches_query = "SELECT * FROM branches ORDER BY name";
$branches_stmt = $db->prepare($branches_query);
$branches_stmt->execute();
$branches = $branches_stmt->fetchAll(PDO::FETCH_ASSOC);

// Pick up session messages
if (isset($_SESSION['message'])) { $message = $_SESSION['message']; unset($_SESSION['message']); }
if (isset($_SESSION['error']))   { $error   = $_SESSION['error'];   unset($_SESSION['error']); }

// Fee items available for individual exemption/discount
$discount_fee_options = [
    'total'        => 'Entire Fee (all items)',
    'school_fees'  => 'School Fees',
    'development'  => 'Development Fee',
    'library'      => 'Library Fee',
    'medical'      => 'Medical Fee',
    'pocket_money' => 'Pocket Money',
    'registration' => 'Registration Fee',
];

// Build query for students
$where_clause = "";
$params = [];

$filter_branch = isset($_GET['branch_filter']) ? $_GET['branch_filter'] : '';
$filter_class = isset($_GET['class_filter']) ? $_GET['class_filter'] : '';
$filter_search = isset($_GET['search']) ? $_GET['search'] : '';

if (!empty($filter_branch)) {
    $where_clause .= " WHERE s.branch_id = :branch_id";
    $params[':branch_id'] = $filter_branch;
}
if (!empty($filter_class)) {
    $where_clause .= ($where_clause ? " AND" : " WHERE") . " s.class LIKE :class";
    $params[':class'] = '%' . $filter_class . '%';
}
if (!empty($filter_search)) {
    $where_clause .= ($where_clause ? " AND" : " WHERE") . " (s.full_name LIKE :search OR s.admission_number LIKE :search)";
    $params[':search'] = '%' . $filter_search . '%';
}

// Get students
$query = "SELECT s.*, b.name as branch_name FROM students s 
          LEFT JOIN branches b ON s.branch_id = b.id 
          $where_clause 
          ORDER BY s.full_name";
$stmt = $db->prepare($query);
foreach ($params as $param => $value) {
    $stmt->bindValue($param, $value);
}
$stmt->execute();
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);
$students_json = json_encode($students, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);

// Get student for editing
$editing_student = null;
if (isset($_GET['edit'])) {
    $edit_id = $_GET['edit'];
    $query = "SELECT * FROM students WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $edit_id);
    $stmt->execute();
    $editing_student = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Get unique classes for filter (limit by branch when branch filter is applied)
if (!empty($filter_branch)) {
    $classes_query = "SELECT class_name FROM classes WHERE branch_id = :branch_id ORDER BY class_name";
    $classes_stmt = $db->prepare($classes_query);
    $classes_stmt->bindValue(':branch_id', $filter_branch);
    $classes_stmt->execute();
    $classes = $classes_stmt->fetchAll(PDO::FETCH_COLUMN);
    $classes = sort_classes($classes);
} else {
    $classes_query = "SELECT DISTINCT class_name FROM classes ORDER BY class_name";
    $classes_stmt = $db->prepare($classes_query);
    $classes_stmt->execute();
    $classes = $classes_stmt->fetchAll(PDO::FETCH_COLUMN);
    $classes = sort_classes($classes);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Students Management - <?php echo APP_NAME; ?></title>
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
            z-index: 1030;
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

        /* Keep modals above fixed sidebar and navbar */
        .modal-backdrop {
            z-index: 1040 !important;
        }
        body > .modal {
            z-index: 1055 !important;
        }
        body > .modal.show {
            display: block !important;
        }
        body > .modal .modal-dialog {
            margin: 1.75rem auto;
        }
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
            z-index: 1030;
        }
        @media (max-width: 992px) {
            .sidebar {
                position: fixed;
                top: 0;
                left: 0;
                height: 100vh;
                transform: translateX(-100%);
                z-index: 1001;
                background-color: #007bff;
                padding-top: 56px;
            }
            body.sidebar-open .sidebar {
                transform: translateX(0) !important;
            }
            .main-content {
                margin-left: 0;
                padding-top: 100px;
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
            <a class="nav-link active" href="students_director.php">
                <i class="fas fa-graduation-cap"></i> Students
            </a>
            <a class="nav-link" href="finances_director.php">
                <i class="fas fa-money-bill-wave"></i> Finances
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
    <div class="sidebar-overlay" aria-hidden="true"></div>
    <button id="sidebarToggleBtn" class="sidebar-toggle-btn" type="button" aria-label="Open navigation" style="display:inline-flex;position:fixed;top:84px;right:16px;width:64px;height:64px;border-radius:50%;border:none;background:#dc3545;color:#fff;align-items:center;justify-content:center;box-shadow:0 15px 35px rgba(0,0,0,0.3);z-index:2000;font-size:1.4rem;visibility:visible;opacity:1;">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Top Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
        <div class="container-fluid">
            <span class="navbar-brand mb-0 h1">Students Management</span>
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
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2>All Students</h2>
                <div>
                    <button class="btn btn-success btn-lg shadow" style="min-width:180px;" data-bs-toggle="modal" data-bs-target="#addStudentModal">
                        <i class="fas fa-user-plus"></i> Add New Student
                    </button>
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

            <!-- Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3" id="filterForm">
                        <div class="col-md-3">
                            <label for="branch_filter" class="form-label">Filter by Branch</label>
                            <select class="form-control" id="branch_filter" name="branch_filter">
                                <option value="">All Branches</option>
                                <?php foreach ($branches as $branch): ?>
                                    <option value="<?php echo $branch['id']; ?>" <?php echo (isset($_GET['branch_filter']) && $_GET['branch_filter'] == $branch['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($branch['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="class_filter" class="form-label">Filter by Class</label>
                            <select class="form-control" id="class_filter" name="class_filter">
                                <option value="">All Classes</option>
                                <?php foreach ($classes as $class): ?>
                                    <option value="<?php echo $class; ?>" <?php echo (isset($_GET['class_filter']) && $_GET['class_filter'] == $class) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($class); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="search" class="form-label">Search Students</label>
                            <input type="text" class="form-control" id="search" name="search" 
                                   value="<?php echo htmlspecialchars($filter_search); ?>" 
                                   placeholder="Search by name or admission number">
                        </div>
                        <div class="col-md-2">
                            <label for="clear_filters" class="form-label">&nbsp;</label>
                            <div>
                                <a href="students_director.php" class="btn btn-outline-secondary">Clear Filters</a>
                                <button type="submit" class="btn btn-primary">Apply</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Summary Cards -->
            <div class="row mb-4">
                <div class="col-md-3">
                    <div class="card bg-primary text-white">
                        <div class="card-body">
                            <h5 class="card-title">Total Students</h5>
                            <h3><?php echo number_format(count($students)); ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card bg-success text-white">
                        <div class="card-body">
                            <h5 class="card-title">Active Students</h5>
                            <h3><?php 
                                $active_students = array_filter($students, function($s) { return $s['is_active']; });
                                echo number_format(count($active_students)); 
                            ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card bg-info text-white">
                        <div class="card-body">
                            <h5 class="card-title">Total Branches</h5>
                            <h3><?php echo number_format(count($branches)); ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card bg-warning text-dark">
                        <div class="card-body">
                            <h5 class="card-title">Total Classes</h5>
                            <h3><?php echo number_format(count($classes)); ?></h3>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Students Table -->
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">All Students Across All Branches</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Admission No.</th>
                                    <th>Full Name</th>
                                    <th>Class</th>
                                    <th>Gender</th>
                                    <th>Parent Name</th>
                                    <th>Parent Phone</th>
                                    <th>Branch</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $student): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($student['admission_number']); ?></td>
                                        <td><strong><?php echo htmlspecialchars($student['full_name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($student['class'] . ($student['section'] ? ' - ' . $student['section'] : '')); ?></td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $student['gender'] == 'male' ? 'primary' : 
                                                     ($student['gender'] == 'female' ? 'danger' : 'secondary'); 
                                            ?>">
                                                <?php echo ucfirst($student['gender']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($student['parent_name'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars($student['parent_phone'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars($student['branch_name']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $student['is_active'] ? 'success' : 'secondary'; ?>">
                                                <?php echo $student['is_active'] ? 'Active' : 'Inactive'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button type="button" class="btn btn-sm btn-info view-student-btn"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#viewStudentModal"
                                                    data-student-id="<?php echo (int) $student['id']; ?>"
                                                    title="View Student Details">
                                                <i class="fas fa-eye"></i> View
                                            </button>
                                            <button type="button" class="btn btn-sm btn-warning ms-1"
                                                    onclick="openDiscountModal(<?php echo (int)$student['id']; ?>, '<?php echo htmlspecialchars(addslashes($student['full_name'])); ?>')"
                                                    title="Manage Fee Discounts &amp; Exemptions">
                                                <i class="fas fa-percent"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-danger ms-1"
                                                    onclick="deleteStudent(<?php echo (int) $student['id']; ?>, '<?php echo htmlspecialchars(addslashes($student['full_name'])); ?>')"
                                                    title="Delete Student">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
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

    <!-- Add Student Modal -->
    <div class="modal fade" id="addStudentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Student</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="" id="addStudentForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add_student">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Admission Number *</label>
                                    <div class="d-flex gap-1" id="admission_number_boxes">
                                        <input type="text" class="form-control text-center" maxlength="1" data-index="0" required>
                                        <input type="text" class="form-control text-center" maxlength="1" data-index="1" required>
                                        <input type="text" class="form-control text-center" maxlength="1" data-index="2" required>
                                        <input type="text" class="form-control text-center" maxlength="1" data-index="3" required>
                                        <input type="text" class="form-control text-center" maxlength="1" data-index="4" required>
                                        <input type="text" class="form-control text-center" maxlength="1" data-index="5" required>
                                        <input type="text" class="form-control text-center" maxlength="1" data-index="6" required>
                                        <input type="text" class="form-control text-center" maxlength="1" data-index="7" required>
                                    </div>
                                    <input type="hidden" id="admission_number" name="admission_number" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="full_name" class="form-label">Full Name *</label>
                                    <input type="text" class="form-control" id="full_name" name="full_name" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="other_names" class="form-label">Other Names</label>
                                    <input type="text" class="form-control" id="other_names" name="other_names">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="date_of_birth" class="form-label">Date of Birth</label>
                                    <input type="date" class="form-control" id="date_of_birth" name="date_of_birth" onchange="calculateAge()">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="age" class="form-label">Age</label>
                                    <input type="number" class="form-control" id="age" name="age" readonly placeholder="Calculated automatically">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="gender" class="form-label">Gender</label>
                                    <select class="form-control" id="gender" name="gender">
                                        <option value="">Select Gender</option>
                                        <option value="male">Male</option>
                                        <option value="female">Female</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="admission_date" class="form-label">Admission Date</label>
                                    <input type="date" class="form-control" id="admission_date" name="admission_date">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="class" class="form-label">Class *</label>
                                    <select class="form-control" id="class" name="class" required>
                                        <option value="">Select Branch First</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="section" class="form-label">Section</label>
                                    <input type="text" class="form-control" id="section" name="section">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="branch_id" class="form-label">Branch *</label>
                                    <select class="form-control" id="branch_id" name="branch_id" required>
                                        <option value="">Select Branch</option>
                                        <?php foreach ($branches as $branch): ?>
                                            <option value="<?php echo $branch['id']; ?>"><?php echo htmlspecialchars($branch['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                                                <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="place_of_residence" class="form-label">Place of Residence</label>
                                    <input type="text" class="form-control" id="place_of_residence" name="place_of_residence">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="tribe_nationality" class="form-label">Tribe/Nationality</label>
                                    <input type="text" class="form-control" id="tribe_nationality" name="tribe_nationality">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="address" class="form-label">Address</label>
                                    <input type="text" class="form-control" id="address" name="address">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="religion" class="form-label">Religion</label>
                                    <select class="form-control" id="religion" name="religion" onchange="handleReligionOther()">
                                        <option value="">Select Religion</option>
                                        <option value="Catholic">Catholic</option>
                                        <option value="Protestant">Protestant</option>
                                        <option value="Christian">Christian</option>
                                        <option value="Seventh-day Adventist">Seventh-day Adventist</option>
                                        <option value="Moslem">Moslem</option>
                                        <option value="Orthodox">Orthodox</option>
                                        <option value="Budhism">Budhism</option>
                                        <option value="Hindu">Hindu</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4" id="religion_other_container" style="display: none;">
                                <div class="mb-3">
                                    <label for="religion_other" class="form-label">Please specify religion</label>
                                    <input type="text" class="form-control" id="religion_other" name="religion_other">
                                </div>
                            </div>
                        </div>
                        
                        <h5 class="mb-3 text-primary" id="father_details_title">Father's Details</h5>
                        <div class="mb-3">
                            <label class="form-label">Is Father Alive?</label>
                            <div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="father_alive" id="father_alive_yes" value="yes" onchange="toggleFatherDetails()" checked>
                                    <label class="form-check-label" for="father_alive_yes">Yes</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="father_alive" id="father_alive_no" value="no" onchange="toggleFatherDetails()">
                                    <label class="form-check-label" for="father_alive_no">No</label>
                                </div>
                            </div>
                        </div>
                        <div id="father_details_section">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="parent_name" class="form-label">Father's Name</label>
                                        <input type="text" class="form-control" id="parent_name" name="parent_name">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="parent_phone" class="form-label">Father's Phone</label>
                                    <input type="tel" class="form-control" id="parent_phone" name="parent_phone">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="parent_email" class="form-label">Father's Email</label>
                                    <input type="email" class="form-control" id="parent_email" name="parent_email">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="parent_occupation" class="form-label">Father's Occupation</label>
                                        <input type="text" class="form-control" id="parent_occupation" name="parent_occupation">
                                    </div>
                                </div>
                            </div>
                        </div>
                        </div>
                        <div class="ms-3">
                        <h5 class="mb-3 text-primary" id="mother_details_title">Mother's Details</h5>
                        <div class="row">
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <label class="form-label">Is Mother Alive?</label>
                                    <div>
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="mother_alive" id="mother_alive_yes" value="yes" onchange="toggleMotherDetails()" checked>
                                            <label class="form-check-label" for="mother_alive_yes">Yes</label>
                                        </div>
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="mother_alive" id="mother_alive_no" value="no" onchange="toggleMotherDetails()">
                                            <label class="form-check-label" for="mother_alive_no">No</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        </div>
                        <div class="ms-3">
                        <div id="mother_details_section">
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label for="mother_name" class="form-label">Mother's Name</label>
                                        <input type="text" class="form-control" id="mother_name" name="mother_name">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label for="mother_phone" class="form-label">Mother's Phone</label>
                                        <input type="tel" class="form-control" id="mother_phone" name="mother_phone">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label for="mother_occupation" class="form-label">Mother's Occupation</label>
                                        <input type="text" class="form-control" id="mother_occupation" name="mother_occupation">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="ms-3">
                        <!-- Additional Information -->
                        <h5 class="mb-3 text-primary">Additional Information</h5>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="former_school" class="form-label">Former School</label>
                                    <input type="text" class="form-control" id="former_school" name="former_school">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="emergency_contact" class="form-label">Emergency Contact Person</label>
                                    <input type="text" class="form-control" id="emergency_contact" name="emergency_contact">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="emergency_contact_relationship" class="form-label">Relationship</label>
                                    <select class="form-control" id="emergency_contact_relationship" name="emergency_contact_relationship">
                                        <option value="">Select Relationship</option>
                                        <option value="Father">Father</option>
                                        <option value="Mother">Mother</option>
                                        <option value="Guardian">Guardian</option>
                                        <option value="Grandparent">Grandparent</option>
                                        <option value="Aunt">Aunt</option>
                                        <option value="Uncle">Uncle</option>
                                        <option value="Sister">Sister</option>
                                        <option value="Brother">Brother</option>
                                        <option value="Sibling">Sibling</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="emergency_contact_phone" class="form-label">Emergency Contact Phone</label>
                                    <input type="tel" class="form-control" id="emergency_contact_phone" name="emergency_contact_phone">
                                </div>
                            </div>
                        </div>
                        </div>
                        <div class="ms-3">
                        <div class="mb-3">
                            <label class="form-label">Were you specifically introduced to the school by someone?</label>
                            <div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="introduced_by_someone" id="introduced_by_someone_no" value="no" onchange="toggleIntroducedBySomeone()" checked>
                                    <label class="form-check-label" for="introduced_by_someone_no">No</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="introduced_by_someone" id="introduced_by_someone_yes" value="yes" onchange="toggleIntroducedBySomeone()">
                                    <label class="form-check-label" for="introduced_by_someone_yes">Yes</label>
                                </div>
                            </div>
                        </div>
                        </div>
                        <div class="ms-3">
                        <div class="mb-3" id="introduced_by_someone_container" style="display: none;">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="introducer_name" class="form-label">Name of that person</label>
                                        <input type="text" class="form-control" id="introducer_name" name="introducer_name">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="introducer_contact" class="form-label">Contact</label>
                                        <input type="text" class="form-control" id="introducer_contact" name="introducer_contact">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Any Health Problems?</label>
                            <div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="health_problems" id="health_problems_no" value="no" onchange="toggleHealthProblems()" checked>
                                    <label class="form-check-label" for="health_problems_no">No</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="health_problems" id="health_problems_yes" value="yes" onchange="toggleHealthProblems()">
                                    <label class="form-check-label" for="health_problems_yes">Yes</label>
                                </div>
                            </div>
                        </div>
                        </div>
                        <div class="ms-3">
                        <div class="mb-3" id="health_problems_container" style="display: none;">
                            <label for="health_problems_details" class="form-label">Please specify health problems</label>
                            <textarea class="form-control" id="health_problems_details" name="health_problems_details" rows="3"></textarea>
                        </div>
                        
                        </div>
                        <div class="ms-3">
                        <div class="mb-3">
                            <label for="additional_details" class="form-label">Any Additional Details</label>
                            <textarea class="form-control" id="additional_details" name="additional_details" rows="3" placeholder="Enter any additional information about the student..."></textarea>
                        </div>
                        
                        </div>
                        <div class="ms-3">
                        <div class="mb-3">
                            <label for="school_relatives" class="form-label">Student's School Relatives</label>
                            <textarea class="form-control" id="school_relatives" name="school_relatives" rows="3" placeholder="List any relatives of the student who are also students at this school..."></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Student Residence Type</label>
                            <div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="student_type" id="student_type_day" value="day" checked>
                                    <label class="form-check-label" for="student_type_day">Day Scholar</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="student_type" id="student_type_boarding" value="boarding">
                                    <label class="form-check-label" for="student_type_boarding">Boarding Student</label>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="edit_is_active" name="is_active">
                                <label class="form-check-label" for="edit_is_active">
                                    Active Student
                                </label>
                            </div>
                        </div>

                        <!-- Fee Discounts & Exemptions at registration -->
                        <div class="card border-warning mb-3">
                            <div class="card-header bg-warning bg-opacity-25 py-2 d-flex align-items-center gap-2">
                                <i class="fas fa-percent text-warning"></i>
                                <strong>Fee Discounts &amp; Exemptions <span class="text-muted fw-normal small">(optional)</span></strong>
                                <button type="button" class="btn btn-sm btn-warning ms-auto" id="add_reg_discount_btn"
                                        onclick="addRegistrationDiscount()">
                                    <i class="fas fa-plus"></i> Add Discount
                                </button>
                            </div>
                            <div class="card-body p-2" id="reg_discount_list">
                                <p class="text-muted small mb-0 fst-italic">No discounts added yet. Click "Add Discount" to exempt or discount a fee item.</p>
                            </div>
                            <!-- Hidden container for discount rows -->
                            <div id="reg_discount_rows" style="display:none;"></div>
                        </div>

                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Student</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    </div>

    <!-- Edit Student Modal -->
    <div class="modal fade" id="editStudentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Student</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="" id="editStudentForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit_student">
                        <input type="hidden" name="student_id" id="edit_student_id">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Admission Number *</label>
                                    <div class="d-flex gap-1" id="edit_admission_number_boxes">
                                        <input type="text" class="form-control text-center" maxlength="1" data-index="0" inputmode="text" autocomplete="off">
                                        <input type="text" class="form-control text-center" maxlength="1" data-index="1" inputmode="text" autocomplete="off">
                                        <input type="text" class="form-control text-center" maxlength="1" data-index="2" inputmode="text" autocomplete="off">
                                        <input type="text" class="form-control text-center" maxlength="1" data-index="3" inputmode="text" autocomplete="off">
                                        <input type="text" class="form-control text-center" maxlength="1" data-index="4" inputmode="text" autocomplete="off">
                                        <input type="text" class="form-control text-center" maxlength="1" data-index="5" inputmode="text" autocomplete="off">
                                        <input type="text" class="form-control text-center" maxlength="1" data-index="6" inputmode="text" autocomplete="off">
                                        <input type="text" class="form-control text-center" maxlength="1" data-index="7" inputmode="text" autocomplete="off">
                                    </div>
                                    <input type="hidden" id="edit_admission_number" name="admission_number" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_full_name" class="form-label">Full Name *</label>
                                    <input type="text" class="form-control" id="edit_full_name" name="full_name" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_other_names" class="form-label">Other Names</label>
                                    <input type="text" class="form-control" id="edit_other_names" name="other_names">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_date_of_birth" class="form-label">Date of Birth</label>
                                    <input type="date" class="form-control" id="edit_date_of_birth" name="date_of_birth" onchange="calculateEditAge()">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_age" class="form-label">Age</label>
                                    <input type="number" class="form-control" id="edit_age" name="age" readonly placeholder="Calculated automatically">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_gender" class="form-label">Gender</label>
                                    <select class="form-control" id="edit_gender" name="gender">
                                        <option value="">Select Gender</option>
                                        <option value="male">Male</option>
                                        <option value="female">Female</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_admission_date" class="form-label">Admission Date</label>
                                    <input type="date" class="form-control" id="edit_admission_date" name="admission_date">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_class" class="form-label">Class *</label>
                                    <select class="form-control" id="edit_class" name="class" required>
                                        <option value="">Select Branch First</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_section" class="form-label">Section</label>
                                    <input type="text" class="form-control" id="edit_section" name="section">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_branch_id" class="form-label">Branch *</label>
                                    <select class="form-control" id="edit_branch_id" name="branch_id" required>
                                        <option value="">Select Branch</option>
                                        <?php foreach ($branches as $branch): ?>
                                            <option value="<?php echo $branch['id']; ?>"><?php echo htmlspecialchars($branch['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                                                <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_place_of_residence" class="form-label">Place of Residence</label>
                                    <input type="text" class="form-control" id="edit_place_of_residence" name="place_of_residence">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_tribe_nationality" class="form-label">Tribe/Nationality</label>
                                    <input type="text" class="form-control" id="edit_tribe_nationality" name="tribe_nationality">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_address" class="form-label">Address</label>
                                    <input type="text" class="form-control" id="edit_address" name="address">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_religion" class="form-label">Religion</label>
                                    <select class="form-control" id="edit_religion" name="religion" onchange="handleReligionOther('edit_')">
                                        <option value="">Select Religion</option>
                                        <option value="Catholic">Catholic</option>
                                        <option value="Protestant">Protestant</option>
                                        <option value="Christian">Christian</option>
                                        <option value="Seventh-day Adventist">Seventh-day Adventist</option>
                                        <option value="Moslem">Moslem</option>
                                        <option value="Orthodox">Orthodox</option>
                                        <option value="Budhism">Budhism</option>
                                        <option value="Hindu">Hindu</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4" id="edit_religion_other_container" style="display: none;">
                                <div class="mb-3">
                                    <label for="edit_religion_other" class="form-label">Please specify religion</label>
                                    <input type="text" class="form-control" id="edit_religion_other" name="religion_other">
                                </div>
                            </div>
                        </div>
                        
                        <h5 class="mb-3 text-primary" id="edit_father_details_title">Father's Details</h5>
                        <div class="mb-3">
                            <label class="form-label">Is Father Alive?</label>
                            <div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="father_alive" id="edit_father_alive_yes" value="yes" onchange="toggleFatherDetails('edit_')">
                                    <label class="form-check-label" for="edit_father_alive_yes">Yes</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="father_alive" id="edit_father_alive_no" value="no" onchange="toggleFatherDetails('edit_')">
                                    <label class="form-check-label" for="edit_father_alive_no">No</label>
                                </div>
                            </div>
                        </div>
                        <div id="edit_father_details_section">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="edit_parent_name" class="form-label">Father's Name</label>
                                        <input type="text" class="form-control" id="edit_parent_name" name="parent_name">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_parent_phone" class="form-label">Father's Phone</label>
                                    <input type="tel" class="form-control" id="edit_parent_phone" name="parent_phone">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_parent_email" class="form-label">Father's Email</label>
                                    <input type="email" class="form-control" id="edit_parent_email" name="parent_email">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="edit_parent_occupation" class="form-label">Father's Occupation</label>
                                        <input type="text" class="form-control" id="edit_parent_occupation" name="parent_occupation">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="ms-3">
                        <h5 class="mb-3 text-primary" id="mother_details_title">Mother's Details</h5>
                        <div class="row">
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <label class="form-label">Is Mother Alive?</label>
                                    <div>
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="mother_alive" id="edit_mother_alive_yes" value="yes" onchange="toggleMotherDetails('edit_')" checked>
                                            <label class="form-check-label" for="edit_mother_alive_yes">Yes</label>
                                        </div>
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="mother_alive" id="edit_mother_alive_no" value="no" onchange="toggleMotherDetails('edit_')">
                                            <label class="form-check-label" for="edit_mother_alive_no">No</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        </div>
                        <div class="ms-3">
                        <div id="edit_mother_details_section">
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label for="edit_mother_name" class="form-label">Mother's Name</label>
                                        <input type="text" class="form-control" id="edit_mother_name" name="mother_name">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label for="edit_mother_phone" class="form-label">Mother's Phone</label>
                                        <input type="tel" class="form-control" id="edit_mother_phone" name="mother_phone">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label for="edit_mother_occupation" class="form-label">Mother's Occupation</label>
                                        <input type="text" class="form-control" id="edit_mother_occupation" name="mother_occupation">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="ms-3">
                        <!-- Additional Information -->
                        <h5 class="mb-3 text-primary">Additional Information</h5>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_former_school" class="form-label">Former School</label>
                                    <input type="text" class="form-control" id="edit_former_school" name="former_school">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_emergency_contact" class="form-label">Emergency Contact Person</label>
                                    <input type="text" class="form-control" id="edit_emergency_contact" name="emergency_contact">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_emergency_contact_relationship" class="form-label">Relationship</label>
                                    <select class="form-control" id="edit_emergency_contact_relationship" name="emergency_contact_relationship">
                                        <option value="">Select Relationship</option>
                                        <option value="Father">Father</option>
                                        <option value="Mother">Mother</option>
                                        <option value="Guardian">Guardian</option>
                                        <option value="Grandparent">Grandparent</option>
                                        <option value="Aunt">Aunt</option>
                                        <option value="Uncle">Uncle</option>
                                        <option value="Sister">Sister</option>
                                        <option value="Brother">Brother</option>
                                        <option value="Sibling">Sibling</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_emergency_contact_phone" class="form-label">Emergency Contact Phone</label>
                                    <input type="tel" class="form-control" id="edit_emergency_contact_phone" name="emergency_contact_phone">
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Were you specifically introduced to school by someone?</label>
                            <div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="introduced_by_someone" id="edit_introduced_by_someone_no" value="no" onchange="toggleIntroducedBySomeone('edit_')" checked>
                                    <label class="form-check-label" for="edit_introduced_by_someone_no">No</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="introduced_by_someone" id="edit_introduced_by_someone_yes" value="yes" onchange="toggleIntroducedBySomeone('edit_')">
                                    <label class="form-check-label" for="edit_introduced_by_someone_yes">Yes</label>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3" id="edit_introduced_by_someone_container" style="display: none;">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="edit_introducer_name" class="form-label">Name of that person</label>
                                        <input type="text" class="form-control" id="edit_introducer_name" name="introducer_name">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="edit_introducer_contact" class="form-label">Contact</label>
                                        <input type="text" class="form-control" id="edit_introducer_contact" name="introducer_contact">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Any Health Problems?</label>
                            <div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="health_problems" id="edit_health_problems_no" value="no" onchange="toggleHealthProblems('edit_')" checked>
                                    <label class="form-check-label" for="edit_health_problems_no">No</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="health_problems" id="edit_health_problems_yes" value="yes" onchange="toggleHealthProblems('edit_')">
                                    <label class="form-check-label" for="edit_health_problems_yes">Yes</label>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3" id="edit_health_problems_container" style="display: none;">
                            <label for="edit_health_problems_details" class="form-label">Please specify health problems</label>
                            <textarea class="form-control" id="edit_health_problems_details" name="health_problems_details" rows="3"></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label for="edit_additional_details" class="form-label">Any Additional Details</label>
                            <textarea class="form-control" id="edit_additional_details" name="additional_details" rows="3" placeholder="Enter any additional information about the student..."></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label for="edit_school_relatives" class="form-label">Student's School Relatives</label>
                            <textarea class="form-control" id="edit_school_relatives" name="school_relatives" rows="3" placeholder="List any relatives of student who are also students at this school..."></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Student Residence Type</label>
                            <div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="student_type" id="edit_student_type_day" value="day">
                                    <label class="form-check-label" for="edit_student_type_day">Day Scholar</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="student_type" id="edit_student_type_boarding" value="boarding">
                                    <label class="form-check-label" for="edit_student_type_boarding">Boarding Student</label>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="edit_is_active" name="is_active">
                                <label class="form-check-label" for="edit_is_active">
                                    Active Student
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Student</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteStudentModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Delete</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete student "<span id="delete_student_name"></span>"?</p>
                    <p class="text-danger">This action cannot be undone and will also delete all associated academic and financial records.</p>
                </div>
                <form method="POST" action="" id="deleteStudentForm">
                    <input type="hidden" name="action" value="delete_student">
                    <input type="hidden" name="student_id" id="delete_student_id">
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Delete Student</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    </div>

    <!-- View Student Details Modal (must be outside other modals) -->
    <div class="modal fade" id="viewStudentModal" tabindex="-1" aria-labelledby="viewStudentModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="viewStudentModalLabel">Student Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="view_admission_number" class="form-label">Admission Number</label>
                                <input type="text" class="form-control" id="view_admission_number" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_full_name" class="form-label">Full Name</label>
                                <input type="text" class="form-control" id="view_full_name" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_date_of_birth" class="form-label">Date of Birth</label>
                                <input type="text" class="form-control" id="view_date_of_birth" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_age" class="form-label">Age</label>
                                <input type="text" class="form-control" id="view_age" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_gender" class="form-label">Gender</label>
                                <input type="text" class="form-control" id="view_gender" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_address" class="form-label">Address</label>
                                <input type="text" class="form-control" id="view_address" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_place_of_residence" class="form-label">Place of Residence</label>
                                <input type="text" class="form-control" id="view_place_of_residence" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_tribe_nationality" class="form-label">Tribe/Nationality</label>
                                <input type="text" class="form-control" id="view_tribe_nationality" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_religion" class="form-label">Religion</label>
                                <input type="text" class="form-control" id="view_religion" readonly>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="view_class" class="form-label">Class</label>
                                <input type="text" class="form-control" id="view_class" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_admission_date" class="form-label">Admission Date</label>
                                <input type="text" class="form-control" id="view_admission_date" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_branch_name" class="form-label">Branch</label>
                                <input type="text" class="form-control" id="view_branch_name" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_status" class="form-label">Status</label>
                                <input type="text" class="form-control" id="view_status" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_student_type" class="form-label">Student Residence Type</label>
                                <input type="text" class="form-control" id="view_student_type" readonly>
                            </div>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-md-12">
                            <h6 class="text-primary mb-3">Additional Information</h6>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="view_other_names" class="form-label">Other Names</label>
                                <input type="text" class="form-control" id="view_other_names" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_religion_other" class="form-label">Religion (Other)</label>
                                <input type="text" class="form-control" id="view_religion_other" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_former_school" class="form-label">Former School</label>
                                <input type="text" class="form-control" id="view_former_school" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_health_problems_details" class="form-label">Health Problems</label>
                                <input type="text" class="form-control" id="view_health_problems_details" readonly>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="view_additional_details" class="form-label">Additional Details</label>
                                <input type="text" class="form-control" id="view_additional_details" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_school_relatives" class="form-label">School Relatives</label>
                                <input type="text" class="form-control" id="view_school_relatives" readonly>
                            </div>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-md-12">
                            <h6 class="text-primary mb-3">Parent / Guardian Information</h6>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="view_parent_name" class="form-label">Father's Name</label>
                                <input type="text" class="form-control" id="view_parent_name" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_parent_phone" class="form-label">Father's Phone</label>
                                <input type="text" class="form-control" id="view_parent_phone" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_parent_email" class="form-label">Father's Email</label>
                                <input type="text" class="form-control" id="view_parent_email" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_parent_occupation" class="form-label">Father's Occupation</label>
                                <input type="text" class="form-control" id="view_parent_occupation" readonly>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="view_mother_name" class="form-label">Mother's Name</label>
                                <input type="text" class="form-control" id="view_mother_name" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_mother_phone" class="form-label">Mother's Phone</label>
                                <input type="text" class="form-control" id="view_mother_phone" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_mother_occupation" class="form-label">Mother's Occupation</label>
                                <input type="text" class="form-control" id="view_mother_occupation" readonly>
                            </div>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-md-12">
                            <h6 class="text-primary mb-3">Emergency Contact</h6>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="view_emergency_contact" class="form-label">Emergency Contact Person</label>
                                <input type="text" class="form-control" id="view_emergency_contact" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_emergency_contact_phone" class="form-label">Emergency Contact Phone</label>
                                <input type="text" class="form-control" id="view_emergency_contact_phone" readonly>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="view_emergency_contact_relationship" class="form-label">Relationship</label>
                                <input type="text" class="form-control" id="view_emergency_contact_relationship" readonly>
                            </div>
                            <div class="mb-3">
                                <label for="view_introduced_by_someone" class="form-label">Introduced By Someone</label>
                                <input type="text" class="form-control" id="view_introduced_by_someone" readonly>
                            </div>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="view_introducer_name" class="form-label">Introducer Name</label>
                                <input type="text" class="form-control" id="view_introducer_name" readonly>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="view_introducer_contact" class="form-label">Introducer Contact</label>
                                <input type="text" class="form-control" id="view_introducer_contact" readonly>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-outline-dark" onclick="printStudentDetails()">
                        <i class="fas fa-print"></i> Print
                    </button>
                    <button type="button" class="btn btn-primary" onclick="editStudentFromView()">
                        <i class="fas fa-edit"></i> Edit Student
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>

    <!-- â”€â”€ Fee Discounts & Exemptions Modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
    <div class="modal fade" id="discountModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title"><i class="fas fa-percent me-2"></i>Fee Discounts &amp; Exemptions</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="discount_student_name" class="fw-bold text-primary mb-3 fs-6"></div>

                    <!-- Existing discounts -->
                    <div id="discount_list_wrap">
                        <h6 class="border-bottom pb-1 mb-2">Current Discounts / Exemptions</h6>
                        <div id="discount_list_content">
                            <p class="text-muted small">Loading...</p>
                        </div>
                    </div>

                    <hr>

                    <!-- Add new discount -->
                    <h6 class="border-bottom pb-1 mb-3">Add New Discount / Exemption</h6>
                    <form id="discountAddForm" method="POST" action="">
                        <input type="hidden" name="action" value="save_discount">
                        <input type="hidden" name="student_id" id="discount_student_id">

                        <div class="row g-2 mb-2">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Fee Item to Discount</label>
                                <select class="form-select" name="fee_key" id="d_fee_key" required>
                                    <?php foreach ($discount_fee_options as $k => $label): ?>
                                        <option value="<?php echo $k; ?>"><?php echo htmlspecialchars($label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">Choose "Entire Fee" to discount the full term bill.</small>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-semibold">Discount Type</label>
                                <select class="form-select" name="discount_type" id="d_type" onchange="updateDiscountLabel()">
                                    <option value="percentage">Percentage (%)</option>
                                    <option value="fixed">Fixed Amount (UGX)</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-semibold" id="d_value_label">Discount %</label>
                                <input type="number" class="form-control" name="discount_value" id="d_value"
                                       min="0" step="1" placeholder="e.g. 50" required>
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Applies To</label>
                                <select class="form-select" name="scope" id="d_scope" onchange="toggleDiscountScope()">
                                    <option value="ongoing">Ongoing (every term)</option>
                                    <option value="term">Specific Term only</option>
                                </select>
                            </div>
                            <div class="col-md-4" id="d_term_wrap" style="display:none;">
                                <label class="form-label fw-semibold">Term</label>
                                <select class="form-select" name="discount_term" id="d_term">
                                    <option value="First Term">First Term</option>
                                    <option value="Second Term">Second Term</option>
                                    <option value="Third Term">Third Term</option>
                                </select>
                            </div>
                            <div class="col-md-4" id="d_year_wrap" style="display:none;">
                                <label class="form-label fw-semibold">Academic Year</label>
                                <input type="text" class="form-control" name="discount_year" id="d_year"
                                       placeholder="e.g. 2024/2025"
                                       value="<?php echo htmlspecialchars(get_current_academic_year()); ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Reason / Note</label>
                            <input type="text" class="form-control" name="reason" placeholder="e.g. Staff child discount, Scholarship, School van exemption...">
                        </div>

                        <div class="d-flex justify-content-end">
                            <button type="submit" class="btn btn-warning">
                                <i class="fas fa-plus me-1"></i>Save Discount
                            </button>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Discount data for JS (all active discounts keyed by student_id) -->
    <?php
    $all_discounts_stmt = $db->prepare("SELECT * FROM student_fee_discounts ORDER BY student_id, fee_key, id");
    $all_discounts_stmt->execute();
    $all_discounts_raw = $all_discounts_stmt->fetchAll(PDO::FETCH_ASSOC);
    $all_discounts_by_student = [];
    foreach ($all_discounts_raw as $d) {
        $all_discounts_by_student[$d['student_id']][] = $d;
    }
    ?>
    <script>
    const ALL_DISCOUNTS = <?php echo json_encode($all_discounts_by_student, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP); ?>;
    const DISCOUNT_FEE_LABELS = <?php echo json_encode($discount_fee_options, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP); ?>;
    const CURRENT_TERM = <?php echo json_encode(get_current_term()); ?>;
    const CURRENT_YEAR = <?php echo json_encode(get_current_academic_year()); ?>;

    function openDiscountModal(studentId, studentName) {
        document.getElementById('discount_student_id').value = studentId;
        document.getElementById('discount_student_name').textContent = studentName;
        renderDiscountList(studentId);
        const modal = new bootstrap.Modal(document.getElementById('discountModal'));
        modal.show();
    }

    function renderDiscountList(studentId) {
        const wrap = document.getElementById('discount_list_content');
        const discounts = ALL_DISCOUNTS[studentId] || [];
        if (!discounts.length) {
            wrap.innerHTML = '<p class="text-muted small fst-italic">No discounts or exemptions set.</p>';
            return;
        }
        let html = '<div class="table-responsive"><table class="table table-sm table-bordered align-middle mb-0"><thead class="table-warning"><tr>'
            + '<th>Fee Item</th><th>Type</th><th>Value</th><th>Scope</th><th>Reason</th><th>Status</th><th></th>'
            + '</tr></thead><tbody>';
        discounts.forEach(d => {
            const feeLabel = DISCOUNT_FEE_LABELS[d.fee_key] || d.fee_key;
            const valStr   = d.discount_type === 'percentage' ? d.discount_value + '%' : 'UGX ' + Number(d.discount_value).toLocaleString();
            const scope    = d.scope === 'ongoing' ? '<span class="badge bg-success">Ongoing</span>'
                           : `<span class="badge bg-info text-dark">${d.term || ''} ${d.academic_year || ''}</span>`;
            const status   = d.is_active == 1
                           ? '<span class="badge bg-success">Active</span>'
                           : '<span class="badge bg-secondary">Paused</span>';
            html += `<tr>
                <td>${feeLabel}</td>
                <td>${d.discount_type === 'percentage' ? 'Percent' : 'Fixed'}</td>
                <td><strong>${valStr}</strong></td>
                <td>${scope}</td>
                <td><small>${d.reason || 'â€”'}</small></td>
                <td>${status}</td>
                <td>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Remove this discount?')">
                        <input type="hidden" name="action" value="delete_discount">
                        <input type="hidden" name="discount_id" value="${d.id}">
                        <button class="btn btn-sm btn-outline-danger" title="Remove"><i class="fas fa-trash"></i></button>
                    </form>
                    <form method="POST" class="d-inline ms-1">
                        <input type="hidden" name="action" value="toggle_discount">
                        <input type="hidden" name="discount_id" value="${d.id}">
                        <button class="btn btn-sm btn-outline-secondary" title="${d.is_active==1?'Pause':'Activate'}">
                            <i class="fas fa-${d.is_active==1?'pause':'play'}"></i>
                        </button>
                    </form>
                </td>
            </tr>`;
        });
        html += '</tbody></table></div>';
        wrap.innerHTML = html;
    }

    function updateDiscountLabel() {
        const t = document.getElementById('d_type').value;
        document.getElementById('d_value_label').textContent = t === 'percentage' ? 'Discount %' : 'Amount (UGX)';
        document.getElementById('d_value').placeholder = t === 'percentage' ? 'e.g. 50' : 'e.g. 50000';
        document.getElementById('d_value').max = t === 'percentage' ? 100 : '';
    }

    function toggleDiscountScope() {
        const isterm = document.getElementById('d_scope').value === 'term';
        document.getElementById('d_term_wrap').style.display = isterm ? '' : 'none';
        document.getElementById('d_year_wrap').style.display = isterm ? '' : 'none';
    }

    // â”€â”€ Registration-time discount builder â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    let regDiscountCount = 0;
    const FEE_KEY_LABELS = <?php echo json_encode($discount_fee_options, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP); ?>;

    function addRegistrationDiscount() {
        regDiscountCount++;
        const idx = regDiscountCount;
        const feeOpts = Object.entries(FEE_KEY_LABELS).map(([k,v]) =>
            `<option value="${k}">${v}</option>`).join('');
        const row = document.createElement('div');
        row.className = 'border rounded p-2 mb-2 bg-light position-relative';
        row.id = `reg_d_row_${idx}`;
        row.innerHTML = `
            <button type="button" class="btn-close position-absolute top-0 end-0 m-1"
                    onclick="document.getElementById('reg_d_row_${idx}').remove()" title="Remove"></button>
            <div class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold mb-0">Fee Item</label>
                    <select class="form-select form-select-sm" name="reg_discount_fee_key[]">${feeOpts}</select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-0">Type</label>
                    <select class="form-select form-select-sm" name="reg_discount_type[]"
                            onchange="updateRegDiscountLabel(this)">
                        <option value="percentage">%</option>
                        <option value="fixed">UGX</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-0" id="reg_d_lbl_${idx}">Value %</label>
                    <input type="number" class="form-control form-control-sm" name="reg_discount_value[]"
                           min="0" step="1" placeholder="e.g. 50" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-0">Applies To</label>
                    <select class="form-select form-select-sm" name="reg_discount_scope[]"
                            onchange="toggleRegScope(this, ${idx})">
                        <option value="ongoing">Ongoing</option>
                        <option value="term">This Term</option>
                    </select>
                </div>
                <div class="col-md-6 mt-1">
                    <label class="form-label small fw-semibold mb-0">Reason</label>
                    <input type="text" class="form-control form-control-sm" name="reg_discount_reason[]"
                           placeholder="e.g. Staff child, Scholarship...">
                </div>
                <div class="col-md-3 mt-1" id="reg_d_term_${idx}" style="display:none;">
                    <label class="form-label small fw-semibold mb-0">Term</label>
                    <select class="form-select form-select-sm" name="reg_discount_term[]">
                        <option value="First Term">First Term</option>
                        <option value="Second Term">Second Term</option>
                        <option value="Third Term">Third Term</option>
                    </select>
                </div>
                <div class="col-md-3 mt-1" id="reg_d_year_${idx}" style="display:none;">
                    <label class="form-label small fw-semibold mb-0">Year</label>
                    <input type="text" class="form-control form-control-sm" name="reg_discount_year[]"
                           placeholder="e.g. 2024/2025" value="${CURRENT_YEAR}">
                </div>
            </div>`;
        document.getElementById('reg_discount_list').querySelector('p')?.remove();
        document.getElementById('reg_discount_list').appendChild(row);
    }

    function updateRegDiscountLabel(sel) {
        const row  = sel.closest('.border');
        const lbl  = row.querySelector('label[id^="reg_d_lbl_"]');
        const inp  = row.querySelector('input[type="number"]');
        if (sel.value === 'fixed') {
            if (lbl) lbl.textContent = 'Amount UGX';
            if (inp) { inp.placeholder = 'e.g. 50000'; inp.removeAttribute('max'); }
        } else {
            if (lbl) lbl.textContent = 'Value %';
            if (inp) { inp.placeholder = 'e.g. 50'; inp.max = 100; }
        }
    }

    function toggleRegScope(sel, idx) {
        const isterm = sel.value === 'term';
        document.getElementById(`reg_d_term_${idx}`).style.display = isterm ? '' : 'none';
        document.getElementById(`reg_d_year_${idx}`).style.display = isterm ? '' : 'none';
    }
    </script>

    <script>
        const STUDENTS_DATA = <?php echo $students_json; ?>;
        const SCHOOL_NAME = <?php echo json_encode(APP_NAME, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;

        // Handle admission number boxes
        function setupAdmissionNumberBoxes(containerId, hiddenFieldId) {
            const container = document.getElementById(containerId);
            const hiddenField = document.getElementById(hiddenFieldId);
            if (!container || !hiddenField) {
                return function() {};
            }

            if (container.dataset.admissionBound === '1' && typeof container._syncAdmissionNumber === 'function') {
                return container._syncAdmissionNumber;
            }
            container.dataset.admissionBound = '1';

            const boxes = container.querySelectorAll('input');
            
            boxes.forEach((box, index) => {
                box.addEventListener('input', function(e) {
                    const value = e.target.value;
                    if (value.length > 1) {
                        const chars = value.slice(0, boxes.length - index).split('');
                        chars.forEach((char, offset) => {
                            if (boxes[index + offset]) {
                                boxes[index + offset].value = char;
                            }
                        });
                        const nextIndex = Math.min(index + chars.length, boxes.length - 1);
                        boxes[nextIndex].focus();
                    } else if (value.length === 1 && index < boxes.length - 1) {
                        boxes[index + 1].focus();
                    }
                    updateHiddenField();
                });
                
                box.addEventListener('keydown', function(e) {
                    if (e.key === 'Backspace' && e.target.value === '' && index > 0) {
                        boxes[index - 1].focus();
                    }
                });
                
                box.addEventListener('paste', function(e) {
                    e.preventDefault();
                    const pastedData = e.clipboardData.getData('text').slice(0, 8);
                    for (let i = 0; i < pastedData.length && i < boxes.length; i++) {
                        boxes[i].value = pastedData[i];
                    }
                    updateHiddenField();
                    if (pastedData.length < boxes.length) {
                        boxes[pastedData.length].focus();
                    }
                });
            });
            
            function updateHiddenField() {
                let admissionNumber = '';
                boxes.forEach(box => {
                    admissionNumber += box.value;
                });
                hiddenField.value = admissionNumber;
            }

            container._syncAdmissionNumber = updateHiddenField;
            return updateHiddenField;
        }

        function syncAdmissionNumberFromBoxes(containerId, hiddenFieldId) {
            const container = document.getElementById(containerId);
            const hiddenField = document.getElementById(hiddenFieldId);
            if (!container || !hiddenField) {
                return '';
            }
            if (typeof container._syncAdmissionNumber === 'function') {
                container._syncAdmissionNumber();
                return hiddenField.value;
            }
            let admissionNumber = '';
            container.querySelectorAll('input').forEach(box => {
                admissionNumber += box.value;
            });
            hiddenField.value = admissionNumber;
            return admissionNumber;
        }

        function setAdmissionNumberBoxes(containerId, hiddenFieldId, admissionNumber) {
            const value = (admissionNumber || '').toString();
            const hiddenField = document.getElementById(hiddenFieldId);
            if (hiddenField) {
                hiddenField.value = value;
            }
            const boxes = document.querySelectorAll(`#${containerId} input`);
            boxes.forEach((box, index) => {
                box.value = value[index] || '';
            });
            syncAdmissionNumberFromBoxes(containerId, hiddenFieldId);
        }
        
        // Fix modals accidentally nested inside the Add Student modal (broken HTML)
        function relocateModalsToBody() {
            let nestedModal = document.querySelector('.modal .modal');
            while (nestedModal) {
                document.body.appendChild(nestedModal);
                nestedModal = document.querySelector('.modal .modal');
            }
            document.querySelectorAll('.modal').forEach(function(modal) {
                if (modal.parentElement !== document.body) {
                    document.body.appendChild(modal);
                }
            });
        }

        // Setup admission number boxes for add modal
        document.addEventListener('DOMContentLoaded', function() {
            relocateModalsToBody();
            setupAdmissionNumberBoxes('admission_number_boxes', 'admission_number');
            calculateAge();

            const dateOfBirthInput = document.getElementById('date_of_birth');
            if (dateOfBirthInput) {
                dateOfBirthInput.addEventListener('input', calculateAge);
                dateOfBirthInput.addEventListener('change', calculateAge);
            }

            const editDateOfBirthInput = document.getElementById('edit_date_of_birth');
            if (editDateOfBirthInput) {
                editDateOfBirthInput.addEventListener('input', calculateEditAge);
                editDateOfBirthInput.addEventListener('change', calculateEditAge);
            }

            const addStudentForm = document.getElementById('addStudentForm');
            if (addStudentForm) {
                addStudentForm.addEventListener('submit', function(e) {
                    syncAdmissionNumberFromBoxes('admission_number_boxes', 'admission_number');

                    const admissionNumber = document.getElementById('admission_number').value.trim();
                    const fullName = document.getElementById('full_name').value.trim();
                    const classValue = document.getElementById('class').value.trim();
                    const branchId = document.getElementById('branch_id').value;

                    if (!admissionNumber || !fullName || !classValue || !branchId) {
                        e.preventDefault();
                        alert('Admission number, full name, class, and branch are required.');
                    }
                });
            }

            // Initialize form toggle states
            toggleFatherDetails();
            toggleMotherDetails();
            toggleHealthProblems();
            toggleIntroducedBySomeone();

            const viewModalElement = document.getElementById('viewStudentModal');
            if (viewModalElement) {
                viewModalElement.addEventListener('show.bs.modal', function(event) {
                    const trigger = event.relatedTarget;
                    if (!trigger || !trigger.classList.contains('view-student-btn')) {
                        return;
                    }
                    populateViewStudent(trigger.getAttribute('data-student-id'));
                });
            }

            ['editStudentModal', 'deleteStudentModal'].forEach(function(modalId) {
                const modalElement = document.getElementById(modalId);
                if (modalElement) {
                    modalElement.addEventListener('hidden.bs.modal', cleanupModalState);
                }
            });
        });
        
        function editStudent(id) {
            const students = STUDENTS_DATA;
            const student = students.find(s => s.id == id);
            
            if (student) {
                try {
                    document.getElementById('edit_student_id').value = student.id;
                    document.getElementById('edit_full_name').value = student.full_name;
                    document.getElementById('edit_other_names').value = student.other_names || '';
                    document.getElementById('edit_date_of_birth').value = student.date_of_birth || '';
                    document.getElementById('edit_age').value = calculateAgeFromBirthDate(student.date_of_birth);
                    document.getElementById('edit_gender').value = student.gender || '';
                    document.getElementById('edit_admission_date').value = student.admission_date || '';
                    document.getElementById('edit_branch_id').value = student.branch_id ? String(student.branch_id) : '';
                    
                    setAdmissionNumberBoxes('edit_admission_number_boxes', 'edit_admission_number', student.admission_number);
                    setupAdmissionNumberBoxes('edit_admission_number_boxes', 'edit_admission_number');
                    
                    loadClasses(student.branch_id, 'edit_class', student.class);
                    
                    document.getElementById('edit_section').value = student.section || '';
                    document.getElementById('edit_parent_name').value = student.parent_name || '';
                    document.getElementById('edit_parent_phone').value = student.parent_phone || '';
                    document.getElementById('edit_parent_email').value = student.parent_email || '';
                    document.getElementById('edit_parent_occupation').value = student.parent_occupation || '';
                    document.getElementById('edit_mother_name').value = student.mother_name || '';
                    document.getElementById('edit_mother_phone').value = student.mother_phone || '';
                    document.getElementById('edit_mother_occupation').value = student.mother_occupation || '';
                    document.getElementById('edit_is_active').checked = Boolean(Number(student.is_active));
                    document.getElementById('edit_address').value = student.address || '';
                    document.getElementById('edit_place_of_residence').value = student.place_of_residence || '';
                    document.getElementById('edit_tribe_nationality').value = student.tribe_nationality || '';
                    document.getElementById('edit_former_school').value = student.former_school || '';
                    document.getElementById('edit_emergency_contact').value = student.emergency_contact || '';
                    document.getElementById('edit_emergency_contact_phone').value = student.emergency_contact_phone || '';
                    document.getElementById('edit_emergency_contact_relationship').value = student.emergency_contact_relationship || '';
                    document.getElementById('edit_additional_details').value = student.additional_details || '';
                    document.getElementById('edit_school_relatives').value = student.school_relatives || '';
                    document.getElementById(student.student_type === 'boarding' ? 'edit_student_type_boarding' : 'edit_student_type_day').checked = true;
                    
                    // Handle introduced by someone field
                    if (student.introduced_by_someone === 'yes' || student.introducer_name) {
                        document.getElementById('edit_introduced_by_someone_yes').checked = true;
                        document.getElementById('edit_introducer_name').value = student.introducer_name || '';
                        document.getElementById('edit_introducer_contact').value = student.introducer_contact || '';
                        toggleIntroducedBySomeone('edit_');
                    } else {
                        document.getElementById('edit_introduced_by_someone_no').checked = true;
                        toggleIntroducedBySomeone('edit_');
                    }
                    
                    // Handle religion field
                    if (student.religion && student.religion !== 'Other') {
                        document.getElementById('edit_religion').value = student.religion;
                    } else if (student.religion === 'Other' || student.religion_other) {
                        document.getElementById('edit_religion').value = 'Other';
                    } else {
                        document.getElementById('edit_religion').value = '';
                    }
                    document.getElementById('edit_religion_other').value = student.religion_other || '';
                    handleReligionOther('edit_');
                    
                    // Handle health problems field
                    if (student.health_problems_details) {
                        document.getElementById('edit_health_problems_yes').checked = true;
                    } else {
                        document.getElementById('edit_health_problems_no').checked = true;
                    }
                    document.getElementById('edit_health_problems_details').value = student.health_problems_details || '';
                    toggleHealthProblems('edit_');
                    
                    // Handle parent/mother alive status (default to yes if details exist)
                    const fatherAliveYes = document.getElementById('edit_father_alive_yes');
                    const motherAliveYes = document.getElementById('edit_mother_alive_yes');
                    if (fatherAliveYes) {
                        if (student.parent_name || student.parent_phone) {
                            fatherAliveYes.checked = true;
                        } else {
                            document.getElementById('edit_father_alive_no').checked = true;
                        }
                        toggleFatherDetails('edit_');
                    }
                    if (motherAliveYes) {
                        if (student.mother_name || student.mother_phone) {
                            motherAliveYes.checked = true;
                        } else {
                            document.getElementById('edit_mother_alive_no').checked = true;
                        }
                        toggleMotherDetails('edit_');
                    }
                    showBootstrapModal('editStudentModal');
                } catch (error) {
                    console.error('Error showing edit modal:', error);
                    alert('Error opening edit modal: ' + error.message);
                }
            } else {
                alert('Student not found with ID: ' + id);
            }
        }

        
        function deleteStudent(id, name) {
            try {
                document.getElementById('delete_student_id').value = id;
                document.getElementById('delete_student_name').textContent = name;
                showBootstrapModal('deleteStudentModal');
            } catch (error) {
                console.error('Error showing delete modal:', error);
                if (confirm('Are you sure you want to delete student "' + name + '"? This action cannot be undone.')) {
                    // Fallback: submit delete form directly
                    document.getElementById('delete_student_id').value = id;
                    document.getElementById('deleteStudentForm').submit();
                }
            }
        }

        let currentViewingStudentId = null;

        function cleanupModalState() {
            if (document.querySelector('.modal.show')) {
                return;
            }
            document.querySelectorAll('.modal-backdrop').forEach(function(backdrop) {
                backdrop.remove();
            });
            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('overflow');
            document.body.style.removeProperty('padding-right');
        }

        function showBootstrapModal(modalId) {
            const modalElement = document.getElementById(modalId);
            if (!modalElement) {
                throw new Error('Modal not found: ' + modalId);
            }
            return bootstrap.Modal.getOrCreateInstance(modalElement).show();
        }

        // Helper function to capitalize first letter (like PHP ucfirst)
        function ucfirst(str) {
            if (!str) return str;
            return str.charAt(0).toUpperCase() + str.slice(1).toLowerCase();
        }

        function populateViewStudent(id) {
            const student = STUDENTS_DATA.find(s => String(s.id) === String(id));

            if (!student) {
                alert('Student not found with ID: ' + id);
                return;
            }

            currentViewingStudentId = id;

            const setViewField = (fieldId, value) => {
                const field = document.getElementById(fieldId);
                if (field) {
                    field.value = value ?? 'N/A';
                }
            };

            setViewField('view_admission_number', student.admission_number || 'N/A');
            setViewField('view_full_name', student.full_name || 'N/A');
            setViewField('view_date_of_birth', student.date_of_birth || 'N/A');
            setViewField('view_age', calculateAgeFromBirthDate(student.date_of_birth) || 'N/A');
            setViewField('view_gender', student.gender ? ucfirst(student.gender) : 'N/A');
            setViewField('view_address', student.address || 'N/A');
            setViewField('view_place_of_residence', student.place_of_residence || 'N/A');
            setViewField('view_tribe_nationality', student.tribe_nationality || 'N/A');
            setViewField('view_religion', student.religion || 'N/A');
            setViewField('view_class', student.class || 'N/A');
            setViewField('view_admission_date', student.admission_date || 'N/A');
            setViewField('view_branch_name', student.branch_name || 'N/A');
            setViewField('view_status', student.is_active ? 'Active' : 'Inactive');
            setViewField('view_student_type', student.student_type === 'boarding' ? 'Boarding Student' : 'Day Scholar');
            setViewField('view_parent_name', student.parent_name || 'N/A');
            setViewField('view_parent_phone', student.parent_phone || 'N/A');
            setViewField('view_parent_email', student.parent_email || 'N/A');
            setViewField('view_parent_occupation', student.parent_occupation || 'N/A');
            setViewField('view_mother_name', student.mother_name || 'N/A');
            setViewField('view_mother_phone', student.mother_phone || 'N/A');
            setViewField('view_mother_occupation', student.mother_occupation || 'N/A');
            setViewField('view_other_names', student.other_names || 'N/A');
            setViewField('view_religion_other', student.religion_other || 'N/A');
            setViewField('view_former_school', student.former_school || 'N/A');
            setViewField('view_health_problems_details', student.health_problems_details || 'N/A');
            setViewField('view_additional_details', student.additional_details || 'N/A');
            setViewField('view_school_relatives', student.school_relatives || 'N/A');
            setViewField('view_emergency_contact', student.emergency_contact || 'N/A');
            setViewField('view_emergency_contact_phone', student.emergency_contact_phone || 'N/A');
            setViewField('view_emergency_contact_relationship', student.emergency_contact_relationship || 'N/A');
            setViewField('view_introduced_by_someone', student.introduced_by_someone ? ucfirst(student.introduced_by_someone) : 'N/A');
            setViewField('view_introducer_name', student.introducer_name || 'N/A');
            setViewField('view_introducer_contact', student.introducer_contact || 'N/A');
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text == null || text === '' ? 'N/A' : String(text);
            return div.innerHTML;
        }

        function printDetailRow(label, value) {
            return `<tr><th>${escapeHtml(label)}</th><td>${escapeHtml(value)}</td></tr>`;
        }

        function printStudentDetails() {
            if (!currentViewingStudentId) {
                alert('No student selected to print.');
                return;
            }

            const student = STUDENTS_DATA.find(s => String(s.id) === String(currentViewingStudentId));
            if (!student) {
                alert('Student data not found.');
                return;
            }

            const printedAt = new Date().toLocaleString();
            const classDisplay = student.section
                ? (student.class || 'N/A') + ' - ' + student.section
                : (student.class || 'N/A');

            let html = '<!DOCTYPE html>' +
                '<html lang="en">' +
                '<head>' +
                '<meta charset="UTF-8">' +
                '<title>Student Details - ' + escapeHtml(student.full_name) + '</title>' +
                '<style>' +
                '* { box-sizing: border-box; }' +
                'body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 24px; line-height: 1.45; }' +
                '.header { text-align: center; border-bottom: 2px solid #007bff; padding-bottom: 12px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px; }' +
                '.header-left { max-width: calc(100% - 180px); }' +
                '.header h1 { margin: 0 0 6px; font-size: 22px; }' +
                '.header p { margin: 0; color: #555; font-size: 13px; }' +
                '.passport-photo { display: flex; justify-content: center; align-items: center; width: 150px; min-height: 180px; border: 2px dashed #007bff; padding: 10px; text-align: center; font-size: 12px; color: #555; background: #f9f9f9; }' +
                '.passport-photo-box { width: 100%; height: 100%; display: flex; justify-content: center; align-items: center; padding: 6px; }' +
                'h2 { font-size: 15px; margin: 22px 0 8px; color: #007bff; border-bottom: 1px solid #ddd; padding-bottom: 4px; }' +
                'table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }' +
                'th, td { border: 1px solid #ccc; padding: 8px 10px; text-align: left; vertical-align: top; font-size: 13px; }' +
                'th { width: 38%; background: #f5f5f5; font-weight: 600; }' +
                '.footer { margin-top: 28px; font-size: 11px; color: #666; text-align: center; }' +
                '@media print { body { margin: 12mm; } .no-print { display: none; } }' +
                '</style>' +
                '</head>' +
                '<body>' +
                '<div class="header">' +
                '<div class="header-left">' +
                '<h1>' + escapeHtml(SCHOOL_NAME) + '</h1>' +
                '<p>Student Details Record</p>' +
                '<p>Printed: ' + escapeHtml(printedAt) + '</p>' +
                '</div>' +
                '<div class="passport-photo">' +
                '<div class="passport-photo-box">Passport Photo</div>' +
                '</div>' +
                '</div>' +
                '<h2>Student Information</h2>' +
                '<table>' +
                printDetailRow('Admission Number', student.admission_number) +
                printDetailRow('Full Name', student.full_name) +
                printDetailRow('Other Names', student.other_names) +
                printDetailRow('Date of Birth', student.date_of_birth) +
                printDetailRow('Age', calculateAgeFromBirthDate(student.date_of_birth) || 'N/A') +
                printDetailRow('Gender', student.gender ? ucfirst(student.gender) : 'N/A') +
                printDetailRow('Class', classDisplay) +
                printDetailRow('Branch', student.branch_name) +
                printDetailRow('Admission Date', student.admission_date) +
                printDetailRow('Status', student.is_active ? 'Active' : 'Inactive') +
                printDetailRow('Student Residence Type', student.student_type === 'boarding' ? 'Boarding Student' : 'Day Scholar') +
                printDetailRow('Address', student.address) +
                printDetailRow('Place of Residence', student.place_of_residence) +
                printDetailRow('Tribe / Nationality', student.tribe_nationality) +
                printDetailRow('Religion', student.religion) +
                printDetailRow('Religion (Other)', student.religion_other) +
                printDetailRow('Former School', student.former_school) +
                printDetailRow('Health Problems', student.health_problems_details) +
                printDetailRow('Additional Details', student.additional_details) +
                printDetailRow('School Relatives', student.school_relatives) +
                printDetailRow('Introduced By Someone', student.introduced_by_someone ? ucfirst(student.introduced_by_someone) : 'N/A') +
                printDetailRow('Introducer Name', student.introducer_name) +
                printDetailRow('Introducer Contact', student.introducer_contact) +
                '</table>' +
                '<h2>Parent / Guardian Information</h2>' +
                '<table>' +
                printDetailRow("Father's Name", student.parent_name) +
                printDetailRow("Father's Phone", student.parent_phone) +
                printDetailRow("Father's Email", student.parent_email) +
                printDetailRow("Father's Occupation", student.parent_occupation) +
                printDetailRow("Mother's Name", student.mother_name) +
                printDetailRow("Mother's Phone", student.mother_phone) +
                printDetailRow("Mother's Occupation", student.mother_occupation) +
                '</table>' +
                '<h2>Emergency Contact Information</h2>' +
                '<table>' +
                printDetailRow('Emergency Contact', student.emergency_contact) +
                printDetailRow('Emergency Contact Phone', student.emergency_contact_phone) +
                printDetailRow('Emergency Contact Relationship', student.emergency_contact_relationship) +
                '</table>' +
                '<div class="footer">This document was generated from ' + escapeHtml(SCHOOL_NAME) + '.</div>' +
                '</body>' +
                '</html>';

            const printWindow = window.open('about:blank', '_blank', 'width=900,height=700');
            if (!printWindow) {
                alert('Please allow pop-ups to print student details.');
                return;
            }
            printWindow.document.open();
            printWindow.document.write(html);
            printWindow.document.close();
            printWindow.focus();

            printWindow.onload = function() {
                printWindow.print();
            };
            printWindow.onafterprint = function() {
                printWindow.close();
            };
        }

        function editStudentFromView() {
            if (!currentViewingStudentId) {
                return;
            }

            const viewModalElement = document.getElementById('viewStudentModal');
            const viewModal = bootstrap.Modal.getInstance(viewModalElement);
            const studentId = currentViewingStudentId;

            if (viewModal) {
                viewModalElement.addEventListener('hidden.bs.modal', function openEditModal() {
                    viewModalElement.removeEventListener('hidden.bs.modal', openEditModal);
                    cleanupModalState();
                    editStudent(studentId);
                }, { once: true });
                viewModal.hide();
            } else {
                editStudent(studentId);
            }
        }

        
        function calculateAgeFromBirthDate(dateOfBirth) {
            if (!dateOfBirth) {
                return '';
            }
            const birthDate = new Date(dateOfBirth);
            if (isNaN(birthDate.getTime())) {
                return '';
            }
            const today = new Date();
            let age = today.getFullYear() - birthDate.getFullYear();
            const monthDiff = today.getMonth() - birthDate.getMonth();
            if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) {
                age--;
            }
            return age >= 0 ? String(age) : '';
        }

        function calculateAge() {
            document.getElementById('age').value = calculateAgeFromBirthDate(
                document.getElementById('date_of_birth').value
            );
        }

        function calculateEditAge() {
            document.getElementById('edit_age').value = calculateAgeFromBirthDate(
                document.getElementById('edit_date_of_birth').value
            );
        }

        function handleReligionOther(prefix = '') {
            const religionSelect = document.getElementById(prefix + 'religion');
            const otherContainer = document.getElementById(prefix + 'religion_other_container');
            
            if (religionSelect && otherContainer) {
                if (religionSelect.value === 'Other') {
                    otherContainer.style.display = 'block';
                    document.getElementById(prefix + 'religion_other').required = true;
                } else {
                    otherContainer.style.display = 'none';
                    document.getElementById(prefix + 'religion_other').required = false;
                    document.getElementById(prefix + 'religion_other').value = '';
                }
            }
        }

        function toggleHealthProblems(prefix = '') {
            const healthProblemsYes = document.getElementById(prefix + 'health_problems_yes');
            const healthProblemsContainer = document.getElementById(prefix + 'health_problems_container');
            
            if (!healthProblemsYes || !healthProblemsContainer) {
                console.warn('Health problems elements not found');
                return;
            }
            
            if (healthProblemsYes.checked) {
                healthProblemsContainer.style.display = 'block';
                document.getElementById(prefix + 'health_problems_details').required = true;
            } else {
                healthProblemsContainer.style.display = 'none';
                document.getElementById(prefix + 'health_problems_details').required = false;
                document.getElementById(prefix + 'health_problems_details').value = '';
            }
        }

        function toggleIntroducedBySomeone(prefix = '') {
            const introducedBySomeoneYes = document.getElementById(prefix + 'introduced_by_someone_yes');
            const introducedBySomeoneContainer = document.getElementById(prefix + 'introduced_by_someone_container');
            
            if (!introducedBySomeoneYes || !introducedBySomeoneContainer) {
                console.warn('Introduced by someone elements not found');
                return;
            }
            
            if (introducedBySomeoneYes.checked) {
                introducedBySomeoneContainer.style.display = 'block';
                document.getElementById(prefix + 'introducer_name').required = true;
                document.getElementById(prefix + 'introducer_contact').required = true;
            } else {
                introducedBySomeoneContainer.style.display = 'none';
                document.getElementById(prefix + 'introducer_name').required = false;
                document.getElementById(prefix + 'introducer_contact').required = false;
                document.getElementById(prefix + 'introducer_name').value = '';
                document.getElementById(prefix + 'introducer_contact').value = '';
            }
        }

        function toggleFatherDetails(prefix = '') {
            const fatherAliveYes = document.getElementById(prefix + 'father_alive_yes');
            const fatherDetailsSection = document.getElementById(prefix + 'father_details_section');
            const fatherDetailsTitle = document.getElementById(prefix + 'father_details_title');
            
            if (!fatherAliveYes || !fatherDetailsSection || !fatherDetailsTitle) {
                console.warn('Father details elements not found');
                return;
            }
            
            if (fatherAliveYes.checked) {
                fatherDetailsSection.style.display = 'block';
                fatherDetailsTitle.textContent = "Father's Details";
                document.getElementById(prefix + 'parent_name').required = true;
                document.getElementById(prefix + 'parent_phone').required = false;
                if (prefix === '') {
                    document.getElementById('mother_name').required = false;
                    document.getElementById('mother_phone').required = false;
                    document.getElementById('mother_occupation').required = false;
                } else {
                    document.getElementById('edit_mother_name').required = false;
                    document.getElementById('edit_mother_phone').required = false;
                }
            } else {
                fatherDetailsSection.style.display = 'none';
                fatherDetailsTitle.textContent = "Guardian's Details";
                document.getElementById(prefix + 'parent_name').required = false;
                document.getElementById(prefix + 'parent_phone').required = false;
                if (prefix === '') {
                    document.getElementById('mother_name').required = false;
                    document.getElementById('mother_phone').required = false;
                    document.getElementById('mother_occupation').required = false;
                    document.getElementById('parent_name').value = '';
                    document.getElementById('parent_phone').value = '';
                    document.getElementById('parent_occupation').value = '';
                } else {
                    document.getElementById('edit_mother_name').required = true;
                    document.getElementById('edit_mother_phone').required = false;
                    document.getElementById('edit_parent_name').value = '';
                    document.getElementById('edit_parent_phone').value = '';
                    document.getElementById('edit_parent_occupation').value = '';
                }
            }
        }

        function toggleMotherDetails(prefix = '') {
            const motherAliveYes = document.getElementById(prefix + 'mother_alive_yes');
            const motherDetailsSection = document.getElementById(prefix + 'mother_details_section');
            
            if (!motherAliveYes || !motherDetailsSection) {
                console.warn('Mother details elements not found');
                return;
            }
            
            if (motherAliveYes.checked) {
                motherDetailsSection.style.display = 'block';
                document.getElementById(prefix + 'mother_name').required = false;
                document.getElementById(prefix + 'mother_phone').required = false;
                if (prefix === '') {
                    document.getElementById('mother_occupation').required = false;
                }
            } else {
                motherDetailsSection.style.display = 'none';
                document.getElementById(prefix + 'mother_name').required = false;
                document.getElementById(prefix + 'mother_phone').required = false;
                if (prefix === '') {
                    document.getElementById('mother_occupation').required = false;
                    document.getElementById('mother_name').value = '';
                    document.getElementById('mother_phone').value = '';
                    document.getElementById('mother_occupation').value = '';
                } else {
                    document.getElementById('edit_mother_name').value = '';
                    document.getElementById('edit_mother_phone').value = '';
                    document.getElementById('edit_mother_occupation').value = '';
                }
            }
        }

        function ensureClassOption(classSelect, className) {
            if (!className) {
                return;
            }
            const trimmed = className.trim();
            const exists = Array.from(classSelect.options).some(option => option.value === trimmed);
            if (!exists) {
                const option = document.createElement('option');
                option.value = trimmed;
                option.textContent = trimmed;
                classSelect.appendChild(option);
            }
            classSelect.value = trimmed;
        }

        // Function to load classes based on branch selection
        function loadClasses(branchId, targetElementId, selectedClass = null) {
            const classSelect = document.getElementById(targetElementId);
            
            if (!classSelect) {
                console.error('Class select element not found:', targetElementId);
                return Promise.resolve();
            }
            
            if (!branchId) {
                classSelect.innerHTML = '<option value="">Select Branch First</option>';
                classSelect.disabled = false;
                return Promise.resolve();
            }

            classSelect.innerHTML = '<option value="">Loading...</option>';
            classSelect.disabled = true;

            return fetch(`get_classes.php?branch_id=${encodeURIComponent(branchId)}`, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Cache-Control': 'no-cache'
                }
            })
                .then(response => {
                    if (!response.ok) {
                        throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                    }
                    return response.json();
                })
                .then(data => {
                    classSelect.innerHTML = '<option value="">Select Class</option>';
                    classSelect.disabled = false;
                    
                    if (data.error) {
                        throw new Error(data.error);
                    }

                    if (data.classes && Array.isArray(data.classes) && data.classes.length > 0) {
                        data.classes.forEach(className => {
                            if (className && typeof className === 'string') {
                                const option = document.createElement('option');
                                option.value = className.trim();
                                option.textContent = className.trim();
                                classSelect.appendChild(option);
                            }
                        });
                    }

                    if (selectedClass) {
                        ensureClassOption(classSelect, selectedClass);
                    } else if (!data.classes || data.classes.length === 0) {
                        classSelect.innerHTML = '<option value="">No classes available for this branch</option>';
                    }
                })
                .catch(error => {
                    console.error('Error loading classes:', error);
                    classSelect.innerHTML = '<option value="">Select Class</option>';
                    classSelect.disabled = false;
                    if (selectedClass) {
                        ensureClassOption(classSelect, selectedClass);
                    } else {
                        const option = document.createElement('option');
                        option.value = '';
                        option.textContent = `Failed to load classes: ${error.message}`;
                        classSelect.appendChild(option);
                    }
                });
        }

        // Add event listeners for branch selection changes
        document.addEventListener('DOMContentLoaded', function() {
            // For Add Student Modal
            const branchSelect = document.getElementById('branch_id');
            if (branchSelect) {
                branchSelect.addEventListener('change', function() {
                    loadClasses(this.value, 'class');
                });
            }

            // For Edit Student Modal  
            const editBranchSelect = document.getElementById('edit_branch_id');
            if (editBranchSelect) {
                editBranchSelect.addEventListener('change', function() {
                    loadClasses(this.value, 'edit_class');
                });
            }

            const editStudentForm = document.getElementById('editStudentForm');
            if (editStudentForm) {
                editStudentForm.addEventListener('submit', function(e) {
                    syncAdmissionNumberFromBoxes('edit_admission_number_boxes', 'edit_admission_number');

                    const admissionNumber = document.getElementById('edit_admission_number').value.trim();
                    const fullName = document.getElementById('edit_full_name').value.trim();
                    const classValue = document.getElementById('edit_class').value.trim();
                    const branchId = document.getElementById('edit_branch_id').value;

                    if (!admissionNumber || !fullName || !classValue || !branchId) {
                        e.preventDefault();
                        alert('Admission number, full name, class, and branch are required.');
                    }
                });
            }

            // For Filter Form - Update class filter when branch is selected
            const filterBranchSelect = document.getElementById('branch_filter');
            const filterClassSelect = document.getElementById('class_filter');
            const filterSearchInput = document.getElementById('search');
            const filterForm = document.getElementById('filterForm');
            
            let filterSubmitTimeout;
            
            // Function to auto-submit filters after a short delay
            function submitFiltersAfterDelay() {
                clearTimeout(filterSubmitTimeout);
                filterSubmitTimeout = setTimeout(function() {
                    if (filterForm) {
                        filterForm.submit();
                    }
                }, 500); // Wait 500ms for user to finish typing/selecting
            }
            
            // Separate function for loading classes in filter
            function loadFilterClasses(branchId) {
                if (!branchId) {
                    // Load all classes when no branch is selected
                    fetch('get_classes.php', {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Cache-Control': 'no-cache'
                        }
                    })
                    .then(response => response.json())
                    .then(data => {
                        filterClassSelect.innerHTML = '<option value="">All Classes</option>';
                        if (data.classes && Array.isArray(data.classes)) {
                            data.classes.forEach(className => {
                                if (className) {
                                    const option = document.createElement('option');
                                    option.value = className.trim();
                                    option.textContent = className.trim();
                                    filterClassSelect.appendChild(option);
                                }
                            });
                        }
                        // Reset class filter selection
                        filterClassSelect.value = '';
                        // Auto-submit filters
                        submitFiltersAfterDelay();
                    })
                    .catch(error => {
                        console.error('Error loading classes:', error);
                        filterClassSelect.innerHTML = '<option value="">All Classes</option>';
                        filterClassSelect.value = '';
                        submitFiltersAfterDelay();
                    });
                } else {
                    // Load classes for selected branch
                    filterClassSelect.innerHTML = '<option value="">Loading...</option>';
                    filterClassSelect.disabled = true;
                    
                    fetch(`get_classes.php?branch_id=${encodeURIComponent(branchId)}`, {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Cache-Control': 'no-cache'
                        }
                    })
                    .then(response => {
                        if (!response.ok) {
                            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                        }
                        return response.json();
                    })
                    .then(data => {
                        filterClassSelect.innerHTML = '<option value="">All Classes</option>';
                        filterClassSelect.disabled = false;
                        
                        if (data.error) {
                            throw new Error(data.error);
                        }
                        
                        if (data.classes && Array.isArray(data.classes) && data.classes.length > 0) {
                            data.classes.forEach(className => {
                                if (className && typeof className === 'string') {
                                    const option = document.createElement('option');
                                    option.value = className.trim();
                                    option.textContent = className.trim();
                                    filterClassSelect.appendChild(option);
                                }
                            });
                        }
                        // Reset class filter selection
                        filterClassSelect.value = '';
                        // Auto-submit filters
                        submitFiltersAfterDelay();
                    })
                    .catch(error => {
                        console.error('Error loading classes for filter:', error);
                        filterClassSelect.innerHTML = '<option value="">All Classes</option>';
                        filterClassSelect.disabled = false;
                        filterClassSelect.value = '';
                        submitFiltersAfterDelay();
                    });
                }
            }
            
            if (filterBranchSelect && filterClassSelect) {
                filterBranchSelect.addEventListener('change', function() {
                    loadFilterClasses(this.value);
                });
                
                // Auto-submit when class filter changes
                filterClassSelect.addEventListener('change', function() {
                    submitFiltersAfterDelay();
                });
            }
            
            // Auto-submit when search input changes (with debounce)
            if (filterSearchInput) {
                filterSearchInput.addEventListener('keyup', function() {
                    submitFiltersAfterDelay();
                });
            }
        });
    </script>
</body>
</html>

