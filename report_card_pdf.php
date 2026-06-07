<?php
/**
 * Report Card PDF Generator
 * Outputs a printable HTML page for one student (or all students for bulk ZIP)
 * Parameters:
 *   type    = nursery | primary
 *   student_id = single student ID (opens print dialog)
 *   bulk    = 1  + student_ids[] = CSV of IDs → outputs multi-page print
 *   term, year = filter
 */
require_once 'config.php';
check_role('director');

$database = new Database();
$db = $database->connect();

$type       = $_GET['type'] ?? 'primary';
$student_id = (int)($_GET['student_id'] ?? 0);
$bulk       = (int)($_GET['bulk'] ?? 0);
$term       = sanitize_input($_GET['term'] ?? get_current_term());
$year       = sanitize_input($_GET['year'] ?? get_current_academic_year());

// ── Load grading data ─────────────────────────────────────────────────────
if ($type === 'nursery') {
    $scale = $db->query("SELECT * FROM nursery_grading_scale ORDER BY min_score DESC")->fetchAll(PDO::FETCH_ASSOC);
    $la_rows = $db->query("SELECT * FROM nursery_learning_areas ORDER BY sort_order")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $scale = $db->query("SELECT * FROM grading_scales WHERE scale_type='subject_remarks' ORDER BY min_score DESC")->fetchAll(PDO::FETCH_ASSOC);
    $lower_subjects = $db->query("SELECT subject_name FROM primary_subjects WHERE level='lower' AND is_active=1 ORDER BY sort_order")->fetchAll(PDO::FETCH_COLUMN);
    $upper_subjects = $db->query("SELECT subject_name FROM primary_subjects WHERE level='upper' AND is_active=1 ORDER BY sort_order")->fetchAll(PDO::FETCH_COLUMN);
    $next_term_date = $db->query("SELECT setting_value FROM school_settings WHERE setting_key='next_term_date'")->fetchColumn() ?: '';
}

// ── Load students ─────────────────────────────────────────────────────────
if ($bulk && !empty($_GET['student_ids'])) {
    $ids = array_map('intval', explode(',', $_GET['student_ids']));
} elseif ($student_id) {
    $ids = [$student_id];
} else {
    die('No student specified.');
}

$ph = implode(',', array_fill(0, count($ids), '?'));
$students_stmt = $db->prepare("SELECT s.*,b.name as branch_name FROM students s JOIN branches b ON s.branch_id=b.id WHERE s.id IN ($ph)");
$students_stmt->execute($ids);
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);
if (empty($students)) die('No students found.');

