<?php
require __DIR__ . '/inc/bootstrap.php';
require_login(['super_admin']);
$f = trim(isset($_GET['q']) ? $_GET['q'] : '');
$sql = 'SELECT l.created_at, u.full_name, l.action, l.details, l.ip_address FROM audit_logs l LEFT JOIN users u ON u.user_id = l.user_id';
$p = [];
if ($f !== '') { $sql .= ' WHERE l.action LIKE ? OR l.details LIKE ? OR u.full_name LIKE ?'; $p = ['%' . $f . '%', '%' . $f . '%', '%' . $f . '%']; }
$sql .= ' ORDER BY l.log_id DESC LIMIT 300';
$rows = db_all($sql, $p);
page_header('Audit Logs');
?>
<form method="get" class="filters"><div><label>Search</label><input type="text" name="q" value="<?= e($f) ?>"></div><div><button type="submit">Filter</button></div></form>
<p class="muted">Logs are read-only and cannot be edited or deleted. Showing the latest 300 entries.</p>
<?= table_html(['created_at' => 'Date and time', 'full_name' => 'User', 'action' => 'Action', 'details' => 'Details', 'ip_address' => 'IP address'], $rows) ?>
<?php page_footer();
