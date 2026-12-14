<?php
require __DIR__ . '/inc/bootstrap.php';
if (current_user()) { redirect('dashboard.php'); }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim(isset($_POST['email']) ? $_POST['email'] : ''));
    $pass = isset($_POST['password']) ? $_POST['password'] : '';
    $u = db_one('SELECT *, (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked FROM users WHERE email = ?', [$email]);
    if (!$u) {
        audit('Failed login', 'Unknown email: ' . $email, null);
        $error = 'Invalid email or password.';
    } elseif ($u['status'] !== 'active') {
        $error = 'This account is inactive. Please contact the Super Administrator.';
    } elseif ($u['is_locked']) {
        $error = 'This account is locked after too many failed attempts. Try again after ' . $u['locked_until'] . '.';
    } elseif (!password_verify($pass, $u['password_hash'])) {
        $n = (int)$u['failed_login_attempts'] + 1;
        if ($n >= 5) {
            db_run('UPDATE users SET failed_login_attempts = 0, locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE user_id = ?', [$u['user_id']]);
            $error = 'Too many failed attempts. The account is locked for 15 minutes.';
        } else {
            db_run('UPDATE users SET failed_login_attempts = ? WHERE user_id = ?', [$n, $u['user_id']]);
            $error = 'Invalid email or password.';
        }
        audit('Failed login', 'Attempt ' . $n . ' for ' . $email, $u['user_id']);
    } else {
        db_run('UPDATE users SET failed_login_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE user_id = ?', [$u['user_id']]);
        session_regenerate_id(true);
        $_SESSION['user'] = ['user_id' => (int)$u['user_id'], 'full_name' => $u['full_name'], 'email' => $u['email'], 'role' => $u['role']];
        audit('Login', 'Successful login', $u['user_id']);
        redirect('dashboard.php');
    }
}
page_header('Log in');
?>
<div class="card login">
  <?php if ($error) { echo '<div class="flash err">' . e($error) . '</div>'; } ?>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <label>Email</label><input type="email" name="email" value="<?= old('email') ?>" required>
    <label>Password</label><input type="password" name="password" required>
    <p><button type="submit">Log in</button></p>
  </form>
  <p class="muted">Volunteer or donor? <a href="register.php">Create an account</a>.</p>
</div>
<?php page_footer();
