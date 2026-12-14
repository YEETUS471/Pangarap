<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login(['program_staff']);
$sid = (int)(isset($_GET['id']) ? $_GET['id'] : 0);
$s = db_one('SELECT * FROM feeding_sessions WHERE session_id = ?', [$sid]);
if (!$s) { flash('Session not found.', 'err'); redirect('sessions.php'); }
$locked = !in_array($s['status'], ['scheduled', 'ongoing'], true);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($locked) { flash('Attendance is locked because the session is ' . $s['status'] . '.', 'err'); redirect('attendance.php?id=' . $sid); }
    $present = isset($_POST['present']) && is_array($_POST['present']) ? array_map('intval', $_POST['present']) : [];
    $active = db_all("SELECT beneficiary_id FROM beneficiaries WHERE status = 'active'");
    foreach ($active as $b) {
        $isP = in_array((int)$b['beneficiary_id'], $present, true) ? 1 : 0;
        db_run('INSERT INTO session_attendance (session_id, beneficiary_id, is_present, recorded_by, recorded_at) VALUES (?,?,?,?,NOW())
                ON DUPLICATE KEY UPDATE is_present = VALUES(is_present), recorded_by = VALUES(recorded_by), recorded_at = VALUES(recorded_at)',
            [$sid, $b['beneficiary_id'], $isP, $u['user_id']]);
    }
    audit('Attendance saved', 'Session ID ' . $sid);
    flash('Attendance saved.'); redirect('attendance.php?id=' . $sid);
}
$rows = db_all("SELECT b.beneficiary_id, b.first_name, b.last_name, b.birthdate, a.is_present
                FROM beneficiaries b LEFT JOIN session_attendance a ON a.beneficiary_id = b.beneficiary_id AND a.session_id = ?
                WHERE b.status = 'active' OR a.attendance_id IS NOT NULL ORDER BY b.last_name, b.first_name", [$sid]);
$meals = db_val('SELECT COALESCE(SUM(is_present),0) FROM session_attendance WHERE session_id = ?', [$sid]);
page_header('Attendance: ' . $s['title']);
?>
<p><b>Date:</b> <?= e($s['session_date']) ?> &nbsp; <b>Status:</b> <span class="badge"><?= e($s['status']) ?></span> &nbsp; <b>Meals served (Present):</b> <?= (int)$meals ?> &nbsp; <b>Target:</b> <?= (int)$s['target_beneficiaries'] ?></p>
<?php if ($locked) { echo '<div class="flash warn">Attendance is locked because the session is ' . e($s['status']) . '.</div>'; } ?>
<form method="post"><?= csrf_field() ?>
<div class="scroll"><table>
<tr><th>Present</th><th>Name</th><th>Age</th></tr>
<?php foreach ($rows as $r) { ?>
<tr><td><input type="checkbox" name="present[]" value="<?= (int)$r['beneficiary_id'] ?>" <?= $r['is_present'] ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?>></td>
<td><?= e($r['last_name'] . ', ' . $r['first_name']) ?></td><td><?= e(age_from($r['birthdate'])) ?></td></tr>
<?php } if (!$rows) { echo '<tr><td colspan="3" class="muted">No active beneficiaries.</td></tr>'; } ?>
</table></div>
<?php if (!$locked) { ?><p class="muted">Tick the children who are present. Unticked children are saved as Absent.</p><p><button type="submit">Save attendance</button></p><?php } ?>
</form>
<p><a class="btn gray" href="sessions.php">Back to sessions</a></p>
<?php page_footer();
