<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login(['donation_inventory_officer']);
$errs = [];
$a = isset($_GET['a']) ? $_GET['a'] : 'list';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'verify' || $act === 'reject' || $act === 'remark') {
        $did = (int)post('donation_id');
        $d = db_one('SELECT * FROM donations WHERE donation_id = ?', [$did]);
        if (!$d) { flash('Donation not found.', 'err'); }
        elseif ($act === 'verify' && $d['status'] === 'pending') {
            db_run("UPDATE donations SET status = 'verified', receipt_number = ?, verified_by = ?, verified_at = NOW() WHERE donation_id = ? AND status = 'pending'", [next_receipt_no(), $u['user_id'], $did]);
            audit('Donation verified', 'Donation ID ' . $did); flash('Donation verified and acknowledgment receipt generated.');
        } elseif ($act === 'reject' && $d['status'] === 'pending') {
            $rem = post('remarks');
            if ($rem === '') { flash('A remark is required to reject a donation.', 'err'); }
            else { db_run("UPDATE donations SET status = 'rejected', remarks = ?, verified_by = ?, verified_at = NOW() WHERE donation_id = ?", [substr($rem, 0, 255), $u['user_id'], $did]); audit('Donation rejected', 'Donation ID ' . $did); flash('Donation rejected.'); }
        } elseif ($act === 'remark' && $d['status'] === 'verified') {
            $t = post('remarks'); $new = trim(($d['remarks'] ? $d['remarks'] . ' | ' : '') . $t);
            if ($t === '') { flash('Enter a remark.', 'err'); } elseif (strlen($new) > 255) { flash('The remark is too long.', 'err'); }
            else { db_run('UPDATE donations SET remarks = ? WHERE donation_id = ?', [$new, $did]); audit('Donation remark added', 'Donation ID ' . $did); flash('Remark added. Verified donations cannot be edited or deleted.'); }
        } else { flash('That action is not allowed for the current status.', 'err'); }
        redirect('donations.php');
    }
    if ($act === 'walkin') {
        $mode = post('donor_mode', 'new'); $type = post('donation_type');
        $dname = post('d_name'); $dtype = post('d_type'); $dcontact = post('d_contact'); $demail = post('d_email'); $daddr = post('d_address');
        $amount = null; $method = null; $ref = null; $items = []; $donorId = 0;
        if ($mode === 'existing') {
            $donorId = (int)post('donor_id');
            if (!db_val('SELECT COUNT(*) FROM donors WHERE donor_id = ?', [$donorId])) { $errs[] = 'Choose an existing donor.'; }
        } else {
            if ($dname === '') { $errs[] = 'Donor name is required.'; }
            if (!in_array($dtype, ['individual', 'organization'], true)) { $errs[] = 'Choose the donor type.'; }
        }
        if (!in_array($type, ['monetary', 'in_kind'], true)) { $errs[] = 'Choose Monetary or In-kind.'; }
        if ($type === 'monetary') {
            $amount = post('amount'); $method = post('payment_method'); $ref = post('reference_number');
            if (!is_numeric($amount) || $amount <= 0 || $amount > 99999999) { $errs[] = 'Amount must be greater than 0.'; }
            if (!in_array($method, ['cash', 'bank_transfer', 'e_wallet'], true)) { $errs[] = 'Choose a payment method.'; }
            elseif ($ref === '' && $method === 'cash') { $ref = 'CASH-' . date('Ymd-His'); }
            elseif ($ref === '') { $errs[] = 'Reference number is required.'; }
        } elseif ($type === 'in_kind') { $items = parse_items($errs); }
        if (!$errs) {
            $pdo->beginTransaction();
            try {
                if ($mode !== 'existing') {
                    db_run('INSERT INTO donors (user_id, donor_type, donor_name, contact_number, email, address, created_at) VALUES (NULL,?,?,?,?,?,NOW())', [$dtype, $dname, $dcontact, $demail, $daddr]);
                    $donorId = db_id();
                }
                db_run("INSERT INTO donations (donor_id, donation_type, donation_date, amount, payment_method, reference_number, description, status, receipt_number, encoded_by, verified_by, verified_at, created_at) VALUES (?,?,CURDATE(),?,?,?,?,'verified',?,?,?,NOW(),NOW())",
                    [$donorId, $type, $amount, $method, $ref, substr(post('description'), 0, 255), next_receipt_no(), $u['user_id'], $u['user_id']]);
                $did = db_id();
                foreach ($items as $it) { db_run('INSERT INTO donation_items (donation_id, item_name, quantity, unit, expiry_date) VALUES (?,?,?,?,?)', [$did, $it[0], $it[1], $it[2], $it[3]]); }
                $pdo->commit();
                audit('Walk-in donation recorded', 'Donation ID ' . $did);
                flash('Walk-in donation recorded and verified. Receipt generated.'); redirect('receipt.php?id=' . $did);
            } catch (Exception $ex) { $pdo->rollBack(); $errs[] = 'Could not save: ' . $ex->getMessage(); }
        }
        $a = 'walkin';
    }
}
page_header($a === 'walkin' ? 'Record Walk-in Donation' : 'Donations');
show_errors($errs);
if ($a === 'walkin') {
    $donors = db_all('SELECT donor_id, donor_name FROM donors ORDER BY donor_name');
?>
<div class="card"><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="walkin">
  <h2>Donor</h2>
  <label class="check"><input type="radio" name="donor_mode" value="new" <?= post('donor_mode', 'new') === 'new' ? 'checked' : '' ?>> New donor (no account)</label>
  <label class="check"><input type="radio" name="donor_mode" value="existing" <?= post('donor_mode') === 'existing' ? 'checked' : '' ?>> Existing donor</label>
  <label>Existing donor</label><select name="donor_id"><option value="">-- choose --</option><?php foreach ($donors as $x) { echo '<option value="' . (int)$x['donor_id'] . '">' . e($x['donor_name']) . '</option>'; } ?></select>
  <div class="row">
    <div><label>Name</label><input type="text" name="d_name" value="<?= old('d_name') ?>"></div>
    <div><label>Donor type</label><select name="d_type"><?= opts(['individual' => 'Individual', 'organization' => 'Organization'], post('d_type')) ?></select></div>
    <div><label>Contact number</label><input type="text" name="d_contact" value="<?= old('d_contact') ?>"></div>
    <div><label>Email</label><input type="text" name="d_email" value="<?= old('d_email') ?>"></div>
    <div><label>Address</label><input type="text" name="d_address" value="<?= old('d_address') ?>"></div>
  </div>
  <h2>Donation</h2>
  <label class="check"><input type="radio" name="donation_type" value="monetary" <?= post('donation_type', 'monetary') === 'monetary' ? 'checked' : '' ?> onclick="tg()"> Monetary</label>
  <label class="check"><input type="radio" name="donation_type" value="in_kind" <?= post('donation_type') === 'in_kind' ? 'checked' : '' ?> onclick="tg()"> In-kind</label>
  <div id="mon"><div class="row">
    <div><label>Amount (PHP)</label><input type="number" step="0.01" min="0.01" name="amount" value="<?= old('amount') ?>"></div>
    <div><label>Payment method</label><select name="payment_method"><?= opts(['cash' => 'Cash', 'bank_transfer' => 'Bank transfer', 'e_wallet' => 'E-wallet'], post('payment_method', 'cash')) ?></select></div>
    <div><label>Reference number (optional for cash)</label><input type="text" name="reference_number" value="<?= old('reference_number') ?>"></div>
  </div></div>
  <div id="ink" style="display:none"><?= items_inputs(5) ?></div>
  <label>Notes (optional)</label><input type="text" name="description" value="<?= old('description') ?>">
  <p><button type="submit">Save and verify</button> <a class="btn gray" href="donations.php">Cancel</a></p>
</form></div>
<script>
function tg() { var t = document.querySelector('input[name=donation_type]:checked').value;
  document.getElementById('mon').style.display = t === 'monetary' ? 'block' : 'none'; document.getElementById('ink').style.display = t === 'in_kind' ? 'block' : 'none'; }
tg();
</script>
<?php
} else {
    $s = isset($_GET['s']) ? $_GET['s'] : 'pending';
    if (!in_array($s, ['pending', 'verified', 'rejected', 'all'], true)) { $s = 'pending'; }
    $rows = db_all('SELECT d.*, dn.donor_name FROM donations d JOIN donors dn ON dn.donor_id = d.donor_id ' . ($s === 'all' ? '' : 'WHERE d.status = ?') . ' ORDER BY d.donation_id DESC', $s === 'all' ? [] : [$s]);
?>
<p><a class="btn" href="donations.php?a=walkin">+ Record walk-in donation</a>
 <?php foreach (['pending', 'verified', 'rejected', 'all'] as $t) { echo '<a class="btn ' . ($t === $s ? '' : 'gray') . '" href="donations.php?s=' . $t . '">' . ucfirst($t) . '</a> '; } ?></p>
<div class="scroll"><table>
<tr><th>ID</th><th>Date</th><th>Donor</th><th>Details</th><th>Proof</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($rows as $r) { ?>
<tr><td><?= (int)$r['donation_id'] ?></td><td><?= e($r['donation_date']) ?></td><td><?= e($r['donor_name']) ?></td>
<td><?= $r['donation_type'] === 'monetary' ? e(money($r['amount']) . ' via ' . pretty($r['payment_method']) . ' (ref ' . $r['reference_number'] . ')') : e('In-kind: ' . item_lines($r['donation_id'])) ?></td>
<td><?= $r['proof_file_path'] ? '<a target="_blank" href="proof.php?id=' . (int)$r['donation_id'] . '">View</a>' : '-' ?></td>
<td><span class="badge"><?= e($r['status']) ?></span><?= $r['remarks'] ? '<br><span class="muted">' . e($r['remarks']) . '</span>' : '' ?><?= $r['receipt_number'] ? '<br><a href="receipt.php?id=' . (int)$r['donation_id'] . '">' . e($r['receipt_number']) . '</a>' : '' ?></td>
<td>
<?php if ($r['status'] === 'pending') { ?>
  <form method="post" class="inlineform"><?= csrf_field() ?><input type="hidden" name="act" value="verify"><input type="hidden" name="donation_id" value="<?= (int)$r['donation_id'] ?>"><button class="small" type="submit">Verify</button></form>
  <form method="post" class="inlineform"><?= csrf_field() ?><input type="hidden" name="act" value="reject"><input type="hidden" name="donation_id" value="<?= (int)$r['donation_id'] ?>">
    <input type="text" name="remarks" placeholder="Reject remark" class="inline" style="width:120px" required><button class="small danger" type="submit">Reject</button></form>
<?php } elseif ($r['status'] === 'verified') { ?>
  <form method="post" class="inlineform"><?= csrf_field() ?><input type="hidden" name="act" value="remark"><input type="hidden" name="donation_id" value="<?= (int)$r['donation_id'] ?>">
    <input type="text" name="remarks" placeholder="Add remark" class="inline" style="width:120px" required><button class="small gray" type="submit">Add remark</button></form>
<?php } ?>
</td></tr>
<?php } if (!$rows) { echo '<tr><td colspan="7" class="muted">No donations found.</td></tr>'; } ?>
</table></div>
<?php }
page_footer();
