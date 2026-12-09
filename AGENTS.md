# AGENTS.md — NIELIT Kolkata Student Exam Portal

This file governs all engineering, architecture, database, security, UI, and workflow decisions for the **NIELIT Kolkata Student Exam Portal** (`West Bengal District Operations`). Every contributor and coding agent MUST follow these rules without exception.

- **Primary Functional & Domain Reference:** `others/Project Flow Documentation.html` (authoritative domain specification).
- **Existing SQL Baseline:** `db/exam_portal.sql` (MariaDB `exam_portal` database).
- **Important Override:** Wherever `others/Project Flow Documentation.html` mentions React, SheetJS, or Node `xlsx`, **ignore those references** and enforce the PHP + PDO + Bootstrap 5.3 + PhpSpreadsheet + Dompdf stack below.

---

## 1. Non-Negotiable Tech Stack

| Layer | Mandatory Technology | Prohibited Alternatives |
| :--- | :--- | :--- |
| **Backend** | **PHP 8.1+ / 8.2+** (modular MVC-lite inside `php/`) | Node.js, Python, raw legacy `mysqli` |
| **Database** | **MySQL / MariaDB** via **PDO (`PDO::ERRMODE_EXCEPTION`, `PDO::ATTR_EMULATE_PREPARES => false`)** | `mysqli_*`, unparameterized SQL, string interpolation |
| **Frontend UI** | **Bootstrap 5.3 CSS & JS** (server-rendered PHP views in `web/`) | React, Vue, Angular, SPA bundlers |
| **Charts** | **Chart.js** (`js/` scripts) | D3/Recharts/React chart libs |
| **Excel (.xlsx)** | **PhpSpreadsheet** (`phpoffice/phpspreadsheet`) server-side import & export | SheetJS (`xlsx.js`), client-side Excel parsing |
| **PDF Generation** | **Dompdf** (`dompdf/dompdf`) for branded vouchers, admit lists & reports | Browser `window.print()` only, external PDF APIs |

---

## 2. Canonical Directory Layout

```text
exam-portal/
├── index.php                  # Public login entry point, auth handler & role router
├── composer.json              # PhpSpreadsheet + Dompdf dependencies (vendor-dir: others/vendor/, gitignored)
├── .env.example               # Template for DB credentials & AES-256-CBC key (never commit .env)
├── .gitignore                 # Ignore others/vendor/, .env, uploads/*, logs/
├── .htaccess                  # Denies HTTP access to .env & composer.*
├── db/
│   ├── exam_portal.sql        # Baseline SQL dump (master tables + initial data)
│   └── schema_extended.sql    # Full InnoDB/utf8mb4 operational schema
├── php/
│   ├── config.php             # App, DB, session & encryption config (loads .env & others/vendor/autoload.php)
│   ├── config/database.php    # Singleton PDO connection factory (getDbConnection())
│   ├── db.php                 # Backwards-compatible db() accessor delegating to database.php
│   ├── auth/middleware.php    # requireAuth(), requireAdmin(), scopeMobilizerQuery(), login/logout
│   ├── middleware/            # auth.php, rbac.php, csrf.php
│   ├── helpers/
│   │   ├── crypto.php         # AES-256-CBC encrypt/decrypt + HMAC-SHA256 blind index for Aadhaar
│   │   ├── format.php         # Code generators (batch_code, reg_no, student_id, exam_id, payment_code)
│   │   └── response.php       # Escaping (e()), stage_xlsx_upload(), flash messages, JSON responses, redirects
│   └── services/              # MasterService, BatchService, StudentImportService, BiometricService, ExamService, ResultService, PaymentService, ReportService
├── web/                       # Authenticated Admin & Mobilizer Bootstrap 5.3 UI & report views
│   ├── partials/              # Role-aware navbar, sidebar, alerts, footer
│   ├── admin/                 # dashboard, masters, batches, student_import, biometric_verify, exam_admit, result_import, results, payments, reports
│   ├── mobilizer/             # dashboard, batches, students, results, payments, reports
│   └── dashboard.php, batches/, students/, examination/, results/, payments/, reports/
├── css/                       # Custom Navy (#0F2340) & Teal (#0A7EA4) Bootstrap 5.3 theme overrides
├── js/                        # Client-side UI helpers & Chart.js initializers
├── uploads/                   # Gitignored temporary .xlsx storage (protected with .htaccess)
├── images/ & media/           # Brand assets
└── others/                    # Project Flow Documentation.html, course_master.xlsx, nsqf_it/, vendor/
```

---

## 3. Non-Negotiable Security & Data Integrity Rules

1. **100% PDO Prepared Statements:** Every database query MUST use PDO prepared statements with bound parameters.
2. **Authentication & Session Hardening:** Authenticate against `userinfo` + `user_master` (`password_verify()` with legacy fallback). Configure `httponly => true`, `samesite => 'Lax'`, `use_strict_mode => true`, 30-min idle timeout, and `session_regenerate_id(true)` on login.
3. **CSRF Protection Everywhere:** Validate per-session `$_SESSION['_csrf_token']` via `hash_equals()` on **every** `POST` form and state-changing AJAX action.
4. **Aadhaar Encryption (AES-256-CBC):** Load `AADHAAR_ENC_KEY` and `AADHAAR_HMAC_KEY` from `.env` outside `web/`. Encrypt `students.aadhaar_no` with a random 16-byte IV per record and store `aadhaar_hash` (`HMAC-SHA256`) for duplicate checks. Mask Aadhaar numbers (`XXXX-XXXX-1234`) in UI/exports.
5. **Mandatory Database Transactions:** Wrap M2 Student Import, M3 Exam Admit, M3/M4 Result Upload, and M5 Dual Payment Voucher Generation in `beginTransaction()` / `commit()` / `rollBack()`.
6. **Upload Hygiene & XSS Prevention:** Validate `.xlsx` uploads via `stage_xlsx_upload()` (10 MB cap, `.xlsx` extension, `finfo` MIME check), `unlink()` temporary files after parsing, and escape output via `e()`.

