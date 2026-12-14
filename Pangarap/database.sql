-- Pangarap Foundation Management System - MySQL / MariaDB schema
-- Import this file in phpMyAdmin (Import tab). It creates the database pangarap_db.
CREATE DATABASE IF NOT EXISTS pangarap_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pangarap_db;

CREATE TABLE IF NOT EXISTS users (
  user_id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  contact_number VARCHAR(20) NULL,
  `role` ENUM('super_admin','program_staff','donation_inventory_officer','volunteer','donor') NOT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  failed_login_attempts INT NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS donors (
  donor_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL UNIQUE,
  donor_type ENUM('individual','organization') NOT NULL DEFAULT 'individual',
  donor_name VARCHAR(150) NOT NULL,
  contact_number VARCHAR(20) NULL,
  email VARCHAR(120) NULL,
  address VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS volunteers (
  volunteer_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL UNIQUE,
  address VARCHAR(255) NULL,
  skills VARCHAR(255) NULL,
  availability VARCHAR(150) NULL,
  emergency_contact_name VARCHAR(120) NULL,
  emergency_contact_number VARCHAR(20) NULL,
  application_status ENUM('pending','approved','declined') NOT NULL DEFAULT 'pending',
  decision_remarks VARCHAR(255) NULL,
  reviewed_by INT NULL,
  reviewed_at DATETIME NULL,
  applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(user_id),
  FOREIGN KEY (reviewed_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS guardians (
  guardian_id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(120) NOT NULL,
  contact_number VARCHAR(20) NOT NULL,
  address VARCHAR(255) NOT NULL,
  barangay VARCHAR(100) NULL,
  occupation VARCHAR(100) NULL,
  privacy_consent_given TINYINT(1) NOT NULL DEFAULT 0,
  privacy_consent_date DATE NULL,
  created_by INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS beneficiaries (
  beneficiary_id INT AUTO_INCREMENT PRIMARY KEY,
  guardian_id INT NOT NULL,
  first_name VARCHAR(80) NOT NULL,
  last_name VARCHAR(80) NOT NULL,
  birthdate DATE NOT NULL,
  sex ENUM('male','female') NOT NULL,
  school_level VARCHAR(60) NULL,
  date_enrolled DATE NOT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  inactive_reason VARCHAR(255) NULL,
  remarks VARCHAR(255) NULL,
  registered_by INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  INDEX idx_beneficiary_dup (first_name, last_name, birthdate),
  FOREIGN KEY (guardian_id) REFERENCES guardians(guardian_id),
  FOREIGN KEY (registered_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS feeding_sessions (
  session_id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  session_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  location VARCHAR(150) NOT NULL,
  menu_description VARCHAR(255) NULL,
  target_beneficiaries INT NOT NULL,
  volunteers_needed INT NOT NULL DEFAULT 0,
  status ENUM('scheduled','ongoing','completed','cancelled') NOT NULL DEFAULT 'scheduled',
  cancel_reason VARCHAR(255) NULL,
  created_by INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS session_attendance (
  attendance_id INT AUTO_INCREMENT PRIMARY KEY,
  session_id INT NOT NULL,
  beneficiary_id INT NOT NULL,
  is_present TINYINT(1) NOT NULL DEFAULT 0,
  recorded_by INT NOT NULL,
  recorded_at DATETIME NOT NULL,
  UNIQUE KEY uq_session_beneficiary (session_id, beneficiary_id),
  FOREIGN KEY (session_id) REFERENCES feeding_sessions(session_id),
  FOREIGN KEY (beneficiary_id) REFERENCES beneficiaries(beneficiary_id),
  FOREIGN KEY (recorded_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS nutrition_records (
  record_id INT AUTO_INCREMENT PRIMARY KEY,
  beneficiary_id INT NOT NULL,
  session_id INT NULL,
  date_measured DATE NOT NULL,
  weight_kg DECIMAL(5,2) NOT NULL,
  height_cm DECIMAL(5,1) NOT NULL,
  nutritional_status ENUM('normal','underweight','severely_underweight','overweight','obese') NOT NULL,
  remarks VARCHAR(255) NULL,
  recorded_by INT NOT NULL,
  recorded_at DATETIME NOT NULL,
  FOREIGN KEY (beneficiary_id) REFERENCES beneficiaries(beneficiary_id),
  FOREIGN KEY (session_id) REFERENCES feeding_sessions(session_id),
  FOREIGN KEY (recorded_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS inventory_items (
  item_id INT AUTO_INCREMENT PRIMARY KEY,
  item_name VARCHAR(120) NOT NULL UNIQUE,
  category ENUM('food','hygiene','school_supplies','other') NOT NULL,
  unit VARCHAR(20) NOT NULL,
  current_stock DECIMAL(10,2) NOT NULL DEFAULT 0,
  reorder_level DECIMAL(10,2) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS donations (
  donation_id INT AUTO_INCREMENT PRIMARY KEY,
  donor_id INT NOT NULL,
  donation_type ENUM('monetary','in_kind') NOT NULL,
  donation_date DATE NOT NULL,
  amount DECIMAL(12,2) NULL,
  payment_method ENUM('cash','bank_transfer','e_wallet') NULL,
  reference_number VARCHAR(80) NULL,
  proof_file_path VARCHAR(255) NULL,
  description VARCHAR(255) NULL,
  status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  receipt_number VARCHAR(30) NULL UNIQUE,
  remarks VARCHAR(255) NULL,
  encoded_by INT NULL,
  verified_by INT NULL,
  verified_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (donor_id) REFERENCES donors(donor_id),
  FOREIGN KEY (encoded_by) REFERENCES users(user_id),
  FOREIGN KEY (verified_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS donation_items (
  donation_item_id INT AUTO_INCREMENT PRIMARY KEY,
  donation_id INT NOT NULL,
  item_name VARCHAR(120) NOT NULL,
  quantity DECIMAL(10,2) NOT NULL,
  unit VARCHAR(20) NOT NULL,
  expiry_date DATE NULL,
  item_id INT NULL,
  is_stocked_in TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (donation_id) REFERENCES donations(donation_id),
  FOREIGN KEY (item_id) REFERENCES inventory_items(item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS inventory_transactions (
  transaction_id INT AUTO_INCREMENT PRIMARY KEY,
  item_id INT NOT NULL,
  txn_type ENUM('stock_in','stock_out','adjustment_add','adjustment_deduct') NOT NULL,
  quantity DECIMAL(10,2) NOT NULL,
  txn_date DATE NOT NULL,
  expiry_date DATE NULL,
  donation_item_id INT NULL,
  session_id INT NULL,
  remarks VARCHAR(255) NULL,
  performed_by INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (item_id) REFERENCES inventory_items(item_id),
  FOREIGN KEY (donation_item_id) REFERENCES donation_items(donation_item_id),
  FOREIGN KEY (session_id) REFERENCES feeding_sessions(session_id),
  FOREIGN KEY (performed_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS volunteer_signups (
  signup_id INT AUTO_INCREMENT PRIMARY KEY,
  session_id INT NOT NULL,
  volunteer_id INT NOT NULL,
  status ENUM('registered','attended','absent','cancelled') NOT NULL DEFAULT 'registered',
  hours_rendered DECIMAL(4,2) NULL,
  signed_up_at DATETIME NOT NULL,
  cancelled_at DATETIME NULL,
  checked_by INT NULL,
  UNIQUE KEY uq_session_volunteer (session_id, volunteer_id),
  FOREIGN KEY (session_id) REFERENCES feeding_sessions(session_id),
  FOREIGN KEY (volunteer_id) REFERENCES volunteers(volunteer_id),
  FOREIGN KEY (checked_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_logs (
  log_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  action VARCHAR(100) NOT NULL,
  details VARCHAR(255) NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
