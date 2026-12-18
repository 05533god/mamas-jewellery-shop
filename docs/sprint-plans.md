# 8-Week Sprint Plans & Group 14 Role Rotation
**Project:** Mama's Jewelry Shop Management System (JSMS)

## 1. Group 14 Rotating Roles (Every 3 Weeks)
> *Note: Replace placeholder Member A–D names with the actual Group 14 student names and IDs before submission.*

| Period | Project Manager | Lead Developer | Tester | Documentation Lead |
|---|---|---|---|---|
| **Weeks 1–3** | Member A | Member B | Member C | Member D |
| **Weeks 4–6** | Member B | Member C | Member D | Member A |
| **Weeks 7–8** | Member C | Member D | Member A | Member B |

### Role Responsibilities
- **Project Manager:** Sprint tracking, GitHub PR coordination, risk register updates, demo scheduling.
- **Lead Developer:** Core architecture, database schema, module implementation, code reviews.
- **Tester:** Unit/integration test cases, `tests/run_tests.php` execution, security & RBAC verification.
- **Documentation Lead:** SRS, UML diagrams, SDD, test reports, README, and presentation slides.

## 2. Eight-Week Sprint Breakdown
- **Week 1 (Sprint 1):** Requirements analysis, project planning, SRS (`docs/SRS.md`), UML diagrams (`docs/UML/diagrams.md`).
- **Week 2 (Sprint 1):** MySQL schema (`mamas_jewelry_db.sql`), system architecture, responsive Navy/Gold UI, authentication & RBAC.
- **Week 3 (Sprint 1 Review):** Customer management (`modules/customers/`) and Custom Jewelry Orders (`modules/orders/`).
- **Week 4 (Sprint 2):** Jewelry inventory, certifications, low-stock alerts, suppliers & purchase orders (`modules/inventory/`, `modules/suppliers/`).
- **Week 5 (Sprint 2):** POS system (`modules/sales/pos.php`), printable receipts, and Paystack Sandbox (`api/payments/`).
- **Week 6 (Sprint 2 Review):** Insurance claim management (`modules/insurance/`), Executive Dashboard & Reports (`modules/reports/`).
- **Week 7 (Sprint 3):** Automated testing (`tests/run_tests.php`), security hardening, bug fixes, complete documentation.
- **Week 8 (Sprint 3 Review):** Final system testing, GitHub repository polish, 10-minute presentation & individual reflections.

## 3. Collaborative GitHub Workflow
1. Create feature branches from `main`: `feature/customers-orders`, `feature/pos-paystack`, `feature/inventory-suppliers`, `feature/insurance-reports`, `docs/se-documentation`.
2. Commit atomically with clear messages (e.g., `feat(pos): add Paystack sandbox verification and stock lock`).
3. Open Pull Requests to `main`; require at least one peer review from another group member before merging.
