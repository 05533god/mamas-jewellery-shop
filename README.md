# Mama's Jewelry Shop Management System (JSMS)

A complete, responsive, role-based **Jewelry Shop Management System** built for **Mama's Jewelry Shop (Adum, Kumasi, Ghana)** using **PHP 8+, MySQL (PDO), Bootstrap 5, Chart.js, and Paystack Sandbox**.

---

## Key Features
1. **Customer & Custom Order Management:** Unique customer IDs (`CUST-...`), purchase history, bespoke goldsmith orders, material/weight tracking, design verification, and status notifications.
2. **Point of Sale (POS) & Paystack Sandbox:** Real-time stock validation, authorized discounts, Cash/Card/MoMo/Insurance/Paystack Sandbox checkout, server-side payment verification, duplicate prevention, and printable receipts.
3. **Inventory & Supplier Management:** Jewelry catalog (`JWL-...`), GIA/IGI/GSA certifications, low-stock alerts, slow-moving stock detection, stock movement audit trail, and Purchase Orders that auto-update stock on delivery.
4. **Insurance Claim Management:** Claim registration (`CLM-...`), secure document upload, simulated Insurer API Sandbox submission, and settlement tracking.
5. **Executive Dashboard & Reporting:** 9 KPIs, Daily Sales & Monthly Revenue charts (Chart.js), date-filtered reports, CSV exports, Print/PDF reports, SQL database backup, and Audit Logs.
6. **Security & Compliance:** `password_hash()`/`password_verify()`, PDO prepared statements, CSRF protection, XSS escaping, brute-force login lockout, RBAC for 5 roles, and **Ghana Data Protection Act, 2012 (Act 843)** consent.

---

## XAMPP Installation & Setup

1. **Copy Project:** Place the project folder inside `C:\xampp\htdocs\`.
2. **Start Services:** Open XAMPP Control Panel and start **Apache** and **MySQL**.
3. **Import Database:**
   - Open `http://localhost/phpmyadmin`
   - Import `database/mamas_jewelry_db.sql` (creates `mamas_jewelry_db` with 19 tables and sample Kumasi data).
4. **Configure Environment:**
   - Copy `.env.example` to `.env` (already pre-configured for local XAMPP `root` with no password and Paystack Sandbox mode).
   - To use live Paystack Test Keys, set `PAYSTACK_PUBLIC_KEY` and `PAYSTACK_SECRET_KEY` in `.env`.
5. **Access Application:**
   - Open `http://localhost/Mama's%20Jewelry%20Shop%20Management%20System/`

---

## Demo Accounts (Password: `Password123!`)
| Role | Username | Capabilities |
|---|---|---|
| **Shop Manager / Owner** | `mama_owner` | Full access, users, audit logs, DB backup, reports, claims |
| **Sales Attendant** | `kwame_sales` | Customers, POS sales, payments, receipts |
| **Goldsmith / Jeweler** | `kofi_goldsmith` | Custom orders, design verification, materials, certifications |
| **Inventory Manager** | `abena_inventory` | Products, stock adjustments, suppliers, purchase orders |
| **Customer** | `yaw_customer` | Own profile, custom order requests, receipts, insurance claims |

---

## Running Automated Tests
```powershell
C:\xampp\php\php.exe tests\run_tests.php
```

---

## Documentation
- [Software Requirements Specification (SRS)](docs/SRS.md)
- [UML & ERD Diagrams](docs/UML/diagrams.md)
- [Software Design Document](docs/design-document.md)
- [Test Plan & Results](docs/test-plan.md)
- [Risk Register](docs/risk-register.md)
- [8-Week Sprint Plans & Role Rotation](docs/sprint-plans.md)
- [10-Minute Presentation & Reflection Guide](docs/presentation-guide.md)
