<?php
require __DIR__ . '/inc/bootstrap.php';
if (current_user()) { redirect('dashboard.php'); }
$errs = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = post('full_name'); $email = strtolower(post('email')); $contact = post('contact_number');
    $role = post('role'); $pw = isset($_POST['password']) ? $_POST['password'] : ''; $pw2 = isset($_POST['password2']) ? $_POST['password2'] : '';
    if ($name === '' || strlen($name) > 120) { $errs[] = 'Full name is required (maximum 120 characters).'; }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $errs[] = 'Enter a valid email address.'; }
    elseif (db_val('SELECT COUNT(*) FROM users WHERE email = ?', [$email]) > 0) { $errs[] = 'This email address is already registered.'; }
    if ($contact === '' || strlen($contact) > 20) { $errs[] = 'Contact number is required (maximum 20 characters).'; }
    if (!in_array($role, ['volunteer', 'donor'], true)) { $errs[] = 'Choose Volunteer or Donor.'; }
    if (strlen($pw) < 8) { $errs[] = 'Password must have at least 8 characters.'; }
    if ($pw !== $pw2) { $errs[] = 'Passwords do not match.'; }
    if (!$errs) {
        db_run('INSERT INTO users (full_name, email, password_hash, contact_number, `role`, status, created_at) VALUES (?,?,?,?,?,?,NOW())',
            [$name, $email, password_hash($pw, PASSWORD_DEFAULT), $contact, $role, 'active']);
        $uid = db_id();
        if ($role === 'donor') {
            db_run('INSERT INTO donors (user_id, donor_type, donor_name, contact_number, email, created_at) VALUES (?,?,?,?,?,NOW())',
                [$uid, 'individual', $name, $contact, $email]);
        }
        audit('Account registered', 'New ' . $role . ' account: ' . $email, $uid);
        flash('Account created. You can log in now.');
        redirect('index.php');
    }
}
page_header('Create an account');
show_errors($errs);
?>
<div class="card" style="max-width:520px">
  <form method="post">
    <?= csrf_field() ?>
    <label>Full name</label><input type="text" name="full_name" value="<?= old('full_name') ?>" required>
    <label>Email</label><input type="email" name="email" value="<?= old('email') ?>" required>
    <label>Contact number</label><input type="text" name="contact_number" value="<?= old('contact_number') ?>" required>
    <label>I am registering as</label>
    <select name="role"><?= opts(['volunteer' => 'Volunteer', 'donor' => 'Donor'], post('role', 'donor')) ?></select>
    <label>Password (at least 8 characters)</label><input type="password" name="password" required>
    <label>Confirm password</label><input type="password" name="password2" required>
    <p><button type="submit">Register</button> <a href="index.php">Back to login</a></p>
  </form>
</div>
<?php page_footer();
