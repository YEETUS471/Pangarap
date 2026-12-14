<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login(['program_staff']);
$STATUS = ['normal' => 'Normal', 'underweight' => 'Underweight', 'severely_underweight' => 'Severely Underweight', 'overweight' => 'Overweight', 'obese' => 'Obese'];
$bid = (int)(isset($_GET['b']) ? $_GET['b'] : 0);
$errs = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bid = (int)post('beneficiary_id');
    $date = post('date_measured'); $w = post('weight_kg'); $h = post('height_cm'); $ns = post('nutritional_status'); $rem = post('remarks'); $sess = (int)post('session_id');
    if (!db_val('SELECT COUNT(*) FROM beneficiaries WHERE beneficiary_id = ?', [$bid])) { $errs[] = 'Choose a beneficiary.'; }
    if (!valid_date($date) || $date > date('Y-m-d')) { $errs[] = 'Date measured must be a valid date that is not in the future.'; }
    if (!is_numeric($w) || $w < 5 || $w > 150) { $errs[] = 'Weight must be between 5 and 150 kg.'; }
    if (!is_numeric($h) || $h < 50 || $h > 200) { $errs[] = 'Height must be between 50 and 200 cm.'; }
    if (!isset($STATUS[$ns])) { $errs[] = 'Choose the nutritional status.'; }
    if ($sess && !db_val('SELECT COUNT(*) FROM feeding_sessions WHERE session_id = ?', [$sess])) { $errs[] = 'Selected session not found.'; }
    if (!$errs) {
        db_run('INSERT INTO nutrition_records (beneficiary_id, session_id, date_measured, weight_kg, height_cm, nutritional_status, remarks, recorded_by, recorded_at) VALUES (?,?,?,?,?,?,?,?,NOW())',
            [$bid, $sess ? $sess : null, $date, $w, $h, $ns, $rem, $u['user_id']]);
        audit('Nutrition recorded', 'Beneficiary ID ' . $bid);
        flash('Measurement saved.'); redirect('nutrition.php?b=' . $bid);
    }
}
$list = db_all('SELECT beneficiary_id, first_name, last_name, status FROM beneficiaries ORDER BY status, last_name, first_name');
page_header('Nutrition Monitoring');
show_errors($errs);
?>
<form method="get" class="filters"><div><label>Beneficiary</label>
<select name="b" onchange="this.form.submit()"><option value="">-- choose a child --</option>
<?php foreach ($list as $l) { echo '<option value="' . (int)$l['beneficiary_id'] . '"' . ($bid === (int)$l['beneficiary_id'] ? ' selected' : '') . '>' . e($l['last_name'] . ', ' . $l['first_name'] . ($l['status'] === 'inactive' ? ' (inactive)' : '')) . '</option>'; } ?>
</select></div><div><button type="submit">Open</button></div></form>
<?php
if ($bid) {
    $b = db_one('SELECT * FROM beneficiaries WHERE beneficiary_id = ?', [$bid]);
    if ($b) {
        $sessions = db_all('SELECT session_id, session_date, title FROM feeding_sessions ORDER BY session_date DESC LIMIT 50');
        $hist = db_all('SELECT n.*, s.title AS stitle, u.full_name AS who FROM nutrition_records n LEFT JOIN feeding_sessions s ON s.session_id = n.session_id JOIN users u ON u.user_id = n.recorded_by WHERE n.beneficiary_id = ? ORDER BY n.date_measured DESC, n.record_id DESC', [$bid]);
?>
<div class="card">
  <h2><?= e($b['first_name'] . ' ' . $b['last_name']) ?> <span class="muted">(age <?= e(age_from($b['birthdate'])) ?>)</span></h2>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="beneficiary_id" value="<?= (int)$bid ?>">
    <div class="row">
      <div><label>Date measured</label><input type="date" name="date_measured" value="<?= old('date_measured', date('Y-m-d')) ?>" required></div>
      <div><label>Weight (kg)</label><input type="number" step="0.01" min="5" max="150" name="weight_kg" value="<?= old('weight_kg') ?>" required></div>
      <div><label>Height (cm)</label><input type="number" step="0.1" min="50" max="200" name="height_cm" value="<?= old('height_cm') ?>" required></div>
      <div><label>Nutritional status</label><select name="nutritional_status"><?= opts(['' => '-- choose --'] + $STATUS, post('nutritional_status')) ?></select></div>
      <div><label>During session (optional)</label><select name="session_id"><option value="">None</option>
        <?php foreach ($sessions as $s) { echo '<option value="' . (int)$s['session_id'] . '">' . e($s['session_date'] . ' - ' . $s['title']) . '</option>'; } ?></select></div>
    </div>
    <label>Remarks (optional)</label><input type="text" name="remarks" value="<?= old('remarks') ?>">
    <p><button type="submit">Save measurement</button></p>
  </form>
</div>
<h2>Measurement history (newest first)</h2>
<div class="scroll"><table>
<tr><th>Date</th><th>Weight (kg)</th><th>Height (cm)</th><th>Status</th><th>Session</th><th>Remarks</th><th>Recorded by</th></tr>
<?php foreach ($hist as $r) { echo '<tr><td>' . e($r['date_measured']) . '</td><td>' . e($r['weight_kg']) . '</td><td>' . e($r['height_cm']) . '</td><td>' . e($STATUS[$r['nutritional_status']]) . '</td><td>' . e($r['stitle']) . '</td><td>' . e($r['remarks']) . '</td><td>' . e($r['who']) . '</td></tr>'; }
if (!$hist) { echo '<tr><td colspan="7" class="muted">No measurements yet.</td></tr>'; } ?>
</table></div>
<?php }
}
page_footer();
