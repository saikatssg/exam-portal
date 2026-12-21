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
- `students` — Primary key `reg_no`, AES-256-CBC encrypted `aadhaar_no`, HMAC-SHA256 `aadhaar_hash`, and `biometric_status`
- `examination` — Verified exam admit list (`EID-` + NIELIT `application_number`)
- `result` — `result_status` (`PASS`/`FAIL`/`ABSENT`), `reappear_flag`, `reappear_count`, `fee_paid_by` (keyed by `application_number` / `exam_id` / `reg_no`)
- `payments` & `payment_items` — Dual monthly NIELIT HQ & Mobilizer vouchers (`DRAFT` → `APPROVED` → `SUBMITTED`)
- `pageurl`, `pageaccess`, `status_master` — Role-scoped dynamic navigation matrix and status lookup codes

> All partner centers and admin identities are stored directly in `mobilizer` and `userinfo`/`user_master` — there is no separate `centers` or `users` table.

---

## Core Modules & Rules

- **Dynamic Session Navigation (`NavigationService.php`):**
  - **Guest (Public):** Sees `Home`, `About Us`, `Services`, `Contact Us`, plus the Login modal on `index.php`.
  - **Admin (`01`):** Full privilege across all `pageurl` items, grouped into component dropdowns (`Operations`, `Exam & Results`, `Finance & Reports`, `Administration`).
  - **Mobilizer (`02`):** Strictly scoped via `scopeMobilizerQuery()` (`mobcode`) and `pageaccess` (`Batches`, `Student Info`, `Results` by default).
- **M1 — Batch Code Generation:** `MobCode(2) + DistCode(2) + CourseCode(3) + MMYYYY(6) + SeqNo(2)` (e.g. `031800111202501`)
- **M2 — Student Registration & Biometric Verify:** 15-column `.xlsx` upload with preview validation, AES-256-CBC Aadhaar encryption, and manual Admin verification toggle (`PENDING` / `VERIFIED` / `REJECTED`)
- **M3 — Examination & Reappear:** Only `VERIFIED` students receive `EID-` exam IDs and enter `examination`
- **M4 — Result Processing:** Transactional `.xlsx` upload updating reappear counts and `fee_paid_by` (`HQ` on `PASS`, `MOBILIZER` on `FAIL`/`ABSENT`)
- **M5 — Payment Voucher Engine (Annexure III):**
  - `duration > 300` hrs → Reg Fee `₹200.00`, Exam Fee `₹1,300.00`; `duration <= 300` hrs → Reg Fee `₹100.00`, Exam Fee `₹800.00`
  - **NIELIT HQ (`₹52.50/hr`):** 100% 1st `PASS`, 30% 1st `FAIL`/`ABSENT`, 70% Reappear `PASS`, `₹0` Reappear `FAIL`/`ABSENT` (+ one-time Reg Fee on attempt 1, Exam Fee on `PASS` only)
  - **Mobilizer (`₹20.00/hr`):** Course fee on `PASS`, `₹0` course claim and `-Exam_Fee` deduction on `FAIL`/`ABSENT`
- **M6 — Dashboard & Reports:** 6 monthly KPI tiles (NIELIT HQ claim hidden from mobilizers), Chart.js District & Mobilizer analytics, and 10 Excel/PDF reports

---

## Data Flow Diagrams (DFD)

### Level 0 — Context Diagram

```mermaid
flowchart LR
    Admin["NIELIT Kolkata Admin (01)"]
    Mob["Partner Mobilizer (02-04)"]
    Ext["External NIELIT Exam Portal"]
    Portal(["NIELIT Kolkata Student Exam Portal"])
    DB[("MariaDB exam_portal (16 Tables)")]

    Admin -->|"Masters, Batch Setup, Student/Result .xlsx, Biometric Toggle, Voucher Approval"| Portal
    Portal -->|"KPI Dashboard, PDF Vouchers, Admit Lists, 10 Excel/PDF Reports"| Admin
    Mob -->|"Login Credentials & Batch Filters"| Portal
    Portal -->|"Scoped Batches, Student Info & Exam Results"| Mob
    Portal -->|"VERIFIED Candidate Admit Lists (.xlsx / .pdf)"| Ext
    Ext -->|"Application Numbers & Exam Result Datasets (.xlsx)"| Portal
    Portal <-->|"PDO Prepared Statements & Transactions"| DB
```

### Level 1 — End-to-End Module & RBAC Data Flow (M1–M6)

