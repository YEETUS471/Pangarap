<?php
// One-time demo setup. Open this page once, click the button, then DELETE this file.
require __DIR__ . '/inc/bootstrap.php';
$have = (int)db_val('SELECT COUNT(*) FROM users');
$PW = 'Pangarap@123';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $have === 0) {
    $hash = password_hash($PW, PASSWORD_DEFAULT);
    $acc = [['Admin User', 'admin@pangarap.local', 'super_admin'], ['Social Worker Demo', 'staff@pangarap.local', 'program_staff'],
            ['Inventory Officer Demo', 'officer@pangarap.local', 'donation_inventory_officer'], ['Volunteer Demo', 'volunteer@pangarap.local', 'volunteer'], ['Donor Demo', 'donor@pangarap.local', 'donor']];
    $ids = [];
    foreach ($acc as $a) {
        db_run('INSERT INTO users (full_name, email, password_hash, contact_number, `role`, status, created_at) VALUES (?,?,?,?,?,?,NOW())', [$a[0], $a[1], $hash, '09170000000', $a[2], 'active']);
        $ids[$a[2]] = db_id();
    }
    db_run('INSERT INTO donors (user_id, donor_type, donor_name, contact_number, email, created_at) VALUES (?,?,?,?,?,NOW())', [$ids['donor'], 'individual', 'Donor Demo', '09170000000', 'donor@pangarap.local']);
    db_run("INSERT INTO volunteers (user_id, address, skills, availability, emergency_contact_name, emergency_contact_number, application_status, reviewed_by, reviewed_at, applied_at) VALUES (?,?,?,?,?,?, 'approved', ?, NOW(), NOW())",
        [$ids['volunteer'], 'Paliparan, Dasmarinas City', 'Meal preparation', 'Saturdays', 'Emergency Contact', '09180000000', $ids['program_staff']]);
    $staff = $ids['program_staff'];
    // sample guardians and beneficiaries (fictional)
    $g = [['Maria Dela Cruz', 'Paliparan I'], ['Jose Reyes', 'Paliparan II']];
    $gid = [];
    foreach ($g as $x) {
        db_run('INSERT INTO guardians (full_name, contact_number, address, barangay, occupation, privacy_consent_given, privacy_consent_date, created_by, created_at) VALUES (?,?,?,?,?,1,CURDATE(),?,NOW())',
            [$x[0], '09190000000', 'Sample address, Dasmarinas City', $x[1], 'Vendor', $staff]);
        $gid[] = db_id();
    }
    $kids = [['Ana', 'Dela Cruz', '2016-03-10', 'female', 0], ['Mark', 'Dela Cruz', '2013-07-22', 'male', 0], ['Liza', 'Reyes', '2015-11-05', 'female', 1], ['Paolo', 'Reyes', '2012-01-18', 'male', 1], ['Joy', 'Reyes', '2017-09-30', 'female', 1]];
    $kid = [];
    foreach ($kids as $k) {
        db_run("INSERT INTO beneficiaries (guardian_id, first_name, last_name, birthdate, sex, school_level, date_enrolled, status, registered_by, created_at) VALUES (?,?,?,?,?,'Elementary',CURDATE(),'active',?,NOW())", [$gid[$k[4]], $k[0], $k[1], $k[2], $k[3], $staff]);
        $kid[] = db_id();
    }
    // inventory
    $items = [['Rice', 'food', 'kg', 50, 20], ['Canned sardines', 'food', 'pcs', 60, 30], ['Cooking oil', 'food', 'liter', 8, 10], ['Bath soap', 'hygiene', 'pcs', 40, 20], ['Notebooks', 'school_supplies', 'pcs', 100, 30]];
    foreach ($items as $i) {
        db_run('INSERT INTO inventory_items (item_name, category, unit, current_stock, reorder_level, is_active, created_at) VALUES (?,?,?,?,?,1,NOW())', [$i[0], $i[1], $i[2], $i[3], $i[4]]);
        db_run("INSERT INTO inventory_transactions (item_id, txn_type, quantity, txn_date, expiry_date, remarks, performed_by, created_at) VALUES (?, 'stock_in', ?, CURDATE(), ?, 'Opening stock (demo)', ?, NOW())",
            [db_id(), $i[3], $i[1] === 'food' ? date('Y-m-d', strtotime('+10 days')) : null, $ids['donation_inventory_officer']]);
    }
    // one completed past session with attendance + nutrition, one upcoming session
    db_run("INSERT INTO feeding_sessions (title, session_date, start_time, end_time, location, menu_description, target_beneficiaries, volunteers_needed, status, created_by, created_at) VALUES ('Sample feeding (completed)', DATE_SUB(CURDATE(), INTERVAL 7 DAY), '09:00', '11:00', 'Paliparan facility', 'Rice and chicken', 5, 2, 'completed', ?, NOW())", [$staff]);
    $past = db_id();
    foreach ($kid as $n => $b) { db_run('INSERT INTO session_attendance (session_id, beneficiary_id, is_present, recorded_by, recorded_at) VALUES (?,?,?,?,NOW())', [$past, $b, $n < 4 ? 1 : 0, $staff]); }
    db_run("INSERT INTO nutrition_records (beneficiary_id, session_id, date_measured, weight_kg, height_cm, nutritional_status, recorded_by, recorded_at) VALUES (?,?,DATE_SUB(CURDATE(), INTERVAL 7 DAY),22.5,120.0,'normal',?,NOW())", [$kid[0], $past, $staff]);
    db_run("INSERT INTO feeding_sessions (title, session_date, start_time, end_time, location, menu_description, target_beneficiaries, volunteers_needed, status, created_by, created_at) VALUES ('Weekly feeding program', DATE_ADD(CURDATE(), INTERVAL 7 DAY), '09:00', '11:00', 'Paliparan facility', 'Lugaw and eggs', 30, 4, 'scheduled', ?, NOW())", [$staff]);
    flash('Demo accounts and sample data created.');
    redirect('setup.php');
}
page_header('First-time setup');
if ($have === 0) {
    echo '<div class="card"><p>The database is empty. Click the button to create 5 demo accounts (one per role) and a little sample data (fictional names).</p><form method="post">' . csrf_field() . '<button type="submit">Create demo accounts and sample data</button></form></div>';
} else {
    echo '<div class="card"><p>Setup is done. All demo accounts use the password <b>' . e($PW) . '</b>:</p><ul>'
       . '<li>admin@pangarap.local (Super Administrator)</li><li>staff@pangarap.local (Program Staff)</li><li>officer@pangarap.local (Donation and Inventory Officer)</li>'
       . '<li>volunteer@pangarap.local (Volunteer)</li><li>donor@pangarap.local (Donor)</li></ul>'
       . '<p class="flash warn">Delete setup.php from the project folder now, and change these passwords before real use.</p><p><a class="btn" href="index.php">Go to login</a></p></div>';
}
page_footer();
