<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login(['donation_inventory_officer']);
$CATS = ['food' => 'Food', 'hygiene' => 'Hygiene', 'school_supplies' => 'School Supplies', 'other' => 'Other'];
$TXN = ['stock_in' => 'Stock-In', 'stock_out' => 'Stock-Out', 'adjustment_add' => 'Adjustment (Add)', 'adjustment_deduct' => 'Adjustment (Deduct)'];
$errs = [];
$editId = (int)(isset($_GET['edit']) ? $_GET['edit'] : 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act');
    if ($act === 'item_save') {
        $iid = (int)post('item_id'); $name = post('item_name'); $cat = post('category'); $unit = post('unit'); $re = post('reorder_level');
        if ($name === '' || strlen($name) > 120) { $errs[] = 'Item name is required.'; }
        elseif (db_val('SELECT COUNT(*) FROM inventory_items WHERE item_name = ? AND item_id <> ?', [$name, $iid])) { $errs[] = 'An item with this name already exists.'; }
        if (!isset($CATS[$cat])) { $errs[] = 'Choose a category.'; }
        if ($unit === '' || strlen($unit) > 20) { $errs[] = 'Unit is required (maximum 20 characters).'; }
        if (!is_numeric($re) || $re < 0) { $errs[] = 'Reorder level must be 0 or more.'; }
        if (!$errs) {
            if ($iid) { db_run('UPDATE inventory_items SET item_name=?, category=?, unit=?, reorder_level=? WHERE item_id=?', [$name, $cat, $unit, $re, $iid]); }
            else { db_run('INSERT INTO inventory_items (item_name, category, unit, current_stock, reorder_level, is_active, created_at) VALUES (?,?,?,0,?,1,NOW())', [$name, $cat, $unit, $re]); }
            audit('Inventory item saved', $name); flash('Item saved.'); redirect('inventory.php');
        }
        $editId = $iid;
    } elseif ($act === 'item_toggle') {
        db_run('UPDATE inventory_items SET is_active = 1 - is_active WHERE item_id = ?', [(int)post('item_id')]);
        flash('Item status changed.'); redirect('inventory.php');
    } elseif ($act === 'txn') {
        $item = (int)post('item_id'); $type = post('txn_type'); $q = post('quantity'); $date = post('txn_date'); $exp = post('expiry_date');
        $ditem = (int)post('donation_item_id'); $sess = (int)post('session_id'); $rem = post('remarks');
        $it = db_one('SELECT * FROM inventory_items WHERE item_id = ? AND is_active = 1', [$item]);
        if (!$it) { $errs[] = 'Choose an active item.'; }
        if (!isset($TXN[$type])) { $errs[] = 'Choose the transaction type.'; }
        if (!is_numeric($q) || $q <= 0 || $q > 99999999) { $errs[] = 'Quantity must be greater than 0.'; }
        if (!valid_date($date)) { $errs[] = 'Enter a valid transaction date.'; }
        if (in_array($type, ['adjustment_add', 'adjustment_deduct'], true) && $rem === '') { $errs[] = 'A remark is required for adjustments (for example spoiled, damaged, or count correction).'; }
        if ($exp !== '' && !valid_date($exp)) { $errs[] = 'Expiry date is not valid.'; }
        if ($type !== 'stock_in') { $exp = ''; $ditem = 0; }
        if ($type !== 'stock_out') { $sess = 0; }
        if ($ditem && !db_val("SELECT COUNT(*) FROM donation_items di JOIN donations d ON d.donation_id = di.donation_id WHERE di.donation_item_id = ? AND d.status = 'verified' AND di.is_stocked_in = 0", [$ditem])) { $errs[] = 'That donated item is not available for stock-in.'; }
        if ($sess && !db_val('SELECT COUNT(*) FROM feeding_sessions WHERE session_id = ?', [$sess])) { $errs[] = 'Selected session not found.'; }
        if (!$errs) {
            $pdo->beginTransaction();
            try {
                $cur = (float)db_val('SELECT current_stock FROM inventory_items WHERE item_id = ? FOR UPDATE', [$item]);
                $minus = in_array($type, ['stock_out', 'adjustment_deduct'], true);
                if ($minus && $q > $cur) { throw new Exception('Not enough stock. Current stock is ' . qty($cur) . ' ' . $it['unit'] . '.'); }
                db_run('INSERT INTO inventory_transactions (item_id, txn_type, quantity, txn_date, expiry_date, donation_item_id, session_id, remarks, performed_by, created_at) VALUES (?,?,?,?,?,?,?,?,?,NOW())',
                    [$item, $type, $q, $date, $exp === '' ? null : $exp, $ditem ? $ditem : null, $sess ? $sess : null, substr($rem, 0, 255), $u['user_id']]);
                db_run('UPDATE inventory_items SET current_stock = current_stock ' . ($minus ? '-' : '+') . ' ? WHERE item_id = ?', [$q, $item]);
                if ($ditem) {
                    $st = db_run('UPDATE donation_items SET is_stocked_in = 1, item_id = ? WHERE donation_item_id = ? AND is_stocked_in = 0', [$item, $ditem]);
                    if ($st->rowCount() === 0) { throw new Exception('That donated item was already stocked in.'); }
                }
                $pdo->commit();
                audit('Inventory transaction', $TXN[$type] . ' ' . $q . ' of item ID ' . $item);
                flash('Transaction recorded.'); redirect('inventory.php');
            } catch (Exception $ex) { $pdo->rollBack(); $errs[] = $ex->getMessage(); }
        }
    }
}
$items = db_all('SELECT * FROM inventory_items ORDER BY is_active DESC, item_name');
$active = db_all('SELECT * FROM inventory_items WHERE is_active = 1 ORDER BY item_name');
$editRow = $editId ? db_one('SELECT * FROM inventory_items WHERE item_id = ?', [$editId]) : null;
$dItems = db_all("SELECT di.donation_item_id, di.item_name, di.quantity, di.unit, di.expiry_date, d.donation_id FROM donation_items di JOIN donations d ON d.donation_id = di.donation_id WHERE d.status = 'verified' AND di.is_stocked_in = 0 ORDER BY d.donation_id");
$sessions = db_all('SELECT session_id, session_date, title FROM feeding_sessions ORDER BY session_date DESC LIMIT 40');
$fi = (int)(isset($_GET['fi']) ? $_GET['fi'] : 0); $ft = isset($_GET['ft']) ? $_GET['ft'] : ''; $ff = isset($_GET['ff']) ? $_GET['ff'] : ''; $fto = isset($_GET['fto']) ? $_GET['fto'] : '';
$w = ['1 = 1']; $p = [];
if ($fi) { $w[] = 't.item_id = ?'; $p[] = $fi; }
if (isset($TXN[$ft])) { $w[] = 't.txn_type = ?'; $p[] = $ft; }
if (valid_date($ff)) { $w[] = 't.txn_date >= ?'; $p[] = $ff; }
if (valid_date($fto)) { $w[] = 't.txn_date <= ?'; $p[] = $fto; }
$hist = db_all('SELECT t.*, i.item_name, i.unit, u.full_name AS who FROM inventory_transactions t JOIN inventory_items i ON i.item_id = t.item_id JOIN users u ON u.user_id = t.performed_by WHERE ' . implode(' AND ', $w) . ' ORDER BY t.transaction_id DESC LIMIT 200', $p);
page_header('Inventory Management');
show_errors($errs);
$low = low_stock_items(); $exp = expiring_batches();
if ($low || $exp) {
    echo '<div class="flash warn"><b>Alerts:</b> ';
    foreach ($low as $x) { echo e($x['item_name']) . ' is low (' . qty($x['current_stock']) . ' ' . e($x['unit']) . '). '; }
    foreach ($exp as $x) { echo e($x['item_name']) . ' batch expires ' . e($x['expiry_date']) . '. '; }
    echo '</div>';
}
?>
<div class="card">
  <h2><?= $editRow ? 'Edit item' : 'Add inventory item' ?></h2>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="item_save"><input type="hidden" name="item_id" value="<?= $editRow ? (int)$editRow['item_id'] : 0 ?>">
    <div class="row">
      <div><label>Item name</label><input type="text" name="item_name" value="<?= e($editRow ? $editRow['item_name'] : post('item_name')) ?>" required></div>
      <div><label>Category</label><select name="category"><?= opts($CATS, $editRow ? $editRow['category'] : post('category')) ?></select></div>
      <div><label>Unit</label><input type="text" name="unit" value="<?= e($editRow ? $editRow['unit'] : post('unit')) ?>" placeholder="kg, pcs, pack" required></div>
      <div><label>Reorder level</label><input type="number" step="0.01" min="0" name="reorder_level" value="<?= e($editRow ? $editRow['reorder_level'] : post('reorder_level', '0')) ?>" required></div>
    </div>
    <p><button type="submit">Save item</button> <?= $editRow ? '<a class="btn gray" href="inventory.php">Cancel</a>' : '' ?></p>
  </form>
