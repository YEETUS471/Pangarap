<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login(['program_staff']);
$errs = []; $warnDup = false; $f = [];
$a = isset($_GET['a']) ? $_GET['a'] : 'list';
$id = (int)(isset($_GET['id']) ? $_GET['id'] : 0);
function fv($f, $k) { return e(isset($f[$k]) ? $f[$k] : ''); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'deactivate' || $act === 'activate') {
        $bid = (int)post('beneficiary_id');
        if ($act === 'deactivate') {
            $reason = post('reason');
            if ($reason === '') { flash('A reason is required to deactivate a beneficiary.', 'err'); }
            else {
                db_run("UPDATE beneficiaries SET status = 'inactive', inactive_reason = ?, updated_at = NOW() WHERE beneficiary_id = ?", [substr($reason, 0, 255), $bid]);
                audit('Beneficiary deactivated', 'Beneficiary ID ' . $bid); flash('Beneficiary set to inactive. History is kept.');
            }
        } else {
            db_run("UPDATE beneficiaries SET status = 'active', inactive_reason = NULL, updated_at = NOW() WHERE beneficiary_id = ?", [$bid]);
            audit('Beneficiary reactivated', 'Beneficiary ID ' . $bid); flash('Beneficiary set to active.');
        }
        redirect('beneficiaries.php');
    }
    if ($act === 'save') {
        $f = $_POST;
        $bid = (int)post('beneficiary_id');
        $first = post('first_name'); $last = post('last_name'); $bd = post('birthdate'); $sex = post('sex');
        $lvl = post('school_level'); $enr = post('date_enrolled'); $rem = post('remarks');
        $gname = post('g_name'); $gcontact = post('g_contact'); $gaddr = post('g_address'); $gbrgy = post('g_barangay'); $gocc = post('g_occupation');
        $gid = 0; $consentDate = post('g_consent_date', date('Y-m-d')); $mode = $bid ? 'edit' : post('guardian_mode', 'new');
        if ($first === '' || strlen($first) > 80) { $errs[] = 'First name is required (maximum 80 characters).'; }
        if ($last === '' || strlen($last) > 80) { $errs[] = 'Last name is required (maximum 80 characters).'; }
        if (!valid_date($bd) || $bd > date('Y-m-d')) { $errs[] = 'Birthdate must be a valid date that is not in the future.'; }
        if (!in_array($sex, ['male', 'female'], true)) { $errs[] = 'Choose the sex.'; }
        if (!valid_date($enr)) { $errs[] = 'Date enrolled must be a valid date.'; }
        if ($mode === 'existing') {
            $gid = (int)post('guardian_id');
            $g = db_one('SELECT * FROM guardians WHERE guardian_id = ?', [$gid]);
            if (!$g) { $errs[] = 'Choose a guardian.'; }
            elseif (!$g['privacy_consent_given'] || !$g['privacy_consent_date']) { $errs[] = 'This guardian has no recorded privacy consent.'; }
        } else {
            if ($gname === '' || $gcontact === '' || $gaddr === '') { $errs[] = 'Guardian name, contact number, and address are required.'; }
            if ($mode === 'new') {
                if (post('g_consent') !== '1') { $errs[] = 'The guardian privacy consent must be recorded before saving.'; }
                if (!valid_date($consentDate) || $consentDate > date('Y-m-d')) { $errs[] = 'Consent date must be a valid date that is not in the future.'; }
            }
        }
        if ($bid) {
            $row = db_one('SELECT guardian_id FROM beneficiaries WHERE beneficiary_id = ?', [$bid]);
            if (!$row) { $errs[] = 'Beneficiary record not found.'; } else { $gid = (int)$row['guardian_id']; }
        } elseif (!$errs) {
            $dup = db_val('SELECT beneficiary_id FROM beneficiaries WHERE first_name = ? AND last_name = ? AND birthdate = ?', [$first, $last, $bd]);
            if ($dup && post('confirm_dup') !== '1') {
                $errs[] = 'A beneficiary with the same first name, last name, and birthdate already exists (ID ' . $dup . '). Tick "Save anyway" if this is a different child.';
                $warnDup = true;
            }
        }
        if (!$errs) {
            $pdo->beginTransaction();
            try {
                if ($bid) {
                    db_run('UPDATE guardians SET full_name = ?, contact_number = ?, address = ?, barangay = ?, occupation = ? WHERE guardian_id = ?', [$gname, $gcontact, $gaddr, $gbrgy, $gocc, $gid]);
                    db_run('UPDATE beneficiaries SET first_name=?, last_name=?, birthdate=?, sex=?, school_level=?, date_enrolled=?, remarks=?, updated_at=NOW() WHERE beneficiary_id=?',
                        [$first, $last, $bd, $sex, $lvl, $enr, $rem, $bid]);
                    audit('Beneficiary updated', 'Beneficiary ID ' . $bid);
                } else {
                    if ($mode === 'new') {
                        db_run('INSERT INTO guardians (full_name, contact_number, address, barangay, occupation, privacy_consent_given, privacy_consent_date, created_by, created_at) VALUES (?,?,?,?,?,1,?,?,NOW())',
                            [$gname, $gcontact, $gaddr, $gbrgy, $gocc, $consentDate, $u['user_id']]);
                        $gid = db_id();
                    }
                    db_run('INSERT INTO beneficiaries (guardian_id, first_name, last_name, birthdate, sex, school_level, date_enrolled, status, remarks, registered_by, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW())',
                        [$gid, $first, $last, $bd, $sex, $lvl, $enr, 'active', $rem, $u['user_id']]);
                    audit('Beneficiary registered', 'Beneficiary ID ' . db_id());
                }
                $pdo->commit();
                flash('Beneficiary record saved.'); redirect('beneficiaries.php');
            } catch (Exception $ex) { $pdo->rollBack(); $errs[] = 'Could not save the record: ' . $ex->getMessage(); }
        }
        $a = $bid ? 'edit' : 'add'; $id = $bid;
    }
}

