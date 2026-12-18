# Risk Register — Group 14
**Project:** Mama's Jewelry Shop Management System (JSMS)

| Risk ID | Identified Risk | Probability | Impact | Mitigation Measures | Responsible Role |
|---|---|---|---|---|---|
| R-01 | Secret API keys or DB passwords committed to GitHub | Medium | Critical | Store secrets in `.env`; exclude `.env` in `.gitignore`; provide `.env.example`. | Lead Developer |
| R-02 | Duplicate payment processing or race-condition overselling | Medium | High | Use MySQL `InnoDB` transactions with `SELECT ... FOR UPDATE` row locking in `pos.php` and `callback.php`. | Lead Developer |
| R-03 | Unauthorised role access (privilege escalation) | Low | Critical | Enforce `requirePermission()` on every module and server-side action, not just sidebar links. | Tester |
| R-04 | Paystack sandbox unavailable offline during demo | Medium | Medium | Dual-mode `paystack_service.php` supports live Paystack Test API and signed local sandbox checkout. | Lead Developer |
| R-05 | SQL Injection or XSS vulnerabilities | Low | Critical | Use PDO prepared statements (`ATTR_EMULATE_PREPARES = false`) and `e()` output escaping everywhere. | Tester |
| R-06 | Scope creep or uneven group contribution | Medium | Medium | Strict 8-week sprint plan, rotating roles every 3 weeks, feature branches & PR reviews on GitHub. | Project Manager |
| R-07 | Data loss or accidental deletion | Low | High | Restrict customer deletion when linked to sales/orders; provide one-click SQL database backup. | Documentation Lead |
