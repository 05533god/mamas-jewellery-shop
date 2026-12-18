# Software Test Plan & Results
**Project:** Mama's Jewelry Shop Management System (JSMS)

## 1. Test Strategy
Testing is conducted across four levels:
1. **Unit & Security Testing:** Automated CLI suite (`tests/run_tests.php`).
2. **Integration Testing:** Database transactions, Paystack Sandbox callback verification, and PO delivery stock updates.
3. **System Testing:** End-to-end workflows across all 5 modules via Apache (`localhost`).
4. **User Acceptance Testing (UAT):** Role-based walkthroughs for Manager, Sales Attendant, Goldsmith, Inventory Manager, and Customer.

## 2. Automated Test Execution
Run the automated test suite from the project root in XAMPP:
```powershell
C:\xampp\php\php.exe tests\run_tests.php
```
**Observed Result (Executed 2026-12-17):** `13 passed, 0 failed.`

## 3. Test Cases Summary
| ID | Level | Test Case | Expected Result | Actual Result | Status |
|---|---|---|---|---|---|
| TC-01 | Unit | Database schema check (19 tables) | All 19 tables exist in `mamas_jewelry_db` | 19/19 tables verified | PASS |
| TC-02 | Unit | Password verification (`password_verify`) | Valid password passes; wrong password fails | Verified via `run_tests.php` | PASS |
| TC-03 | Unit | RBAC permission enforcement | Sales cannot access admin; Customer cannot edit inventory | Verified via `run_tests.php` | PASS |
| TC-04 | Unit | XSS escaping & CSRF token generation | `<script>` escaped; 64-char hex token | Verified via `run_tests.php` | PASS |
| TC-05 | Integration | Paystack Sandbox verification & tamper check | Valid success verified; failed/tampered rejected | Verified via `run_tests.php` | PASS |
| TC-06 | Integration | Atomic stock decrement in transaction | Product quantity decrements safely | Verified via `run_tests.php` | PASS |
| TC-07 | System | HTTP endpoint availability (`login.php`) | HTTP 200 OK | HTTP Status 200 observed | PASS |
| TC-08 | UAT | POS sale + printable receipt + stock alert | Sale recorded, stock reduced, receipt printable | Verified in POS & Receipt modules | PASS |
| TC-09 | UAT | Purchase order delivery confirmation | Stock incremented & `stock_movements` logged | Verified in Suppliers module | PASS |
| TC-10 | UAT | Insurance claim upload & sandbox submit | Claim saved, external ref generated | Verified in Insurance module | PASS |
