<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login(['super_admin', 'program_staff', 'donation_inventory_officer']);
$SA = 'super_admin'; $PS = 'program_staff'; $DO = 'donation_inventory_officer';
$DEFS = [
    'beneficiaries' => ['Beneficiary list (by date enrolled)', [$SA, $PS]],
    'attendance' => ['Attendance per session', [$SA, $PS]],
    'attendance_month' => ['Attendance per month', [$SA, $PS]],
    'nutrition' => ['Nutrition progress per beneficiary', [$SA, $PS]],
    'volunteer_hours' => ['Volunteer hours', [$SA, $PS]],
    'donations' => ['Verified donations', [$SA, $DO]],
    'inventory_stock' => ['Inventory stock', [$SA, $DO]],
    'inventory_moves' => ['Inventory movement', [$SA, $DO]],
];
$allowed = [];
foreach ($DEFS as $k => $d) { if (in_array($u['role'], $d[1], true)) { $allowed[$k] = $d[0]; } }
$key = isset($_GET['r']) && isset($allowed[$_GET['r']]) ? $_GET['r'] : '';
$from = isset($_GET['from']) && valid_date($_GET['from']) ? $_GET['from'] : '';
$to = isset($_GET['to']) && valid_date($_GET['to']) ? $_GET['to'] : '';
function rng($field, $from, $to, &$p) {
    $w = '';
    if ($from !== '') { $w .= ' AND ' . $field . ' >= ?'; $p[] = $from; }
    if ($to !== '') { $w .= ' AND ' . $field . ' <= ?'; $p[] = $to; }
    return $w;
}
function build_report($key, $from, $to) {
    $p = []; $note = '';
    switch ($key) {
        case 'beneficiaries':
            $rows = db_all('SELECT b.last_name, b.first_name, b.birthdate, b.sex, g.full_name AS guardian, g.barangay, b.date_enrolled, b.status FROM beneficiaries b JOIN guardians g ON g.guardian_id = b.guardian_id WHERE 1 = 1' . rng('b.date_enrolled', $from, $to, $p) . ' ORDER BY b.last_name, b.first_name', $p);
            foreach ($rows as &$r) { $r['age'] = age_from($r['birthdate']); } unset($r);
            return [['last_name' => 'Last name', 'first_name' => 'First name', 'age' => 'Age', 'sex' => 'Sex', 'guardian' => 'Guardian', 'barangay' => 'Barangay', 'date_enrolled' => 'Date enrolled', 'status' => 'Status'], $rows, 'Total records: ' . count($rows)];
        case 'attendance':
            $rows = db_all('SELECT s.session_date, s.title, s.status, s.target_beneficiaries, COALESCE(SUM(a.is_present),0) AS present, COUNT(a.attendance_id) - COALESCE(SUM(a.is_present),0) AS absent FROM feeding_sessions s LEFT JOIN session_attendance a ON a.session_id = s.session_id WHERE 1 = 1' . rng('s.session_date', $from, $to, $p) . ' GROUP BY s.session_id, s.session_date, s.title, s.status, s.target_beneficiaries ORDER BY s.session_date', $p);
            return [['session_date' => 'Date', 'title' => 'Session', 'status' => 'Status', 'target_beneficiaries' => 'Target', 'present' => 'Present (meals served)', 'absent' => 'Absent'], $rows, 'Only Present marks count as meals served.'];
        case 'attendance_month':
            $rows = db_all("SELECT DATE_FORMAT(s.session_date, '%Y-%m') AS month, COUNT(DISTINCT s.session_id) AS sessions, COALESCE(SUM(a.is_present),0) AS present, COUNT(a.attendance_id) - COALESCE(SUM(a.is_present),0) AS absent FROM feeding_sessions s LEFT JOIN session_attendance a ON a.session_id = s.session_id WHERE 1 = 1" . rng('s.session_date', $from, $to, $p) . " GROUP BY DATE_FORMAT(s.session_date, '%Y-%m') ORDER BY month", $p);
            return [['month' => 'Month', 'sessions' => 'Sessions', 'present' => 'Present (meals served)', 'absent' => 'Absent'], $rows, 'Only Present marks count as meals served.'];
        case 'nutrition':
            $rows = db_all('SELECT b.last_name, b.first_name, n.date_measured, n.weight_kg, n.height_cm, n.nutritional_status FROM nutrition_records n JOIN beneficiaries b ON b.beneficiary_id = n.beneficiary_id WHERE 1 = 1' . rng('n.date_measured', $from, $to, $p) . ' ORDER BY b.last_name, b.first_name, n.date_measured', $p);
            foreach ($rows as &$r) { $r['nutritional_status'] = pretty($r['nutritional_status']); } unset($r);
            return [['last_name' => 'Last name', 'first_name' => 'First name', 'date_measured' => 'Date measured', 'weight_kg' => 'Weight (kg)', 'height_cm' => 'Height (cm)', 'nutritional_status' => 'Nutritional status'], $rows, ''];
        case 'volunteer_hours':
            $rows = db_all("SELECT u.full_name, COUNT(g.signup_id) AS sessions_attended, COALESCE(SUM(g.hours_rendered),0) AS hours FROM volunteers v JOIN users u ON u.user_id = v.user_id LEFT JOIN volunteer_signups g ON g.volunteer_id = v.volunteer_id AND g.status = 'attended' LEFT JOIN feeding_sessions s ON s.session_id = g.session_id WHERE v.application_status = 'approved'" . rng('s.session_date', $from, $to, $p) . ' GROUP BY v.volunteer_id, u.full_name ORDER BY u.full_name', $p);
            return [['full_name' => 'Volunteer', 'sessions_attended' => 'Sessions attended', 'hours' => 'Hours rendered'], $rows, ''];
        case 'donations':
            $rows = db_all("SELECT d.donation_date, d.receipt_number, dn.donor_name, d.donation_type, d.amount, d.payment_method, d.donation_id FROM donations d JOIN donors dn ON dn.donor_id = d.donor_id WHERE d.status = 'verified'" . rng('d.donation_date', $from, $to, $p) . ' ORDER BY d.donation_date, d.donation_id', $p);
            $total = 0;
            foreach ($rows as &$r) {
                if ($r['donation_type'] === 'monetary') { $total += (float)$r['amount']; $r['details'] = money($r['amount']) . ' via ' . pretty($r['payment_method']); }
                else { $r['details'] = item_lines($r['donation_id']); }
                $r['donation_type'] = pretty($r['donation_type']);
            } unset($r);
            return [['donation_date' => 'Date', 'receipt_number' => 'Receipt no.', 'donor_name' => 'Donor', 'donation_type' => 'Type', 'details' => 'Details'], $rows, 'Verified donations only. Total monetary: ' . money($total) . '. Records: ' . count($rows)];
        case 'inventory_stock':
            $rows = db_all('SELECT item_name, category, current_stock, unit, reorder_level, is_active FROM inventory_items ORDER BY item_name');
            foreach ($rows as &$r) { $r['category'] = pretty($r['category']); $r['is_active'] = $r['is_active'] ? 'active' : 'inactive'; $r['current_stock'] = qty($r['current_stock']); $r['reorder_level'] = qty($r['reorder_level']); } unset($r);
            return [['item_name' => 'Item', 'category' => 'Category', 'current_stock' => 'Current stock', 'unit' => 'Unit', 'reorder_level' => 'Reorder level', 'is_active' => 'Status'], $rows, 'Stock as of now.'];
        case 'inventory_moves':
            $rows = db_all('SELECT t.txn_date, i.item_name, t.txn_type, t.quantity, i.unit, t.expiry_date, t.remarks, u.full_name AS who FROM inventory_transactions t JOIN inventory_items i ON i.item_id = t.item_id JOIN users u ON u.user_id = t.performed_by WHERE 1 = 1' . rng('t.txn_date', $from, $to, $p) . ' ORDER BY t.txn_date, t.transaction_id', $p);
            foreach ($rows as &$r) { $r['txn_type'] = pretty($r['txn_type']); $r['quantity'] = qty($r['quantity']); } unset($r);
            return [['txn_date' => 'Date', 'item_name' => 'Item', 'txn_type' => 'Type', 'quantity' => 'Quantity', 'unit' => 'Unit', 'expiry_date' => 'Expiry', 'remarks' => 'Remarks', 'who' => 'By'], $rows, ''];
    }
    return [[], [], ''];
}
$gen = date('Y-m-d H:i') . ' by ' . $u['full_name'];
if ($key && isset($_GET['export']) && $_GET['export'] === 'csv') {
    list($cols, $rows, $note) = build_report($key, $from, $to);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $key . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_values($cols));
    foreach ($rows as $r) { $line = []; foreach ($cols as $k => $l) { $line[] = isset($r[$k]) ? $r[$k] : ''; } fputcsv($out, $line); }
    fputcsv($out, []); fputcsv($out, ['Generated ' . $gen]);
    exit;
}
page_header('Reports');
?>
<form method="get" class="filters noprint">
  <div><label>Report</label><select name="r"><option value="">-- choose --</option><?= opts($allowed, $key) ?></select></div>
  <div><label>From date</label><input type="date" name="from" value="<?= e($from) ?>"></div>
  <div><label>To date</label><input type="date" name="to" value="<?= e($to) ?>"></div>
  <div><button type="submit">View</button></div>
</form>
<?php
if ($key) {
    list($cols, $rows, $note) = build_report($key, $from, $to);
    $qs = http_build_query(['r' => $key, 'from' => $from, 'to' => $to, 'export' => 'csv']);
    echo '<p class="noprint"><a class="btn" href="reports.php?' . e($qs) . '">Export CSV</a> <button class="gray" onclick="window.print()">Print / Save as PDF</button></p>';
    echo '<h2>' . e($allowed[$key]) . '</h2><p class="muted">' . ($from || $to ? 'Date range: ' . e($from ?: 'start') . ' to ' . e($to ?: 'today') . '. ' : '') . e($note) . '</p>';
    echo table_html($cols, $rows);
    echo '<p class="muted">Generated ' . e($gen) . '</p>';
}
page_footer();
