# LibraX — Modern University Library Management System

![PHP](https://img.shields.io/badge/PHP-8.x%20Core-777BB4?style=flat-square&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8%2B%20InnoDB-4479A1?style=flat-square&logo=mysql&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3.9-7952B3?style=flat-square&logo=bootstrap&logoColor=white)
![Chart.js](https://img.shields.io/badge/Chart.js-4.6.3-FF6384?style=flat-square&logo=chartdotjs&logoColor=white)
![Architecture](https://img.shields.io/badge/Architecture-3--Tier%20PDO%20%7C%203NF-0D9488?style=flat-square)

**LibraX** is a production-grade, role-based **University Library Management System (LMS)** engineered with **Core PHP 8+**, **MySQL 8+ (InnoDB & PDO)**, **Bootstrap 5**, **Chart.js**, and **Vanilla JavaScript**—without external PHP frameworks. Designed for institutional workflows such as **Patuakhali Science and Technology University (PSTU), Bangladesh**, LibraX delivers real-time catalog and copy-inventory control, ACID-compliant book issuing and returning, automated overdue fine calculation, manual counter receipt printing, live global AJAX search, and exportable institutional analytics.

- **Repository:** [github.com/tanvireven/librax-library-management-php](https://github.com/tanvireven/librax-library-management-php)
- **Live Demo:** [https://librax-pstu.rf.gd](https://librax-pstu.rf.gd)

---

## Screenshots

### Authentication & Global UX

#### 1. Split-Screen Login & Quick Role Switcher
<img width="1920" height="1080" alt="Screenshot (283)" src="https://github.com/user-attachments/assets/b55eb92f-7814-4d92-9642-67cb6388b1a5" />


#### 2. University Member Self-Registration
<img width="1920" height="1080" alt="Screenshot (284)" src="https://github.com/user-attachments/assets/3ba47ec5-99d9-490b-9bf0-f447cbf72082" />


#### 3. Global Live AJAX Search & Overdue Alert Bell
<img width="1920" height="1080" alt="Screenshot (285)" src="https://github.com/user-attachments/assets/e38dd7c4-3d09-4d60-af74-f1f6f5498b87" />


---

### Administrator Portal

#### 4. Executive Admin Dashboard (Light Mode — 8 KPIs & 4 Chart.js Charts)
<img width="1920" height="1080" alt="Screenshot (286)" src="https://github.com/user-attachments/assets/aca90032-f2cb-40ac-83a6-ac535229006c" />


#### 5. Executive Admin Dashboard (Dark Mode — Dynamic Chart Re-Theming)
<img width="1920" height="1080" alt="Screenshot (287)" src="https://github.com/user-attachments/assets/42db861a-cd59-4987-a0e1-d3f305d7cc5d" />


#### 6. Books Catalog with Search, Filters & Pagination
<img width="1920" height="1080" alt="Screenshot (288)" src="https://github.com/user-attachments/assets/3c745e16-4d62-4ea1-8349-66e74c4d2db4" />


#### 7. Book Details & Circulation History
<img width="1920" height="1080" alt="Screenshot (289)" src="https://github.com/user-attachments/assets/e7f75dff-d133-47b2-b59d-22ec646d807f" />


#### 8. Members Directory & Academic Profile View
<img width="1920" height="1080" alt="Screenshot (290)" src="https://github.com/user-attachments/assets/8c6361be-d873-4770-8eab-efdb81a61ed0" />


#### 9. Transactional Book Issue Desk
<img width="1914" height="1002" alt="Screenshot 2026-12-20 203601" src="https://github.com/user-attachments/assets/b4888ab2-9dc6-4a8e-bebd-4c3824805950" />


#### 10. Book Return Desk & Live Overdue Fine Preview Modal
<img width="1919" height="997" alt="Screenshot 2026-12-20 203648" src="https://github.com/user-attachments/assets/60f78b1e-e529-4fab-a2a6-df001c2f9617" />


#### 11. Fine Management & Printable Official A4 Receipt
<img width="1919" height="995" alt="Screenshot 2026-12-20 203734" src="https://github.com/user-attachments/assets/76cc9bf2-9538-4611-80da-e6dc6d4799f3" />

<img width="1012" height="921" alt="Screenshot 2026-12-20 203814" src="https://github.com/user-attachments/assets/d9b5953a-bce7-4845-a1c9-a1f603ce9558" />


#### 12. Institutional Reports (8 Reports, CSV Export & Print View) & Activity Logs
<img width="1918" height="1000" alt="Screenshot 2026-12-20 203904" src="https://github.com/user-attachments/assets/1a1c583a-0337-4ccc-82f1-d51ec3633644" />

<img width="1914" height="993" alt="Screenshot 2026-12-20 203935" src="https://github.com/user-attachments/assets/d65180f1-8d99-409b-8431-cb61a071c750" />


---

### Librarian & Member Portals

#### 13. Librarian Circulation Desk Dashboard
<img width="1919" height="993" alt="Screenshot 2026-12-20 204057" src="https://github.com/user-attachments/assets/bb78dd10-8ddd-4f7f-9ab5-a35f6617d2e0" />


#### 14. Member Portal Dashboard, Visual Book Catalog & My Borrowed Books
<img width="1919" height="992" alt="Screenshot 2026-12-20 204155" src="https://github.com/user-attachments/assets/86b443a1-44ef-4d8f-8fbe-79895b216b93" />

<img width="1919" height="996" alt="Screenshot 2026-12-20 204400" src="https://github.com/user-attachments/assets/c98b8d89-24be-4d8c-b345-413ec4393d2a" />

<img width="1919" height="996" alt="Screenshot 2026-12-20 204216" src="https://github.com/user-attachments/assets/5315baa4-f31c-43e7-89b3-a19be1d8139c" />



---

## Core Capabilities by User Role

### 1. Administrator Portal (`/admin/`)
- **Executive Dashboard:** 8 live database-driven KPI cards (Total Titles, Total Copies, Available Copies, Currently Issued, Registered Members, Overdue Books, Outstanding Fines, Total Transactions), 4 interactive **Chart.js** visualizations (Monthly Issues, Monthly Returns, Most Borrowed Books, Category Distribution), Overdue Alerts, Recent Activities, and Quick Actions.
- **Book & Category Management (CRUD):** Add, edit, view, filter, sort, paginate, and safely delete books and categories; upload MIME-verified book cover images; track rack/shelf numbers; automatic `available_copies` recalculation protecting against active loans.
- **Member Management (CRUD):** Atomic registration across `users` and `members` (3NF), profile photo uploads, search/department/status filters, one-click Activate/Deactivate sync, and full member borrowing & fine history views.
- **Circulation Desk (Issue & Return):** Issue books with automated due-date calculation, active-membership verification, max borrow limits, duplicate-loan blocking, and real-time return processing with live overdue fine preview.
- **Fine Management & Receipts:** Track unpaid/partial/paid/waived fines, record full or partial manual counter payments (`Cash`, `Bank Deposit`, `University Slip`, `Mobile Banking (Manual)`), waive fees with confirmation dialogs, and print formal A4 receipts.
- **Reports & Analytics (8 Reports):** Daily Issue, Monthly Issue, Book Returns, Overdue Books, Member Borrowing, Fine Collection, Most Borrowed Books, and Category-Wise Statistics—complete with date-range filters, UTF-8 BOM CSV export (formula-injection safe), and print-ready A4 PDF layouts.
- **Staff, Audit Logs & System Settings:** Manage Administrator and Librarian accounts (with self-lockout protection), inspect immutable `activity_logs`, and dynamically configure institution details, max borrowing limit (default `3`), loan duration (default `14 days`), and daily fine rate (default `৳5.00/day`).

### 2. Librarian Portal (`/librarian/`)
- **Circulation Desk Dashboard:** Real-time operational KPIs, overdue follow-up queue with student contact details, and recent loan activity.
- **Catalog Lookup & Quick Issue:** Search titles, authors, ISBNs, and shelf locations with one-click jump to the Issue Desk.
- **Member Registration & History:** Register new students/faculty via modal dialog and inspect member borrowing history and unpaid fines.
- **Issue, Return & Manual Fine Collection:** Full daily circulation operations and receipt printing (strictly separated from Admin-only privileges like fine waivers, book deletion, staff management, and system settings).

### 3. Member / Student Portal (`/member/`)
- **Personal Dashboard:** Active loans counter (`X / Max Limit`), overdue alerts, total borrowing history, outstanding fine balance, and newly available books.
- **Visual Book Catalog & Details:** Search and filter by category, availability, and sort order; inspect shelf locations, loan policy, and whether you already hold an active copy.
- **My Borrowed Books & My Fines:** Track active/overdue/returned loans, accruing overdue estimates, fine assessments, and print your own official payment receipts.
- **Self-Profile & Security:** Update personal contact details, academic level, profile photo, and password (strictly scoped to the authenticated session).

---

## UI / UX Highlights

- **SaaS Dashboard Aesthetic:** Warm Off-White canvas (`#F8F7F4`), Dark Navy collapsible sidebar (`#172033`), Indigo primary accent (`#4F46E5`), and Teal secondary accent (`#0D9488`).
- **Persistent Dark Mode:** Zero-flash theme initialization before paint + dynamic Chart.js re-theming without page reload (`librax:themechange` event).
- **Global Live AJAX Search:** Role-aware instant search dropdown (`api/search.php`) with `240ms` debouncing, `AbortController` request cancellation, and keyboard navigation (`ArrowUp`, `ArrowDown`, `Enter`, `Escape`).
- **Polished Feedback States:** Bootstrap 5 toast notifications, custom confirmation modals for destructive actions, form submit loading spinners, live overdue notification bell, empty states, responsive mobile drawer, and `@media print` A4 formatting.

---

## System Architecture

LibraX follows a **Modular 3-Tier Architecture** using the **Post-Redirect-Get (PRG)** pattern and a centralized ACID transaction engine (`includes/circulation.php`):

```text
┌────────────────────────────────────────────────────────────────────────────┐
│ 1. PRESENTATION TIER (Frontend UI)                                         │
│    HTML5 • CSS3 (Custom SaaS Theme + Dark Mode) • Bootstrap 5.3.9          │
│    Bootstrap Icons 1.13.2 • Chart.js 4.6.3 • Vanilla JS (AJAX & Modals)    │
└───────────────────────────────┬────────────────────────────────────────────┘
                                │ HTTP GET / POST + CSRF Token
                                ▼
┌────────────────────────────────────────────────────────────────────────────┐
│ 2. APPLICATION & SECURITY TIER (Core PHP 8+)                               │
│    • config/database.php    → PDO Singleton, Isolated Session, env loader  │
│    • includes/auth.php      → Session Auth & Server-Side RBAC Guards       │
│    • includes/circulation.php → ACID Issue, Return & Fine Payment Engine   │
│    • includes/functions.php → XSS, CSRF, Uploads, Pagination, Audit Logs   │
│    • api/search.php         → Role-Aware JSON Global Search Endpoint       │
└───────────────────────────────┬────────────────────────────────────────────┘
                                │ Native PDO Prepared Statements + FOR UPDATE
                                ▼
┌────────────────────────────────────────────────────────────────────────────┐
│ 3. DATA TIER (MySQL 8+ / MariaDB InnoDB — librax_db)                       │
│    9 Normalized Tables (3NF) • Foreign Keys • Composite Indexes • ACID     │
└────────────────────────────────────────────────────────────────────────────┘
```

---

## Database Design (`librax_db`)

All **9 tables** use the **InnoDB** storage engine and **`utf8mb4_unicode_ci`** collation (full support for English, Bangla text, and the `৳` Taka symbol).

### Entity-Relationship (ER) Diagram

```mermaid
erDiagram
    USERS ||--o| MEMBERS : "has profile"
    CATEGORIES ||--o{ BOOKS : "classifies"
    MEMBERS ||--o{ BOOK_ISSUES : "borrows"
    BOOKS ||--o{ BOOK_ISSUES : "circulated in"
    USERS ||--o{ BOOK_ISSUES : "issues / receives"
    BOOK_ISSUES ||--o| FINES : "incurs"
    MEMBERS ||--o{ FINES : "owes"
    FINES ||--o{ FINE_PAYMENTS : "settled by"
    MEMBERS ||--o{ FINE_PAYMENTS : "pays"
    USERS ||--o{ FINE_PAYMENTS : "collects"
    USERS ||--o{ ACTIVITY_LOGS : "performs"
    USERS ||--o{ SYSTEM_SETTINGS : "updates"
```

### Normalized Table Summary (3NF)

| # | Table | Responsibility | Key Constraints |
| :- | :--- | :--- | :--- |
| 1 | `users` | Unified login & RBAC (`admin`, `librarian`, `member`) | `PK(id)`, `UNIQUE(email)`, bcrypt `password_hash` |
| 2 | `members` | 1:1 academic profile extending `users` | `UNIQUE(user_id)` FK, `UNIQUE(member_code)`, `UNIQUE(institutional_id)` |
| 3 | `categories` | Academic subject categories | `UNIQUE(name)`, `UNIQUE(slug)` |
| 4 | `books` | Master catalog & real-time copy inventory | `UNIQUE(isbn)`, `FK(category_id)` `ON DELETE RESTRICT` |
| 5 | `book_issues` | Circulation ledger for borrow & return events | `UNIQUE(transaction_code)`, FKs to `members`, `books`, `users` |
| 6 | `fines` | Overdue fine assessments (snapshotted `daily_rate`) | `UNIQUE(issue_id)` enforcing `1:0..1` fine per loan |
| 7 | `fine_payments` | Manual academic payment receipt ledger (`1:N`) | `UNIQUE(receipt_number)`, supports partial & full payments |
| 8 | `activity_logs` | Immutable audit trail of logins & CRUD actions | `BIGINT PK`, indexed by `user_id`, `action`, `created_at` |
| 9 | `system_settings` | Configurable institutional & circulation rules | `UNIQUE(setting_key)`, updated atomically via upsert |

---

## Security Practices Implemented

- **SQL Injection Prevention:** 100% native PDO prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`); strict PHP `match()` whitelists for dynamic `ORDER BY` clauses.
- **Password Security:** `password_hash(..., PASSWORD_DEFAULT)` (bcrypt) and `password_verify()`—zero plaintext passwords.
- **Server-Side RBAC:** Every protected route invokes `requireRole($pdo, ...)` before any query or view executes.
- **CSRF Protection:** Cryptographically secure session tokens (`random_bytes(32)`) verified with timing-safe `hash_equals()` on all state-changing `POST` forms.
- **XSS Prevention:** Strict output escaping using `htmlspecialchars($val, ENT_QUOTES, 'UTF-8')` via the `e()` helper.
- **Session Hardening:** Isolated session cookie (`LIBRAX_SESSID`), `HttpOnly`, `SameSite=Lax`, conditional `Secure` flag over HTTPS, and `session_regenerate_id(true)` upon sign-in.
- **IDOR Prevention:** Member queries (`my-books.php`, `my-fines.php`, `profile.php`, `receipt.php`) strictly bind the authenticated session's `member_id`.
- **Upload Hardening:** Binary MIME verification via `finfo(FILEINFO_MIME_TYPE)`, 2 MB file size cap, randomized filenames, and `uploads/.htaccess` denying script execution and directory listing.
- **CSV Formula Injection Protection:** Leading `=`, `+`, `-`, `@` values are neutralized on export, and UTF-8 BOM preserves `৳` in Microsoft Excel.
- **Concurrency & Inventory Integrity:** InnoDB `BEGIN` / `SELECT ... FOR UPDATE` / `COMMIT` / `ROLLBACK` transactions prevent double-borrowing the last available copy or corrupting fine balances.

---

## Project Folder Structure

```text
librax/
├── admin/
│   ├── index.php
│   ├── dashboard.php
│   ├── books/
│   │   ├── index.php
│   │   ├── create.php
│   │   ├── edit.php
│   │   └── view.php
│   ├── categories/
│   │   └── index.php
│   ├── members/
│   │   ├── index.php
│   │   ├── create.php
│   │   ├── edit.php
│   │   └── view.php
│   ├── issues/
│   │   └── index.php
│   ├── returns/
│   │   └── index.php
│   ├── fines/
│   │   └── index.php
│   ├── reports/
│   │   └── index.php
│   ├── users/
│   │   └── index.php
│   ├── logs/
│   │   └── index.php
│   └── settings/
│       └── index.php
├── librarian/
│   ├── index.php
│   ├── dashboard.php
│   ├── catalog.php
│   ├── members.php
│   ├── issue-book.php
│   ├── return-book.php
│   └── fines.php
├── member/
│   ├── index.php
│   ├── dashboard.php
│   ├── catalog.php
│   ├── book-details.php
│   ├── my-books.php
│   ├── my-fines.php
│   └── profile.php
├── api/
│   └── search.php
├── config/
│   ├── database.php
│   └── env.example.php
├── includes/
│   ├── auth.php
│   ├── circulation.php
│   ├── functions.php
│   ├── header.php
│   ├── footer.php
│   ├── sidebar.php
│   └── navbar.php
├── assets/
│   ├── css/style.css
│   ├── js/app.js
│   └── images/
├── uploads/
│   ├── .htaccess
│   ├── books/.gitkeep
│   └── profiles/.gitkeep
├── database/
│   └── librax_db.sql
├── .gitignore
├── index.php
├── login.php
├── register.php
├── logout.php
├── receipt.php
└── README.md
```

---

## Local Installation Guide (XAMPP)

1. **Clone the repository** into your XAMPP `htdocs` directory:
   ```bash
   cd C:\xampp\htdocs
   git clone [https://github.com/tanvireven/librax-library-management-php.git](https://github.com/tanvireven/librax-library-management-php.git) librax
   ```
2. **Start Apache & MySQL** in the XAMPP Control Panel.
3. **Import the database:**
   - Open `http://localhost/phpmyadmin`.
   - Click the **Import** tab, select `librax/database/librax_db.sql`, and click **Import**.
   - Confirm `librax_db` is created with all **9 tables** and realistic seed data.
4. **Launch LibraX:**
   - Visit `http://localhost/librax/` in your browser.
   - *(Default XAMPP settings work out of the box via `config/database.php`: host `127.0.0.1`, user `root`, empty password, database `librax_db`.)*

---

## Live Deployment Guide (InfinityFree / Shared cPanel Hosting)

1. Create a MySQL database in your hosting Control Panel and note your host, database name, username, and password.
2. Remove the `CREATE DATABASE` and `USE librax_db;` lines from a copy of `database/librax_db.sql` and import it via phpMyAdmin into your live database.
3. Upload all project files into remote `htdocs/`.
4. Copy `config/env.example.php` to **`config/env.php`** on the server (never committed to Git) and enter your live credentials:
   ```php
   <?php
   return [
       'base_url' => '',
       'db_host'  => 'sqlXXX.infinityfree.com',
       'db_port'  => '3306',
       'db_name'  => 'if0_XXXXXXXX_librax',
       'db_user'  => 'if0_XXXXXXXX',
       'db_pass'  => 'YOUR_DATABASE_PASSWORD',
   ];
   ```
5. Enable SSL (HTTPS) on your domain and verify `APP_CURRENCY` (`"\u{09F3}"` → `৳`) renders cleanly across Linux hosting.

---

## Default Test Credentials

| Role | Email | Password | Notes |
| :--- | :--- | :--- | :--- |
| **Administrator** | `admin@librax.edu` | `password` | Full system control, reports, staff, settings |
| **Librarian** | `librarian@librax.edu` | `password` | Circulation desk, member registration, fines |
| **Member (Active)** | `tanvir@pstu.ac.bd` | `password` | Has active & overdue sample loans |
| **Member (Active)** | `nusrat@pstu.ac.bd` | `password` | Active loans in catalog |
| **Member (Inactive)** | `rafiq@pstu.ac.bd` | `password` | Blocked login & borrowing test account |

### Creating a New Administrator via CLI
```bash
php -r "echo password_hash('YourStrongPass123!', PASSWORD_DEFAULT);"
```
Insert the generated hash into `users` with `role = 'admin'` and `status = 'active'`.

---

## Technology Stack

| Layer | Technology |
| :--- | :--- |
| **Frontend** | HTML5, CSS3, Bootstrap 5.3.9, Bootstrap Icons 1.13.2, Chart.js 4.6.3, Vanilla JS |
| **Backend** | Core PHP 8+ (Modular Service Architecture, No Frameworks) |
| **Database** | MySQL 8+ / MariaDB (InnoDB Engine, 3NF, PDO Prepared Statements) |
| **Server** | Apache HTTP Server (XAMPP Local / InfinityFree Live) |

---

## License

Built for educational, academic portfolio, and technical assessment demonstration purposes.
