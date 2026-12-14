<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();
$errs = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'contact') {
        $c = post('contact_number');
        if ($c === '' || strlen($c) > 20) { $errs[] = 'Contact number is required (maximum 20 characters).'; }
        else {
            db_run('UPDATE users SET contact_number = ?, updated_at = NOW() WHERE user_id = ?', [$c, $u['user_id']]);
            audit('Profile updated', 'Contact number changed');
            flash('Contact number updated.'); redirect('profile.php');
        }
    } elseif ($act === 'password') {
        $row = db_one('SELECT password_hash FROM users WHERE user_id = ?', [$u['user_id']]);
        $cur = isset($_POST['current']) ? $_POST['current'] : ''; $n1 = isset($_POST['new1']) ? $_POST['new1'] : ''; $n2 = isset($_POST['new2']) ? $_POST['new2'] : '';
        if (!password_verify($cur, $row['password_hash'])) { $errs[] = 'Current password is incorrect.'; }
        if (strlen($n1) < 8) { $errs[] = 'New password must have at least 8 characters.'; }
        if ($n1 !== $n2) { $errs[] = 'New passwords do not match.'; }
        if (!$errs) {
            db_run('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE user_id = ?', [password_hash($n1, PASSWORD_DEFAULT), $u['user_id']]);
            audit('Password changed', 'User changed own password');
            flash('Password changed.'); redirect('profile.php');
        }
    }
}
$me = db_one('SELECT * FROM users WHERE user_id = ?', [$u['user_id']]);
page_header('My Profile');
show_errors($errs);
?>
<div class="card">
  <p><b>Name:</b> <?= e($me['full_name']) ?><br><b>Email:</b> <?= e($me['email']) ?><br><b>Role:</b> <?= e(ROLE_LABELS[$me['role']]) ?></p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="contact">
    <label>Contact number</label><input type="text" name="contact_number" value="<?= e($me['contact_number']) ?>" required>
    <p><button type="submit">Save contact number</button></p></form>
</div>
<div class="card">
  <h2>Change password</h2>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="password">
    <label>Current password</label><input type="password" name="current" required>
    <label>New password (at least 8 characters)</label><input type="password" name="new1" required>
    <label>Confirm new password</label><input type="password" name="new2" required>
    <p><button type="submit">Change password</button></p></form>
</div>
<?php page_footer();