---

## 4. Role Isolation & RBAC Rules

| Role | `admin_code` / `mobcode` | Access Scope |
| :--- | :--- | :--- |
| **`ADMIN`** (NIELIT Kolkata) | `admin_code = '01'`, `mobcode = NULL` | Full access across all mobilizers, districts, all 6 modules, Masters CRUD, manual biometric toggle, result upload, dual voucher generation/approval, and reports. |
| **`MOBILIZER`** (Partner) | `mobcode` (`'02'`..`'04'` assigned) | **Strictly scoped** via `scopeMobilizerQuery()` (`WHERE {alias}.mobcode = :scoped_mobcode`). Read-only access to their batches, registered students, exam results, pass/fail reports, reappear deduction ledger, and **only** `MOBILIZER` vouchers matching their `mobcode`. |

---

## 5. Code Formats & Domain Logic (M1–M6)

### 5.1 Canonical Identifiers (`php/helpers/format.php`)
- **Batch Code (`batch_code`):** `MobCode(2) + DistCode(2) + CourseCode(3) + MMYYYY(6) + "/" + SeqNo(2)` (e.g. `0401018112026/01`). `SeqNo` auto-increments per `(mobcode, dist_code, course_code, batch_month)`.
- **Student Registration No (`reg_no`):** `BatchCode/SeqNo(3)` (e.g. `0401018112026/01/001`) — cross-table FK in `examination`, `result`. (`batchcode_master` stores all generated batches.)
- **Student ID (`student_id`):** `BatchCodeCompact + SeqNo(3)` (e.g. `040101811202601001`).
- **Exam ID (`exam_id`):** `EID-` + `BatchCodeCompact` + `SeqNo(3)` (e.g. `EID-040101811202601001`, with `-A2` suffix on reappear). Generated **only** for `biometric_status = 'VERIFIED'` students.
- **Payment Voucher Code (`payment_code`):**
  - NIELIT HQ: `BatchCode/AdminCode/SeqNo(3)`
  - Mobilizer: `BatchCode/MobCode/SeqNo(3)`

### 5.2 Module Execution Rules
- **M1 — Batch Creation:** Admin selects `Mobilizer → District → Course Name → Start Date → End Date`. Verifies mobilizer is active (`mobilizer.is_active = 1`) and authorized for `course_code` (`mobilizer_course_master`).
- **M2 — Student Registration & Biometric Verification:** Admin uploads 15-column NIELIT `.xlsx` → preview flags invalid/duplicate Aadhaar rows in `table-danger` → transactional commit assigns `reg_no` & `student_id`, encrypts `aadhaar_no` (AES-256-CBC), defaults `biometric_status = 'PENDING'`, `reg_status = 'REGISTERED'`. Manual Admin toggle sets `VERIFIED` / `REJECTED`.
- **M3 — Examination & Reappear:** Only `biometric_status = 'VERIFIED'` students enter `examination`. Supports `EID-` generation, NIELIT `application_number` (`EOIT...`) import, reappear attempts, and PDF/Excel admit list exports.
- **M4 — Result Processing:** Stores JSON `paper_score`, `total_marks`, `result_status` (`PASS`/`FAIL`/`ABSENT`), `reappear_flag`, `reappear_count`, and `fee_paid_by` (`HQ` on `PASS`, `MOBILIZER` on `FAIL`/`ABSENT`).

### 5.3 M5 — Payment Voucher Calculation Rules (Annexure III)
- `duration > 300` hrs → Reg Fee = `₹200.00`, Exam Fee = `₹1,300.00`
- `duration <= 300` hrs → Reg Fee = `₹100.00`, Exam Fee = `₹800.00`
- NIELIT HQ Rate: `₹52.50 / hr` (paid once in total: 100% 1st `PASS`, 30% 1st `FAIL`/`ABSENT`, 70% Reappear `PASS`, `₹0` Reappear `FAIL`/`ABSENT`). Reg Fee is one-time (`attempt_no = 1` only). Exam Fee from HQ only on `PASS`.
- Mobilizer Rate: `₹20.00 / hr` on `PASS` (any attempt), `₹0` course claim and `−Exam_Fee` deduction on `FAIL`/`ABSENT` (any attempt).
- Lifecycle: `DRAFT` → `APPROVED` → `SUBMITTED` (locked once `APPROVED`).

### 5.4 M6 — Dashboard & Reporting
- 6 monthly KPI tiles (NIELIT HQ Claim hidden from `MOBILIZER`) + 10 standardized reports (Monthly, Calendar Year, Financial Year `Apr–Mar`, 24-District Bar Chart, Mobilizer Comparative Line Chart) via Chart.js, PhpSpreadsheet, and Dompdf.
