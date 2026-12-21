# KRAFBORNEO – Sarawak Crafts Online Store

Mock online store for Sarawak crafts (Pua Kumbu, beadwork, wood carvings, pottery). Built for TMT3693 / TMN3223 Web Application Development – Final Assessment.

Plain **PHP 8 + MySQL + HTML/CSS/JavaScript**. Chart.js 4.4.7 is the only library; it is used for the dashboard charts and stored locally in `assets/`.

| | |
|---|---|
| Live site (HTTPS) | `https://<your-site>.infinityfreeapp.com` *(fill in after deployment)* |
| Member test account | `member@krafborneo.com` / `Member@Kraf2026!` |
| Administrator test account | `admin@krafborneo.com` / `Admin@Kraf2026!` |
| Mock payment | Any method works. Choose **"Test: failed payment"** to see a declined payment roll back. |

## What each role can do
- **Public user:**
  - browse, search, filter and sort products, with pagination (AJAX)
  - open a product details page (`product.php`)
  - fill the cart
  - checkout sends the user to login/registration
- **Member:**
  - register and log in/out; edit the profile
  - check out with a mock payment (FPX / card / e-wallet / DuitNow QR)
  - view and print the receipt; get an email
  - view order history and status, filtered by status
  - cancel a Confirmed order
- **Administrator:**
  - live dashboard (`admin.php`): 5 KPIs, 3 charts, filters for date, category and order status
  - management page (`admin-manage.php`) with these tabs:
    - **Products:** add and edit, image upload, price and stock, hide, delete
    - **Categories**
    - **Orders:** change status, valid transitions only
    - **Members:** search and filter
    - **Transactions**
    - **Reports:** CSV export
    - **Audit log**

## Main files
| File | Purpose |
|---|---|
| `index.html`, `cart.html`, `app.js` | Shop and cart. `app.js` calls `api/products.php` and `api/session.php` with `fetch()` and builds the page from JSON |
| `login.php`, `register.php`, `profile.php`, `logout.php` | Accounts (CSRF, hashing, lockout, field rules) |
| `product.php` | Product details |
| `checkout.php` | Atomic checkout (one transaction, `SELECT … FOR UPDATE`), mock payment, receipt |
| `orders.php` | Member order history, cancel, email copies |
| `admin.php`, `api/stats.php` | Live dashboard |
| `admin-manage.php`, `api/admin.php`, `admin_lib.php` | Admin management |
| `common.php` | Session, CSRF, security headers, HTTPS redirect, helpers |
| `rules.php` | Business rules and the order status flow |
| `mailer.php` | Email (saved in `email_log`, sent by mail() or SMTP if configured) |
| `db.php` + `config.local.php` | Database connection; passwords only in `config.local.php` on the server (git-ignored) |
| `krafborneo.sql` | 12 tables, 20 products, test accounts, 40 sample orders |
| `tests/run_tests.php` | 16 automated tests; results in `docs/test-results.md` |

## Run locally (XAMPP)
1. Put the folder in `htdocs`. In phpMyAdmin create a database `krafborneo` and **Import** `krafborneo.sql`.
2. Copy `config.local.sample.php` to `config.local.php`. Set `'host' => 'localhost'`, `'name' => 'krafborneo'`, `'user' => 'root'`, `'pass' => ''` and `'force_https' => false`.
3. Open `http://localhost/<folder>/index.html`.

## Deploy with HTTPS
Follow **[docs/DEPLOY_INFINITYFREE.md](docs/DEPLOY_INFINITYFREE.md)**. AwardSpace's free plan cannot use HTTPS, so the site moves to InfinityFree, where free subdomains have HTTPS.

## Documentation
- [Business rules](docs/BUSINESS_RULES.md)
- [ERD](docs/erd.png)
- [Architecture](docs/architecture.png)
- [Test results](docs/test-results.md)
- [What was added in this update](docs/CHANGES.md)
- [AI usage report (draft)](docs/AI_USAGE_REPORT.md)
