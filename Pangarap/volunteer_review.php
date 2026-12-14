<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login(['program_staff']);
$errs = [];
$sid = (int)(isset($_GET['s']) ? $_GET['s'] : 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'approve' || $act === 'decline') {
        $vid = (int)post('volunteer_id'); $rem = post('remarks');
        $row = db_one("SELECT * FROM volunteers WHERE volunteer_id = ? AND application_status = 'pending'", [$vid]);
        if (!$row) { flash('Application not found or already reviewed.', 'err'); }
        elseif ($act === 'decline' && $rem === '') { flash('A remark is required to decline an application.', 'err'); }
        else {
            db_run('UPDATE volunteers SET application_status = ?, decision_remarks = ?, reviewed_by = ?, reviewed_at = NOW() WHERE volunteer_id = ?',
                [$act === 'approve' ? 'approved' : 'declined', substr($rem, 0, 255), $u['user_id'], $vid]);
            audit('Volunteer application ' . $act . 'd', 'Volunteer ID ' . $vid); flash('Application ' . $act . 'd.');
        }
        redirect('volunteer_review.php');
    }
    if ($act === 'save_signups') {
        $sid = (int)post('session_id');
        $st = isset($_POST['status']) && is_array($_POST['status']) ? $_POST['status'] : [];
        $hr = isset($_POST['hours']) && is_array($_POST['hours']) ? $_POST['hours'] : [];
        $rows = [];
        foreach ($st as $gid => $status) {
            $gid = (int)$gid; $h = isset($hr[$gid]) ? trim((string)$hr[$gid]) : '';
            if (!in_array($status, ['registered', 'attended', 'absent', 'cancelled'], true)) { $errs[] = 'Invalid status for sign-up ' . $gid . '.'; continue; }
            if ($status === 'attended') {
                if (!is_numeric($h) || $h <= 0 || $h > 12) { $errs[] = 'Hours for sign-up ' . $gid . ' must be greater than 0 and not more than 12.'; continue; }
            } else { $h = ''; }
            $rows[] = [$gid, $status, $h];
        }
        if (!$errs) {
            foreach ($rows as $r) {
                db_run("UPDATE volunteer_signups SET status = ?, hours_rendered = ?, checked_by = ?, cancelled_at = CASE WHEN ? = 'cancelled' THEN COALESCE(cancelled_at, NOW()) ELSE NULL END WHERE signup_id = ? AND session_id = ?",
                    [$r[1], $r[2] === '' ? null : $r[2], $u['user_id'], $r[1], $r[0], $sid]);
            }
            audit('Volunteer attendance saved', 'Session ID ' . $sid); flash('Volunteer attendance and hours saved.'); redirect('volunteer_review.php?s=' . $sid);
        }
    }
}
page_header('Volunteer Management');
show_errors($errs);
$pending = db_all("SELECT v.*, u.full_name, u.email, u.contact_number FROM volunteers v JOIN users u ON u.user_id = v.user_id WHERE v.application_status = 'pending' ORDER BY v.applied_at");
echo '<h2>Pending applications</h2>';
if (!$pending) { echo '<p class="muted">No pending applications.</p>'; }
foreach ($pending as $p) {
    echo '<div class="card"><b>' . e($p['full_name']) . '</b> (' . e($p['email']) . ', ' . e($p['contact_number']) . ')<br>Address: ' . e($p['address']) . '<br>Skills: ' . e($p['skills']) . '<br>Availability: ' . e($p['availability'])
       . '<br>Emergency contact: ' . e($p['emergency_contact_name']) . ' (' . e($p['emergency_contact_number']) . ')'
       . '<form method="post" style="margin-top:8px">' . csrf_field() . '<input type="hidden" name="volunteer_id" value="' . (int)$p['volunteer_id'] . '">'
       . '<input type="text" name="remarks" placeholder="Remark (required to decline)" class="inline" style="width:260px"> '
       . '<button name="act" value="approve" type="submit">Approve</button> <button class="danger" name="act" value="decline" type="submit">Decline</button></form></div>';
}
$sessions = db_all("SELECT s.session_id, s.session_date, s.title, s.status, (SELECT COUNT(*) FROM volunteer_signups g WHERE g.session_id = s.session_id) AS n FROM feeding_sessions s ORDER BY s.session_date DESC LIMIT 60");
?>
<h2>Session sign-ups, attendance and hours</h2>
<form method="get" class="filters"><div><label>Session</label><select name="s" onchange="this.form.submit()"><option value="">-- choose --</option>
<?php foreach ($sessions as $s) { echo '<option value="' . (int)$s['session_id'] . '"' . ($sid === (int)$s['session_id'] ? ' selected' : '') . '>' . e($s['session_date'] . ' - ' . $s['title'] . ' (' . $s['n'] . ' sign-ups, ' . $s['status'] . ')') . '</option>'; } ?>
</select></div><div><button type="submit">Open</button></div></form>
<?php
if ($sid) {
    $sg = db_all('SELECT g.*, u.full_name FROM volunteer_signups g JOIN volunteers v ON v.volunteer_id = g.volunteer_id JOIN users u ON u.user_id = v.user_id WHERE g.session_id = ? ORDER BY u.full_name', [$sid]);
    if (!$sg) { echo '<p class="muted">No volunteers signed up for this session.</p>'; }
    else {
        echo '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="save_signups"><input type="hidden" name="session_id" value="' . $sid . '"><div class="scroll"><table><tr><th>Volunteer</th><th>Status</th><th>Hours rendered (0.5 to 12)</th></tr>';
        foreach ($sg as $g) {
            echo '<tr><td>' . e($g['full_name']) . '</td><td><select name="status[' . (int)$g['signup_id'] . ']">' . opts(['registered' => 'Registered', 'attended' => 'Attended', 'absent' => 'Absent', 'cancelled' => 'Cancelled'], $g['status']) . '</select></td>'
               . '<td><input type="number" step="0.25" min="0" max="12" name="hours[' . (int)$g['signup_id'] . ']" value="' . e($g['hours_rendered']) . '"></td></tr>';
        }
        echo '</table></div><p><button type="submit">Save attendance and hours</button></p></form>';
    }
}
$all = db_all("SELECT u.full_name, v.application_status, v.skills, v.availability, COALESCE(SUM(CASE WHEN g.status = 'attended' THEN g.hours_rendered END), 0) AS hours
               FROM volunteers v JOIN users u ON u.user_id = v.user_id LEFT JOIN volunteer_signups g ON g.volunteer_id = v.volunteer_id
               GROUP BY v.volunteer_id, u.full_name, v.application_status, v.skills, v.availability ORDER BY u.full_name");
echo '<h2>All volunteers</h2>' . table_html(['full_name' => 'Name', 'application_status' => 'Application', 'skills' => 'Skills', 'availability' => 'Availability', 'hours' => 'Total hours'], $all);
page_footer();
