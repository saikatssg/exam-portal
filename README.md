# NIELIT Kolkata Student Exam Portal

**West Bengal District Operations** — A server-rendered PHP 8.1+ & MariaDB operational portal for managing NSQF batch codes, candidate Excel registrations, biometric verification, exam admissions, result processing, Annexure III dual payment vouchers, and KPI reporting across NIELIT Kolkata and partner mobilizers.

---

## Tech Stack

- **Backend:** PHP 8.1+ / 8.2+ modular services (`php/`) using **100% PDO prepared statements** (`PDO::ERRMODE_EXCEPTION`, `PDO::ATTR_EMULATE_PREPARES => false`)
- **Database:** MySQL / MariaDB (`exam_portal` database)
- **Frontend UI:** Bootstrap 5.3 CSS & JS, FontAwesome 6, Bootstrap Icons, custom Navy (`#0F2340`) & Teal (`#0A7EA4`) theme (`css/theme.css`)
- **Charts:** Chart.js (`js/dashboard.js`)
- **Excel (.xlsx):** `phpoffice/phpspreadsheet` (server-side import & export)
- **PDF Generation:** `dompdf/dompdf` (vouchers, batch slips, admit lists & reports)
- **Dependencies:** Managed via Composer into `others/vendor/` (`composer.json`)

---

## Database Architecture

### 1. Baseline Master & Auth Tables (`db/exam_portal.sql` — preserved untouched)
- `course_master` — NSQF IT & ELEC courses (`course_code`, `duration`, etc.)
- `district_master` — 24 West Bengal districts (`dist_code`, `district_name`)
- `mobilizer` & `mob_addr` — NIELIT Kolkata Admin (`01`) and partner mobilizers (`02` Moon Enterprise, `03` BG INFOTECH, `04` STEPWELL)
- `mobilizer_course_master` — Authorized course mappings per `mobcode`
- `userinfo` & `user_master` — Portal authentication and role codes (`01` Admin, `02` Institute/Mobilizer)

### 2. Operational & Dynamic Navigation Tables (`db/schema_extended.sql`)
- `batchcode_master` — Generated batch codes (`ACTIVE` / `CLOSED`)
- `students` — Dual keys (`reg_no`, `student_id`), AES-256-CBC encrypted `aadhaar_no`, HMAC-SHA256 `aadhaar_hash`, and `biometric_status`
- `examination` — Verified exam admit list (`EID-` + NIELIT `application_number`)
- `result` — Paper-wise JSON marks, `total_marks`, `result_status` (`PASS`/`FAIL`/`ABSENT`), `reappear_flag`, `reappear_count`, `fee_paid_by`
- `payments` & `payment_items` — Dual monthly NIELIT HQ & Mobilizer vouchers (`DRAFT` → `APPROVED` → `SUBMITTED`)
- `pageurl`, `pageaccess`, `status_master` — Role-scoped dynamic navigation matrix and status lookup codes

> All partner centers and admin identities are stored directly in `mobilizer` and `userinfo`/`user_master` — there is no separate `centers` or `users` table.

---

## Core Modules & Rules

- **Dynamic Session Navigation (`NavigationService.php`):**
  - **Guest (Public):** Sees `Home`, `About Us`, `Services`, `Contact Us`, plus the Login modal on `index.php`.
  - **Admin (`01`):** Full privilege across all `pageurl` items, grouped into component dropdowns (`Operations`, `Exam & Results`, `Finance & Reports`, `Administration`).
  - **Mobilizer (`02`):** Strictly scoped via `scopeMobilizerQuery()` (`mobcode`) and `pageaccess` (`Batches`, `Student Info`, `Results` by default).
- **M1 — Batch Code Generation:** `MobCode(2) + DistCode(2) + CourseCode(3) + MMYYYY(6) + "/" + SeqNo(2)` (e.g. `0401018112026/01`)
- **M2 — Student Registration & Biometric Verify:** 15-column `.xlsx` upload with preview validation, AES-256-CBC Aadhaar encryption, and manual Admin verification toggle (`PENDING` / `VERIFIED` / `REJECTED`)
- **M3 — Examination & Reappear:** Only `VERIFIED` students receive `EID-` exam IDs and enter `examination`
- **M4 — Result Processing:** Transactional `.xlsx` upload updating reappear counts and `fee_paid_by` (`HQ` on `PASS`, `MOBILIZER` on `FAIL`/`ABSENT`)
- **M5 — Payment Voucher Engine (Annexure III):**
  - `duration > 300` hrs → Reg Fee `₹200.00`, Exam Fee `₹1,300.00`; `duration <= 300` hrs → Reg Fee `₹100.00`, Exam Fee `₹800.00`
  - **NIELIT HQ (`₹52.50/hr`):** 100% 1st `PASS`, 30% 1st `FAIL`/`ABSENT`, 70% Reappear `PASS`, `₹0` Reappear `FAIL`/`ABSENT` (+ one-time Reg Fee on attempt 1, Exam Fee on `PASS` only)
  - **Mobilizer (`₹20.00/hr`):** Course fee on `PASS`, `₹0` course claim and `-Exam_Fee` deduction on `FAIL`/`ABSENT`
- **M6 — Dashboard & Reports:** 6 monthly KPI tiles (NIELIT HQ claim hidden from mobilizers), Chart.js District & Mobilizer analytics, and 10 Excel/PDF reports

---

## Setup Instructions

1. **Configure Environment:**
   Copy `.env.example` to `.env`, set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, and generate 64-hex keys for `AADHAAR_ENC_KEY` and `AADHAAR_HMAC_KEY`:
   ```powershell
   php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
   ```
2. **Install Composer Dependencies (into `others/vendor/`):**
   ```powershell
   composer install
   ```
3. **Import Database Schema:**
   Import `db/exam_portal.sql` first, then `db/schema_extended.sql` into your `exam_portal` MariaDB database (or log in as Admin on `web/admin/dashboard.php` and click **Delete Unused Tables & Sync Schema**).

---

## Project Task & Chat History

- [TASK_HISTORY.md](TASK_HISTORY.md) — Chronological summary of tasks and implementation decisions.
- [docs/chat_history/transcript.jsonl](docs/chat_history/transcript.jsonl) — Sanitized JSONL conversation transcript.
