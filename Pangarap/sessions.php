<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login(['program_staff']);
$errs = []; $f = [];
$a = isset($_GET['a']) ? $_GET['a'] : 'list';
$id = (int)(isset($_GET['id']) ? $_GET['id'] : 0);
function fv($f, $k) { return e(isset($f[$k]) ? $f[$k] : ''); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'save') {
        $f = $_POST; $sid = (int)post('session_id');
        $title = post('title'); $date = post('session_date'); $st = substr(post('start_time'), 0, 5); $en = substr(post('end_time'), 0, 5);
        $loc = post('location'); $menu = post('menu_description'); $target = post('target_beneficiaries'); $need = post('volunteers_needed');
        if ($title === '' || strlen($title) > 150) { $errs[] = 'Title is required (maximum 150 characters).'; }
        if (!valid_date($date)) { $errs[] = 'Enter a valid session date.'; }
        elseif ($date < date('Y-m-d')) { $errs[] = 'A session cannot have a past date.'; }
        if (!preg_match('/^\d{2}:\d{2}$/', $st) || !preg_match('/^\d{2}:\d{2}$/', $en)) { $errs[] = 'Enter a valid start and end time.'; }
        elseif ($en <= $st) { $errs[] = 'The end time must be later than the start time.'; }
        if ($loc === '') { $errs[] = 'Location is required.'; }
        if (!ctype_digit($target) || (int)$target < 1) { $errs[] = 'Target number of beneficiaries must be at least 1.'; }
        if (!ctype_digit($need)) { $errs[] = 'Volunteers needed must be 0 or more.'; }
        if ($sid) {
            $cur = db_one('SELECT status FROM feeding_sessions WHERE session_id = ?', [$sid]);
            if (!$cur) { $errs[] = 'Session not found.'; } elseif ($cur['status'] !== 'scheduled') { $errs[] = 'Only Scheduled sessions can be edited.'; }
        }
        if (!$errs) {
            if ($sid) {
                db_run('UPDATE feeding_sessions SET title=?, session_date=?, start_time=?, end_time=?, location=?, menu_description=?, target_beneficiaries=?, volunteers_needed=? WHERE session_id=?',
                    [$title, $date, $st, $en, $loc, $menu, (int)$target, (int)$need, $sid]);
                audit('Session updated', 'Session ID ' . $sid);
            } else {
                db_run('INSERT INTO feeding_sessions (title, session_date, start_time, end_time, location, menu_description, target_beneficiaries, volunteers_needed, status, created_by, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW())',
                    [$title, $date, $st, $en, $loc, $menu, (int)$target, (int)$need, 'scheduled', $u['user_id']]);
                audit('Session created', 'Session ID ' . db_id());
            }
            flash('Feeding session saved.'); redirect('sessions.php');
        }
        $a = $sid ? 'edit' : 'add'; $id = $sid;
    } elseif (in_array($act, ['start', 'complete', 'cancel'], true)) {
        $sid = (int)post('session_id');
        $cur = db_one('SELECT status FROM feeding_sessions WHERE session_id = ?', [$sid]);
        if (!$cur) { flash('Session not found.', 'err'); }
        elseif ($act === 'start' && $cur['status'] === 'scheduled') {
            db_run("UPDATE feeding_sessions SET status = 'ongoing' WHERE session_id = ?", [$sid]); flash('Session marked Ongoing.');
        } elseif ($act === 'complete' && $cur['status'] === 'ongoing') {
            db_run("UPDATE feeding_sessions SET status = 'completed' WHERE session_id = ?", [$sid]); audit('Session completed', 'Session ID ' . $sid); flash('Session marked Completed. Attendance is now locked.');
        } elseif ($act === 'cancel' && in_array($cur['status'], ['scheduled', 'ongoing'], true)) {
            $reason = post('reason');
            if ($reason === '') { flash('A reason is required to cancel a session.', 'err'); }
            else { db_run("UPDATE feeding_sessions SET status = 'cancelled', cancel_reason = ? WHERE session_id = ?", [substr($reason, 0, 255), $sid]); audit('Session cancelled', 'Session ID ' . $sid); flash('Session cancelled.'); }
        } else { flash('That action is not allowed for the current status.', 'err'); }
        redirect('sessions.php');
    }
}
if ($a === 'edit' && !$f) {
    $f = db_one('SELECT * FROM feeding_sessions WHERE session_id = ?', [$id]);
    if (!$f) { flash('Session not found.', 'err'); redirect('sessions.php'); }
    $f['start_time'] = substr($f['start_time'], 0, 5); $f['end_time'] = substr($f['end_time'], 0, 5);
}
if ($a === 'add' && !$f) { $f = ['session_date' => date('Y-m-d'), 'start_time' => '09:00', 'end_time' => '11:00', 'volunteers_needed' => 0, 'target_beneficiaries' => 30]; }

