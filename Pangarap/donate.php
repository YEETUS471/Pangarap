<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login(['donor']);
$d = donor_for_user($u['user_id']);
$errs = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = post('donation_type');
    $amount = null; $method = null; $ref = null; $proof = null; $items = [];
    if (!in_array($type, ['monetary', 'in_kind'], true)) { $errs[] = 'Choose Monetary or In-kind.'; }
    if ($type === 'monetary') {
        $amount = post('amount'); $method = post('payment_method'); $ref = post('reference_number');
        if (!is_numeric($amount) || $amount <= 0 || $amount > 99999999) { $errs[] = 'Amount must be greater than 0.'; }
        if (!in_array($method, ['cash', 'bank_transfer', 'e_wallet'], true)) { $errs[] = 'Choose a payment method.'; }
        if ($ref === '' || strlen($ref) > 80) { $errs[] = 'Reference number is required (maximum 80 characters).'; }
        $needProof = in_array($method, ['bank_transfer', 'e_wallet'], true);
        $hasFile = isset($_FILES['proof']) && $_FILES['proof']['error'] !== UPLOAD_ERR_NO_FILE;
        if ($needProof && !$hasFile) { $errs[] = 'Upload the proof of payment for bank transfer or e-wallet donations.'; }
        if (!$errs && $hasFile) { $err = ''; $proof = save_proof($_FILES['proof'], $err); if ($err !== '') { $errs[] = $err; } }
    } elseif ($type === 'in_kind') {
        $items = parse_items($errs);
    }
    if (!$errs) {
        $pdo->beginTransaction();
        try {
            db_run('INSERT INTO donations (donor_id, donation_type, donation_date, amount, payment_method, reference_number, proof_file_path, description, status, created_at) VALUES (?,?,CURDATE(),?,?,?,?,?,?,NOW())',
                [$d['donor_id'], $type, $type === 'monetary' ? $amount : null, $method, $ref, $proof, substr(post('description'), 0, 255), 'pending']);
            $did = db_id();
            foreach ($items as $it) {
                db_run('INSERT INTO donation_items (donation_id, item_name, quantity, unit, expiry_date) VALUES (?,?,?,?,?)', [$did, $it[0], $it[1], $it[2], $it[3]]);
            }
            $pdo->commit();
            audit('Donation submitted', 'Donation ID ' . $did);
            flash('Thank you! Your donation was submitted and is waiting for verification.'); redirect('donate.php');
        } catch (Exception $ex) { $pdo->rollBack(); $errs[] = 'Could not save the donation: ' . $ex->getMessage(); }
    }
}
$mine = db_all('SELECT * FROM donations WHERE donor_id = ? ORDER BY donation_id DESC', [$d['donor_id']]);
page_header('Donate');
show_errors($errs);
?>
<div class="card">
  <p><?= e(PAYMENT_INSTRUCTIONS) ?></p>
  <p class="muted">This system does not process payments. It only records what you report and what the Donation and Inventory Officer verifies.</p>
  <form method="post" enctype="multipart/form-data"><?= csrf_field() ?>
    <label>Type of donation</label>
    <label class="check"><input type="radio" name="donation_type" value="monetary" <?= post('donation_type', 'monetary') === 'monetary' ? 'checked' : '' ?> onclick="toggleType()"> Monetary</label>
    <label class="check"><input type="radio" name="donation_type" value="in_kind" <?= post('donation_type') === 'in_kind' ? 'checked' : '' ?> onclick="toggleType()"> In-kind (food, supplies)</label>
    <div id="monetary">
      <div class="row">
        <div><label>Amount (PHP)</label><input type="number" step="0.01" min="0.01" name="amount" value="<?= old('amount') ?>"></div>
        <div><label>Payment method</label><select name="payment_method"><?= opts(['' => '-- choose --', 'cash' => 'Cash', 'bank_transfer' => 'Bank transfer', 'e_wallet' => 'E-wallet'], post('payment_method')) ?></select></div>
        <div><label>Reference number</label><input type="text" name="reference_number" value="<?= old('reference_number') ?>"></div>
      </div>
      <label>Proof of payment (JPG, PNG, or PDF, up to 5 MB; required for bank transfer and e-wallet)</label><input type="file" name="proof" accept=".jpg,.jpeg,.png,.pdf">
    </div>
    <div id="inkind" style="display:none"><label>Items you are donating (fill the rows you need)</label><?= items_inputs(5) ?></div>
    <label>Notes (optional)</label><input type="text" name="description" value="<?= old('description') ?>">
    <p><button type="submit">Submit donation</button></p>
  </form>
</div>
<script>
function toggleType() {
  var t = document.querySelector('input[name=donation_type]:checked').value;
  document.getElementById('monetary').style.display = t === 'monetary' ? 'block' : 'none';
  document.getElementById('inkind').style.display = t === 'in_kind' ? 'block' : 'none';
}
toggleType();
</script>
<h2>My donations</h2>
<div class="scroll"><table>
<tr><th>Date</th><th>Type</th><th>Details</th><th>Status</th><th>Receipt</th></tr>
<?php foreach ($mine as $r) { ?>
<tr><td><?= e($r['donation_date']) ?></td><td><?= e(pretty($r['donation_type'])) ?></td>
<td><?= $r['donation_type'] === 'monetary' ? e(money($r['amount']) . ' via ' . pretty($r['payment_method']) . ' (ref ' . $r['reference_number'] . ')') : e(item_lines($r['donation_id'])) ?></td>
<td><span class="badge"><?= e($r['status']) ?></span><?= $r['remarks'] ? '<br><span class="muted">' . e($r['remarks']) . '</span>' : '' ?></td>
<td><?= $r['status'] === 'verified' ? '<a href="receipt.php?id=' . (int)$r['donation_id'] . '">' . e($r['receipt_number']) . '</a>' : '-' ?></td></tr>
<?php } if (!$mine) { echo '<tr><td colspan="5" class="muted">You have not submitted a donation yet.</td></tr>'; } ?>
</table></div>
<?php page_footer();
