<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login(['super_admin']);
$errs = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'create') {
        $name = post('full_name'); $email = strtolower(post('email')); $contact = post('contact_number'); $role = post('role');
        $pw = isset($_POST['password']) ? $_POST['password'] : '';
        if ($name === '' || strlen($name) > 120) { $errs[] = 'Full name is required.'; }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $errs[] = 'Enter a valid email address.'; }
        elseif (db_val('SELECT COUNT(*) FROM users WHERE email = ?', [$email]) > 0) { $errs[] = 'This email address is already registered.'; }
        if (!in_array($role, ['super_admin', 'program_staff', 'donation_inventory_officer'], true)) { $errs[] = 'Choose a staff role.'; }
        if (strlen($pw) < 8) { $errs[] = 'Temporary password must have at least 8 characters.'; }
        if (!$errs) {
            db_run('INSERT INTO users (full_name, email, password_hash, contact_number, `role`, status, created_at) VALUES (?,?,?,?,?,?,NOW())',
                [$name, $email, password_hash($pw, PASSWORD_DEFAULT), $contact, $role, 'active']);
            audit('Account created', 'Created ' . $role . ' account: ' . $email);
            flash('Account created.'); redirect('users.php');
        }
    } elseif ($act === 'toggle') {
        $id = (int)post('user_id');
        $t = db_one('SELECT * FROM users WHERE user_id = ?', [$id]);
        if (!$t) { $errs[] = 'User not found.'; }
        elseif ($id === (int)$u['user_id']) { $errs[] = 'You cannot deactivate your own account.'; }
        else {
            $new = $t['status'] === 'active' ? 'inactive' : 'active';
            db_run('UPDATE users SET status = ?, updated_at = NOW() WHERE user_id = ?', [$new, $id]);
            audit('Account ' . ($new === 'active' ? 'activated' : 'deactivated'), $t['email']);
            flash('Account ' . ($new === 'active' ? 'activated' : 'deactivated') . '.'); redirect('users.php');
        }
    } elseif ($act === 'reset') {
        $id = (int)post('user_id'); $pw = isset($_POST['newpw']) ? $_POST['newpw'] : '';
        $t = db_one('SELECT * FROM users WHERE user_id = ?', [$id]);
        if (!$t) { $errs[] = 'User not found.'; }
        elseif (strlen($pw) < 8) { $errs[] = 'New password must have at least 8 characters.'; }
        else {
            db_run('UPDATE users SET password_hash = ?, failed_login_attempts = 0, locked_until = NULL, updated_at = NOW() WHERE user_id = ?', [password_hash($pw, PASSWORD_DEFAULT), $id]);
            audit('Password reset', 'Reset password of ' . $t['email']);
            flash('Password reset for ' . $t['email'] . '.'); redirect('users.php');
        }
    }
}
$users = db_all('SELECT * FROM users ORDER BY `role`, full_name');
page_header('Account Management');
show_errors($errs);
?>
<div class="card">
  <h2>Create a staff account</h2>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="create">
    <div class="row">
      <div><label>Full name</label><input type="text" name="full_name" value="<?= old('full_name') ?>" required></div>
      <div><label>Email</label><input type="email" name="email" value="<?= old('email') ?>" required></div>
      <div><label>Contact number</label><input type="text" name="contact_number" value="<?= old('contact_number') ?>"></div>
      <div><label>Role</label><select name="role"><?= opts(['program_staff' => 'Program Staff', 'donation_inventory_officer' => 'Donation and Inventory Officer', 'super_admin' => 'Super Administrator'], post('role')) ?></select></div>
      <div><label>Temporary password</label><input type="password" name="password" required></div>
    </div>
    <p><button type="submit">Create account</button></p>
  </form>
</div>
<h2>All accounts</h2>
<div class="scroll"><table>
<tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Last login</th><th>Actions</th></tr>
<?php foreach ($users as $r) { ?>
<tr>
  <td><?= e($r['full_name']) ?></td><td><?= e($r['email']) ?></td><td><?= e(ROLE_LABELS[$r['role']]) ?></td>
  <td><span class="badge"><?= e($r['status']) ?></span></td><td><?= e($r['last_login_at']) ?></td>
  <td>
    <form method="post" class="inlineform"><?= csrf_field() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="user_id" value="<?= (int)$r['user_id'] ?>">
      <button class="small <?= $r['status'] === 'active' ? 'danger' : '' ?>" type="submit"><?= $r['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button></form>
    <form method="post" class="inlineform"><?= csrf_field() ?><input type="hidden" name="act" value="reset"><input type="hidden" name="user_id" value="<?= (int)$r['user_id'] ?>">
      <input type="password" name="newpw" placeholder="New password" class="inline" style="width:130px" required><button class="small gray" type="submit">Reset password</button></form>
  </td>
</tr>
<?php } ?>
</table></div>
<?php page_footer();
