# NIELIT Kolkata Student Exam Portal — Comprehensive Project Documentation

**Project Name:** NIELIT Kolkata Student Exam Portal (`West Bengal District Operations`)  
**Version:** 2.0 (PHP 8.1+ / MariaDB Operational Release)  
**Target Organization:** National Institute of Electronics & Information Technology (NIELIT), Kolkata  
**Operational Partners (`mobilizer`):** Moon Enterprise (`02`), BG INFOTECH (`03`), STEPWELL (`04`) across 24 West Bengal Districts

---

## Table of Contents
1. [Introduction](#1-introduction)
2. [Problem Statement](#2-problem-statement)
3. [Project Scope](#3-project-scope)
4. [Project Proposal Report](#4-project-proposal-report)
5. [Project Initialization](#5-project-initialization)
6. [System Analysis (Feasibility & Cost-Benefit Study)](#6-system-analysis-feasibility--cost-benefit-study)
7. [Project Flow Management](#7-project-flow-management)
8. [Project Resource Requirement](#8-project-resource-requirement)
9. [SDLC Flow](#9-sdlc-flow)
10. [Project Software Tools](#10-project-software-tools)
11. [System Requirement](#11-system-requirement)
12. [DFD Model (Level 0, 1, 2, 3) & BNF Specification](#12-dfd-model-level-0-1-2-3--bnf-specification)
13. [Database Design & Model (All Tables & Purpose)](#13-database-design--model-all-tables--purpose)
14. [ERD Model](#14-erd-model)
15. [Project Flow](#15-project-flow)
16. [System Flow Process with Implementation](#16-system-flow-process-with-implementation)
17. [Case Study, Validation & Security Analysis](#17-case-study-validation--security-analysis)
18. [Project Maintenance & Step-by-Step System Operation Manual](#18-project-maintenance--step-by-step-system-operation-manual)

---

## 1. Introduction

The **NIELIT Kolkata Student Exam Portal** is a centralized, server-rendered web application built to manage NSQF-aligned skill training, examination administration, result accounting, and dual-party financial settlement across West Bengal districts under NIELIT Kolkata.

In this ecosystem, **NIELIT Kolkata (`mobcode = '01'`, Role: `ADMIN`)** coordinates with authorized Training/Mobilization Partners (**`02` Moon Enterprise**, **`03` BG INFOTECH**, **`04` STEPWELL**, Role: `MOBILIZER`). Every batch runs through six structured operational modules (**M1–M6**):
- **M1:** Canonical Batch Code Generation (`batchcode_master`)
- **M2:** Bulk Candidate Excel Registration Import & Manual Biometric Verification (`students`)
- **M3:** Exam Eligibility Filtering, `EID-` Generation, NIELIT Application Number Mapping, Reappear Attempt Archiving, and Admit Card Processing (`examination`, `examination_history`)
- **M4:** Result Excel Upload, Direct Reappear Result Entry, Fee-Responsibility Tagging (`HQ` vs `MOBILIZER`), and Summary Registers (`result`)
- **M5:** Annexure III Dual Payment Voucher Generation (NIELIT HQ claim vs Mobilizer payout minus exam deductions) with Branded Dompdf Vouchers (`payments`, `payment_items`)
- **M6:** Interactive Dashboards (Monthly, Quarterly, Half-Yearly, Financial Year, All-Time, Batch & Course filters) and 10+ standardized Excel/PDF Reports.

---

## 2. Problem Statement

Prior to this portal, district-level examination and reimbursement workflows relied on disconnected spreadsheets and manual cross-verification, causing five major operational bottlenecks:
1. **Unstandardized Identifier Generation:** Manually typing batch codes, student registration numbers, and exam IDs caused collisions across mobilizers, districts, courses, and months.
2. **Aadhaar Privacy & Duplicate Enrollment Risks:** Storing plaintext 12-digit Aadhaar numbers in spreadsheets violated data-protection standards, while manual checks failed to stop duplicate candidate entries in a batch.
3. **Uncontrolled Exam Admissions & Reappear Tracking:** Candidates failing biometric verification could accidentally enter examination lists, and repeat attempts lacked structured history linking prior attempts, application numbers, and admit card numbers.
4. **Complex Error-Prone Annexure III Billing:** Calculating split HQ course installments (`100%` first pass, `30%` first fail/absent, `70%` reappear pass, `₹0` reappear fail/absent), one-time registration fees, duration-tier thresholds (`<=300h` vs `>300h`), and mobilizer exam fee deductions manually led to billing disputes.
5. **No Role-Isolated Partner Visibility:** Mobilizers lacked a self-service portal filtered strictly to their own batches, results, and deduction ledgers without exposing NIELIT HQ internal financial claims or rival partners' data.

---

## 3. Project Scope

### 3.1 In-Scope Capabilities
- **Master Authorization Control:** Enable/disable partner mobilizers, bind authorized NSQF courses per mobilizer (`mobilizer_course_master`), and dynamically control menu visibility (`pageurl` + `pageaccess`).
- **Batch & Candidate Lifecycle (M1–M4):** Full support for 24 West Bengal districts (`district_master`), AES-256-CBC Aadhaar encryption with HMAC-SHA256 blind indexing, biometric verification gates, pre-export exam verification, reappear history archival, and result validation.
- **Financial Settlement Engine (M5):** Atomic generation of paired `NIELIT` and `MOBILIZER` monthly vouchers with locked `DRAFT -> APPROVED -> SUBMITTED` lifecycle states and Dompdf invoices.
- **Analytics & MIS (M6):** Monthly/Quarterly/Half-Yearly/FY (`Apr–Mar`) KPI dashboards, Chart.js district and mobilizer charts, and PhpSpreadsheet/Dompdf exports.

### 3.2 Out-of-Scope Boundaries
- Direct live API integration with the national NIELIT portal (handled cleanly via standardized `.xlsx` import/export templates).
- Online payment gateway execution (portal generates audited claim vouchers and PDF bills for official disbursement).
- Standalone `centers` or `certificates` sub-systems (partner entities are governed strictly through `mobilizer`, and evaluation focuses on batch/exam/result/payment settlement).

---

## 4. Project Proposal Report

| Parameter | Proposal Summary |
| :--- | :--- |
| **Title** | NIELIT Kolkata Student Exam Portal (West Bengal District Operations) |
| **Architecture** | Modular PHP 8.1+ MVC-lite Services + PDO Prepared Statements + Server-Rendered Bootstrap 5.3 UI |
| **Target Users** | NIELIT Kolkata Examination & Finance Admin (`ADMIN`) and Enrolled Partner Mobilizers (`02`, `03`, `04`) |
| **Key Deliverables** | 1. Normalized InnoDB Schema (`db/schema_extended.sql`) preserving baseline masters (`db/exam_portal.sql`)<br>2. Six Integrated Modules (M1–M6) + Dynamic Session Navigation<br>3. Server-side Excel (`PhpSpreadsheet`) & Branded PDF (`Dompdf`) Engine<br>4. Encrypted Aadhaar Storage & Role-Scoped Dashboards |
| **Success Metrics** | Zero duplicate Aadhaar registrations per batch; 100% restriction of unverified biometrics from exams; automated exact paisa-level Annexure III voucher computation; sub-second dashboard filtering |

---

## 5. Project Initialization

Initialization establishes the environment, third-party dependencies, security configuration, and database baseline cleanly outside web-exposed static paths:

1. **Workspace Layout Setup:** Code is partitioned into `php/` (backend services, helpers, auth/RBAC middleware), `web/` (Bootstrap 5.3 views for `admin/`, `mobilizer/`, `partials/`, and role wrappers), `db/` (SQL baseline and extended DDL), `css/`, `js/`, `fonts/`, `images/`, `media/`, `uploads/`, and `others/`.
2. **Dependency Packaging (`composer.json`):** Third-party packages (`phpoffice/phpspreadsheet ^2.1`, `dompdf/dompdf ^3.0`) are installed via Composer into `others/vendor/` (`config.vendor-dir = "others/vendor"`), keeping the root directory clean and excluded from Git via `.gitignore`.
3. **Environment & Secrets (`.env`):** Database credentials (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`), session timeouts (`SESSION_LIFETIME=3600`, `SESSION_IDLE_TIMEOUT=1800`), and 64-hex cryptographic keys (`AADHAAR_ENC_KEY`, `AADHAAR_HMAC_KEY`) are loaded via `php/config.php` (`load_env()`), protected against HTTP access by `.htaccess`.
4. **Database Initialization:**
   - Import baseline master records from `db/exam_portal.sql` (`course_master`, `district_master`, `mobilizer`, `mob_addr`, `mobilizer_course_master`, `userinfo`, `user_master`).
   - Import `db/schema_extended.sql` to create operational tables (`batchcode_master`, `students`, `examination`, `examination_history`, `result`, `payments`, `payment_items`, `pageurl`, `status_master`, `pageaccess`) and purge deprecated entities (`05`, `06`, legacy `centers`/`users`/`batches`/`certificates`).

---

## 6. System Analysis (Feasibility & Cost-Benefit Study)

### 6.1 Technical Feasibility
- **Proven Open-Source Stack:** Runs natively on standard XAMPP / LAMP / WAMP stacks (Apache + PHP 8.1+ + MariaDB 10.4+) with zero proprietary licensing.
- **Built-in Cryptographic & DB Primitives:** PHP `ext-openssl` (`AES-256-CBC`), `hash_hmac` (`SHA-256`), and `PDO` (`PDO::ATTR_EMULATE_PREPARES => false`) deliver enterprise-grade security without external cloud KMS dependencies.
- **Library Maturity:** `PhpSpreadsheet ^2.1` and `Dompdf ^3.0` reliably process multi-column Excel datasets and pixel-accurate PDF vouchers server-side.

### 6.2 Operational Feasibility
- Matches exact NIELIT Kolkata terminology (`reg_no`, `nielit_reg_no`, `EOIT...` application numbers, `EID-` IDs) and partner workflows (`Moon Enterprise`, `BG INFOTECH`, `STEPWELL`).
- Dynamic menus (`pageurl` + `pageaccess`) adapt automatically per user role, requiring minimal operator training.

### 6.3 Economic Feasibility & Cost-Benefit Analysis
- **Development & Infrastructure Cost:** Near-zero software cost (Open-source PHP, MariaDB, Bootstrap 5.3, Chart.js, Composer packages; runs on existing NIELIT Kolkata/XAMPP hardware).
- **Quantifiable Benefits:**
  - Eliminates spreadsheet billing errors in HQ `₹52.50/hr` (30%/70%/100% splits) and Mobilizer `₹20.00/hr - Exam Fee` deductions.
  - Cuts manual batch registration checking, EID assignment, and PDF voucher drafting from **days to minutes per batch**.
  - Prevents ineligible exam admissions (biometric `PENDING`/`REJECTED`) that would otherwise cause unrecoverable exam fee losses.

---

## 7. Project Flow Management

The portal enforces strict state gates across modules so downstream processes cannot execute on invalid upstream data:

```text
[Master Setup: Active Mobilizer + Authorized Course]
        │
        ▼ (M1: BatchService::createBatch)
[batchcode_master: status = 'ACTIVE']
        │
        ▼ (M2: StudentImportService + BiometricService)
[students: reg_status = 'REGISTERED', biometric_status = 'PENDING' -> 'VERIFIED']
        │
        ▼ (M3: ExamService::generateBatchExamIds -> Pre-Export Verify -> Import App No)
[examination: exam_status = 'VERIFIED', application_number != 'PENDING-*', attempt_no = 1]
        │
        ├──► (Admit Card Import) ──► [examination.admit_card_no + examination_history]
        │
        ▼ (M4: ResultService::commitResults / commitManualReappearResults)
[result: PASS (fee_paid_by='HQ')  OR  FAIL / ABSENT (fee_paid_by='MOBILIZER', reappear_flag=1)]
        │                                       │
        │                                       └──► [M3 Reappear Queue: attempt_no + 1, archive history]
        ▼ (M5: PaymentService::generateDualVouchers)
[payments & payment_items: status = 'DRAFT' -> 'APPROVED' (Locked) -> 'SUBMITTED']
        │
        ▼ (M6: ReportService)
[KPI Dashboard + Period/Batch/Course Breakdown + 10 Excel/PDF Reports]
```

---

## 8. Project Resource Requirement

| Resource Category | Requirement Details |
| :--- | :--- |
| **Administrative Personnel** | 1 NIELIT Kolkata Admin (`usercode = '01'`, `mobcode = '01'`) for master setup, batch creation, biometric verification, result upload, and voucher approval |
| **Partner Operators** | 3 Authorized Mobilizer Accounts (`02` Moon Enterprise, `03` BG INFOTECH, `04` STEPWELL) with read-only scoped access |
| **Data Inputs** | Validated `course_master` NSQF catalog, 24 WB `district_master` codes, 15-column student Excel registrations, NIELIT Exam Application Numbers, Admit Card Excel, and Exam Result Excel |
| **Security Assets** | Configured `.env` containing 256-bit `AADHAAR_ENC_KEY` and `AADHAAR_HMAC_KEY` |

---

## 9. SDLC Flow

The project followed an **Iterative Modular Waterfall SDLC**, allowing each module (M1–M6) to be designed against `db/exam_portal.sql`, implemented in isolated services, and verified against live MariaDB transactions before advancing:

```mermaid
flowchart LR
    P1["1. Requirements & SRS Analysis"] --> P2["2. Database Normalization & DDL"]
    P2 --> P3["3. Auth, RBAC & Crypto Core"]
    P3 --> P4["4. Module Builds (M1 -> M6)"]
    P4 --> P5["5. Live MariaDB & Transaction Testing"]
    P5 --> P6["6. Deployment & Maintenance"]
    P5 -.->|"Schema / Workflow Refinements"| P2
```

---

## 10. Project Software Tools

| Layer | Tool / Library | Purpose in Portal |
| :--- | :--- | :--- |
| **Web Server & Runtime** | Apache HTTP Server + **PHP 8.1+ / 8.2+** | Server-side execution & `.htaccess` security |
| **Database Engine** | **MySQL / MariaDB** (`InnoDB`, `utf8mb4`) | Relational storage & ACID transactions |
| **DB Access Layer** | **PHP PDO** (`ERRMODE_EXCEPTION`, native prepares) | Zero SQL-injection prepared queries |
| **UI Framework** | **Bootstrap 5.3** CSS & JS + custom `css/theme.css` | Navy (`#0F2340`) & Teal (`#0A7EA4`) responsive UI |
| **Iconography** | **Font Awesome Pro Light** (`fonts/css/all.css`) + Bootstrap Icons | Consistent `fa-light` icons with `0.5s` hover transitions |
| **Charts** | **Chart.js** (`js/dashboard.js`) | 24-District bar chart & Mobilizer comparative line chart |
| **Excel Engine** | **`phpoffice/phpspreadsheet` (`^2.1`)** | 15-column student import, exam/admit/result templates & report `.xlsx` |
| **PDF Engine** | **`dompdf/dompdf` (`^3.0`)** | Branded NIELIT/Mobilizer payment vouchers, admit cards & summary PDFs |
| **Dependency Manager** | **Composer** | Installs packages cleanly into `others/vendor/` |

---

## 11. System Requirement

### 11.1 Server Requirements
- **OS:** Windows (XAMPP) or Linux (Apache/Nginx + PHP-FPM)
- **Processor & RAM:** Dual-Core 2.0 GHz+ CPU, minimum 4 GB RAM (8 GB recommended for large `.xlsx`/PDF batches)
- **PHP Version:** `>= 8.1` with required extensions enabled (`pdo`, `pdo_mysql`, `openssl`, `mbstring`, `zip`, `gd`, `fileinfo`)
- **Database:** MariaDB 10.4+ / MySQL 8.0+ (default local port `3307` in `.env`, configurable)

### 11.2 Client Requirements
- Modern desktop/tablet browser (Google Chrome, Microsoft Edge, Firefox) with JavaScript enabled for Chart.js dashboards and modal navigation.

---

## 12. DFD Model (Level 0, 1, 2, 3) & BNF Specification

### 12.1 Level 0 DFD — Context Diagram

```mermaid
flowchart LR
    Admin["NIELIT Kolkata Admin (01)"]
    Mob["Partner Mobilizer (02-04)"]
    Ext["External NIELIT Exam Portal"]
    Portal(["NIELIT Kolkata Student Exam Portal"])
    DB[("MariaDB exam_portal Database")]

    Admin -->|"Masters, Batches, Student/Result .xlsx, Bio Verify, Approve Vouchers"| Portal
    Portal -->|"Dashboards, PDF Vouchers, Admit Cards, 10 Reports"| Admin
    Mob -->|"Login Credentials, Period/Batch Filters"| Portal
    Portal -->|"Scoped Batches, Students, Results, Mobilizer Ledger"| Mob
    Portal -->|"Verified Candidate Sheets & Final Appeared Lists"| Ext
    Ext -->|"Application Numbers, Admit Card Nos & Result Sheets"| Portal
    Portal <-->|"PDO Prepared Queries & ACID Transactions"| DB
```

### 12.2 Level 1 DFD — Major System Processes (M1–M6)

```mermaid
flowchart TD
    User["Admin / Mobilizer / Guest"] -->|"Login & Session"| P0["0.0 Auth & Dynamic Menu (userinfo / pageurl / pageaccess)"]
    P0 --> P1["1.0 Batch Creation (BatchService)"]
    P0 --> P2["2.0 Student Registration & Biometric (StudentImportService / BiometricService)"]
    P0 --> P6["6.0 Dashboards & MIS Reports (ReportService)"]

    D_Master[("course_master, district_master, mobilizer, mobilizer_course_master")] --> P1
    P1 -->|"Generate batch_code"| D_Batch[("batchcode_master")]
    D_Batch --> P2
    P2 -->|"Assign reg_no + AES-256 Aadhaar"| D_Stu[("students")]

    D_Stu -->|"biometric_status = VERIFIED"| P3["3.0 Examination & Reappear (ExamService)"]
    P3 -->|"EID-, App No, Admit Card No"| D_Ex[("examination & examination_history")]

    D_Ex -->|"Verified Exam Rows"| P4["4.0 Result & Reappear Settlement (ResultService)"]
    P4 -->|"PASS/FAIL/ABSENT + fee_paid_by"| D_Res[("result")]
    D_Res -->|"FAIL/ABSENT Candidates"| P3

    D_Res --> P5["5.0 Dual Payment Voucher Engine (PaymentService)"]
    D_Master -->|"Course duration & fee rates"| P5
    P5 -->|"HQ & Mobilizer Vouchers"| D_Pay[("payments & payment_items")]

    D_Stu --> P6
    D_Ex --> P6
    D_Res --> P6
    D_Pay --> P6
```

### 12.3 Level 2 DFD — Examination & Reappear Sub-Process Breakdown (Process 3.0 & 4.0)

```mermaid
flowchart TD
    D_Stu[("students")] -->|"biometric_status = VERIFIED"| P31["3.1 Auto-Generate 1st Attempt EID-"]
    P31 -->|"INSERT PENDING-EID"| D_Ex[("examination")]
    D_Ex --> P32["3.2 Pre-Export Exam Status Toggle"]
    P32 -->|"Export Verified .xlsx"| Ext["NIELIT Portal"]
    Ext -->|"Upload Application Nos .xlsx"| P33["3.3 Parse & Import Application Numbers"]
    P33 -->|"UPDATE real application_number"| D_Ex
    D_Ex -->|"Original List (No Admit No)"| P34["3.4 Export Final List / Import Admit Card Nos"]
    P34 -->|"UPDATE admit_card_no & Sync History"| D_Hist[("examination_history")]

    D_Res[("result")] -->|"Latest Result = FAIL or ABSENT"| P35["3.5 Reappear Queue Selection (Individual / Bulk)"]
    P35 -->|"Archive Prior Attempt"| D_Hist
    P35 -->|"INSERT EID-...-A(n+1)"| D_Ex
    D_Ex -->|"Export Reappear .xlsx / Inline Save App No"| P33

    D_Ex -->|"attempt_no >= 1, real App No"| P41["4.1 Upload Result .xlsx OR Direct Reappear Entry"]
    P41 -->|"Commit in Transaction (HQ / MOBILIZER)"| D_Res
    P41 -->|"Sync result_status"| D_Hist
```

### 12.4 Level 3 DFD — Annexure III Payment Calculation (Process 5.0)

```mermaid
flowchart TD
    Batch[("batchcode_master + course_master.duration")] --> P51["5.1 Determine Fee Tier"]
    P51 -->|"duration > 300h"| T1["Reg = 200, Exam = 1300"]
    P51 -->|"duration <= 300h"| T2["Reg = 100, Exam = 800"]

    Res[("result (attempt_no, result_status)")] --> P52["5.2 Evaluate 4-Scenario Matrix"]
    T1 --> P52
    T2 --> P52

    P52 -->|"Attempt=1 & PASS"| S1["HQ: 100%*52.50*hrs + Reg + Exam | Mob: +20*hrs"]
    P52 -->|"Attempt=1 & FAIL/ABSENT"| S2["HQ: 30%*52.50*hrs + Reg + 0 | Mob: -Exam_Fee"]
    P52 -->|"Attempt>1 & PASS"| S3["HQ: 70%*52.50*hrs + 0 + Exam | Mob: +20*hrs"]
    P52 -->|"Attempt>1 & FAIL/ABSENT"| S4["HQ: 0.00 | Mob: -Exam_Fee"]

    S1 --> P53["5.3 Atomic Voucher Persist & PDF Render"]
    S2 --> P53
    S3 --> P53
    S4 --> P53
    P53 --> D_Pay[("payments & payment_items")]
    P53 --> PDF["Dompdf Branded Vouchers"]
```

### 12.5 BNF (Backus–Naur Form) Grammar for Canonical Formats & Rules

```bnf
<digit>          ::= "0" | "1" | "2" | "3" | "4" | "5" | "6" | "7" | "8" | "9"
<mobcode>        ::= <digit> <digit>                        ; e.g. "02", "03", "04"
<dist_code>      ::= <digit> <digit>                        ; "01" .. "24"
<course_code>    ::= <digit> <digit> <digit>                ; e.g. "001", "009"
<month_mm>       ::= "01" | "02" | "03" | "04" | "05" | "06"
                   | "07" | "08" | "09" | "10" | "11" | "12"
<year_yyyy>      ::= <digit> <digit> <digit> <digit>
<mmyyyy>         ::= <month_mm> <year_yyyy>                 ; e.g. "012027"
<seq2>           ::= <digit> <digit>                        ; "01" .. "99"
<seq3>           ::= <digit> <digit> <digit>                ; "001" .. "999"

<batch_code>     ::= <mobcode> <dist_code> <course_code> <mmyyyy> <seq2>
<reg_no>         ::= <batch_code> "/" <seq3>                ; Primary Key in students
<exam_id>        ::= "EID-" <batch_code> <seq3> [ "-A" <attempt_num> ]
<attempt_num>    ::= "2" | "3" | "4" | "5" | "6" | "7" | "8" | "9"
<actor_code>     ::= "01" | <mobcode>                       ; "01" Admin HQ, else Mobilizer
<payment_code>   ::= <batch_code> "/" <actor_code> "/" <seq3>

<aadhaar_plain>  ::= <digit>{12}
<aadhaar_cipher> ::= <base64_iv16_plus_aes256cbc_ciphertext>
<aadhaar_hash>   ::= <hex64_hmac_sha256>

<biometric_st>   ::= "PENDING" | "VERIFIED" | "REJECTED"
<exam_st>        ::= "PENDING" | "VERIFIED" | "REJECTED"
<result_st>      ::= "PASS" | "FAIL" | "ABSENT"
<fee_payer>      ::= "HQ" | "MOBILIZER"
<voucher_type>   ::= "NIELIT" | "MOBILIZER"
<voucher_st>     ::= "DRAFT" | "APPROVED" | "SUBMITTED"
```

---

## 13. Database Design & Model (All Tables & Purpose)

Database `exam_portal` uses `InnoDB` with `utf8mb4_general_ci`, preserving the **7 baseline master/auth tables** in `db/exam_portal.sql` unchanged and adding **10 normalized operational/navigation tables** in `db/schema_extended.sql` (total **17 tables**).

### Normalization Highlights
- **1NF:** Atomic `first_name` / `last_name`, atomic `father_name` / `mother_name`, normalized `payment_items` line records, zero multi-valued fields.
- **2NF & 3NF:** Removed redundant `student_id` (using `reg_no` as canonical Primary Key across `students`, `examination`, `examination_history`, `result`, and `payment_items`), removed unused `centers` and `certificates` tables, and eliminated `total_marks`/`paper_score`.

### 13.1 Baseline Master & Authentication Tables (`db/exam_portal.sql`)

| # | Table Name | Key Fields | Purpose |
| :--- | :--- | :--- | :--- |
| 1 | `course_master` | PK/Key: `course_code`, `course_domain`, `course_name`, `course_type`, `duration`, `theory`, `practical`, `abr`, `course_url`, `is_active` | Master catalog of NIELIT NSQF IT/Electronics courses and exact credit `duration` hours driving Annexure III fee thresholds (`<=300h` vs `>300h`). |
| 2 | `district_master` | `dist_code`, `district_name`, `status` | Master lookup of the 24 West Bengal districts (`01` Alipurduar to `24` etc.). |
| 3 | `mobilizer` | `mobcode`, `pro_name`, `orgname`, `phone1`, `phone2`, `email`, `adr_id`, `is_active` | Stores NIELIT Admin (`01`) and partner mobilizer entities (`02` Moon Enterprise, `03` BG INFOTECH, `04` STEPWELL). |
| 4 | `mob_addr` | `adr_id`, `address_line1`, `address_line2`, `city`, `po`, `ps`, `state`, `dist_code`, `pincode` | Stores physical address and assigned primary `dist_code` linked to `mobilizer.adr_id`. |
| 5 | `mobilizer_course_master` | `(mobcode, course_code)`, `status` | Authorization matrix specifying which NSQF courses each active mobilizer is licensed to run. |
| 6 | `userinfo` | `username`, `name`, `mobcode`, `password`, `usercode` | Portal authentication accounts linked to `mobilizer` (`mobcode`) and `user_master` (`usercode`). |
| 7 | `user_master` | `usercode`, `usertype`, `autoapr`, `userstatus` | Master user role definitions (`01` Admin, `02` Institute/Mobilizer, `03` Employee, `00` Public/All). |

### 13.2 Extended Operational & Dynamic Navigation Tables (`db/schema_extended.sql`)

| # | Table Name | Primary / Unique Keys & FKs | Purpose |
| :--- | :--- | :--- | :--- |
| 8 | `batchcode_master` | PK: `batch_code`<br>Indexes: `(mobcode, batch_month)`, `dist_code`, `course_code` | Stores M1 generated batch codes (`ACTIVE` / `CLOSED`), batch month, and start/end training dates. |
| 9 | `students` | PK: `reg_no`<br>UQ: `(batch_code, aadhaar_hash)`<br>FK: `batch_code -> batchcode_master` | Stores M2 registered students imported from 15-col Excel, AES-256-CBC encrypted `aadhaar_no`, HMAC `aadhaar_hash` for duplicate detection, and `biometric_status`. |
| 10 | `examination` | PK: `exam_id`<br>UQ: `application_number`<br>FK: `reg_no -> students`, `batch_code -> batchcode_master` | Tracks active M3 exam admissions (`EID-...` for Attempt #1, `EID-...-A2` for Reappear), pre-export `exam_status`, `application_number`, `roll_number`, and `admit_card_no`. |
| 11 | `examination_history` | PK: `history_id`<br>UQ: `(reg_no, attempt_no)`<br>FK: `reg_no -> students`, `batch_code -> batchcode_master` | Permanent attempt audit trail archiving previous application numbers, admit card numbers, and result outcomes whenever a student reappears or imports an admit card. |
| 12 | `result` | PK: `result_id`<br>UQ: `exam_id`<br>FK: `reg_no`, `application_number`, `exam_id` | Stores M4 evaluation outcome (`PASS`/`FAIL`/`ABSENT`), `attempt_no`, `reappear_flag`, cumulative `reappear_count`, and `fee_paid_by` (`HQ` / `MOBILIZER`). |
| 13 | `payments` | PK: `payment_id`<br>UQ: `payment_code`, `(batch_code, voucher_type, voucher_month)`<br>FK: `batch_code` | Header ledger for M5 dual monthly vouchers (`NIELIT` HQ & `MOBILIZER`), storing summary counts, fee totals, deductions, `net_claimable`, and approval status (`DRAFT`/`APPROVED`/`SUBMITTED`). |
| 14 | `payment_items` | PK: `item_id`<br>UQ: `(payment_id, result_id)`<br>FK: `payment_id` (CASCADE), `result_id`, `reg_no` | Student-attempt itemized financial breakdown backing every `payments` header voucher for transparent audit and PDF rendering. |
| 15 | `pageurl` | PK: `pgid` | Catalog of portal navigation pages (`Home`, `Batches`, `Student Info`, `Biometric`, `Examination`, `Result Upload`, `Results`, `Payments`, `Reports`, `Masters`, etc.) with `fa-light` icons. |
| 16 | `status_master` | PK: `status_id` | Standardized status abbreviation lookup (`NAPR`, `APR`, `ABS`, `PAP`, `PASD`, `COMP`, `PEN`, `FAIL`, `NOTV`, `REJT`, `EXPR`, `UPRG`). |
| 17 | `pageaccess` | PK: `(pgid, usercode)`<br>FK: `pgid -> pageurl` | RBAC page-access mapping controlling exactly which menu links appear for Guests (`00`) and each logged-in `usercode`. |

---

## 14. ERD Model

```mermaid
erDiagram
    district_master ||--o{ mob_addr : "district of"
    mob_addr ||--o{ mobilizer : "address for"
    mobilizer ||--o{ mobilizer_course_master : "licensed for"
    course_master ||--o{ mobilizer_course_master : "authorized course"

    user_master ||--o{ userinfo : "assigns role"
    mobilizer ||--o{ userinfo : "owns account"
    user_master ||--o{ pageaccess : "permits role"
    pageurl ||--o{ pageaccess : "mapped page"

    mobilizer ||--o{ batchcode_master : "conducts batch"
    district_master ||--o{ batchcode_master : "batch district"
    course_master ||--o{ batchcode_master : "batch course"

    batchcode_master ||--o{ students : "registers"
    batchcode_master ||--o{ examination : "schedules"
    students ||--o{ examination : "appears via reg_no"
    students ||--o{ examination_history : "archives attempt"
    batchcode_master ||--o{ examination_history : "batch archive"

    students ||--o{ result : "evaluated in"
    examination ||--o| result : "produces outcome"

    batchcode_master ||--o{ payments : "settles batch"
    payments ||--o{ payment_items : "contains items"
    result ||--o{ payment_items : "billed on"
    students ||--o{ payment_items : "candidate item"

    batchcode_master {
        varchar batch_code PK
        varchar mobcode
        varchar dist_code
        varchar course_code
        date batch_month
        enum status
    }
    students {
        varchar reg_no PK
        varchar batch_code FK
        varchar nielit_reg_no
        varchar first_name
        varchar last_name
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
        tinyint attempt_no
        varchar application_number
        varchar admit_card_no
        enum result_status
    }
    result {
        int result_id PK
        varchar reg_no FK
        varchar application_number FK
        varchar exam_id FK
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
        decimal course_fee
        decimal reg_fee
        decimal exam_fee
        decimal exam_deduction
        decimal net_amount
    }
```

---

## 15. Project Flow

```mermaid
flowchart TD
    Start(["User Visits index.php"]) --> GuestNav["Public Portal: Home, About Us, Services, Contact Us + Login Modal"]
    GuestNav --> Auth{"POST Login: userinfo + user_master"}
    Auth -->|"Failed"| Err["Flash Error & Return"]
    Auth -->|"ADMIN (01)"| AdminDash["Admin Dashboard (Full Menu)"]
    Auth -->|"MOBILIZER (02..04)"| MobDash["Mobilizer Dashboard (Scoped by mobcode)"]

    AdminDash --> M1["M1: Generate batch_code in batchcode_master"]
    M1 --> M2A["M2: Upload 15-Col Student .xlsx -> Preview -> Commit (reg_no PK + AES Aadhaar)"]
    M2A --> M2B["M2: Verify Candidate Biometrics (PENDING -> VERIFIED / REJECTED)"]
    M2B --> M3A["M3 Part 1: Auto-Generate EID- -> Toggle Status -> Export Candidate .xlsx"]
    M3A --> M3B["M3 Part 1: Preview & Import NIELIT Application Numbers -> Final Appeared List"]
    M3B --> M3C["M3 Part 3: Export Admit Template -> Import Admit Card Nos -> Stream Admit Card PDF"]
    M3B --> M4["M4: Upload Result .xlsx OR Direct Reappear Result Entry"]
    M4 -->|"PASS"| M5["M5: Generate Dual NIELIT HQ & Mobilizer Vouchers + PDFs"]
    M4 -->|"FAIL / ABSENT"| Reapp["M3 Part 2: Select Reappear -> Archive History -> Create EID-...-A2 -> Import New App No"]
    Reapp --> M4
    M5 --> M6["M6: Filter Dashboards (Month/Quarter/Half-Yr/FY/All) & Export 10 Reports"]
```

---

## 16. System Flow Process with Implementation

| Module | Backend Service (`php/`) | Authenticated UI Views (`web/`) | Key Implementation Logic |
| :--- | :--- | :--- | :--- |
| **Auth & Nav** | `php/auth/middleware.php`, `php/middleware/rbac.php`, `php/middleware/csrf.php`, `php/services/NavigationService.php` | `index.php`, `web/partials/layout_top.php`, `web/partials/layout_bottom.php` | Cookie-only strict session (`NIELIT_EXAM_SID`), 1800s idle timeout, CSRF verification, and `scopeMobilizerQuery()` SQL scoping. |
| **Masters** | `php/services/MasterService.php` | `web/admin/masters.php` | Mobilizer activation, `mobilizer_course_master` assignments, and `pageaccess` privilege updates. |
| **M1 · Batches** | `php/services/BatchService.php`, `php/helpers/format.php` | `web/admin/batches.php`, `web/mobilizer/batches.php` | Auto-resolves district from `mobilizer.adr_id -> mob_addr.dist_code`, validates course authorization, computes `SeqNo`, and saves `batchcode_master`. |
| **M2 · Students & Bio** | `php/services/StudentImportService.php`, `php/services/BiometricService.php`, `php/helpers/crypto.php` | `web/admin/student_import.php`, `web/admin/biometric_verify.php`, `web/mobilizer/students.php` | Validates 15 columns via `PhpSpreadsheet`, checks `(batch_code, aadhaar_hash)` uniqueness, encrypts Aadhaar (`AES-256-CBC`), assigns `reg_no`, and toggles biometrics. |
| **M3 · Examination** | `php/services/ExamService.php` | `web/admin/exam_admit.php` | 3-tab workspace: Part 1 (batch EID gen, pre-export verify, Excel App No preview/commit, Final Appeared export), Part 2 (eligible reappear auto-list, batch stats, candidate attempt drilldown, reappear exports `.xlsx`/PDF & App No import), Part 3 (Admit Card `.xlsx` import & Dompdf Admit Card PDF). |
| **M4 · Results** | `php/services/ResultService.php` | `web/admin/result_import.php`, `web/admin/results.php`, `web/mobilizer/results.php` | Evaluates `nielit_reg_no` + `application_number` Excel results AND provides direct Attempt #2+ Reappear Result Entry (`PASS`/`FAIL`/`ABSENT`), sets `fee_paid_by`, increments `reappear_count`, and syncs `examination_history`. |
| **M5 · Payments** | `php/services/PaymentService.php` | `web/admin/payments.php`, `web/mobilizer/payments.php` | Executes exact Annexure III 4-scenario calculations in a single transaction, creates `payments` + `payment_items`, enforces `DRAFT -> APPROVED -> SUBMITTED`, and exports `nielit_*.pdf` & `mobilizer_*.pdf`. |
| **M6 · Dashboard & MIS** | `php/services/ReportService.php`, `js/dashboard.js` | `web/admin/dashboard.php`, `web/mobilizer/dashboard.php`, `web/partials/dashboard_analytics.php`, `web/admin/reports.php`, `web/mobilizer/reports.php` | Shared analytics partial supporting Monthly, Quarterly (`Q1–Q4`), Half-Yearly (`H1–H2`), Financial Year (`Apr–Mar`), All Time, `batch_code`, and `course_code` filters, plus Chart.js charts and 10+ `.xlsx`/PDF exports. |

---

## 17. Case Study, Validation & Security Analysis

### 17.1 Worked Case Study (Live Batch `042200901202701`)
Consider Batch **`042200901202701`** run by **STEPWELL (`mobcode = '04'`)** in **South 24 Parganas (`dist_code = '22'`)** for course **`009` (*Computer Application Accounting and Publishing Assistant*, `duration = 390 hrs`)** in January 2027 (`012027`, Batch #`01`):
1. **Fee Tier Rule (`duration > 300 hrs`):** `Reg_Fee = ₹200.00`, `Exam_Fee = ₹1,300.00`.
2. **Base Rates:** HQ Course = `390 × ₹52.50 = ₹20,475.00`; Mobilizer Course = `390 × ₹20.00 = ₹7,800.00`.
3. **Batch Throughput (1st Attempt):**
   - **10** Students Imported (`042200901202701/001` .. `/010`), verified and admitted **9** (`EID-042200901202701001` .. `009`).
   - Results uploaded: **5 PASS**, **2 FAIL**, **2 ABSENT**.
4. **Annexure III Payment Breakdown (1st Attempt):**
   - **5 Passed Candidates (HQ):** `5 × (₹20,475.00 + ₹200.00 + ₹1,300.00) = ₹1,09,875.00`
   - **4 Failed/Absent Candidates (HQ @ 30% + Reg Fee, ₹0 Exam):** `4 × (₹6,142.50 + ₹200.00 + ₹0.00) = ₹25,370.00`
   - **Total NIELIT HQ Net Claim:** `₹1,09,875.00 + ₹25,370.00 = ₹1,35,245.00`
   - **Mobilizer Voucher (`STEPWELL 04`):** `5 × ₹7,800.00 (₹39,000.00 gross) − 4 × ₹1,300.00 (₹5,200.00 exam fee deduction) = ₹33,800.00`
5. **Reappear Settlement Simulation (Attempt #2):**
   - Suppose 1 of the 4 failed/absent candidates (`042200901202701/006`) is scheduled in Reappear (`EID-042200901202701006-A2`), receives a new Application No, and **PASSES** Attempt #2:
   - **NIELIT HQ adds:** Remaining `70% × ₹20,475.00 (₹14,332.50) + ₹0 Reg Fee + ₹1,300.00 Exam Fee = ₹15,632.50`
   - **Mobilizer adds:** `₹7,800.00` (`₹0` deduction).

### 17.2 Validation Controls
- **File Uploads (`stage_xlsx_upload` / `readUploadedXlsxRows`):** Enforces `.xlsx` extension, `finfo` MIME validation, max `10 MB` cap, randomized temporary filename in `uploads/`, and mandatory `unlink()` in `finally` blocks.
- **Excel Row Validation:** Preview stage highlights invalid dates, missing mandatory columns, duplicate Aadhaar hashes (`table-danger`), mismatched names, or missing `nielit_reg_no` before any SQL `INSERT` executes.
- **State Locks:** Approved/submitted payment vouchers reject edits (`DRAFT` only regenerates); batches with 0 pending verified results lock Excel re-import unless reappear rows with real application numbers exist.

### 17.3 Security Analysis
- **SQL Injection Defense:** Every query runs through PDO prepared statements with `PDO::ATTR_EMULATE_PREPARES => false`, `PDO::ERRMODE_EXCEPTION`, and unique named parameters.
- **Cryptographic Aadhaar Protection:** 12-digit numbers are encrypted with **AES-256-CBC** using a fresh `random_bytes(16)` IV per row, paired with a keyed **HMAC-SHA256** blind index (`aadhaar_hash`) so uniqueness is enforced without storing or querying plaintext. UI and PDFs display masked values (`XXXX-XXXX-1234`).
- **Session & CSRF Hardening:** Login regenerates session ID (`session_regenerate_id(true)`), enforces `httponly`, `samesite='Lax'`, `use_strict_mode=1`, 30-min idle expiry (`1800s`), and validates `$_SESSION['_csrf_token']` via `hash_equals()` on all `POST` requests.
- **Server Hardening:** Root `.htaccess` blocks HTTP access to `.env` and `composer.*`, and `uploads/.htaccess` prevents PHP execution in upload folders.

---

## 18. Project Maintenance & Step-by-Step System Operation Manual

### 18.1 System Maintenance & Hygiene Checklist
1. **Backups:** Schedule daily `mysqldump` exports of `exam_portal` (preserving `db/exam_portal.sql` + operational tables) and safely back up `.env` (losing `AADHAAR_ENC_KEY` renders encrypted Aadhaar values unrecoverable).
2. **Schema Sync Inspection:** On login, `web/admin/dashboard.php` automatically verifies table presence (`examination_history`, `batchcode_master`, `students` columns, `payment_items` FK) and flags pending `schema_extended.sql` migrations.
3. **Upload Directory Audit:** Confirm `uploads/` stays clean (temporary `.xlsx` files are auto-deleted after parsing; verify `uploads/.htaccess` stays intact).
4. **Master Maintenance:** Update `mobilizer_course_master` whenever a partner mobilizer gains or loses course authorization, and manage `pageaccess` in `web/admin/masters.php`.

---

### 18.2 Step-by-Step Operation Manual (NIELIT Kolkata Admin)

1. **Step 1 — Login (`index.php`):**
   - Click **Login** in the top navigation bar, enter Admin credentials (`usercode = '01'`), and submit. You are redirected to `web/admin/dashboard.php`.
2. **Step 2 — Verify Masters (`web/admin/masters.php`):**
   - Ensure target Mobilizer (`02`/`03`/`04`) is active (`is_active = 1`), verify their authorized courses in `mobilizer_course_master`, and review menu roles if needed.
3. **Step 3 — M1 Batch Creation (`web/admin/batches.php`):**
   - Select **Mobilizer → District** (auto-populated from mobilizer address) **→ Course → Course Month (`MMYYYY`) → Start Date → End Date**.
   - Click **Generate Batch Code** to create `batch_code` (`ACTIVE`).
4. **Step 4 — M2 Student Import & Biometric Verify:**
   - Open `web/admin/student_import.php`, pick the `ACTIVE` batch, upload the 15-column student registration `.xlsx`, inspect the green/red preview table, and click **Confirm & Commit**.
   - Open `web/admin/biometric_verify.php`, select the batch, tick/toggle verified candidates from `PENDING` to `VERIFIED` (or `REJECTED`), and save.
5. **Step 5 — M3 Examination & Reappear (`web/admin/exam_admit.php`):**
   - **Part 1 (Current Candidates):** Select the batch, click **Generate Exam IDs for All Verified Candidates**, toggle absent/unverified candidates if needed, click **Export Verified Candidate List `.xlsx`**, enter NIELIT Exam Application Numbers in Excel, and upload via **Preview Excel → Confirm & Import**. Export the **Final Appeared List** (`.xlsx` / PDF).
   - **Part 3 (Admit Cards):** Switch to **Part 3 · Admit Card Generation**, export the **Admit Card Template `.xlsx`**, fill `admit_card_no` / `roll_number`, import it, and download individual **Admit Card PDFs** or the full register.
   - **Part 2 (Reappear Flow):** Switch to **Part 2 · Reappear & Attempt History**:
     - Select FAIL/ABSENT candidates via **Reappear Selected Checkboxes** or individual **Reappear** buttons (archives prior attempt to `examination_history` and generates `EID-...-A2`).
     - Click **View Attempts** on any candidate to review full attempt history.
     - Export eligible or active reappear lists (**Export Eligible / Reappear List `.xlsx` / PDF**), and either enter each candidate's new NIELIT Application No inline (**Save**) or bulk-import via **Preview Excel / Import App Nos**.
6. **Step 6 — M4 Result Processing (`web/admin/result_import.php` & `web/admin/results.php`):**
   - Open `web/admin/result_import.php` and select the batch.
   - Click **Download Result Template `.xlsx`**, fill `PASS`/`FAIL`/`ABSENT` (keeping `nielit_reg_no` and `application_number` intact), upload, verify preview rows, and click **Commit Results**.
   - For Reappear candidates whose new App Nos are imported, either upload the **Pending / Reappear Result Template `.xlsx`** or use the **Reappear Result Entry (`Pending Attempt #2+`)** card (`PASS`/`FAIL`/`ABSENT` → **Save Selected Reappear Result(s)**).
   - Open `web/admin/results.php` to inspect Batch, Course, Mobilizer, District, and **Reappear Results** tabs or export summaries.
7. **Step 7 — M5 Dual Payment Vouchers (`web/admin/payments.php`):**
   - Select **Batch Code** and **Voucher Month (`YYYY-MM`)** and click **Generate Dual Vouchers (HQ & Mobilizer)**.
   - Review candidate-level breakdowns (`NIELIT Regn No`, `Exam Application No`, HQ course/reg/exam fees vs Mobilizer claims/deductions).
   - Transition voucher status `DRAFT -> APPROVED -> SUBMITTED`, and download branded PDFs (`nielit_<batch>_<Mon_YYYY>.pdf` & `mobilizer_<batch>_<Mon_YYYY>.pdf`).
8. **Step 8 — M6 Dashboard & Reports (`web/admin/dashboard.php` & `web/admin/reports.php`):**
   - Filter dashboard KPIs and batch/course tables by **Monthly**, **Quarterly (`Q1–Q4`)**, **Half-Yearly (`H1–H2`)**, **Financial Year (`Apr–Mar`)**, **All Time**, **Batch Code**, or **Course Code**, and export any of the standardized reports to `.xlsx` or PDF.

### 18.3 Operation Summary (Partner Mobilizers `02`–`04`)
1. Sign in at `index.php` using partner credentials (`usercode = '02'`).
2. Review scoped KPI metrics (**Registered**, **Appeared**, **Passed**, **Failed**, **Absent**, **Reappear**, and **Your Net Mobilizer Payout** — HQ financials remain hidden) on `web/mobilizer/dashboard.php`.
3. Inspect batch lists (`web/mobilizer/batches.php`), registered student & biometric status (`web/mobilizer/students.php`), exam results (`web/mobilizer/results.php`), monthly vouchers & reappear deduction ledger (`web/mobilizer/payments.php`), and partner reports (`web/mobilizer/reports.php`).
