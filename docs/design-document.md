# Software Design Document (SDD)
**Project:** Mama's Jewelry Shop Management System (JSMS)

## 1. System Architecture
JSMS follows a modular **3-Tier Client-Server Architecture** deployed on XAMPP:
- **Presentation Tier:** Responsive HTML5, CSS3, Bootstrap 5.3, Font Awesome 6.5, Chart.js 4.4, and vanilla ES6 JavaScript (`assets/css/style.css`, `assets/js/app.js`).
- **Application Tier:** PHP 8+ procedural/functional modules with centralised configuration (`config/`), authentication & RBAC (`includes/auth.php`), shared security helpers (`includes/functions.php`), and external payment/notification services (`api/payments/`).
- **Data Tier:** MySQL (`mamas_jewelry_db`) accessed exclusively via PHP PDO with `ATTR_EMULATE_PREPARES = false`.

## 2. Database Design
The schema comprises **19 normalized tables** using `InnoDB` with `utf8mb4_unicode_ci`, surrogate primary keys, foreign key constraints, unique business codes (`customer_code`, `product_code`, `order_code`, `receipt_number`, `transaction_ref`, `po_number`, `claim_code`), and `created_at`/`updated_at` timestamps.

## 3. Interface Design
- **Color Palette:** Dark Navy (`#0B132B`, `#1C2541`) for authority and contrast, White (`#FFFFFF`) for clarity, and Gold (`#D4AF37`, `#B89122`) for luxury jewelry branding.
- **Navigation:** Fixed left sidebar on desktop that collapses into a slide-over drawer on mobile/tablet (`< 992px`).
- **Print Support:** `@media print` rules hide navigation chrome when printing receipts or PDF reports.

## 4. Security Design
- **Password Security:** `password_hash(..., PASSWORD_BCRYPT)` and `password_verify()`.
- **Brute-Force Protection:** `login_attempts` table locks login for 15 minutes after 5 failed attempts.
- **CSRF & XSS:** `csrfToken()`/`verifyCsrf()` on all state-changing forms; `e()` (`htmlspecialchars`) on all dynamic output.
- **File Uploads:** `handleSecureUpload()` validates MIME type via `finfo`, enforces 5 MB limit, and generates random filenames.
- **Data Protection Act, 2012 (Act 843):** Explicit consent captured at customer registration; audit logs track all sensitive actions.

## 5. External Service Integration Design
- **Paystack Sandbox (`api/payments/paystack_service.php`):** Uses `PAYSTACK_SECRET_KEY` from `.env`. Automatically uses live Paystack Test API when a real `sk_test_...` key is configured, or falls back to the signed local Paystack Sandbox (`sandbox_checkout.php`) for offline XAMPP demos.
- **Notifications:** `createNotification()` logs email, SMS, and in-app alerts to the `notifications` table for payments, order status updates, low-stock alerts, and insurance claim decisions.
