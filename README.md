# ☀️ ANANEO Solar Hub

> **Enterprise Operations, Engineering & Dual-Rate Payroll Platform for Solar EPCs**  
> *Engineered for Philippine Solar Photovoltaic (PV) Contractors, Field Technicians, and Operations Teams.*

---

## 📋 Table of Contents
- [Overview](#-overview)
- [System Architecture & Portals](#-system-architecture--portals)
- [Core Feature Modules](#-core-feature-modules)
  - [1. Sales, Sizing & SolarFlow CRM](#1-sales-sizing--solarflow-crm)
  - [2. Operations, Field Evidence & EPC Projects](#2-operations-field-evidence--epc-projects)
  - [3. Supply Chain, Inventory & Equipment Tracking](#3-supply-chain-inventory--equipment-tracking)
  - [4. Periodic Maintenance & After-Sales (O&M)](#4-periodic-maintenance--after-sales-om)
  - [5. BIR-Compliant Billing, Invoicing & Bookkeeping](#5-bir-compliant-billing-invoicing--bookkeeping)
  - [6. Field Attendance & Dual-Rate Weekly Payroll](#6-field-attendance--dual-rate-weekly-payroll)
- [Solar Engineering Formulas & Calculation Engine](#-solar-engineering-formulas--calculation-engine)
- [Payroll Rules & Wage Policy](#-payroll-rules--wage-policy)
- [Technology Stack](#-technology-stack)
- [Database & Self-Healing Migration Engine](#-database--self-healing-migration-engine)
- [Installation & Local Setup Guide](#-installation--local-setup-guide)
- [Project Directory Structure](#-project-directory-structure)
- [Security & Best Practices](#-security--best-practices)
- [License & Credits](#-license--credits)

---

## 🌟 Overview

**ANANEO Solar Hub** is an end-to-end Enterprise Resource Planning (ERP), Customer Relationship Management (CRM), Field Engineering, and Payroll platform purpose-built for solar engineering, procurement, and construction (EPC) companies in the Philippines.

It bridges the entire lifecycle of a solar installation:
1. **From Prospect to Contract:** Lead capture, site survey analysis, automated solar sizing, Bill of Materials (BOM) compilation, and electronic contract execution.
2. **From Procurement to Commissioning:** Live stock inventory, Tier-1 supplier purchase orders, installer crew dispatch, real-time photographic quality evidence, and utility Net Metering coordination.
3. **From Maintenance to Payroll:** Periodic 6-month cleaning work orders with diagnostic electrical testing (Voc/Isc), client ticketing, GPS-verified time and attendance, and a dual-rate weekly crew payroll system (Solar vs Construction daily wages) with zero deductions.

---

## 🏛️ System Architecture & Portals

The application implements a role-based, dual-portal architecture:

```
                      ┌────────────────────────┐
                      │   ANANEO Solar Hub     │
                      │     (index.php)        │
                      └───────────┬────────────┘
                                  │
                   Role-Based Authentication
                                  │
         ┌────────────────────────┴────────────────────────┐
         ▼                                                 ▼
┌──────────────────┐                              ┌──────────────────┐
│   Admin Portal   │                              │   Staff Portal   │
│   (/admin/*)     │                              │   (/staff/*)     │
├──────────────────┤                              ├──────────────────┤
│ • Sales & CRM    │                              │ • Field Crew UI  │
│ • EPC Projects   │                              │ • Photo Clock-In │
│ • Hardware BOM   │                              │ • Assigned Jobs  │
│ • BIR Accounting │                              │ • Evidence QA    │
│ • Dual Payroll   │                              │ • O&M Dispatches │
│ • Analytics      │                              │ • My Payslips    │
└──────────────────┘                              └──────────────────┘
```

### 1. Administrator Executive Portal (`/admin`)
- Accessible only to authenticated users with `role = 'admin'`.
- Centralized control for executives, sales engineers, project directors, supply chain managers, and accounting officers.
- Deep administrative control over pricing, crew wage rates, purchase orders, financial reports, and payroll approval/disbursement.

### 2. Field Crew & Technician Portal (`/staff`)
- Tailored for field installers, lead electricians, survey personnel, and O&M crew.
- High-contrast, mobile-responsive layout designed for outdoor visibility on phones and tablets.
- Fast photo uploads for site surveys, milestone evidence, inverter commissioning, and daily GPS selfie attendance clock-ins.

---

## 🚀 Core Feature Modules

### 1. Sales, Sizing & SolarFlow CRM
- **Leads & Pipeline (`leads.php`):** Kanban and tabular tracking of prospective solar clients categorized by consumption patterns.
- **Client Directory (`clients.php`):** Central repository of commercial, industrial, and residential client profiles, electricity bills, transformer capacities, and location coordinates.
- **Site Surveys & Roof Assessments (`surveys.php`):** Capture roof types (GI Sheet, Tile, Concrete Deck), azimuth, tilt angle, shading factors, and service entrance photos.
- **Solar Quotations (`quotations.php`, `print_quotation.php`):** 
  - Dynamic sizing for **Grid-Tied**, **Hybrid (with Battery Storage)**, and **Off-Grid** configurations.
  - Automatic calculation of annual generation (MWh), annual monetary savings (₱), payback period (years), and environmental offsets ($CO_2$, coal, equivalent trees).
  - Bill of Materials (BOM) generator with panel brand, inverter specifications, mounting rails, and DC/AC breakers.
  - Print-ready client proposal document with high-definition styling.
- **System Sizing & ROI Calculator (`calculator.php`):** Instant sizing tool based on monthly electric bills (kWh or ₱), Peak Sun Hours (PSH), and utility tariff structures.
- **Contracts & E-Signatures (`contracts.php`, `print_contract.php`):** Digital contract generation with milestone payment terms and touch/mouse signature pad integration.

### 2. Operations, Field Evidence & EPC Projects
- **Active Project Tracker (`projects.php`):** 7-stage EPC lifecycle management:
  1. *Site Feasibility & Engineering Design*
  2. *Downpayment & BOM Material Allocation*
  3. *Structural Mounting & Roof Racking*
  4. *PV Panel Stringing & Conduit Cabling*
  5. *Inverter & Battery Wiring*
  6. *Testing & System Commissioning*
  7. *Distribution Utility (DU) Net Metering Turn-On*
- **Timeline Audit Trail (`solar_project_timeline`):** Log of timestamped transitions between stages, team badges, and engineer remarks.
- **Field Evidence Trail (`evidence.php`):** Photo-verified QA system requiring technicians to upload timestamped, geostamped photos for electrical conduits, grounding rods, inverter displays, and array layouts.
- **Net Metering Coordination (`net_metering.php`):** Full 6-stage ERC RA 9513 workflow tracking:
  - *Engineering Dossier Filing & Single Line Diagram (SLD)*
  - *Distribution Impact Study (DIS) & assessment fee clearance*
  - *LGU Certificate of Final Electrical Inspection (CFEI / CFI)*
  - *Net-Metering Agreement (NMA) tripartite execution*
  - *Bi-directional 4-quadrant & REC meter installation*
  - *Parallel grid turn-on & automatic project milestone synchronization*
  - Dual Card Grid and Tabular views, 8-item document compliance checklist, CSV export, and printable dossiers.
- **Commissioning & Handover (`handover.php`):** Formal turnover certificates with warranty certificates and client sign-off.

### 3. Supply Chain, Inventory & Equipment Tracking
- **Solar Equipment Stock (`inventory.php`):** Real-time stock levels of Tier-1 PV modules (Tier-1 Mono PERC/N-Type), Hybrid/String Inverters, LiFePO4 batteries, mounting hardware, DC cables, and surge protection devices.
- **Live Stock Operations (`stock_operations.php`):** Stock in, stock out, damage write-offs, and project material allocations.
- **Serial & Warranty Trace (`serial_tracker.php`):** Trace every inverter, battery, and panel serial number directly from supplier intake to the client project address.
- **Tier-1 Suppliers (`suppliers.php`):** Vendor directory with credit terms, lead times, and contact points.
- **Purchase Orders (`purchase_orders.php`):** Automated PO generation linked to inventory reorder thresholds.

### 4. Periodic Maintenance & After-Sales (O&M)
- **Periodic 6-Month Cleaning & Inspection (`maintenance.php`):** Automated recurring maintenance dispatches every 6 months post-commissioning.
- **Diagnostic Electrical Readings:** Technicians record string open-circuit voltage ($V_{oc}$), short-circuit current ($I_{sc}$), AC grid voltage, and panel soiling condition directly in the field.
- **Photo Completion Check:** Requires before/after cleaning photos before marking work orders complete.
- **Warranty Claims & RMA (`warranty_claims.php`):** Process equipment return authorizations with manufacturers.
- **Client Service Tickets (`service_tickets.php`):** Issue logging, inverter error codes, and technician dispatches.

### 5. BIR-Compliant Billing, Invoicing & Bookkeeping
- **General Ledger & Cashflow (`general_ledger.php`):** Chronological double-entry cashflow tracking of client downpayments, milestone billing receipts, hardware disbursements, supplier payments, and administrative overhead.
- **Project Financial Health & Margin Matrix (`margin_matrix.php`):** Direct portfolio matrix tracking project contract value, collected downpayment and progress billings, direct BOM expenses, accounts receivable, and net profit margins.
- **Sales Invoices (`invoices.php`):** Itemized milestone invoicing (Downpayment, Delivery, Completion).
- **Official Receipts (`receipts.php`):** Recording cash, check, bank transfer, and GCash payments.
- **BIR Form 2307 Withholding Tax (`bir_2307.php`):** Generation and tracking of Creditable Tax Withheld at Source (1% goods / 2% services).
- **Payment Collections & Receivables Aging (`payments.php`):**
  - Live receivables aging matrix categorized into standard credit aging buckets: **Current (0-30 days)**, **31-60 days**, **61-90 days**, and **Over 90 days (Overdue)**.
  - Multi-tier milestone billing tracker covering **50% Mobilization/Procurement**, **30% Delivery & Roof Mounting**, and **20% System Commissioning & Handover**.
  - Dynamic BIR Form 2307 Creditable Withholding Tax calculator (0%, 1% for Goods, 2% for Contractor Services, 5% for Government agencies).
  - Two-way ledger synchronization: every logged client payment automatically deducts project balances (`balance_amount`) and posts to `bookkeeping_records` income ledger.
  - Print-ready Official Acknowledgment Receipt Voucher with written Philippine peso words and signature authorization blocks.
  - Full-featured client Statement of Account (SOA) generator with technical system capacity, payment timeline, and bank remittance instructions.
  - One-click CSV exports for receivables aging reports and chronological collection ledgers.

### 6. Field Attendance & Dual-Rate Weekly Payroll
- **Time & Attendance (`attendance.php`):**
  - Clock in / clock out with mandatory camera selfie verification.
  - GPS geolocation coordinate capture with Google Maps reverse lookup.
  - Philippine Standard Time (PST, UTC+8) server synchronization.
  - Dual work-type designation: **Solar Field** vs **Construction / Civil Works**.
- **Weekly Employee Payslips (`payroll.php`):**
  - **Distinct Solar & Construction Wage Rates:** Independent daily pay rates for Solar operations vs Construction works.
  - **Straight-Time Overtime:** Hourly overtime rate calculated cleanly as $\text{Hourly Rate} = \frac{\text{Solar Daily Rate}}{8}$ without hidden multipliers.
  - **Zero Deductions Policy:** Net pay equals 100% of earned gross pay with zero statutory reductions.
  - **Bulk Approval & Bulk Deletion:** "Approve All" and "Delete All" buttons with draft counter badges and danger safety confirmations.
  - **Multi-Select Checkboxes & Floating Batch Bar:** Select all master checkbox with floating bottom action bar to approve or delete selected records.
- **Approved Payroll Portal (`approved_payroll.php`):** Dedicated executive dashboard for final sign-off, bank disbursement, and printable disbursement advice sheets.
- **Crew Wage Rates Manager (`employee_rates.php`):** Standalone portal to view and configure personnel wage rates with change detection and save controls.

---

## ☀️ Solar Engineering Formulas & Calculation Engine

Solar estimations in `admin/api/solar_workflow_schema.php` and `calculator.php` utilize Philippine irradiation standards:

### 1. Grid-Tied Solar System Benchmark
- **Peak Sun Hours (PSH):** $4.6 \text{ hours/day}$ (Philippine regional benchmark)
- **System Performance Ratio (PR):** $80\% \ (0.80)$ (derated for cable loss, inverter efficiency, and thermal degradation)
- **Utility Tariff Benchmark:** $\text{₱}14.81 \text{ per kWh}$ (Central Luzon / NEECO II default)
- **Grid Export Savings Factor:** $0.95$

$$\text{Annual Energy Output (MWh)} = \frac{\text{System Size (kWp)} \times 4.6 \times 365 \times 0.80}{1000}$$

$$\text{Annual Monetary Savings (₱)} = \text{System Size (kWp)} \times 4.6 \times 365 \times 0.80 \times 14.81 \times 0.95$$

$$\text{Estimated Monthly Savings (₱)} = \frac{\text{Annual Savings}}{12}$$

$$\text{Estimated Payback (Years)} = \frac{\text{Total Contract Amount}}{\text{Annual Monetary Savings}}$$

### 2. Environmental Impact Offsets
- **$CO_2$ Avoidance:** $0.71 \text{ kg } CO_2 \text{ per kWh}$
- **Coal Equivalent Saved:** $0.40 \text{ kg coal per kWh}$ over 20 years
- **Equivalent Trees Planted:** $1 \text{ tree per } 21.8 \text{ kg } CO_2$

---

## 💼 Payroll Rules & Wage Policy

```
┌─────────────────────────────────────────────────────────────┐
│                   WEEKLY PAYROLL CALCULATION                │
├─────────────────────────────────────────────────────────────┤
│  Solar Basic Pay        = Solar Days  × Solar Daily Rate    │
│  Construction Basic Pay = Const Days  × Const Daily Rate    │
│  Straight Overtime Pay  = OT Hours    × (Solar Daily Rate / 8) │
│  Hazard Pay & Bonuses   = As approved by management         │
├─────────────────────────────────────────────────────────────┤
│  GROSS TAKE-HOME PAY    = Basic Pay + OT Pay + Bonuses      │
│  STATUTORY DEDUCTIONS   = ₱0.00 (Zero Deductions Policy)    │
│  TOTAL NET PAY          = GROSS TAKE-HOME PAY               │
└─────────────────────────────────────────────────────────────┘
```

- **Daily Rate Split:** An employee who worked 3 days on Solar installations (@ ₱700/day) and 2 days on Construction structural framing (@ ₱850/day) receives $\text{₱}2,100 + \text{₱}1,700 = \text{₱}3,800$ basic pay.
- **Overtime:** Straight hourly rate without arbitrary percentage multipliers.
- **No Deductions:** Full take-home pay is directly disbursed to field crew via Bank Transfer (BDO, BPI), GCash, or Cash.

---

## 🛠️ Technology Stack

| Layer | Technologies Used |
|---|---|
| **Backend** | PHP 8.1+ (Procedural & Object-Oriented with MySQLi Prepared Statements) |
| **Database** | MySQL 8.0+ / MariaDB 10.4+ with InnoDB and UTF-8 (`utf8mb4`) |
| **Frontend Styling** | Tailwind CSS (v3 CDN) + ANANEO Design System v3.0 (`anane-design-system.css`) |
| **Typography** | Plus Jakarta Sans (Headings & UI) and JetBrains Mono (Financial & Codes) |
| **Icons** | Heroicons (Inline SVG vector iconography) |
| **Client Scripts** | Vanilla JavaScript (ES6+), Fetch API, HTML5 Canvas, HTML5 Camera API, Geolocation API |
| **Notifications** | Anane Alert & Toast Notification System (`anane-alerts.js`) |
| **Timezone** | Philippine Standard Time (`Asia/Manila`, UTC+8 strictly enforced) |

---

## 🗄️ Database & Self-Healing Migration Engine

The platform features an **automated, self-healing database schema engine** in [`admin/api/solar_workflow_schema.php`](file:///c:/xampp/htdocs/ananeohub/admin/api/solar_workflow_schema.php).

Whenever any administrative or operational page is loaded, `ensureSolarWorkflowSchema($conn)` runs automatically to:
1. Create any missing database tables using `CREATE TABLE IF NOT EXISTS`.
2. Inspect existing table columns using `SHOW COLUMNS` and seamlessly add missing fields via `ALTER TABLE`.
3. Check and provision required upload directories (`uploads/maintenance`, `uploads/evidence`, `uploads/attendance`).
4. Re-align and backfill calculated financial columns and wage balances.

### Core Database Tables
| Table Name | Description |
|---|---|
| `users` | User credentials, roles (`admin`, `staff`), dual wage rates, and bank accounts |
| `departments` | Organizational divisions (Operations, Sales, Engineering, Finance) |
| `solar_clients` | Client directory, power bills, utility account numbers, coordinates |
| `solar_quotations` | Quotations, system sizing, BOM JSON, utility rates, and ROI metrics |
| `solar_contracts` | Executed EPC contracts, milestone terms, and client e-signatures |
| `solar_projects` | Active installation projects, 7-stage workflow, balance, and crew |
| `solar_project_timeline` | Project milestone audit log with team badges and timestamps |
| `solar_field_evidence` | Photographic QA evidence, phase categories, and geostamps |
| `calendar_events` | Installation calendar, site surveys, commissioning, and dispatches |
| `solar_maintenance_records` | Periodic 6-month cleaning, Voc/Isc readings, and inspection photos |
| `attendance` | Daily crew time tracking with selfie photos, GPS coords, and work types |
| `employee_payslips` | Weekly crew payslips, solar vs construction split, OT, and approval status |
| `bookkeeping_records` | Project cash inflows, operational expenses, and transaction vouchers |
| `solar_payments` | Milestone payment receipts, BIR 2307 creditable tax withholdings, bank proof slips |
| `solar_net_metering` | ERC RA 9513 utility interconnection dossiers, DIS studies, CFEI clearances, and bi-directional metering |
| `purchase_orders` | Supplier procurement orders, replenishment requests, and delivery dates |
| `purchase_order_items` | Itemized equipment rows linked to purchase orders |
| `notifications` | System alerts, project dispatches, and crew assignment alerts |

---

## 💻 Installation & Local Setup Guide

### Prerequisites
1. **XAMPP / WampServer / LAMP stack** with:
   - **PHP:** Version 8.0 or higher (PHP 8.2 recommended) with `mysqli`, `json`, `mbstring`, and `gd` extensions enabled.
   - **MySQL / MariaDB:** Version 5.7+ or 10.4+.
   - **Apache:** With `mod_rewrite` enabled.

### Step 1: Clone or Copy the Repository
Place the project folder into your web server's document root:
- On Windows (XAMPP): `C:\xampp\htdocs\ananeohub`
- On macOS / Linux: `/var/www/html/ananeohub`

### Step 2: Configure MySQL Database
1. Start **Apache** and **MySQL** services in the XAMPP Control Panel.
2. Open **phpMyAdmin** (`http://localhost/phpmyadmin/`) or your preferred MySQL client.
3. Create a new database named `ananeo_db` with collation `utf8mb4_unicode_ci`:
   ```sql
   CREATE DATABASE ananeo_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
4. Verify or adjust database credentials in [`conn/conn.php`](file:///c:/xampp/htdocs/ananeohub/conn/conn.php):
   ```php
   $db_host = 'localhost';
   $db_name = 'ananeo_db';
   $db_user = 'root'; // Your MySQL username
   $db_pass = '';     // Your MySQL password
   ```

### Step 3: Run Automatic Schema Provisioning
You **do not need** to manually import a large SQL dump file. Simply navigate to the application login screen in your web browser:
```
http://localhost/ananeohub/
```
The self-healing schema engine will automatically create all tables, indexes, and initial configurations.

### Step 4: Login to the System
- **Web Address:** `http://localhost/ananeohub/`
- Once logged in, administrators are automatically routed to `admin/dashboard.php`, while field crew and technicians are routed to `staff/dashboard.php`.

---

## 📂 Project Directory Structure

```
ananeohub/
├── README.md                           # Comprehensive documentation
├── index.php                           # Primary authentication & login portal
├── logout.php                          # Secure session destruction & exit handler
│
├── conn/                               # Database Connection Layer
│   └── conn.php                        # MySQLi database connection & PST timezone init
│
├── assets/                             # Global Assets & Design System
│   ├── logo.png                        # ANANEO corporate logo
│   ├── css/
│   │   └── anane-design-system.css     # Design tokens, radii, easing curves & glass styling
│   └── js/
│       └── anane-alerts.js             # Modern toast & confirmation modal system
│
├── admin/                              # Administrator & Executive Portal
│   ├── dashboard.php                   # Executive overview, metrics, KPIs & charts
│   ├── quotations.php                  # Solar sizing, BOM builder & quotation engine
│   ├── print_quotation.php             # Client quotation PDF/print sheet
│   ├── calculator.php                  # Interactive PV sizing & payback calculator
│   ├── contracts.php                   # EPC contracts & e-signature capture
│   ├── print_contract.php              # Official contract print sheet
│   ├── clients.php                     # Client directory & billing profile records
│   ├── leads.php                       # Solar sales leads pipeline
│   ├── surveys.php                     # Technical roof & electrical site surveys
│   ├── projects.php                    # 7-stage EPC installation project management
│   ├── calendar.php                    # Multi-crew installation & dispatch calendar
│   ├── evidence.php                    # Photographic QA evidence inspection
│   ├── net_metering.php                # Distribution utility compliance & tracking
│   ├── handover.php                    # Commissioning certificates & turnover docs
│   ├── inventory.php                   # PV modules, inverters & balance of system stock
│   ├── stock_operations.php            # Material releases, stock-in & adjustments
│   ├── serial_tracker.php              # Hardware serial number & warranty trace
│   ├── suppliers.php                   # Tier-1 solar equipment supplier registry
│   ├── purchase_orders.php             # Procurement & purchase order management
│   ├── deliveries.php                  # Equipment logistics & delivery tracking
│   ├── dispatch.php                    # Field crew dispatch scheduling
│   ├── maintenance.php                 # Recurring 6-month cleaning & electrical testing
│   ├── warranty_claims.php             # RMA & warranty processing
│   ├── service_tickets.php             # Customer support & service requests
│   ├── bookkeeping.php                 # Project cashflow, expenses & revenue
│   ├── invoices.php                    # Milestone sales billing
│   ├── receipts.php                    # Official payment receipts
│   ├── bir_2307.php                    # BIR Form 2307 withholding tax management
│   ├── payments.php                    # Collections tracking
│   ├── attendance.php                  # Daily crew attendance review & GPS map
│   ├── payroll.php                     # Weekly dual-rate payroll & batch operations
│   ├── approved_payroll.php            # Approved executive payroll & bank advice sheets
│   ├── employee_rates.php              # Personnel Solar vs Construction rate manager
│   ├── leave_requests.php              # Employee leave applications
│   ├── users.php                       # Staff & technician profiles
│   ├── departments.php                 # Corporate departmental structures
│   ├── solar_analytics.php             # Generation, energy & kWp analytics
│   ├── reports.php                     # Financial & executive operations reports
│   ├── audit_logs.php                  # System audit trail
│   ├── includes/                       # Admin Layout Partials
│   │   ├── header.php                  # Admin header, navigation & notification bell
│   │   ├── sidebar.php                 # Navigation drawer with dropdown modules
│   │   └── footer.php                  # Admin footer & asset linkages
│   └── api/                            # Admin AJAX API Endpoints
│       ├── solar_workflow_schema.php   # Auto-provisioning database migration engine
│       ├── manage_payroll.php          # Payroll generation, rates, approval & deletion
│       ├── manage_attendance.php       # Attendance time-clock validation
│       ├── manage_clients.php          # Client CRUD & profile updates
│       ├── manage_contracts.php        # Contract execution & signature handling
│       ├── manage_project_flow.php     # 7-stage project progress updates
│       ├── manage_maintenance.php      # Work order status, diagnostics & photos
│       ├── manage_po.php               # Purchase order itemization & lifecycle
│       └── manage_supplier.php         # Vendor catalog updates
│
├── staff/                              # Field Technician & Crew Portal
│   ├── dashboard.php                   # Technician field dashboard
│   ├── attendance.php                  # Selfie & GPS clock in/out portal
│   ├── payroll.php                     # Personal weekly payslips & earnings view
│   ├── projects.php                    # My assigned solar installation projects
│   ├── evidence.php                    # Field evidence photo uploader & checklist
│   ├── maintenance.php                 # Assigned O&M tickets, diagnostics & photos
│   ├── calendar.php                    # Assigned job calendar
│   ├── inventory.php                   # Material & BOM lookup
│   └── includes/                       # Staff Layout Partials
│       ├── header.php                  # Staff mobile header
│       ├── sidebar.php                 # Staff navigation sidebar
│       └── footer.php                  # Staff script loader
│
└── uploads/                            # Persistent Uploads Storage
    ├── attendance/                     # Technician clock-in verification selfies
    ├── evidence/                       # Installation milestone & electrical photos
    ├── maintenance/                    # Panel cleaning & diagnostic photos
    ├── surveys/                        # Roof and service entrance photos
    └── signatures/                     # Client electronic signature captures
```

---

## 🔒 Security & Best Practices

1. **Prepared Statements Throughout:** All database queries utilize parameterized `mysqli_stmt` prepared statements to prevent SQL injection vulnerabilities.
2. **Session Verification & Authorization Checks:** Every administrative interface and API endpoint validates active session tokens and restricts access to designated roles.
3. **Password Security:** Personnel passwords are encrypted using `password_hash()` with `PASSWORD_DEFAULT` (Bcrypt).
4. **Philippine Standard Time Enforcement:** All servers synchronize timestamps to `Asia/Manila` (UTC+8) to prevent time-skew in attendance tracking, contract signing, and milestone billing.
5. **Sanitized File Uploads:** Uploaded image assets for maintenance, evidence, and attendance selfies are validated and saved with unique identifiers to prevent directory traversal or file-execution exploits.

---

## 📄 License & Credits

- **Developed for:** **ANANEO Solar Hub** (Cabanatuan City, Nueva Ecija, Philippines)
- **Domain Specialization:** Solar Engineering, Procurement, Construction (EPC) and Operations & Maintenance (O&M) Solutions.
- **Design System Architecture:** Inspired by modern software design standards synthesizing Plus Jakarta Sans typography, optical spacing, concentric rounded corners, and tactile micro-interactions.

---

*For technical support, modifications, or feature requests, contact the ANANEO Engineering and IT Operations Team.*
