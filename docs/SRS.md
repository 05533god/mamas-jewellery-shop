# Software Requirements Specification (SRS)
**Project:** Mama's Jewelry Shop Management System (JSMS)  
**Client:** Mama's Jewelry Shop, Adum, Kumasi, Ghana  
**Prepared by:** Group 14  

## 1. Introduction
### 1.1 Purpose and Scope
This SRS defines the functional, non-functional, security, and interface requirements for **Mama's Jewelry Shop Management System (JSMS)**—a responsive web application built with PHP 8+, MySQL (PDO), Bootstrap 5, Chart.js, and Paystack Sandbox integration. The system manages customers, custom jewelry orders, POS sales & payments, inventory & suppliers, insurance claims, and executive reporting.

### 1.2 Problem Statement
Mama's Jewelry Shop in Kumasi currently relies on manual paper ledgers and spreadsheets to track high-value gold/gemstone inventory, bespoke goldsmith orders, customer receipts, and insurance claims. This leads to stock discrepancies, delayed order updates, duplicate or unverified payment records, and slow management reporting.

### 1.3 Objectives
- Digitise customer records, bespoke goldsmith orders, and jewelry certifications.
- Provide a fast Point of Sale (POS) with atomic inventory deduction and Paystack Sandbox verification.
- Automate low-stock alerts, supplier purchase orders, and stock movement audit trails.
- Standardise insurance claim tracking with document uploads and an integration-ready insurer sandbox.
- Enforce Role-Based Access Control (RBAC), audit logging, and Ghana Data Protection Act, 2012 (Act 843) compliance.

## 2. Functional Requirements
- **FR-01 Authentication & RBAC:** Secure login/logout (`password_hash`/`password_verify`), brute-force lockout (5 attempts / 15 min), and 5 distinct roles: Shop Manager/Owner, Sales Attendant, Goldsmith/Jeweler, Inventory Manager, and Customer.
- **FR-02 Customer & Custom Orders (Module 1):** Unique customer IDs (`CUST-...`), CRUD with deletion protection, purchase history, bespoke order creation, goldsmith assignment, material/weight recording, design verification, and status tracking (`Pending`, `Approved`, `In Progress`, `Completed`, `Cancelled`).
- **FR-03 Sales & POS (Module 2):** Product search, cart management, authorized discounts (Sales Attendant max 5%, Manager unlimited), multiple payment methods (Cash, Card, Mobile Money, Insurance, Paystack Sandbox), server-side verification, duplicate payment prevention, and printable electronic receipts.
- **FR-04 Inventory & Suppliers (Module 3):** Unique product IDs (`JWL-...`), karat/purity/gemstone certifications, low-stock alerts, slow-moving stock detection, stock movement ledger, supplier directory, purchase orders, and automatic stock increment on confirmed delivery.
- **FR-05 Insurance Claims (Module 4):** Claim registration (`CLM-...`), document upload (PDF/JPG/PNG), simulated insurer sandbox submission, approval/settlement amounts, and status tracking.
- **FR-06 Dashboard & Reporting (Module 5):** 9 executive KPIs, Daily Sales & Monthly Revenue Chart.js charts, date-filtered reports, CSV export, and printable PDF reports.

## 3. Non-Functional Requirements
- **Usability & Responsiveness:** Mobile-first Bootstrap 5 layout with collapsible sidebar for smartphones, tablets, laptops, and desktops.
- **Security:** Prepared PDO statements, CSRF tokens on all POST forms, XSS output escaping (`htmlspecialchars`), `HttpOnly` sessions, and audit logs.
- **Performance:** Indexed MySQL foreign keys and search columns; page responses under 500ms on local XAMPP.
- **Legal Compliance:** Customer registration requires explicit consent under Ghana's **Data Protection Act, 2012 (Act 843)**.

## 4. System Constraints & Acceptance Criteria
- Must run locally on **XAMPP (Apache + PHP 8+ + MySQL/phpMyAdmin)** without external build steps.
- API keys must remain in `.env` (excluded from Git via `.gitignore`).
- Acceptance requires all 5 modules functional end-to-end, 100% passing automated tests, and verified RBAC isolation.