if ($a === 'edit' && !$f) {
    $f = db_one('SELECT b.*, g.full_name AS g_name, g.contact_number AS g_contact, g.address AS g_address, g.barangay AS g_barangay, g.occupation AS g_occupation
                 FROM beneficiaries b JOIN guardians g ON g.guardian_id = b.guardian_id WHERE b.beneficiary_id = ?', [$id]);
    if (!$f) { flash('Record not found.', 'err'); redirect('beneficiaries.php'); }
}
if ($a === 'add' && !$f) { $f = ['date_enrolled' => date('Y-m-d'), 'g_consent_date' => date('Y-m-d'), 'guardian_mode' => 'new']; }

page_header($a === 'edit' ? 'Edit Beneficiary' : ($a === 'add' ? 'Register Beneficiary' : 'Beneficiary Registry'));
show_errors($errs);

if ($a === 'add' || $a === 'edit') {
    $isEdit = ($a === 'edit');
    $guardians = db_all('SELECT guardian_id, full_name, barangay FROM guardians WHERE privacy_consent_given = 1 ORDER BY full_name');
    $gm = isset($f['guardian_mode']) ? $f['guardian_mode'] : 'new';
?>
<div class="card"><form method="post">
  <?= csrf_field() ?><input type="hidden" name="act" value="save"><input type="hidden" name="beneficiary_id" value="<?= $isEdit ? (int)$id : 0 ?>">
  <h2>Child information</h2>
  <div class="row">
    <div><label>First name</label><input type="text" name="first_name" value="<?= fv($f, 'first_name') ?>" required></div>
    <div><label>Last name</label><input type="text" name="last_name" value="<?= fv($f, 'last_name') ?>" required></div>
    <div><label>Birthdate</label><input type="date" name="birthdate" value="<?= fv($f, 'birthdate') ?>" required></div>
    <div><label>Sex</label><select name="sex"><?= opts([''=>'-- choose --','male'=>'Male','female'=>'Female'], isset($f['sex']) ? $f['sex'] : '') ?></select></div>
    <div><label>School level (optional)</label><input type="text" name="school_level" value="<?= fv($f, 'school_level') ?>"></div>
    <div><label>Date enrolled</label><input type="date" name="date_enrolled" value="<?= fv($f, 'date_enrolled') ?>" required></div>
  </div>
  <label>Remarks (optional)</label><input type="text" name="remarks" value="<?= fv($f, 'remarks') ?>">
  <h2>Guardian</h2>
  <?php if (!$isEdit) { ?>
    <label class="check"><input type="radio" name="guardian_mode" value="new" <?= $gm === 'new' ? 'checked' : '' ?>> New guardian</label>
    <label class="check"><input type="radio" name="guardian_mode" value="existing" <?= $gm === 'existing' ? 'checked' : '' ?>> Existing guardian (for siblings)</label>
    <label>Existing guardian</label>
    <select name="guardian_id"><option value="">-- choose --</option>
      <?php foreach ($guardians as $g) { echo '<option value="' . (int)$g['guardian_id'] . '"' . ((string)(isset($f['guardian_id']) ? $f['guardian_id'] : '') === (string)$g['guardian_id'] ? ' selected' : '') . '>' . e($g['full_name'] . ' - ' . $g['barangay']) . '</option>'; } ?>
    </select>
    <p class="muted">Fill in the fields below only when you choose "New guardian".</p>
  <?php } ?>
  <div class="row">
    <div><label>Guardian full name</label><input type="text" name="g_name" value="<?= fv($f, 'g_name') ?>"></div>
    <div><label>Contact number</label><input type="text" name="g_contact" value="<?= fv($f, 'g_contact') ?>"></div>
    <div><label>Address</label><input type="text" name="g_address" value="<?= fv($f, 'g_address') ?>"></div>
    <div><label>Barangay</label><input type="text" name="g_barangay" value="<?= fv($f, 'g_barangay') ?>"></div>
    <div><label>Occupation</label><input type="text" name="g_occupation" value="<?= fv($f, 'g_occupation') ?>"></div>
  </div>
  <?php if (!$isEdit) { ?>
    <label class="check"><input type="checkbox" name="g_consent" value="1" <?= (isset($f['g_consent']) && $f['g_consent'] === '1') ? 'checked' : '' ?>> The guardian signed the privacy consent for collecting the child's information (Data Privacy Act of 2012).</label>
    <label>Consent date</label><input type="date" name="g_consent_date" value="<?= fv($f, 'g_consent_date') ?>">
    <?php if ($warnDup) { ?><label class="check"><input type="checkbox" name="confirm_dup" value="1"> Save anyway (this is a different child)</label><?php } ?>
  <?php } ?>
  <p><button type="submit">Save</button> <a class="btn gray" href="beneficiaries.php">Cancel</a></p>
</form></div>
<?php
} else {
    $q = trim(isset($_GET['q']) ? $_GET['q'] : ''); $brgy = trim(isset($_GET['barangay']) ? $_GET['barangay'] : '');
    $st = isset($_GET['status']) ? $_GET['status'] : ''; $amin = isset($_GET['amin']) ? $_GET['amin'] : ''; $amax = isset($_GET['amax']) ? $_GET['amax'] : '';
    $where = ['1 = 1']; $p = [];
    if ($q !== '') { $where[] = '(b.first_name LIKE ? OR b.last_name LIKE ?)'; $p[] = '%' . $q . '%'; $p[] = '%' . $q . '%'; }
    if ($brgy !== '') { $where[] = 'g.barangay LIKE ?'; $p[] = '%' . $brgy . '%'; }
    if (in_array($st, ['active', 'inactive'], true)) { $where[] = 'b.status = ?'; $p[] = $st; }
    if ($amin !== '' && is_numeric($amin)) { $where[] = 'TIMESTAMPDIFF(YEAR, b.birthdate, CURDATE()) >= ?'; $p[] = (int)$amin; }
    if ($amax !== '' && is_numeric($amax)) { $where[] = 'TIMESTAMPDIFF(YEAR, b.birthdate, CURDATE()) <= ?'; $p[] = (int)$amax; }
    $rows = db_all('SELECT b.*, g.full_name AS gname, g.barangay, g.contact_number AS gcontact FROM beneficiaries b JOIN guardians g ON g.guardian_id = b.guardian_id WHERE ' . implode(' AND ', $where) . ' ORDER BY b.last_name, b.first_name', $p);
?>
<p><a class="btn" href="beneficiaries.php?a=add">+ Register beneficiary</a></p>
<form method="get" class="filters">
  <div><label>Name</label><input type="text" name="q" value="<?= e($q) ?>"></div>
  <div><label>Barangay</label><input type="text" name="barangay" value="<?= e($brgy) ?>"></div>
  <div><label>Status</label><select name="status"><?= opts([''=>'All','active'=>'Active','inactive'=>'Inactive'], $st) ?></select></div>
  <div><label>Age from</label><input type="number" name="amin" min="0" value="<?= e($amin) ?>"></div>
  <div><label>Age to</label><input type="number" name="amax" min="0" value="<?= e($amax) ?>"></div>
  <div><button type="submit">Search</button></div>
</form>
<div class="scroll"><table>
<tr><th>Name</th><th>Age</th><th>Sex</th><th>Guardian</th><th>Barangay</th><th>Enrolled</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($rows as $r) { ?>
<tr>
  <td><?= e($r['last_name'] . ', ' . $r['first_name']) ?></td><td><?= e(age_from($r['birthdate'])) ?></td><td><?= e(ucfirst($r['sex'])) ?></td>
  <td><?= e($r['gname']) ?><br><span class="muted"><?= e($r['gcontact']) ?></span></td><td><?= e($r['barangay']) ?></td><td><?= e($r['date_enrolled']) ?></td>
  <td><span class="badge"><?= e($r['status']) ?></span><?= $r['status'] === 'inactive' ? '<br><span class="muted">' . e($r['inactive_reason']) . '</span>' : '' ?></td>
  <td>
    <a class="btn small" href="beneficiaries.php?a=edit&amp;id=<?= (int)$r['beneficiary_id'] ?>">Edit</a>
    <a class="btn small gray" href="nutrition.php?b=<?= (int)$r['beneficiary_id'] ?>">Nutrition</a>
    <?php if ($r['status'] === 'active') { ?>
    <form method="post" class="inlineform"><?= csrf_field() ?><input type="hidden" name="act" value="deactivate"><input type="hidden" name="beneficiary_id" value="<?= (int)$r['beneficiary_id'] ?>">
      <input type="text" name="reason" placeholder="Reason" class="inline" style="width:110px" required><button class="small danger" type="submit">Deactivate</button></form>
    <?php } else { ?>
    <form method="post" class="inlineform"><?= csrf_field() ?><input type="hidden" name="act" value="activate"><input type="hidden" name="beneficiary_id" value="<?= (int)$r['beneficiary_id'] ?>"><button class="small" type="submit">Reactivate</button></form>
    <?php } ?>
  </td>
</tr>
<?php } if (!$rows) { echo '<tr><td colspan="8" class="muted">No records found.</td></tr>'; } ?>
</table></div>
<?php }
page_footer();