```mermaid
flowchart TD
    User["Authenticated User / Guest"] -->|"Credentials & Session"| P0["0.0 Auth & Dynamic Navigation (userinfo / pageurl / pageaccess)"]
    P0 -->|"Scoped Menu & Role Check"| P1["1.0 Batch Code Generation (BatchService)"]
    P0 -->|"Scoped Student View"| P2["2.0 Student Import & Biometric Verify (StudentImportService / BiometricService)"]
    P0 -->|"Results & Dashboard"| P6["6.0 Dashboard KPIs & 10 Reports (ReportService)"]

    DS_M[("exam_portal.sql Masters: mobilizer, course_master, district_master, mobilizer_course_master")] -->|"Active Mobilizer & Authorized Course"| P1
    P1 -->|"INSERT batch_code (ACTIVE)"| DS_B[("batchcode_master")]

    DS_B -->|"Active batch_code"| P2
    P2 -->|"15-Col .xlsx + AES-256 Aadhaar + Toggle"| DS_S[("students")]

    DS_S -->|"WHERE biometric_status = VERIFIED"| P3["3.0 Exam Admit & EID- Generation (ExamService)"]
    P3 -->|"INSERT EID- + application_number"| DS_E[("examination")]

    DS_E -->|"exam_id & application_number"| P4["4.0 Result Processing & Reappear (ResultService)"]
    P4 -->|"PASS/FAIL/ABSENT, reappear_count, fee_paid_by"| DS_R[("result")]
    DS_R -->|"Failed Candidates (attempt + 1)"| P3

    DS_R -->|"Result Items & Attempts"| P5["5.0 Dual Payment Voucher Engine (PaymentService)"]
    DS_M -->|"Course duration (<=300h vs >300h)"| P5
    P5 -->|"Atomic HQ (52.50/hr) & Mobilizer (20/hr - Deductions)"| DS_P[("payments & payment_items")]

    DS_S --> P6
    DS_E --> P6
    DS_R --> P6
    DS_P --> P6
    P6 -->|"Dompdf PDF / PhpSpreadsheet .xlsx / Chart.js"| Out["Reports & Branded Vouchers"]
```

---

## Entity-Relationship Diagram (ERD)

```mermaid
erDiagram
    district_master ||--o{ mob_addr : "has district"
    mob_addr ||--o{ mobilizer : "address for"
    mobilizer ||--o{ mobilizer_course_master : "authorized for"
    course_master ||--o{ mobilizer_course_master : "mapped to"

    user_master ||--o{ userinfo : "defines role"
    mobilizer ||--o{ userinfo : "links mobcode"
    user_master ||--o{ pageaccess : "role access"
    pageurl ||--o{ pageaccess : "grants page"

    mobilizer ||--o{ batchcode_master : "runs batch"
    district_master ||--o{ batchcode_master : "in district"
    course_master ||--o{ batchcode_master : "teaches course"

    batchcode_master ||--o{ students : "enrolls"
    batchcode_master ||--o{ examination : "conducts"
    students ||--o{ examination : "admitted via reg_no"
    students ||--o{ examination_history : "traces attempts"
    batchcode_master ||--o{ examination_history : "archives batch"
    students ||--o{ result : "scores for"
    examination ||--o| result : "evaluates"

    batchcode_master ||--o{ payments : "billed under"
    payments ||--o{ payment_items : "contains lines"
    result ||--o{ payment_items : "settles item"
    students ||--o{ payment_items : "tracks reg_no"

    district_master {
        varchar dist_code
        varchar district_name
        int status
    }
    course_master {
        varchar course_code
        varchar course_domain
        varchar course_name
        varchar course_type
        int duration
        int is_active
    }
    mob_addr {
        int adr_id PK
        varchar address_line1
        varchar city
        varchar po
        varchar ps
        varchar dist_code FK
        varchar pincode
    }
    mobilizer {
        varchar mobcode
        varchar pro_name
        varchar orgname
        varchar email
        int adr_id FK
        int is_active
    }
    mobilizer_course_master {
        varchar mobcode
        varchar course_code
        int status
    }
    user_master {
        varchar usercode
        varchar usertype
        int userstatus
    }
    userinfo {
        varchar username
        varchar name
        varchar mobcode
        varchar password
        varchar usercode
    }
    pageurl {
        varchar pgid PK
        varchar page_name
        varchar page_icon
        varchar page_url
        varchar user_access_type
    }
    pageaccess {
        varchar pgid PK,FK
        varchar usercode PK
    }
    status_master {
        int status_id PK
        varchar status_abr
        varchar status_dts
    }
    batchcode_master {
        varchar batch_code PK
        varchar mobcode
        varchar dist_code
        varchar course_code
        date batch_month
        date start_date
        date end_date
        enum status
    }
    students {
        varchar reg_no PK
        varchar batch_code FK
        varchar first_name
        varchar last_name
        varchar father_name
        varchar mother_name
        date dob
        varchar email
        varchar district_name
        varchar aadhaar_no
        char aadhaar_hash
        enum biometric_status
    }
    examination {
        varchar exam_id PK
        varchar reg_no FK
        varchar application_number UK
        varchar admit_card_no
        varchar batch_code FK
        tinyint attempt_no
        enum exam_status
    }
    examination_history {
        int history_id PK
        varchar exam_id
        varchar reg_no FK
        varchar batch_code FK
        tinyint attempt_no
        varchar application_number
        varchar admit_card_no
        enum exam_status
        enum result_status
    }
    result {
        int result_id PK
        varchar reg_no FK
        varchar application_number FK
        varchar exam_id UK,FK
        enum result_status
        tinyint attempt_no
        tinyint reappear_flag
        int reappear_count
        enum fee_paid_by
    }
    payments {
        int payment_id PK
        varchar payment_code UK
        varchar batch_code FK
        varchar mobcode
        enum voucher_type
        date voucher_month
        decimal net_claimable
        enum status
    }
    payment_items {
        int item_id PK
        int payment_id FK
        int result_id FK
        varchar reg_no FK
        enum result_status
        decimal course_fee
        decimal reg_fee
        decimal exam_fee
        decimal exam_deduction
        decimal net_amount
    }
```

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
