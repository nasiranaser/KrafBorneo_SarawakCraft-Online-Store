# Put the site online with HTTPS (InfinityFree), step by step

**Why not AwardSpace?** AwardSpace's free plan cannot install an SSL certificate, so the site stays on `http://`. The brief asks for HTTPS (Rubric A5). InfinityFree is also free, and its free subdomains get HTTPS.

## Part 1 – Create the hosting account
1. Go to **https://www.infinityfree.com** and click **Register**. Sign up with your email and confirm it.
2. In the dashboard click **Create Account**.
3. Choose **Subdomain** and type a name, e.g. `krafborneo`. Pick a domain ending such as `infinityfreeapp.com`. Your address will look like `krafborneo.infinityfreeapp.com`.
4. Click **Create Account** and wait until it shows **Active** (a few minutes).

## Part 2 – Create the database
1. Open your hosting account and click **Control Panel**. Accept the notice if one appears.
2. Click **MySQL Databases**. Type `krafborneo` and click **Create Database**.
3. Write down these four values from that page:
   - **MySQL Host Name** (e.g. `sql123.infinityfree.com`)
   - **MySQL DB Name** (e.g. `if0_12345678_krafborneo`)
   - **MySQL User Name** (e.g. `if0_12345678`)
   - **MySQL Password**: on the hosting account page, click **Show** next to the password

## Part 3 – Import the tables and data
1. On the MySQL Databases page, click **Admin** (phpMyAdmin) next to your database.
2. Click your database name on the left, then the **Import** tab.
3. Click **Choose File** and pick `krafborneo.sql` from the project. Click **Import** (or **Go**).
4. You should see 12 tables on the left.

## Part 4 – Upload the files
1. Back in the hosting account, click **File Manager**. Open the **htdocs** folder.
2. Delete the default file there (e.g. `index2.html`).
3. Upload **everything inside the project folder** into `htdocs`: the files and the `api`, `assets`, `images`, `uploads` and `docs` folders. You can upload a ZIP and use **Extract**.
4. In `htdocs`, open `config.local.sample.php`. Save a copy named **`config.local.php`**, then fill in the four values from Part 2:
   ```php
   'host' => 'sql123.infinityfree.com',
   'name' => 'if0_12345678_krafborneo',
   'user' => 'if0_12345678',
   'pass' => 'your password',
   'force_https' => true,
   ```
   Save. **Never upload this file to GitHub.**

## Part 5 – HTTPS
- InfinityFree free subdomains have HTTPS by default. Open `https://krafborneo.infinityfreeapp.com` and check the padlock. A new account can take up to a few hours before HTTPS works.
- `.htaccess` and `force_https` send every `http://` visitor to `https://` automatically.
- If the padlock never appears, open **Free SSL Certificates** in the dashboard and follow the steps there.

## Part 6 – Check it works
1. Open the site, log in with `member@krafborneo.com` / `Member@Kraf2026!` and buy something.
2. You should see the receipt, then the order under **My Orders**.
3. Log in with `admin@krafborneo.com` / `Admin@Kraf2026!` and open **Dashboard**. The charts should show.
4. Open `https://your-site/config.local.php`. It must show **Forbidden / Not Found**, not your settings.
5. In `app.js`, change `LIVE_SITE` to your new address (used by the GitHub Pages demo). Put the address in `README.md` and the report.

## Email (optional)
Emails are always saved and shown to the member on **My Orders**. InfinityFree blocks PHP `mail()`. To send real emails, create a free **Brevo** account and copy its SMTP login and key. Then set these in `config.local.php`:
```php
'mail_driver' => 'smtp', 'mail_from' => 'your-verified@email.com',
'smtp_host' => 'smtp-relay.brevo.com', 'smtp_port' => 587, 'smtp_user' => '...', 'smtp_pass' => '...',
```

## Keep it online until 31 January 2027
InfinityFree suspends sites with no visitors for a long time. Open the site at least once every couple of weeks until the end of January 2027.
