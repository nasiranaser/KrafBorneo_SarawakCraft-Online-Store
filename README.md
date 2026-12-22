# KRAFBORNEO – Sarawak Crafts Online Store

Mock online store for Sarawak crafts (Pua Kumbu, beadwork, wood carvings, pottery). Built for TMT3693 / TMN3223 Web Application Development – Final Assessment.

Plain **PHP 8 + MySQL/MariaDB + HTML/CSS/JavaScript**, with no PHP or CSS framework. Chart.js 4.4.7 is the only library; it is used for the dashboard charts and stored locally in `assets/`.

| | |
|---|---|
| Live site (HTTPS) | <https://krafborneo.infinityfreeapp.com/> |
| Frontend demo (sample data only) | <https://nasiranaser.github.io/KrafBorneo_SarawakCraft-Online-Store/> |
| Member test account | `mirza.102686@krafborneo.my` / `KrafBorneo#2026` |
| Administrator test account | `nasira.105685@krafborneo.my` / `KrafBorneo#2026` |
| Mock payment | FPX, card, e-wallet and DuitNow QR succeed when the form is valid. Test card: `4111 1111 1111 1111`, any future expiry, any 3-digit CVV. Choose **"Test: failed payment"** to see a declined payment roll back. |

No real money is charged. Do not enter real card details.

## What each role can do

- **Public user**
  - browse, search, filter and sort products, with pagination (AJAX)
  - open a product details page
  - fill the cart, which is kept in the browser (`localStorage`)
  - send an inquiry
  - go to login/registration when checking out
- **Member**
  - register, log in and out, and edit the profile
  - check out with a mock payment (FPX / card / e-wallet / DuitNow QR)
  - view and print the receipt, and see a copy of the email under My Orders
  - view order history and status, filtered by status
  - cancel a Confirmed order
- **Administrator**
  - live dashboard (`admin.php`): 5 KPIs, 3 charts, and filters for date, category and order status
  - management page (`admin-manage.php`) with these tabs:
    - **Products:** add and edit, image upload, price and stock, hide, delete
    - **Categories:** add and edit
    - **Orders:** search, filter, change status (valid transitions only)
    - **Members:** search and filter
    - **Transactions:** payments with filters and totals
    - **Reports:** product sales with CSV export
    - **Audit log:** old and new values of admin changes

## Main files

| File | Purpose |
|---|---|
| `index.html`, `cart.html`, `app.js` | Shop and cart. `app.js` calls the JSON endpoints with `fetch()` and builds the page from the response |
| `api/products.php`, `api/session.php`, `api/inquiry.php` | JSON endpoints for the shop, login state and inquiry form |
| `login.php`, `register.php`, `profile.php`, `logout.php` | Accounts (CSRF, password hashing, lockout, field rules) |
| `validate.js` | Browser-side field checks; the server checks everything again |
| `product.php` | Product details |
| `checkout.php` | Atomic checkout (one transaction, `SELECT … FOR UPDATE`), mock payment, receipt |
| `orders.php` | Member order history, cancel, email copies |
| `admin.php`, `api/stats.php` | Live dashboard |
| `admin-manage.php`, `api/admin.php`, `admin_lib.php` | Admin management |
| `common.php` | Session, CSRF, security headers, HTTPS redirect, helpers |
| `rules.php` | Business rules and the order status flow |
| `mailer.php` | Email (saved in `email_log`; sent by `mail()` or SMTP if configured) |
| `db.php`, `config.local.php` | Database connection. Passwords belong only in `config.local.php`, which is git-ignored |
| `krafborneo.sql` | 12 tables, 20 products, test accounts, 40 sample orders |
| `tests/run_tests.php` | 16 automated tests |

## Run locally (XAMPP)

1. Put the project folder in `htdocs`.
2. In phpMyAdmin, create a database named `krafborneo` and **Import** `krafborneo.sql`.
3. Copy `config.local.sample.php` to `config.local.php` and change these values:

   ```php
   'host' => 'localhost',
   'name' => 'krafborneo',
   'user' => 'root',
   'pass' => '',
   'force_https' => false,
   ```

4. Open `http://localhost/<folder>/index.html`.

## Run the tests

Run these only on a local copy, never against the live site, because the tests change the database.

1. Set up the local database and `config.local.php` as above.
2. Start the server from the project folder:

   ```bash
   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8090
   ```

3. In a second terminal, run:

   ```bash
   php tests/run_tests.php http://127.0.0.1:8090
   ```

The results are printed and written to [docs/test-results.md](docs/test-results.md). Latest recorded run: **16 / 16 passed**. Import `krafborneo.sql` again afterwards to restore the sample data.

## Deploy with HTTPS

The live site runs on InfinityFree, where free subdomains have HTTPS. Follow [docs/DEPLOY_INFINITYFREE.md](docs/DEPLOY_INFINITYFREE.md).

## Documentation

- [Business rules](docs/BUSINESS_RULES.md)
- [ERD](docs/erd.png)
- [Architecture](docs/architecture.png)
- [Test results](docs/test-results.md)
- [Change log](docs/CHANGES.md)
- [AI usage report (draft)](docs/AI_USAGE_REPORT.md)
