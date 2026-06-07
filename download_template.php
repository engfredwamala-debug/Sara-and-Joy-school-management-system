<?php
require_once 'config.php';
check_role('director');

$type = $_GET['type'] ?? '';
$templates = [
    'students'          => 'admission_number,full_name,other_names,gender,branch_id,class,student_type,is_active,admission_date,parent_name,parent_phone',
    'financial_records' => 'student_id,bursar_id,transaction_type,amount,description,payment_method,transaction_date,term,academic_year',
    'budget_income'     => 'branch_id,term,academic_year,category,description,amount,entry_date,recorded_by',
    'budget_expense'    => 'branch_id,term,academic_year,category,description,amount,entry_date,recorded_by',
    'fee_structure'     => 'branch_id,class,fee_type,amount,term,academic_year',
];

if (!isset($templates[$type])) die('Invalid type.');

header('Content-Type: text/csv; charset=UTF-8');
header("Content-Disposition: attachment; filename=\"template_{$type}.csv\"");
echo chr(0xEF).chr(0xBB).chr(0xBF); // UTF-8 BOM
echo $templates[$type] . "\n";
exit;
