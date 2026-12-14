<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login(['volunteer']);
$errs = [];
$v = db_one('SELECT * FROM volunteers WHERE user_id = ?', [$u['user_id']]);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'apply' && !$v) {
        $addr = post('address'); $skills = post('skills'); $avail = post('availability'); $en = post('emergency_contact_name'); $ec = post('emergency_contact_number');
        if ($addr === '' || $skills === '' || $avail === '' || $en === '' || $ec === '') { $errs[] = 'Please fill in every field of the application.'; }
        if (!$errs) {
            db_run("INSERT INTO volunteers (user_id, address, skills, availability, emergency_contact_name, emergency_contact_number, application_status, applied_at) VALUES (?,?,?,?,?,?,'pending',NOW())",
                [$u['user_id'], substr($addr, 0, 255), substr($skills, 0, 255), substr($avail, 0, 150), substr($en, 0, 120), substr($ec, 0, 20)]);
            audit('Volunteer application', 'Application submitted'); flash('Application submitted. Program Staff will review it.'); redirect('volunteer.php');
        }
    } elseif ($act === 'signup' && $v && $v['application_status'] === 'approved') {
        $sid = (int)post('session_id');
        $pdo->beginTransaction();
        try {
            $s = db_one("SELECT * FROM feeding_sessions WHERE session_id = ? AND status = 'scheduled' AND TIMESTAMP(session_date, start_time) > NOW() FOR UPDATE", [$sid]);
            if (!$s) { throw new Exception('That session is not open for sign-up.'); }
            $taken = (int)db_val("SELECT COUNT(*) FROM volunteer_signups WHERE session_id = ? AND status IN ('registered','attended')", [$sid]);
            $ex = db_one('SELECT * FROM volunteer_signups WHERE session_id = ? AND volunteer_id = ?', [$sid, $v['volunteer_id']]);
            if ($ex && in_array($ex['status'], ['registered', 'attended'], true)) { throw new Exception('You are already signed up for this session.'); }
            if ($taken >= (int)$s['volunteers_needed']) { throw new Exception('No open slots are left for this session.'); }
            if ($ex) { db_run("UPDATE volunteer_signups SET status = 'registered', cancelled_at = NULL, hours_rendered = NULL, signed_up_at = NOW() WHERE signup_id = ?", [$ex['signup_id']]); }
            else { db_run("INSERT INTO volunteer_signups (session_id, volunteer_id, status, signed_up_at) VALUES (?,?,'registered',NOW())", [$sid, $v['volunteer_id']]); }
            $pdo->commit(); audit('Volunteer sign-up', 'Session ID ' . $sid); flash('You are signed up. Thank you!'); redirect('volunteer.php');
        } catch (Exception $ex) { $pdo->rollBack(); $errs[] = $ex->getMessage(); }
    } elseif ($act === 'cancel' && $v) {
        $gid = (int)post('signup_id');
        $row = db_one("SELECT g.*, (TIMESTAMP(s.session_date, s.start_time) >= DATE_ADD(NOW(), INTERVAL 24 HOUR)) AS can_cancel
                       FROM volunteer_signups g JOIN feeding_sessions s ON s.session_id = g.session_id
                       WHERE g.signup_id = ? AND g.volunteer_id = ? AND g.status = 'registered'", [$gid, $v['volunteer_id']]);
        if (!$row) { $errs[] = 'Sign-up not found.'; }
        elseif (!$row['can_cancel']) { $errs[] = 'You can cancel only up to 24 hours before the session starts. Please contact Program Staff.'; }
        else { db_run("UPDATE volunteer_signups SET status = 'cancelled', cancelled_at = NOW() WHERE signup_id = ?", [$gid]); audit('Volunteer sign-up cancelled', 'Signup ID ' . $gid); flash('Sign-up cancelled.'); redirect('volunteer.php'); }
    }
}
$v = db_one('SELECT * FROM volunteers WHERE user_id = ?', [$u['user_id']]);
page_header('Volunteer Page');
show_errors($errs);
if (!$v) {
?>
<div class="card"><h2>Volunteer application</h2>
<form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="apply">
  <div class="row">
    <div><label>Address</label><input type="text" name="address" value="<?= old('address') ?>" required></div>
    <div><label>Skills or preferred task</label><input type="text" name="skills" value="<?= old('skills') ?>" placeholder="meal prep, serving, activities" required></div>
    <div><label>Availability</label><input type="text" name="availability" value="<?= old('availability') ?>" placeholder="Saturdays, mornings" required></div>
    <div><label>Emergency contact name</label><input type="text" name="emergency_contact_name" value="<?= old('emergency_contact_name') ?>" required></div>
    <div><label>Emergency contact number</label><input type="text" name="emergency_contact_number" value="<?= old('emergency_contact_number') ?>" required></div>
  </div>
  <p><button type="submit">Submit application</button></p>
</form></div>
<?php
} else {
    echo '<div class="card"><p><b>Application status:</b> <span class="badge">' . e($v['application_status']) . '</span>';
    if ($v['decision_remarks']) { echo ' <span class="muted">(' . e($v['decision_remarks']) . ')</span>'; }
    echo '</p></div>';
    if ($v['application_status'] === 'approved') {
        $open = db_all("SELECT s.*, (SELECT COUNT(*) FROM volunteer_signups g WHERE g.session_id = s.session_id AND g.status IN ('registered','attended')) AS taken,
                        (SELECT COUNT(*) FROM volunteer_signups g2 WHERE g2.session_id = s.session_id AND g2.volunteer_id = ? AND g2.status IN ('registered','attended')) AS mine
                        FROM feeding_sessions s WHERE s.status = 'scheduled' AND TIMESTAMP(s.session_date, s.start_time) > NOW() ORDER BY s.session_date, s.start_time", [$v['volunteer_id']]);
        echo '<h2>Upcoming feeding sessions</h2><div class="scroll"><table><tr><th>Date</th><th>Time</th><th>Title / Location</th><th>Open slots</th><th></th></tr>';
        foreach ($open as $s) {
            $slots = max(0, (int)$s['volunteers_needed'] - (int)$s['taken']);
            echo '<tr><td>' . e($s['session_date']) . '</td><td>' . e(substr($s['start_time'], 0, 5) . ' - ' . substr($s['end_time'], 0, 5)) . '</td><td>' . e($s['title']) . '<br><span class="muted">' . e($s['location']) . '</span></td><td>' . $slots . '</td><td>';
            if ($s['mine']) { echo '<span class="badge">Signed up</span>'; }
            elseif ($slots > 0) { echo '<form method="post" class="inlineform">' . csrf_field() . '<input type="hidden" name="act" value="signup"><input type="hidden" name="session_id" value="' . (int)$s['session_id'] . '"><button class="small" type="submit">Sign up</button></form>'; }
            else { echo '<span class="muted">Full</span>'; }
            echo '</td></tr>';
        }
        if (!$open) { echo '<tr><td colspan="5" class="muted">No upcoming sessions are open right now.</td></tr>'; }
        echo '</table></div>';
        $mine = db_all('SELECT g.*, s.session_date, s.start_time, s.title FROM volunteer_signups g JOIN feeding_sessions s ON s.session_id = g.session_id WHERE g.volunteer_id = ? ORDER BY s.session_date DESC', [$v['volunteer_id']]);
        $hours = db_val("SELECT COALESCE(SUM(hours_rendered),0) FROM volunteer_signups WHERE volunteer_id = ? AND status = 'attended'", [$v['volunteer_id']]);
        echo '<h2>My schedule and hours (total hours rendered: ' . e(qty($hours)) . ')</h2><div class="scroll"><table><tr><th>Date</th><th>Session</th><th>Status</th><th>Hours</th><th></th></tr>';
        foreach ($mine as $r) {
            echo '<tr><td>' . e($r['session_date'] . ' ' . substr($r['start_time'], 0, 5)) . '</td><td>' . e($r['title']) . '</td><td><span class="badge">' . e($r['status']) . '</span></td><td>' . e($r['hours_rendered']) . '</td><td>';
            if ($r['status'] === 'registered') { echo '<form method="post" class="inlineform">' . csrf_field() . '<input type="hidden" name="act" value="cancel"><input type="hidden" name="signup_id" value="' . (int)$r['signup_id'] . '"><button class="small danger" type="submit">Cancel</button></form>'; }
            echo '</td></tr>';
        }
        if (!$mine) { echo '<tr><td colspan="5" class="muted">You have no sign-ups yet.</td></tr>'; }
        echo '</table></div>';
    }
}
page_footer();
