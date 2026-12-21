# What was added or fixed in this update

The group's original design, pages and code were kept. Only changes needed to meet the brief and Rubric A were made.

## Fixed
| Problem in the original code | Fix |
|---|---|
| `config/db.php` contained the real AwardSpace database password and was public on GitHub | Removed. Passwords now go in `config.local.php` on the server only (git-ignored); `db.php` reads it. **Change the AwardSpace DB password: it is still in the old repository history.** |
| `login.php` accepted a login request **without** any CSRF token | Token now required (`csrf_check()`) |
| Public users had to log in just to **add** to the cart; the brief says login is needed only at checkout | Guests can fill the cart; checkout asks for login |
| `api/admin.php` saved products without description/image and allowed **any** order status change | Full field validation, image upload, valid transitions only, audit log |
| The newer `stats.php` (with audit log) sat in the root folder and could not run there | Merged into `api/stats.php`; duplicate root files removed (`products.php`, `stats.php`, `session.php`, `inquiry.php`) |
| Cancelled orders did not return stock | `change_order_status()` returns stock and marks the payment Refunded |
| Receipt email used `mail()` with an invalid sender (blocked by most hosts) | `mailer.php`: every email is saved in `email_log` (shown on My Orders), plus optional SMTP |
| `krafborneo.sql` had `USE 4809792_krafborneo` (fails on other hosts); the inquiries table was in a separate file | `USE` removed; inquiries merged into the main SQL |
| CSS classes used by PHP pages (`panel-card`, `two-col`, `form-stack`, …) were never defined | Added to `style.css` |
| Chart.js loaded from a CDN | Stored locally (`assets/chart.umd.min.js`) so charts always load |
| `login.php`/`register.php` "Home" links pointed to GitHub Pages | Point to the site's own `index.html` |
| Unused `login.html` / `register.html` (with fake demo credentials) | Removed |
| Site served over HTTP only (AwardSpace free plan) | `.htaccess` + `force_https`; move to InfinityFree (see `DEPLOY_INFINITYFREE.md`) |

## Added
- **`product.php`:** product details page.
- **`admin-manage.php`:** management page with these tabs:
  - Products: add, edit, image upload, hide, delete
  - Categories
  - Orders: status changes
  - Members: filters
  - Transactions
  - Reports: CSV export
  - Audit log
- **`rules.php`:** business rules BR1–BR6 and the order state machine.
- **Login lockout** (BR4), session idle timeout, security headers.
- **Shipping fee** (BR2) and minimum order (BR1). The `orders` table gains `subtotal` and `shipping_fee`.
- **Failed orders** are recorded after a declined payment.
- **Members can cancel** a Confirmed order (BR3).
- **My Orders** has a status filter and email copies.
- **`validate.js`:** browser-side field checks for register, profile and the product form.
- **Dashboard** has an order-status filter, and its categories are read from the database.
- **New tables:** `login_attempts`, `email_log`, `inquiries`. Also 40 sample orders and 2 test accounts.
- **Tests:** `tests/run_tests.php` (16 tests, all pass); docs, ERD and architecture diagram.
