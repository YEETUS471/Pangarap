<?php
require_once __DIR__ . '/../config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
date_default_timezone_set('Asia/Manila');

try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+08:00'");
} catch (PDOException $ex) {
    die('<h3>Database connection failed.</h3><p>Start MySQL in XAMPP, import database.sql in phpMyAdmin, and check config.php.</p>');
}

const ROLE_LABELS = [
    'super_admin' => 'Super Administrator',
    'program_staff' => 'Program Staff',
    'donation_inventory_officer' => 'Donation and Inventory Officer',
    'volunteer' => 'Volunteer',
    'donor' => 'Donor',
];

/* ---------- database helpers ---------- */
function db_run($sql, $params = []) { global $pdo; $st = $pdo->prepare($sql); $st->execute($params); return $st; }
function db_all($sql, $params = []) { return db_run($sql, $params)->fetchAll(); }
function db_one($sql, $params = []) { $r = db_run($sql, $params)->fetch(); return $r ? $r : null; }
function db_val($sql, $params = []) { $r = db_run($sql, $params)->fetchColumn(); return $r === false ? null : $r; }
function db_id() { global $pdo; return (int)$pdo->lastInsertId(); }

/* ---------- small helpers ---------- */
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function redirect($url) { header('Location: ' . $url); exit; }
function post($k, $d = '') { return isset($_POST[$k]) ? trim((string)$_POST[$k]) : $d; }
function old($k, $d = '') { return e(isset($_POST[$k]) ? $_POST[$k] : $d); }
function money($v) { return 'PHP ' . number_format((float)$v, 2); }
function opts($arr, $sel = '') {
    $h = '';
    foreach ($arr as $v => $l) {
        $h .= '<option value="' . e($v) . '"' . ((string)$v === (string)$sel ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    return $h;
}
function valid_date($d) { $x = DateTime::createFromFormat('Y-m-d', (string)$d); return $x && $x->format('Y-m-d') === $d; }
function age_from($d) {
    if (!$d) { return ''; }
    try { return (new DateTime($d))->diff(new DateTime('today'))->y; } catch (Exception $ex) { return ''; }
}
function pretty($s) { return ucwords(str_replace('_', ' ', (string)$s)); }

/* ---------- security ---------- */
function csrf_token() {
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
    return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sent = isset($_POST['csrf']) ? $_POST['csrf'] : '';
    if (!hash_equals(isset($_SESSION['csrf']) ? $_SESSION['csrf'] : '', (string)$sent)) {
        http_response_code(400);
        die('Invalid or expired form token. Please go back, refresh the page, and try again.');
    }
}

function current_user() { return isset($_SESSION['user']) ? $_SESSION['user'] : null; }
function require_login($roles = []) {
    $u = current_user();
    if (!$u) { redirect('index.php'); }
    $row = db_one('SELECT status FROM users WHERE user_id = ?', [$u['user_id']]);
    if (!$row || $row['status'] !== 'active') { $_SESSION = []; session_destroy(); redirect('index.php'); }
    if ($roles && !in_array($u['role'], $roles, true)) {
        http_response_code(403);
        page_header('Access denied');
        echo '<div class="card"><p>You do not have permission to open this page.</p></div>';
        page_footer();
        exit;
    }
    return $u;
}
function flash($msg, $type = 'ok') { $_SESSION['flash'][] = [$type, $msg]; }
function show_flash() {
    if (!empty($_SESSION['flash'])) {
        foreach ($_SESSION['flash'] as $f) { echo '<div class="flash ' . e($f[0]) . '">' . e($f[1]) . '</div>'; }
        unset($_SESSION['flash']);
    }
}
function show_errors($errs) {
    if ($errs) { echo '<div class="flash err"><ul>'; foreach ($errs as $x) { echo '<li>' . e($x) . '</li>'; } echo '</ul></div>'; }
}
function audit($action, $details = '', $uid = null) {
    if ($uid === null) { $u = current_user(); $uid = $u ? $u['user_id'] : null; }
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
    db_run('INSERT INTO audit_logs (user_id, action, details, ip_address, created_at) VALUES (?,?,?,?,NOW())',
        [$uid, $action, substr($details, 0, 255), $ip]);
}

/* ---------- layout ---------- */
function nav_items($role) {
    $n = [['dashboard.php', 'Dashboard']];
    if ($role === 'super_admin') {
        $n[] = ['users.php', 'Accounts']; $n[] = ['audit.php', 'Audit Logs']; $n[] = ['reports.php', 'Reports'];
    } elseif ($role === 'program_staff') {
        $n[] = ['beneficiaries.php', 'Beneficiaries']; $n[] = ['sessions.php', 'Feeding Sessions'];
        $n[] = ['nutrition.php', 'Nutrition']; $n[] = ['volunteer_review.php', 'Volunteers']; $n[] = ['reports.php', 'Reports'];
    } elseif ($role === 'donation_inventory_officer') {
        $n[] = ['donations.php', 'Donations']; $n[] = ['inventory.php', 'Inventory']; $n[] = ['reports.php', 'Reports'];
    } elseif ($role === 'volunteer') {
        $n[] = ['volunteer.php', 'Volunteer Page'];
    } elseif ($role === 'donor') {
        $n[] = ['donate.php', 'Donate'];  $n[] = ['impact.php', 'Impact Summary'];
    }
    $n[] = ['profile.php', 'My Profile']; $n[] = ['logout.php', 'Log out'];
    return $n;
}
function page_header($title) {
    $u = current_user();
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . ' - ' . e(APP_NAME) . '</title><link rel="stylesheet" href="assets/style.css"></head><body>';
    echo '<header class="top"><div class="brand">' . e(APP_NAME) . '</div>';
    if ($u) { echo '<div class="who">' . e($u['full_name']) . ' &middot; ' . e(ROLE_LABELS[$u['role']]) . '</div>'; }
    echo '</header>';
    if ($u) {
        echo '<nav>';
        foreach (nav_items($u['role']) as $it) { echo '<a href="' . e($it[0]) . '">' . e($it[1]) . '</a>'; }
        echo '</nav>';
    }
    echo '<main>';
    show_flash();
    echo '<h1>' . e($title) . '</h1>';
}
function page_footer() {
    echo '</main><footer>Pangarap Foundation, Inc. &middot; Paliparan, Dasmari&ntilde;as City, Cavite &middot; Academic project</footer></body></html>';
}
function table_html($cols, $rows) {
    if (!$rows) { return '<p class="muted">No records found.</p>'; }
    $h = '<div class="scroll"><table><thead><tr>';
    foreach ($cols as $label) { $h .= '<th>' . e($label) . '</th>'; }
    $h .= '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr>';
        foreach ($cols as $k => $label) { $h .= '<td>' . e(isset($r[$k]) ? $r[$k] : '') . '</td>'; }
        $h .= '</tr>';
    }
    return $h . '</tbody></table></div>';
}

/* ---------- business helpers ---------- */
function next_receipt_no() {
    $y = date('Y');
    $last = db_val('SELECT MAX(receipt_number) FROM donations WHERE receipt_number LIKE ?', ['ACK-' . $y . '-%']);
    $n = $last ? ((int)substr($last, -5)) + 1 : 1;
    return sprintf('ACK-%s-%05d', $y, $n);
}
function low_stock_items() {
    return db_all('SELECT * FROM inventory_items WHERE is_active = 1 AND current_stock <= reorder_level ORDER BY item_name');
}
function expiring_batches() {
    return db_all("SELECT t.transaction_id, t.expiry_date, t.quantity, i.item_name, i.unit, i.current_stock
                   FROM inventory_transactions t JOIN inventory_items i ON i.item_id = t.item_id
                   WHERE t.txn_type = 'stock_in' AND t.expiry_date IS NOT NULL
                     AND t.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 14 DAY)
                     AND i.current_stock > 0 AND i.is_active = 1
                   ORDER BY t.expiry_date");
}
function donor_for_user($uid) {
    $d = db_one('SELECT * FROM donors WHERE user_id = ?', [$uid]);
    if (!$d) {
        $u = db_one('SELECT * FROM users WHERE user_id = ?', [$uid]);
        db_run('INSERT INTO donors (user_id, donor_type, donor_name, contact_number, email, created_at) VALUES (?,?,?,?,?,NOW())',
            [$uid, 'individual', $u['full_name'], $u['contact_number'], $u['email']]);
        $d = db_one('SELECT * FROM donors WHERE user_id = ?', [$uid]);
    }
    return $d;
}

function qty($v) { return rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.'); }
function item_lines($donationId) {
    $rows = db_all('SELECT * FROM donation_items WHERE donation_id = ? ORDER BY donation_item_id', [$donationId]);
    $out = [];
    foreach ($rows as $r) { $out[] = $r['item_name'] . ' - ' . qty($r['quantity']) . ' ' . $r['unit'] . ($r['expiry_date'] ? ' (exp ' . $r['expiry_date'] . ')' : ''); }
    return implode('; ', $out);
}
function parse_items(&$errs) {
    $names = isset($_POST['item_name']) ? (array)$_POST['item_name'] : [];
    $qtys = isset($_POST['item_qty']) ? (array)$_POST['item_qty'] : [];
    $units = isset($_POST['item_unit']) ? (array)$_POST['item_unit'] : [];
    $exps = isset($_POST['item_expiry']) ? (array)$_POST['item_expiry'] : [];
    $items = []; $before = count($errs);
    foreach ($names as $i => $n) {
        $n = trim((string)$n);
        $q = isset($qtys[$i]) ? trim((string)$qtys[$i]) : '';
        $un = isset($units[$i]) ? trim((string)$units[$i]) : '';
        $ex = isset($exps[$i]) ? trim((string)$exps[$i]) : '';
        if ($n === '' && $q === '' && $un === '') { continue; }
        if ($n === '' || !is_numeric($q) || $q <= 0 || $un === '') { $errs[] = 'Item row ' . ($i + 1) . ' needs a name, a quantity greater than 0, and a unit.'; continue; }
        if ($ex !== '' && !valid_date($ex)) { $errs[] = 'Item row ' . ($i + 1) . ' has an invalid expiry date.'; continue; }
        $items[] = [substr($n, 0, 120), (float)$q, substr($un, 0, 20), $ex === '' ? null : $ex];
    }
    if (!$items && count($errs) === $before) { $errs[] = 'Add at least one item.'; }
    return $items;
}
function items_inputs($rows = 5) {
    $h = '<div class="scroll"><table><tr><th>Item name</th><th>Quantity</th><th>Unit</th><th>Expiry date (if any)</th></tr>';
    for ($i = 0; $i < $rows; $i++) {
        $h .= '<tr><td><input type="text" name="item_name[]"></td><td><input type="number" step="0.01" min="0" name="item_qty[]"></td>'
            . '<td><input type="text" name="item_unit[]" placeholder="kg, pcs, pack"></td><td><input type="date" name="item_expiry[]"></td></tr>';
    }
    return $h . '</table></div>';
}
function save_proof($file, &$err) {
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) { return null; }
    if ($file['error'] !== UPLOAD_ERR_OK) { $err = 'The proof of payment could not be uploaded.'; return null; }
    if ($file['size'] > 5 * 1024 * 1024) { $err = 'Proof of payment must be 5 MB or smaller.'; return null; }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'pdf'], true)) { $err = 'Proof of payment must be a JPG, PNG, or PDF file.'; return null; }
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE); $mime = finfo_file($fi, $file['tmp_name']); finfo_close($fi);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true)) { $err = 'The uploaded file is not a valid JPG, PNG, or PDF.'; return null; }
    }
    $dir = __DIR__ . '/../uploads/proofs';
    if (!is_dir($dir)) { mkdir($dir, 0775, true); }
    $name = bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) { $err = 'Could not save the uploaded file.'; return null; }
    return 'uploads/proofs/' . $name;
}
