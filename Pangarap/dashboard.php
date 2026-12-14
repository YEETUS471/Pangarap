<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();
$role = $u['role'];
function stat_box($label, $value) { echo '<div class="stat"><div class="num">' . e($value) . '</div><div>' . e($label) . '</div></div>'; }
page_header('Dashboard');
echo '<p class="muted">Welcome, ' . e($u['full_name']) . '.</p><div class="grid">';
if ($role === 'super_admin') {
    stat_box('Active user accounts', db_val("SELECT COUNT(*) FROM users WHERE status = 'active'"));
    stat_box('Active beneficiaries', db_val("SELECT COUNT(*) FROM beneficiaries WHERE status = 'active'"));
    stat_box('Verified donations', db_val("SELECT COUNT(*) FROM donations WHERE status = 'verified'"));
    stat_box('Verified monetary total', money(db_val("SELECT COALESCE(SUM(amount),0) FROM donations WHERE status = 'verified' AND donation_type = 'monetary'")));
    stat_box('Active volunteers', db_val("SELECT COUNT(*) FROM volunteers WHERE application_status = 'approved'"));
    echo '</div>';
} elseif ($role === 'program_staff') {
    $a = db_one('SELECT COALESCE(SUM(is_present),0) AS p, COUNT(*) AS t FROM session_attendance');
    $rate = $a['t'] > 0 ? round($a['p'] / $a['t'] * 100) . '%' : 'No data';
    stat_box('Upcoming sessions', db_val("SELECT COUNT(*) FROM feeding_sessions WHERE status = 'scheduled' AND session_date >= CURDATE()"));
    stat_box('Attendance rate (all sessions)', $rate);
    stat_box('Pending volunteer applications', db_val("SELECT COUNT(*) FROM volunteers WHERE application_status = 'pending'"));
    echo '</div><h2>Next sessions</h2>';
    $rows = db_all("SELECT session_date, start_time, title, location FROM feeding_sessions WHERE status = 'scheduled' AND session_date >= CURDATE() ORDER BY session_date, start_time LIMIT 5");
    echo table_html(['session_date' => 'Date', 'start_time' => 'Start', 'title' => 'Title', 'location' => 'Location'], $rows);
} elseif ($role === 'donation_inventory_officer') {
    stat_box('Pending donations', db_val("SELECT COUNT(*) FROM donations WHERE status = 'pending'"));
    $low = low_stock_items(); $exp = expiring_batches();
    stat_box('Low-stock items', count($low));
    stat_box('Batches near expiry (14 days)', count($exp));
    echo '</div><h2>Low-stock items</h2>';
    echo table_html(['item_name' => 'Item', 'current_stock' => 'Current stock', 'reorder_level' => 'Reorder level', 'unit' => 'Unit'], $low);
    echo '<h2>Stock-in batches expiring within 14 days or already expired</h2>';
    echo table_html(['item_name' => 'Item', 'expiry_date' => 'Expiry date', 'quantity' => 'Batch qty', 'current_stock' => 'Item stock now', 'unit' => 'Unit'], $exp);
} elseif ($role === 'volunteer') {
    $v = db_one('SELECT * FROM volunteers WHERE user_id = ?', [$u['user_id']]);
    stat_box('Application status', $v ? ucfirst($v['application_status']) : 'Not submitted');
    $hrs = $v ? db_val("SELECT COALESCE(SUM(hours_rendered),0) FROM volunteer_signups WHERE volunteer_id = ? AND status = 'attended'", [$v['volunteer_id']]) : 0;
    stat_box('Hours rendered', $hrs);
    echo '</div><p><a class="btn" href="volunteer.php">Open volunteer page</a></p>';
} elseif ($role === 'donor') {
    $d = donor_for_user($u['user_id']);
    stat_box('My donations', db_val('SELECT COUNT(*) FROM donations WHERE donor_id = ?', [$d['donor_id']]));
    stat_box('Verified monetary total', money(db_val("SELECT COALESCE(SUM(amount),0) FROM donations WHERE donor_id = ? AND status = 'verified' AND donation_type = 'monetary'", [$d['donor_id']])));
    echo '</div><p><a class="btn" href="donate.php">Make a donation</a></p>';
}
page_footer();
