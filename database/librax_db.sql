-- ============================================================================
-- LibraX - Modern University Library Management System
-- Complete MySQL 8+ / MariaDB Schema & Realistic Seed Data
-- ============================================================================

CREATE DATABASE IF NOT EXISTS librax_db
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE librax_db;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS fine_payments;
DROP TABLE IF EXISTS fines;
DROP TABLE IF EXISTS book_issues;
DROP TABLE IF EXISTS books;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS members;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS system_settings;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. USERS TABLE (Admins, Librarians, and Member Login Accounts)
-- ----------------------------------------------------------------------------
CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'librarian', 'member') NOT NULL DEFAULT 'member',
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    avatar VARCHAR(255) DEFAULT NULL,
    last_login_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_role_status (role, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. MEMBERS TABLE (1:1 Academic Profile Extending Users — 3NF)
-- ----------------------------------------------------------------------------
CREATE TABLE members (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL UNIQUE,
    member_code VARCHAR(30) NOT NULL UNIQUE,
    institutional_id VARCHAR(50) NOT NULL UNIQUE,
    phone VARCHAR(25) NOT NULL,
    department VARCHAR(100) NOT NULL,
    designation VARCHAR(100) NOT NULL,
    address TEXT DEFAULT NULL,
    registration_date DATE NOT NULL,
    membership_status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_members_status (membership_status),
    INDEX idx_members_department (department),
    CONSTRAINT fk_members_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. CATEGORIES TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    slug VARCHAR(120) NOT NULL UNIQUE,
    description TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. BOOKS TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE books (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    isbn VARCHAR(20) NOT NULL UNIQUE,
    title VARCHAR(200) NOT NULL,
    author VARCHAR(150) NOT NULL,
    publisher VARCHAR(150) DEFAULT NULL,
    category_id INT UNSIGNED NOT NULL,
    publication_year SMALLINT UNSIGNED DEFAULT NULL,
    edition VARCHAR(50) DEFAULT NULL,
    language VARCHAR(50) NOT NULL DEFAULT 'English',
    description TEXT DEFAULT NULL,
    cover_image VARCHAR(255) DEFAULT NULL,
    total_copies INT UNSIGNED NOT NULL DEFAULT 1,
    available_copies INT UNSIGNED NOT NULL DEFAULT 1,
    shelf_location VARCHAR(50) NOT NULL,
    added_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_books_category (category_id),
    INDEX idx_books_title (title),
    INDEX idx_books_author (author),
    INDEX idx_books_available (available_copies),
    CONSTRAINT fk_books_category
        FOREIGN KEY (category_id) REFERENCES categories(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. BOOK_ISSUES TABLE (Circulation Transactions)
-- ----------------------------------------------------------------------------
CREATE TABLE book_issues (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    transaction_code VARCHAR(30) NOT NULL UNIQUE,
    member_id INT UNSIGNED NOT NULL,
    book_id INT UNSIGNED NOT NULL,
    issued_by INT UNSIGNED NOT NULL,
    returned_by INT UNSIGNED DEFAULT NULL,
    issue_date DATE NOT NULL,
    due_date DATE NOT NULL,
    return_date DATE DEFAULT NULL,
    status ENUM('issued', 'returned', 'overdue', 'lost') NOT NULL DEFAULT 'issued',
    remarks VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_issues_member_status (member_id, status),
    INDEX idx_issues_book_status (book_id, status),
    INDEX idx_issues_due_date (due_date),
    INDEX idx_issues_issue_date (issue_date),
    INDEX idx_issues_return_date (return_date),
    CONSTRAINT fk_issues_member
        FOREIGN KEY (member_id) REFERENCES members(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    CONSTRAINT fk_issues_book
        FOREIGN KEY (book_id) REFERENCES books(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    CONSTRAINT fk_issues_issued_by
        FOREIGN KEY (issued_by) REFERENCES users(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    CONSTRAINT fk_issues_returned_by
        FOREIGN KEY (returned_by) REFERENCES users(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. FINES TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE fines (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    issue_id INT UNSIGNED NOT NULL UNIQUE,
    member_id INT UNSIGNED NOT NULL,
    overdue_days INT UNSIGNED NOT NULL DEFAULT 0,
    daily_rate DECIMAL(8, 2) NOT NULL DEFAULT 5.00,
    fine_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    paid_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    status ENUM('unpaid', 'partial', 'paid', 'waived') NOT NULL DEFAULT 'unpaid',
    calculated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_fines_member_status (member_id, status),
    CONSTRAINT fk_fines_issue
        FOREIGN KEY (issue_id) REFERENCES book_issues(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    CONSTRAINT fk_fines_member
        FOREIGN KEY (member_id) REFERENCES members(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. FINE_PAYMENTS TABLE (Manual Academic Receipt Ledger)
-- ----------------------------------------------------------------------------
CREATE TABLE fine_payments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    receipt_number VARCHAR(30) NOT NULL UNIQUE,
    fine_id INT UNSIGNED NOT NULL,
    member_id INT UNSIGNED NOT NULL,
    received_by INT UNSIGNED NOT NULL,
    amount_paid DECIMAL(10, 2) NOT NULL,
    payment_method ENUM('Cash', 'Bank Deposit', 'University Slip', 'Mobile Banking (Manual)') NOT NULL DEFAULT 'Cash',
    payment_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reference_note VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_payments_fine (fine_id),
    INDEX idx_payments_date (payment_date),
    CONSTRAINT fk_payments_fine
        FOREIGN KEY (fine_id) REFERENCES fines(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    CONSTRAINT fk_payments_member
        FOREIGN KEY (member_id) REFERENCES members(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    CONSTRAINT fk_payments_received_by
        FOREIGN KEY (received_by) REFERENCES users(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. ACTIVITY_LOGS TABLE (Audit Trail)
-- ----------------------------------------------------------------------------
CREATE TABLE activity_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED DEFAULT NULL,
    action VARCHAR(80) NOT NULL,
    entity_type VARCHAR(50) DEFAULT NULL,
    entity_id INT UNSIGNED DEFAULT NULL,
    description TEXT NOT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_logs_user (user_id),
    INDEX idx_logs_action (action),
    INDEX idx_logs_created (created_at),
    CONSTRAINT fk_logs_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. SYSTEM_SETTINGS TABLE (Configurable Policy Rules)
-- ----------------------------------------------------------------------------
CREATE TABLE system_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(80) NOT NULL UNIQUE,
    setting_value VARCHAR(255) NOT NULL,
    setting_label VARCHAR(120) NOT NULL,
    setting_type ENUM('text', 'number', 'decimal', 'email') NOT NULL DEFAULT 'text',
    updated_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_settings_updated_by
        FOREIGN KEY (updated_by) REFERENCES users(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SEED DATA (Realistic University Dataset)
-- ============================================================================

-- Default Accounts (Password for all seeded accounts is: password)
-- Generated via PHP: password_hash('password', PASSWORD_BCRYPT)
INSERT INTO users (id, full_name, email, password_hash, role, status) VALUES
(1, 'Dr. Kamrul Hasan',      'admin@librax.edu',     '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin',     'active'),
(2, 'Sabina Yasmin',         'librarian@librax.edu', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'librarian', 'active'),
(3, 'Tanvir Ahmed',          'tanvir@pstu.ac.bd',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'member',    'active'),
(4, 'Nusrat Jahan',          'nusrat@pstu.ac.bd',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'member',    'active'),
(5, 'Mahmudul Islam',        'mahmud@pstu.ac.bd',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'member',    'active'),
(6, 'Farhana Rahman',        'farhana@pstu.ac.bd',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'member',    'active'),
(7, 'Rafiqul Alam',          'rafiq@pstu.ac.bd',     '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'member',    'inactive');

-- Registered University Members
INSERT INTO members (id, user_id, member_code, institutional_id, phone, department, designation, address, registration_date, membership_status) VALUES
(1, 3, 'MEM-2026-0001', 'CSE-2102045', '01711000101', 'Computer Science & Engineering', 'B.Sc. Student (L4-S1)',   'M. Keramat Ali Hall, PSTU, Dumki',   DATE_SUB(CURDATE(), INTERVAL 180 DAY), 'active'),
(2, 4, 'MEM-2026-0002', 'EEE-2203018', '01711000102', 'Electrical & Electronic Eng.',   'B.Sc. Student (L3-S2)',   'Sufia Kamal Hall, PSTU, Dumki',      DATE_SUB(CURDATE(), INTERVAL 150 DAY), 'active'),
(3, 5, 'MEM-2026-0003', 'AGR-2101089', '01812000103', 'Agriculture',                    'B.Sc. Student (L4-S1)',   'Sher-e-Bangla Hall-1, PSTU, Dumki',  DATE_SUB(CURDATE(), INTERVAL 120 DAY), 'active'),
(4, 6, 'MEM-2026-0004', 'FAC-FSH-014', '01913000104', 'Fisheries',                      'Assistant Professor',     'Teachers Quarter B-3, PSTU Campus',  DATE_SUB(CURDATE(), INTERVAL 210 DAY), 'active'),
(5, 7, 'MEM-2026-0005', 'BBA-2004052', '01614000105', 'Business Administration',        'MBA Student',             'College Road, Patuakhali Sadar',     DATE_SUB(CURDATE(), INTERVAL 240 DAY), 'inactive');

-- Book Categories
INSERT INTO categories (id, name, slug, description) VALUES
(1, 'Computer Science & IT',    'computer-science-it',   'Algorithms, software engineering, databases, networking, and AI.'),
(2, 'Electrical Engineering',   'electrical-engineering','Circuit theory, embedded systems, and power engineering.'),
(3, 'Agriculture & Agronomy',   'agriculture-agronomy',  'Crop science, soil science, and sustainable agriculture.'),
(4, 'Fisheries & Marine Sci.',  'fisheries-marine-sci',  'Aquaculture, marine biology, and coastal resource management.'),
(5, 'Business & Economics',     'business-economics',    'Finance, accounting, management, and quantitative methods.'),
(6, 'Mathematics & Research',   'mathematics-research',  'Applied mathematics, statistics, and academic research methodology.');

-- Books Catalog (available_copies strictly matches total_copies minus active/overdue issues)
INSERT INTO books (id, isbn, title, author, publisher, category_id, publication_year, edition, language, description, total_copies, available_copies, shelf_location, added_date) VALUES
(1,  '978-0262046305', 'Introduction to Algorithms',                      'Thomas H. Cormen et al.',      'MIT Press',          1, 2022, '4th Edition', 'English', 'Comprehensive textbook covering data structures, graph algorithms, and complexity theory.', 5, 4, 'RACK-A1-01', DATE_SUB(CURDATE(), INTERVAL 200 DAY)),
(2,  '978-0078022159', 'Database System Concepts',                        'Abraham Silberschatz et al.',  'McGraw-Hill',        1, 2020, '7th Edition', 'English', 'Core concepts of relational database design, SQL, normalization, and transactions.',         4, 3, 'RACK-A1-04', DATE_SUB(CURDATE(), INTERVAL 195 DAY)),
(3,  '978-0132350884', 'Clean Code: Agile Software Craftsmanship',        'Robert C. Martin',             'Prentice Hall',      1, 2008, '1st Edition', 'English', 'Practical principles and patterns for writing readable, maintainable production code.',      4, 3, 'RACK-A2-02', DATE_SUB(CURDATE(), INTERVAL 190 DAY)),
(4,  '978-1119800361', 'Operating System Concepts',                       'Abraham Silberschatz',         'Wiley',              1, 2021, '10th Edition','English', 'Process scheduling, concurrency, deadlocks, memory management, and file systems.',           3, 2, 'RACK-A2-07', DATE_SUB(CURDATE(), INTERVAL 180 DAY)),
(5,  '978-0136681557', 'Computer Networking: A Top-Down Approach',        'James F. Kurose & Keith Ross', 'Pearson',            1, 2021, '8th Edition', 'English', 'Internet protocols, HTTP, TCP/IP, routing, and network security explained top-down.',        3, 3, 'RACK-A3-01', DATE_SUB(CURDATE(), INTERVAL 175 DAY)),
(6,  '978-1119149224', 'PHP & MySQL: Server-side Web Development',        'Jon Duckett',                  'Wiley',              1, 2022, '1st Edition', 'English', 'Modern PHP 8 and relational MySQL development using PDO and secure coding practices.',       4, 3, 'RACK-A3-05', DATE_SUB(CURDATE(), INTERVAL 160 DAY)),
(7,  '978-8122437287', 'Principles of Agronomy',                          'T. Yellamanda Reddy',          'Kalyani Publishers', 3, 2019, '5th Edition', 'English', 'Foundational text on crop production, irrigation, and soil fertility in South Asia.',        5, 5, 'RACK-C1-02', DATE_SUB(CURDATE(), INTERVAL 155 DAY)),
(8,  '978-1119230861', 'Aquaculture: Farming Aquatic Animals and Plants', 'John S. Lucas & Paul Southgate','Wiley-Blackwell',   4, 2019, '3rd Edition', 'English', 'Biological principles and modern management systems for inland and coastal aquaculture.',    3, 3, 'RACK-D1-03', DATE_SUB(CURDATE(), INTERVAL 145 DAY)),
(9,  '978-1337902601', 'Financial Management: Theory & Practice',         'Eugene F. Brigham',            'Cengage Learning',   5, 2020, '16th Edition','English', 'Corporate finance, capital budgeting, risk valuation, and financial statement analysis.',     4, 4, 'RACK-E1-01', DATE_SUB(CURDATE(), INTERVAL 140 DAY)),
(10, '978-0134610993', 'Artificial Intelligence: A Modern Approach',      'Stuart Russell & Peter Norvig','Pearson',            1, 2021, '4th Edition', 'English', 'Authoritative reference on search, logic, machine learning, and intelligent agents.',        2, 2, 'RACK-A4-02', DATE_SUB(CURDATE(), INTERVAL 130 DAY));

-- Book Issues (Spans multiple months for live Chart.js analytics + active/overdue states)
INSERT INTO book_issues (id, transaction_code, member_id, book_id, issued_by, returned_by, issue_date, due_date, return_date, status, remarks) VALUES
(1,  'TXN-2026-0001', 1, 5, 2, 2,    DATE_SUB(CURDATE(), INTERVAL 125 DAY), DATE_SUB(CURDATE(), INTERVAL 111 DAY), DATE_SUB(CURDATE(), INTERVAL 115 DAY), 'returned', 'Returned in good condition'),
(2,  'TXN-2026-0002', 2, 1, 2, 2,    DATE_SUB(CURDATE(), INTERVAL 95 DAY),  DATE_SUB(CURDATE(), INTERVAL 81 DAY),  DATE_SUB(CURDATE(), INTERVAL 84 DAY),  'returned', 'Returned on time'),
(3,  'TXN-2026-0003', 3, 8, 2, 2,    DATE_SUB(CURDATE(), INTERVAL 70 DAY),  DATE_SUB(CURDATE(), INTERVAL 56 DAY),  DATE_SUB(CURDATE(), INTERVAL 50 DAY),  'returned', 'Returned 6 days late; fine collected'),
(4,  'TXN-2026-0004', 4, 3, 2, 1,    DATE_SUB(CURDATE(), INTERVAL 45 DAY),  DATE_SUB(CURDATE(), INTERVAL 31 DAY),  DATE_SUB(CURDATE(), INTERVAL 26 DAY),  'returned', 'Returned 5 days late; fine pending'),
(5,  'TXN-2026-0005', 1, 6, 2, 2,    DATE_SUB(CURDATE(), INTERVAL 30 DAY),  DATE_SUB(CURDATE(), INTERVAL 16 DAY),  DATE_SUB(CURDATE(), INTERVAL 18 DAY),  'returned', 'Returned on time'),
(6,  'TXN-2026-0006', 1, 1, 2, NULL, DATE_SUB(CURDATE(), INTERVAL 5 DAY),   DATE_ADD(CURDATE(), INTERVAL 9 DAY),   NULL,                                  'issued',   'Regular 14-day loan'),
(7,  'TXN-2026-0007', 1, 2, 2, NULL, DATE_SUB(CURDATE(), INTERVAL 22 DAY),  DATE_SUB(CURDATE(), INTERVAL 8 DAY),   NULL,                                  'overdue',  'Overdue reminder needed'),
(8,  'TXN-2026-0008', 2, 3, 2, NULL, DATE_SUB(CURDATE(), INTERVAL 4 DAY),   DATE_ADD(CURDATE(), INTERVAL 10 DAY),  NULL,                                  'issued',   'Regular 14-day loan'),
(9,  'TXN-2026-0009', 2, 6, 2, NULL, DATE_SUB(CURDATE(), INTERVAL 2 DAY),   DATE_ADD(CURDATE(), INTERVAL 12 DAY),  NULL,                                  'issued',   'Web engineering coursework'),
(10, 'TXN-2026-0010', 3, 4, 1, NULL, DATE_SUB(CURDATE(), INTERVAL 19 DAY),  DATE_SUB(CURDATE(), INTERVAL 5 DAY),   NULL,                                  'overdue',  'Overdue book');

-- Fines (1 Paid, 1 Unpaid)
INSERT INTO fines (id, issue_id, member_id, overdue_days, daily_rate, fine_amount, paid_amount, status, calculated_at) VALUES
(1, 3, 3, 6, 5.00, 30.00, 30.00, 'paid',   DATE_SUB(NOW(), INTERVAL 50 DAY)),
(2, 4, 4, 5, 5.00, 25.00,  0.00, 'unpaid', DATE_SUB(NOW(), INTERVAL 26 DAY));

-- Fine Payments (Manual Academic Counter Receipt)
INSERT INTO fine_payments (id, receipt_number, fine_id, member_id, received_by, amount_paid, payment_method, payment_date, reference_note) VALUES
(1, 'RCP-2026-0001', 1, 3, 2, 30.00, 'Cash', DATE_SUB(NOW(), INTERVAL 50 DAY), 'Paid in full at Central Library Circulation Desk');

-- System Settings (Configurable Rules)
INSERT INTO system_settings (setting_key, setting_value, setting_label, setting_type, updated_by) VALUES
('library_name',         'LibraX — PSTU Central Library',                  'Library Display Name',        'text',    1),
('university_name',      'Patuakhali Science and Technology University',   'Institution Name',            'text',    1),
('contact_email',        'library@pstu.ac.bd',                             'Library Contact Email',       'email',   1),
('max_borrow_limit',     '3',                                              'Maximum Borrowed Books',      'number',  1),
('borrow_duration_days', '14',                                             'Default Loan Duration (Days)','number',  1),
('daily_fine_rate',      '5.00',                                           'Overdue Fine Rate (BDT/Day)', 'decimal', 1);

-- Initial Activity Logs
INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address, created_at) VALUES
(1, 'SYSTEM_INIT',   'setting', 1,  'Initialized LibraX library policy settings (Max 3 books, 14 days, ৳5/day).', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 60 DAY)),
(2, 'FINE_PAID',     'fine',    1,  'Recorded cash fine payment RCP-2026-0001 (৳30.00) for MEM-2026-0003.',        '127.0.0.1', DATE_SUB(NOW(), INTERVAL 50 DAY)),
(2, 'BOOK_ISSUED',   'issue',   6,  'Issued "Introduction to Algorithms" (TXN-2026-0006) to MEM-2026-0001.',       '127.0.0.1', DATE_SUB(NOW(), INTERVAL 5 DAY)),
(2, 'BOOK_ISSUED',   'issue',   8,  'Issued "Clean Code" (TXN-2026-0008) to MEM-2026-0002.',                       '127.0.0.1', DATE_SUB(NOW(), INTERVAL 4 DAY)),
(2, 'BOOK_ISSUED',   'issue',   9,  'Issued "PHP & MySQL: Server-side Web Development" (TXN-2026-0009).',          '127.0.0.1', DATE_SUB(NOW(), INTERVAL 2 DAY));