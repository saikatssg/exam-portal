-- Operational Tables for NIELIT Kolkata Student Exam Portal
-- Preserves all 7 existing tables in db/exam_portal.sql WITHOUT altering their columns:
--   course_master, district_master, mob_addr, mobilizer, mobilizer_course_master, userinfo, user_master
-- Portal users and operations are based on mobilizer + userinfo/user_master only.

SET NAMES utf8mb4;

-- Remove obsolete / unused tables (all centers and admin entries live in mobilizer)
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `centers`, `mobilizer_status`, `users`, `certificates`, `batches`;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Batch Code Master Table (batch_code = MobCode(2)+DistCode(2)+CourseCode(3)+MMYYYY(6)+SeqNo(2), e.g. 031800111202501)
CREATE TABLE IF NOT EXISTS `batchcode_master` (
  `batch_code` VARCHAR(25) NOT NULL PRIMARY KEY,
  `mobcode` VARCHAR(5) NOT NULL,
  `dist_code` VARCHAR(5) NOT NULL,
  `course_code` VARCHAR(5) NOT NULL,
  `batch_month` DATE NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `status` ENUM('ACTIVE', 'CLOSED') NOT NULL DEFAULT 'ACTIVE',
  `created_by` VARCHAR(35) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP(),
  KEY `idx_batchcode_mob_month` (`mobcode`, `batch_month`),
  KEY `idx_batchcode_seq` (`mobcode`, `dist_code`, `course_code`, `batch_month`),
  KEY `idx_batchcode_dist` (`dist_code`),
  KEY `idx_batchcode_course` (`course_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 2. Students Table (Primary key: reg_no + AES-256 encrypted aadhaar_no)
CREATE TABLE IF NOT EXISTS `students` (
  `reg_no` VARCHAR(35) NOT NULL PRIMARY KEY,
  `batch_code` VARCHAR(25) NOT NULL,
  `nielit_reg_no` VARCHAR(40) NULL,
  `nielit_reg_app_no` VARCHAR(40) NULL,
  `first_name` VARCHAR(60) NOT NULL,
  `last_name` VARCHAR(60) NOT NULL DEFAULT '',
  `father_name` VARCHAR(255) NOT NULL DEFAULT '',
  `mother_name` VARCHAR(100) NOT NULL DEFAULT '',
  `dob` DATE NOT NULL,
  `gender` ENUM('M', 'F', 'O') NOT NULL DEFAULT 'M',
  `email` VARCHAR(100) NOT NULL DEFAULT '',
  `mobile` VARCHAR(15) NULL,
  `qualification` VARCHAR(80) NULL,
  `address` VARCHAR(255) NULL,
  `district_name` VARCHAR(100) NULL,
  `po` VARCHAR(80) NULL,
  `ps` VARCHAR(80) NULL,
  `state` VARCHAR(50) NOT NULL DEFAULT 'West Bengal',
  `pincode` VARCHAR(10) NULL,
  `reg_status` ENUM('REGISTERED', 'CANCELLED') NOT NULL DEFAULT 'REGISTERED',
  `aadhaar_no` VARCHAR(255) NULL,
  `aadhaar_hash` CHAR(64) NULL,
  `biometric_status` ENUM('PENDING', 'VERIFIED', 'REJECTED') NOT NULL DEFAULT 'PENDING',
  `biometric_updated_at` DATETIME NULL,
  `biometric_updated_by` VARCHAR(35) NULL,
  `imported_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP(),
  UNIQUE KEY `uq_students_batch_aadhaar` (`batch_code`, `aadhaar_hash`),
  KEY `idx_students_bio` (`batch_code`, `biometric_status`),
  CONSTRAINT `fk_students_batch` FOREIGN KEY (`batch_code`) REFERENCES `batchcode_master` (`batch_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3. Examination Table
CREATE TABLE IF NOT EXISTS `examination` (
  `exam_id` VARCHAR(40) NOT NULL PRIMARY KEY,
  `reg_no` VARCHAR(35) NOT NULL,
  `application_number` VARCHAR(30) NOT NULL,
  `roll_number` VARCHAR(40) NULL,
  `admit_card_no` VARCHAR(50) NULL,
  `batch_code` VARCHAR(25) NOT NULL,
  `attempt_no` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `exam_status` ENUM('PENDING', 'VERIFIED', 'REJECTED') NOT NULL DEFAULT 'VERIFIED',
  `exam_applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP(),
  `applied_by` VARCHAR(35) NOT NULL,
  UNIQUE KEY `uq_exam_app_no` (`application_number`),
  KEY `idx_exam_reg` (`reg_no`, `attempt_no`),
  CONSTRAINT `fk_exam_student` FOREIGN KEY (`reg_no`) REFERENCES `students` (`reg_no`),
  CONSTRAINT `fk_exam_batch` FOREIGN KEY (`batch_code`) REFERENCES `batchcode_master` (`batch_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3b. Examination Attempt & Admit Card History Table
CREATE TABLE IF NOT EXISTS `examination_history` (
  `history_id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `exam_id` VARCHAR(40) NOT NULL,
  `reg_no` VARCHAR(35) NOT NULL,
  `batch_code` VARCHAR(25) NOT NULL,
  `attempt_no` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `application_number` VARCHAR(30) NOT NULL,
  `roll_number` VARCHAR(40) NULL,
  `admit_card_no` VARCHAR(50) NULL,
  `exam_status` ENUM('PENDING', 'VERIFIED', 'REJECTED') NOT NULL DEFAULT 'VERIFIED',
  `result_status` ENUM('PASS', 'FAIL', 'ABSENT') NULL,
  `action_note` VARCHAR(100) NOT NULL DEFAULT 'ARCHIVED_ON_REAPPEAR',
  `archived_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP(),
  `archived_by` VARCHAR(35) NOT NULL,
  UNIQUE KEY `uq_exhist_reg_attempt` (`reg_no`, `attempt_no`),
  KEY `idx_exhist_exam` (`exam_id`),
  CONSTRAINT `fk_exhist_student` FOREIGN KEY (`reg_no`) REFERENCES `students` (`reg_no`),
  CONSTRAINT `fk_exhist_batch` FOREIGN KEY (`batch_code`) REFERENCES `batchcode_master` (`batch_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 4. Result Table
CREATE TABLE IF NOT EXISTS `result` (
  `result_id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `reg_no` VARCHAR(35) NOT NULL,
  `application_number` VARCHAR(30) NOT NULL,
  `exam_id` VARCHAR(40) NOT NULL,
  `result_status` ENUM('PASS', 'FAIL', 'ABSENT') NOT NULL,
  `attempt_no` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `reappear_flag` TINYINT(1) NOT NULL DEFAULT 0,
  `reappear_count` INT NOT NULL DEFAULT 0,
  `fee_paid_by` ENUM('HQ', 'MOBILIZER') NOT NULL,
  `uploaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP(),
  `uploaded_by` VARCHAR(35) NOT NULL,
  UNIQUE KEY `uq_result_exam` (`exam_id`),
  KEY `idx_result_status` (`result_status`),
  CONSTRAINT `fk_result_reg` FOREIGN KEY (`reg_no`) REFERENCES `students` (`reg_no`),
  CONSTRAINT `fk_result_app` FOREIGN KEY (`application_number`) REFERENCES `examination` (`application_number`),
  CONSTRAINT `fk_result_exam` FOREIGN KEY (`exam_id`) REFERENCES `examination` (`exam_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 5. Payments & Itemized Breakdown Tables
CREATE TABLE IF NOT EXISTS `payments` (
  `payment_id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `payment_code` VARCHAR(40) NOT NULL,
  `batch_code` VARCHAR(25) NOT NULL,
  `mobcode` VARCHAR(5) NOT NULL,
  `voucher_type` ENUM('NIELIT', 'MOBILIZER') NOT NULL,
  `voucher_month` DATE NOT NULL,
  `passed_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `failed_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `course_fee_total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `reg_fee_total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `exam_fee_total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `reappear_deduction` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `net_claimable` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('DRAFT', 'APPROVED', 'SUBMITTED') NOT NULL DEFAULT 'DRAFT',
  `generated_by` VARCHAR(35) NOT NULL,
  `generated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP(),
  `approved_by` VARCHAR(35) NULL,
  `approved_at` DATETIME NULL,
  UNIQUE KEY `uq_payments_code` (`payment_code`),
  UNIQUE KEY `uq_payments_batch_type_month` (`batch_code`, `voucher_type`, `voucher_month`),
  KEY `idx_payments_mob_month` (`mobcode`, `voucher_month`),
  CONSTRAINT `fk_payments_batch` FOREIGN KEY (`batch_code`) REFERENCES `batchcode_master` (`batch_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `payment_items` (
  `item_id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `payment_id` INT UNSIGNED NOT NULL,
  `result_id` INT UNSIGNED NOT NULL,
  `reg_no` VARCHAR(35) NOT NULL,
  `attempt_no` TINYINT UNSIGNED NOT NULL,
  `result_status` ENUM('PASS', 'FAIL', 'ABSENT') NOT NULL,
  `course_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `reg_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `exam_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `exam_deduction` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `net_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  UNIQUE KEY `uq_pitems_pr` (`payment_id`, `result_id`),
  KEY `idx_pitems_reg` (`reg_no`),
  CONSTRAINT `fk_pitems_pay` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`payment_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pitems_res` FOREIGN KEY (`result_id`) REFERENCES `result` (`result_id`),
  CONSTRAINT `fk_pitems_reg` FOREIGN KEY (`reg_no`) REFERENCES `students` (`reg_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 6. Dynamic Navigation URLs (Admin has all privileges; others scoped by pageaccess)
CREATE TABLE IF NOT EXISTS `pageurl` (
  `pgid` VARCHAR(10) NOT NULL PRIMARY KEY,
  `page_name` VARCHAR(50) NOT NULL,
  `page_icon` VARCHAR(50) NOT NULL,
  `page_url` VARCHAR(255) NOT NULL,
  `user_access_type` VARCHAR(10) NOT NULL DEFAULT 'All',
  `modify_by` VARCHAR(10) NOT NULL DEFAULT '',
  `modify_date` DATE NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `pageurl` (`pgid`, `page_name`, `page_icon`, `page_url`, `user_access_type`, `modify_by`, `modify_date`) VALUES
('PG001', 'Home', 'fa-light fa-house', 'index.php', 'All', 'GS123', '2026-12-09'),
('PG002', 'About Us', 'fa-light fa-address-card', 'https://nielit.gov.in/kolkata/content/introduction-12', 'All', 'GS123', '2026-12-09'),
('PG003', 'Batches', 'fa-light fa-layer-group', 'web/batches/index.php', 'Mobilizer', 'GS123', '2026-12-09'),
('PG004', 'Student Info', 'fa-light fa-user-check', 'web/students/index.php', 'Mobilizer', 'GS123', '2026-12-09'),
('PG005', 'Biometric', 'fa-light fa-fingerprint', 'web/admin/biometric_verify.php', 'Admin', 'GS123', '2026-12-09'),
('PG006', 'Examination', 'fa-light fa-clipboard-question', 'web/examination/index.php', 'Admin', 'GS123', '2026-12-09'),
('PG007', 'Result Upload', 'fa-light fa-upload', 'web/admin/result_import.php', 'Admin', 'GS123', '2026-12-09'),
('PG008', 'Results', 'fa-light fa-square-poll-vertical', 'web/results/index.php', 'Mobilizer', 'GS123', '2026-12-09'),
('PG009', 'Payments', 'fa-light fa-file-invoice-dollar', 'web/payments/index.php', 'Admin', 'GS123', '2026-12-09'),
('PG010', 'Reports', 'fa-light fa-chart-column', 'web/reports/index.php', 'Admin', 'GS123', '2026-12-09'),
('PG011', 'Masters', 'fa-light fa-sliders', 'web/admin/masters.php', 'Admin', 'GS123', '2026-12-09'),
('PG012', 'Admin', 'fa-light fa-screwdriver-wrench', 'web/admin/dashboard.php', 'Admin', 'GS123', '2026-12-09'),
('PG013', 'Contact Us', 'fa-light fa-phone', 'https://nielit.gov.in/kolkata/content/contact-us-4', 'All', 'GS123', '2026-12-09'),
('PG014', 'Services', 'fa-light fa-grip', 'index.php#services', 'All', 'GS123', '2026-12-09'),
('PG015', 'Student Import', 'fa-light fa-file-excel', 'web/admin/student_import.php', 'Admin', 'GS123', '2026-12-09');

-- 7. Status Master Lookup Table
CREATE TABLE IF NOT EXISTS `status_master` (
  `status_id` INT(3) NOT NULL PRIMARY KEY,
  `status_abr` VARCHAR(10) NOT NULL,
  `status_dts` VARCHAR(30) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `status_master` (`status_id`, `status_abr`, `status_dts`) VALUES
(1, 'NAPR', 'Not Appear'),
(2, 'APR', 'Appeared'),
(3, 'ABS', 'Absent'),
(4, 'PAP', 'Passed Partially'),
(5, 'PASD', 'Passed'),
(6, 'COMP', 'Completed'),
(7, 'PEN', 'Pending'),
(8, 'FAIL', 'Failed'),
(9, 'NOTV', 'Not Varified'),
(10, 'REJT', 'Rejected'),
(11, 'EXPR', 'Reg Expaired'),
(12, 'UPRG', 'On Update');

-- 8. Role / Usercode Page Access Matrix
CREATE TABLE IF NOT EXISTS `pageaccess` (
  `pgid` VARCHAR(10) NOT NULL,
  `usercode` VARCHAR(5) NOT NULL,
  PRIMARY KEY (`pgid`, `usercode`),
  CONSTRAINT `fk_pageaccess_pg` FOREIGN KEY (`pgid`) REFERENCES `pageurl` (`pgid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `pageaccess` (`pgid`, `usercode`) VALUES
('PG001', '00'), ('PG002', '00'), ('PG013', '00'), ('PG014', '00'),
('PG001', '01'), ('PG002', '01'), ('PG003', '01'), ('PG004', '01'), ('PG005', '01'), ('PG006', '01'), ('PG007', '01'),
('PG008', '01'), ('PG009', '01'), ('PG010', '01'), ('PG011', '01'), ('PG012', '01'), ('PG013', '01'), ('PG014', '01'), ('PG015', '01'),
('PG001', '02'), ('PG002', '02'), ('PG003', '02'), ('PG004', '02'), ('PG008', '02'), ('PG013', '02'), ('PG014', '02'),
('PG001', '03'), ('PG002', '03'), ('PG013', '03'), ('PG014', '03'),
('PG001', '4'),  ('PG002', '4'),  ('PG013', '4'),  ('PG014', '4');

-- 9. Purge all data belonging to unenrolled mobcode 05 & 06 (only 02, 03, 04 are valid partner mobilizers)
DELETE pi FROM `payment_items` pi
JOIN `payments` p ON p.`payment_id` = pi.`payment_id`
WHERE p.`mobcode` IN ('05', '06');
DELETE FROM `payments` WHERE `mobcode` IN ('05', '06');
DELETE r FROM `result` r
JOIN `students` s ON s.`reg_no` = r.`reg_no`
JOIN `batchcode_master` b ON b.`batch_code` = s.`batch_code`
WHERE b.`mobcode` IN ('05', '06');
DELETE e FROM `examination` e
JOIN `batchcode_master` b ON b.`batch_code` = e.`batch_code`
WHERE b.`mobcode` IN ('05', '06');
DELETE s FROM `students` s
JOIN `batchcode_master` b ON b.`batch_code` = s.`batch_code`
WHERE b.`mobcode` IN ('05', '06');
DELETE FROM `batchcode_master` WHERE `mobcode` IN ('05', '06');
DELETE FROM `mobilizer_course_master` WHERE `mobcode` IN ('05', '06');
DELETE FROM `userinfo` WHERE `mobcode` IN ('05', '06');
DELETE FROM `mobilizer` WHERE `mobcode` IN ('05', '06') OR `pro_name` IN ('North Bengal Skill Hub', 'Rarh Skill Foundation');
DELETE FROM `mob_addr` WHERE `adr_id` IN (5, 6) OR `address_line1` IN ('North Bengal Skill Hub', 'Rarh Skill Foundation');