page_header($a === 'edit' ? 'Edit Feeding Session' : ($a === 'add' ? 'Schedule Feeding Session' : 'Feeding Sessions'));
show_errors($errs);
if ($a === 'add' || $a === 'edit') {
?>
<div class="card"><form method="post">
  <?= csrf_field() ?><input type="hidden" name="act" value="save"><input type="hidden" name="session_id" value="<?= $a === 'edit' ? (int)$id : 0 ?>">
  <label>Title</label><input type="text" name="title" value="<?= fv($f, 'title') ?>" required>
  <div class="row">
    <div><label>Date</label><input type="date" name="session_date" value="<?= fv($f, 'session_date') ?>" required></div>
    <div><label>Start time</label><input type="time" name="start_time" value="<?= fv($f, 'start_time') ?>" required></div>
    <div><label>End time</label><input type="time" name="end_time" value="<?= fv($f, 'end_time') ?>" required></div>
    <div><label>Location</label><input type="text" name="location" value="<?= fv($f, 'location') ?>" required></div>
    <div><label>Target number of beneficiaries</label><input type="number" min="1" name="target_beneficiaries" value="<?= fv($f, 'target_beneficiaries') ?>" required></div>
    <div><label>Volunteers needed</label><input type="number" min="0" name="volunteers_needed" value="<?= fv($f, 'volunteers_needed') ?>" required></div>
  </div>
  <label>Menu description (optional)</label><input type="text" name="menu_description" value="<?= fv($f, 'menu_description') ?>">
  <p><button type="submit">Save session</button> <a class="btn gray" href="sessions.php">Cancel</a></p>
</form></div>
<?php
} else {
    $rows = db_all("SELECT s.*,
        (SELECT COALESCE(SUM(is_present),0) FROM session_attendance a WHERE a.session_id = s.session_id) AS present_count,
        (SELECT COUNT(*) FROM volunteer_signups v WHERE v.session_id = s.session_id AND v.status IN ('registered','attended')) AS vol_count
        FROM feeding_sessions s ORDER BY s.session_date DESC, s.start_time DESC");
?>
<p><a class="btn" href="sessions.php?a=add">+ Schedule a session</a></p>
<div class="scroll"><table>
<tr><th>Date</th><th>Time</th><th>Title / Location</th><th>Status</th><th>Meals served</th><th>Volunteers</th><th>Actions</th></tr>
<?php foreach ($rows as $r) { ?>
<tr>
  <td><?= e($r['session_date']) ?></td><td><?= e(substr($r['start_time'], 0, 5) . ' - ' . substr($r['end_time'], 0, 5)) ?></td>
  <td><b><?= e($r['title']) ?></b><br><span class="muted"><?= e($r['location']) ?></span></td>
  <td><span class="badge"><?= e($r['status']) ?></span><?= $r['status'] === 'cancelled' ? '<br><span class="muted">' . e($r['cancel_reason']) . '</span>' : '' ?></td>
  <td><?= (int)$r['present_count'] ?> of target <?= (int)$r['target_beneficiaries'] ?></td>
  <td><?= (int)$r['vol_count'] ?> / <?= (int)$r['volunteers_needed'] ?></td>
  <td>
    <a class="btn small gray" href="attendance.php?id=<?= (int)$r['session_id'] ?>">Attendance</a>
    <?php if ($r['status'] === 'scheduled') { ?>
      <a class="btn small" href="sessions.php?a=edit&amp;id=<?= (int)$r['session_id'] ?>">Edit</a>
      <form method="post" class="inlineform"><?= csrf_field() ?><input type="hidden" name="act" value="start"><input type="hidden" name="session_id" value="<?= (int)$r['session_id'] ?>"><button class="small" type="submit">Start</button></form>
    <?php } if ($r['status'] === 'ongoing') { ?>
      <form method="post" class="inlineform"><?= csrf_field() ?><input type="hidden" name="act" value="complete"><input type="hidden" name="session_id" value="<?= (int)$r['session_id'] ?>"><button class="small" type="submit">Complete</button></form>
    <?php } if (in_array($r['status'], ['scheduled', 'ongoing'], true)) { ?>
      <form method="post" class="inlineform"><?= csrf_field() ?><input type="hidden" name="act" value="cancel"><input type="hidden" name="session_id" value="<?= (int)$r['session_id'] ?>">
        <input type="text" name="reason" placeholder="Cancel reason" class="inline" style="width:110px" required><button class="small danger" type="submit">Cancel</button></form>
    <?php } ?>
  </td>
</tr>
<?php } if (!$rows) { echo '<tr><td colspan="7" class="muted">No sessions yet.</td></tr>'; } ?>
</table></div>
<?php }
page_footer();
