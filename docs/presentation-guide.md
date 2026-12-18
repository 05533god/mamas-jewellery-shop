# 10-Minute Presentation & Demonstration Guide
**Project:** Mama's Jewelry Shop Management System (JSMS) — Group 14

## 1. Slide-by-Slide Outline (10 Minutes Total)
1. **Title & Problem Statement (1 min):** Mama's Jewelry Shop (Adum, Kumasi) — challenges of manual gold/gemstone tracking, bespoke orders, and payment verification.
2. **System Architecture & Database (1.5 min):** PHP 8+, MySQL (19 normalized tables, PDO prepared statements), Bootstrap 5 responsive Navy/White/Gold UI, Ghana DPA Act 843 compliance.
3. **Live Demo — Role-Based Access & Customer/Orders (2 min):**
   - Log in as `mama_owner` -> show Executive Dashboard & 9 KPIs + Chart.js graphs.
   - Show Custom Jewelry Order assignment to Goldsmith (`kofi_goldsmith`).
4. **Live Demo — Inventory, Suppliers & POS + Paystack Sandbox (3 min):**
   - Show Low-Stock Alert & PO delivery confirmation auto-updating stock.
   - Process a live POS sale via **Paystack Sandbox**, authorize test payment, and display the **printable electronic receipt**.
5. **Live Demo — Insurance Claims & Reports (1 min):**
   - Submit a claim to the simulated Insurer Sandbox and export a CSV/PDF report.
6. **Testing, Security & Q&A (1.5 min):**
   - Show `C:\xampp\php\php.exe tests\run_tests.php` passing **13/13** automated tests, CSRF/XSS/bcrypt security, and Group 14 role rotation.

## 2. Individual One-Page Reflection Template (Course Linkage)
Each Group 14 member should complete a 1-page reflection linking their contribution to at least two course units:
- **Course Unit 1: Software Engineering (e.g., Agile Sprints, SRS, UML, Risk Management, Testing)** — Reflect on how rotating roles (PM/Dev/Tester/Docs) and writing the SRS/UML diagrams before coding prevented scope creep and integration bugs.
- **Course Unit 2: Web Application Development / Database Systems (e.g., Relational Normalization, PDO, RBAC, API Integration)** — Reflect on designing the 19-table `mamas_jewelry_db` schema, preventing race-condition overselling with `FOR UPDATE` transactions, and securing the Paystack Sandbox callback.
