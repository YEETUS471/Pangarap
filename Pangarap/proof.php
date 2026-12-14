<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login(['donor', 'donation_inventory_officer', 'super_admin']);
$did = (int)(isset($_GET['id']) ? $_GET['id'] : 0);
$d = db_one('SELECT d.proof_file_path, dn.user_id FROM donations d JOIN donors dn ON dn.donor_id = d.donor_id WHERE d.donation_id = ?', [$did]);
if (!$d || !$d['proof_file_path']) { http_response_code(404); die('File not found.'); }
if ($u['role'] === 'donor' && (int)$d['user_id'] !== (int)$u['user_id']) { http_response_code(403); die('Forbidden.'); }
$real = realpath(__DIR__ . '/' . $d['proof_file_path']);
$base = realpath(__DIR__ . '/uploads/proofs');
if (!$real || !$base || strpos($real, $base) !== 0 || !is_file($real)) { http_response_code(404); die('File not found.'); }
$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'];
$ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
header('Content-Type: ' . (isset($types[$ext]) ? $types[$ext] : 'application/octet-stream'));
header('Content-Length: ' . filesize($real));
header('X-Content-Type-Options: nosniff');
readfile($real);
exit;