</div>
<h2>Items and current stock</h2>
<div class="scroll"><table>
<tr><th>Item</th><th>Category</th><th>Stock</th><th>Reorder level</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($items as $r) { ?>
<tr><td><?= e($r['item_name']) ?></td><td><?= e($CATS[$r['category']]) ?></td><td><?= e(qty($r['current_stock']) . ' ' . $r['unit']) ?></td><td><?= e(qty($r['reorder_level'])) ?></td>
<td><span class="badge"><?= $r['is_active'] ? 'active' : 'inactive' ?></span></td>
<td><a class="btn small" href="inventory.php?edit=<?= (int)$r['item_id'] ?>">Edit</a>
<form method="post" class="inlineform"><?= csrf_field() ?><input type="hidden" name="act" value="item_toggle"><input type="hidden" name="item_id" value="<?= (int)$r['item_id'] ?>"><button class="small gray" type="submit"><?= $r['is_active'] ? 'Deactivate' : 'Activate' ?></button></form></td></tr>
<?php } if (!$items) { echo '<tr><td colspan="6" class="muted">No items yet.</td></tr>'; } ?>
</table></div>
<div class="card">
  <h2>Record a stock transaction</h2>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="txn">
    <div class="row">
      <div><label>Item</label><select name="item_id"><option value="">-- choose --</option><?php foreach ($active as $x) { echo '<option value="' . (int)$x['item_id'] . '">' . e($x['item_name'] . ' (' . qty($x['current_stock']) . ' ' . $x['unit'] . ')') . '</option>'; } ?></select></div>
      <div><label>Type</label><select name="txn_type"><?= opts($TXN, post('txn_type')) ?></select></div>
      <div><label>Quantity</label><input type="number" step="0.01" min="0.01" name="quantity" required></div>
      <div><label>Date</label><input type="date" name="txn_date" value="<?= date('Y-m-d') ?>" required></div>
      <div><label>Expiry date (Stock-In only)</label><input type="date" name="expiry_date"></div>
      <div><label>From donated item (Stock-In only)</label><select name="donation_item_id"><option value="">None</option>
        <?php foreach ($dItems as $x) { echo '<option value="' . (int)$x['donation_item_id'] . '">' . e('Donation #' . $x['donation_id'] . ': ' . $x['item_name'] . ' ' . qty($x['quantity']) . ' ' . $x['unit']) . '</option>'; } ?></select></div>
      <div><label>Used in session (Stock-Out only)</label><select name="session_id"><option value="">None</option>
        <?php foreach ($sessions as $x) { echo '<option value="' . (int)$x['session_id'] . '">' . e($x['session_date'] . ' - ' . $x['title']) . '</option>'; } ?></select></div>
    </div>
    <label>Remarks (required for adjustments)</label><input type="text" name="remarks">
    <p><button type="submit">Record transaction</button></p>
  </form>