// ── Load academic records for all selected students ────────────────────────
$rec_stmt = $db->prepare("SELECT ar.*,u.full_name as teacher_name FROM academic_records ar
    LEFT JOIN users u ON ar.teacher_id=u.id
    WHERE ar.student_id IN ($ph)
    AND ar.term=? AND ar.academic_year=?
    ORDER BY ar.student_id,ar.assessment_type,ar.subject");
$rec_stmt->execute(array_merge($ids, [$term, $year]));
$all_records = $rec_stmt->fetchAll(PDO::FETCH_ASSOC);

// Index records by student_id
$records_by_student = [];
foreach ($all_records as $r) {
    $records_by_student[$r['student_id']][] = $r;
}

// ── Helpers ───────────────────────────────────────────────────────────────
function getGradeComment($scale, $score) {
    foreach ($scale as $row) {
        if ($score >= $row['min_score'] && $score <= $row['max_score']) {
            return isset($row['comment']) ? $row['comment'] : $row['grade'];
        }
    }
    return '';
}

function getGrade($scale, $score, $field = 'grade') {
    foreach ($scale as $row) {
        if ($score >= $row['min_score'] && $score <= $row['max_score']) {
            return $row[$field] ?? '';
        }
    }
    return '';
}

// ── Absolute path to logo for embedding ───────────────────────────────────
$logo_path = __DIR__ . '/assets/images/logo.jpeg';
$logo_src  = file_exists($logo_path)
    ? 'data:image/jpeg;base64,' . base64_encode(file_get_contents($logo_path))
    : 'assets/images/logo.jpeg';

$auto_print = $bulk ? '' : '<script>window.addEventListener("load",function(){setTimeout(function(){window.print()},400);});</script>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title><?php echo $type === 'nursery' ? 'Nursery' : 'Primary'; ?> Report Cards — <?php echo htmlspecialchars($term . ' ' . $year); ?></title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: Arial, sans-serif; font-size: 10pt; background: #fff; color: #111; }
.page { width: 210mm; min-height: 297mm; margin: 0 auto; padding: 12mm 10mm; page-break-after: always; }
.page:last-child { page-break-after: auto; }

/* Header */
.rc-header { display: flex; align-items: center; border-bottom: 3px solid #0d1b4b; padding-bottom: 8px; margin-bottom: 10px; }
.rc-header img { width: 75px; height: 75px; object-fit: contain; margin-right: 12px; }
.school-info h1 { font-size: 15pt; color: #0d1b4b; font-weight: bold; margin-bottom: 2px; }
.school-info p  { font-size: 8.5pt; color: #555; margin: 1px 0; }
.report-title   { margin-left: auto; text-align: right; }
.report-title h2 { font-size: 12pt; color: #1a3a8f; font-weight: bold; }
.report-title p  { font-size: 8pt; color: #777; }

/* Student info bar */
.student-bar { display: flex; gap: 12px; background: #f0f4ff; border: 1px solid #c0ccee; border-radius: 6px; padding: 8px 12px; margin: 8px 0; font-size: 9pt; flex-wrap: wrap; }
.student-bar .field { min-width: 120px; }
.student-bar .field span { font-weight: bold; color: #0d1b4b; }

/* Tables */
table { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 9pt; }
th { background: #1a3a8f; color: #fff; padding: 5px 7px; text-align: center; font-size: 8.5pt; }
th.left { text-align: left; }
td { padding: 4px 7px; border: 1px solid #d0d0d0; text-align: center; }
td.left { text-align: left; }
tr:nth-child(even) td { background: #f5f7ff; }
.grade-badge { font-weight: bold; color: #0d1b4b; }
.section-title { font-size: 10pt; font-weight: bold; color: #fff; background: #0d1b4b; padding: 4px 10px; margin: 8px 0 4px; border-radius: 4px; }

/* Footer */
.rc-footer { margin-top: 14px; border-top: 1px solid #ccc; padding-top: 6px; display: flex; justify-content: space-between; font-size: 8pt; color: #999; }
.sign-row { display: flex; gap: 30px; margin-top: 16px; }
.sign-box { flex: 1; border-top: 1px solid #555; padding-top: 4px; font-size: 8.5pt; text-align: center; color: #444; }

/* Grading key */
.grade-key { display: flex; gap: 8px; flex-wrap: wrap; font-size: 8pt; margin: 4px 0 8px; }
.grade-key span { background: #e8ecff; padding: 2px 7px; border-radius: 3px; }

@media print {
    body { background: #fff; }
    .page { margin: 0; padding: 10mm 8mm; width: 100%; }
    @page { size: A4; margin: 8mm; }
    .no-print { display: none !important; }
}
</style>
<?php echo $auto_print; ?>
</head>
<body>

<!-- Print controls (hidden when printing) -->
<div class="no-print" style="background:#1a3a8f;color:#fff;padding:10px 20px;display:flex;align-items:center;gap:12px;position:sticky;top:0;z-index:100">
    <img src="<?php echo $logo_src; ?>" style="width:36px;height:36px;object-fit:contain">
    <span style="font-weight:bold;font-size:11pt">
        <?php echo count($students); ?> Report Card<?php echo count($students) > 1 ? 's' : ''; ?> —
        <?php echo htmlspecialchars($term . ' ' . $year); ?>
    </span>
    <button onclick="window.print()" style="margin-left:auto;background:#f0c040;border:none;padding:8px 18px;border-radius:6px;font-weight:bold;cursor:pointer;font-size:10pt">
        🖨 Print / Save PDF
    </button>
    <button onclick="window.close()" style="background:#dc3545;color:#fff;border:none;padding:8px 14px;border-radius:6px;cursor:pointer;font-size:10pt">✕ Close</button>
</div>

<?php foreach ($students as $student):
    $sid = $student['id'];
    $recs = $records_by_student[$sid] ?? [];

    // Group records by assessment type then subject
    $by_type = [];
    foreach ($recs as $r) {
        $by_type[$r['assessment_type']][$r['subject']] = $r;
    }

    $is_upper = preg_match('/primary\s*(six|seven|6|7)/i', $student['class'] ?? '');
    $subjects = ($type === 'primary') ? ($is_upper ? $upper_subjects : $lower_subjects) : [];
?>
<div class="page">

    <!-- Header -->
    <div class="rc-header">
        <img src="<?php echo $logo_src; ?>" alt="School Logo">
        <div class="school-info">
            <h1>Sara and Joy Schools</h1>
            <p><?php echo htmlspecialchars($student['branch_name']); ?></p>
            <p>"The Future Is Bright"</p>
        </div>
        <div class="report-title">
            <h2>PROGRESS REPORT CARD</h2>
            <p><?php echo htmlspecialchars($term . ' &mdash; ' . $year); ?></p>
            <p><?php echo $type === 'nursery' ? 'Nursery / Kinder Section' : 'Primary Section'; ?></p>
        </div>
    </div>

    <!-- Student info -->
    <div class="student-bar">
        <div class="field">Name: <span><?php echo htmlspecialchars($student['full_name']); ?></span></div>
        <div class="field">Adm#: <span><?php echo htmlspecialchars($student['admission_number']); ?></span></div>
        <div class="field">Class: <span><?php echo htmlspecialchars($student['class']); ?></span></div>
        <div class="field">Type: <span><?php echo ucfirst($student['student_type']); ?></span></div>
        <div class="field">Branch: <span><?php echo htmlspecialchars($student['branch_name']); ?></span></div>
        <div class="field">Parent: <span><?php echo htmlspecialchars($student['parent_name'] ?? ''); ?></span></div>
    </div>

    <?php if ($type === 'nursery'): ?>
    <!-- ── NURSERY REPORT CARD ─────────────────────────────────────────────── -->
    <?php
    // Build score lookup: [area_code][sub_item] => record
    $nursery_scores = [];
    foreach ($recs as $r) {
        // subject stored as "L/A 1: Social Development - Relating with others"
        $nursery_scores[$r['subject']] = $r;
    }

    // Grading key
    echo '<div class="grade-key">';
    foreach ($scale as $sc) echo "<span><strong>{$sc['comment']}</strong>: {$sc['min_score']}–{$sc['max_score']}</span>";
    echo '</div>';
    ?>
    <table>
        <thead>
            <tr>
                <th class="left" style="width:40%">Learning Area / Skill</th>
                <th>Score</th>
                <th>Max</th>
                <th>%</th>
                <th>Comment</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($la_rows as $la):
            $subs = json_decode($la['sub_items'], true) ?? [];
            ?>
            <tr><td class="left" colspan="5" style="background:#e8ecff;font-weight:bold;color:#0d1b4b">
                <?php echo htmlspecialchars($la['area_code'] . ': ' . $la['area_name']); ?>
            </td></tr>
            <?php foreach ($subs as $sub):
                $key = $la['area_code'] . ': ' . $la['area_name'] . ' - ' . $sub;
                // Try flexible matching
                $rec = null;
                foreach ($nursery_scores as $sk => $sr) {
                    if (stripos($sk, $sub) !== false) { $rec = $sr; break; }
                }
                $score = $rec ? (float)$rec['score'] : 0;
                $max   = $rec ? (float)$rec['max_score'] : 100;
                $pct   = $max > 0 ? round($score/$max*100,0) : 0;
                $comment = $rec ? getGradeComment($scale, $pct) : '—';
            ?>
            <tr>
                <td class="left" style="padding-left:16px"><?php echo htmlspecialchars($sub); ?></td>
                <td><?php echo $rec ? $score : '—'; ?></td>
                <td><?php echo $rec ? $max : '—'; ?></td>
                <td><?php echo $rec ? $pct . '%' : '—'; ?></td>
                <td class="grade-badge"><?php echo htmlspecialchars($comment); ?></td>
            </tr>
            <?php endforeach; ?>
        <?php endforeach; ?>
        </tbody>
    </table>

    <?php else: ?>
    <!-- ── PRIMARY REPORT CARD ────────────────────────────────────────────── -->
    <?php
    // Show bot (Test) and exam scores per subject
    $test_recs  = $by_type['test']  ?? [];
    $exam_recs  = $by_type['exam']  ?? [];
    $all_subjects = array_unique(array_merge($subjects, array_keys($test_recs), array_keys($exam_recs)));

    $total_score = 0; $total_max = 0; $subj_count = 0;

    // Grading key
    echo '<div class="grade-key">';
    foreach ($scale as $sc) echo "<span><strong>{$sc['grade']}</strong>: {$sc['min_score']}–{$sc['max_score']}</span>";
    echo '</div>';
    ?>
    <table>
        <thead>
            <tr>
                <th class="left" style="width:25%">Subject</th>
                <th>Test Mark</th>
                <th>Exam Mark</th>
                <th>Total</th>
                <th>Max</th>
                <th>%</th>
                <th>Grade</th>
                <th>Remarks</th>
                <th class="left">Teacher</th>
            </tr>
        </thead>
        <tbody>
        <?php
        foreach ($all_subjects as $subj):
            $tr = $test_recs[$subj] ?? null;
            $er = $exam_recs[$subj] ?? null;
            $best = $er ?? $tr;
            if (!$best) continue;
            $test_score = $tr ? (float)$tr['score'] : 0;
            $exam_score = $er ? (float)$er['score'] : 0;
            $total      = $test_score + $exam_score;
            $max        = ($tr ? (float)$tr['max_score'] : 0) + ($er ? (float)$er['max_score'] : 0);
            if ($max == 0 && $best) { $total = (float)$best['score']; $max = (float)$best['max_score']; }
            $pct   = $max > 0 ? round($total/$max*100, 1) : 0;
            $grade = getGrade($scale, $pct, 'grade');
            $total_score += $total; $total_max += $max; $subj_count++;
        ?>
        <tr>
            <td class="left"><strong><?php echo htmlspecialchars($subj); ?></strong></td>
            <td><?php echo $tr ? (float)$tr['score'] : '—'; ?></td>
            <td><?php echo $er ? (float)$er['score'] : '—'; ?></td>
            <td><strong><?php echo round($total,1); ?></strong></td>
            <td><?php echo $max; ?></td>
            <td><?php echo $pct; ?>%</td>
            <td class="grade-badge"><?php echo $grade; ?></td>
            <td><?php echo htmlspecialchars($best['remarks'] ?? ''); ?></td>
            <td class="left" style="font-size:8pt"><?php echo htmlspecialchars($best['teacher_name'] ?? ''); ?></td>
        </tr>
        <?php endforeach;
        $avg_pct = ($total_max > 0) ? round($total_score/$total_max*100,1) : 0;
        $avg_grade = getGrade($scale, $avg_pct, 'grade');
        ?>
        </tbody>
        <tfoot>
            <tr style="background:#e8ecff;font-weight:bold">
                <td class="left">TOTAL / AVERAGE</td>
                <td colspan="2"></td>
                <td><?php echo round($total_score,1); ?></td>
                <td><?php echo $total_max; ?></td>
                <td><?php echo $avg_pct; ?>%</td>
                <td class="grade-badge"><?php echo $avg_grade; ?></td>
                <td colspan="2"></td>
            </tr>
        </tfoot>
    </table>

    <?php if (!empty($next_term_date)): ?>
    <p style="font-size:9pt;margin-top:6px"><strong>Next Term Opens:</strong> <?php echo htmlspecialchars($next_term_date); ?></p>
    <?php endif; ?>
    <?php endif; ?>

    <!-- Signature row -->
    <div class="sign-row">
        <div class="sign-box">Class Teacher</div>
        <div class="sign-box">Head Teacher</div>
        <div class="sign-box">Parent / Guardian</div>
    </div>

    <div class="rc-footer">
        <span>Sara and Joy Schools — Confidential</span>
        <span><?php echo htmlspecialchars($term . ' ' . $year); ?></span>
        <span>Generated: <?php echo date('d M Y'); ?></span>
    </div>

</div><!-- /.page -->
<?php endforeach; ?>

</body>
</html>
