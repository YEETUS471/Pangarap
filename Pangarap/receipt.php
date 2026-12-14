<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login(['donor', 'donation_inventory_officer', 'super_admin']);
$did = (int)(isset($_GET['id']) ? $_GET['id'] : 0);
$d = db_one('SELECT d.*, dn.donor_name, dn.user_id AS donor_user, dn.address, dn.contact_number, v.full_name AS verifier
             FROM donations d JOIN donors dn ON dn.donor_id = d.donor_id LEFT JOIN users v ON v.user_id = d.verified_by WHERE d.donation_id = ?', [$did]);
if (!$d || $d['status'] !== 'verified' || ($u['role'] === 'donor' && (int)$d['donor_user'] !== (int)$u['user_id'])) {
    flash('Receipt not found.', 'err'); redirect('dashboard.php');
}
page_header('Acknowledgment Receipt');
?>
<div class="card" style="max-width:640px">
  <h2 style="margin-top:0">Pangarap Foundation, Inc.</h2>
  <p class="muted">Paliparan Community Development Program, Dasmari&ntilde;as City, Cavite<br>Donation acknowledgment receipt (this is not an official BIR receipt)</p>
  <table>
    <tr><th>Receipt no.</th><td><?= e($d['receipt_number']) ?></td></tr>
    <tr><th>Date</th><td><?= e($d['donation_date']) ?></td></tr>
    <tr><th>Received from</th><td><?= e($d['donor_name']) ?></td></tr>
    <tr><th>Donation type</th><td><?= e(pretty($d['donation_type'])) ?></td></tr>
    <?php if ($d['donation_type'] === 'monetary') { ?>
      <tr><th>Amount</th><td><?= e(money($d['amount'])) ?></td></tr>
      <tr><th>Payment method</th><td><?= e(pretty($d['payment_method'])) ?> (ref <?= e($d['reference_number']) ?>)</td></tr>
    <?php } else { ?>
      <tr><th>Items</th><td><?= e(item_lines($d['donation_id'])) ?></td></tr>
    <?php } ?>
    <tr><th>Verified by</th><td><?= e($d['verifier']) ?> on <?= e($d['verified_at']) ?></td></tr>
  </table>
  <p>Thank you for supporting the children and families of Paliparan.</p>
  <p class="noprint"><button onclick="window.print()">Print / Save as PDF</button></p>
</div>
<?php page_footer();