</div>
<h2>Transaction history</h2>
<form method="get" class="filters">
  <div><label>Item</label><select name="fi"><option value="">All</option><?php foreach ($items as $x) { echo '<option value="' . (int)$x['item_id'] . '"' . ($fi === (int)$x['item_id'] ? ' selected' : '') . '>' . e($x['item_name']) . '</option>'; } ?></select></div>
  <div><label>Type</label><select name="ft"><?= opts(['' => 'All'] + $TXN, $ft) ?></select></div>
  <div><label>From</label><input type="date" name="ff" value="<?= e($ff) ?>"></div>
  <div><label>To</label><input type="date" name="fto" value="<?= e($fto) ?>"></div>
  <div><button type="submit">Filter</button></div>
</form>
<div class="scroll"><table>
<tr><th>Date</th><th>Item</th><th>Type</th><th>Quantity</th><th>Expiry</th><th>Remarks</th><th>By</th></tr>
<?php foreach ($hist as $r) { echo '<tr><td>' . e($r['txn_date']) . '</td><td>' . e($r['item_name']) . '</td><td>' . e($TXN[$r['txn_type']]) . '</td><td>' . e(qty($r['quantity']) . ' ' . $r['unit']) . '</td><td>' . e($r['expiry_date']) . '</td><td>' . e($r['remarks']) . '</td><td>' . e($r['who']) . '</td></tr>'; }
if (!$hist) { echo '<tr><td colspan="7" class="muted">No transactions found.</td></tr>'; } ?>
</table></div>
<?php page_footer();
