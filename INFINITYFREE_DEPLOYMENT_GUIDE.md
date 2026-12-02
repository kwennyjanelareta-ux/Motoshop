# MotoShop — InfinityFree Deployment Guide

**Live site:** https://motoph.infinityfreeapp.com
**GitHub repo:** https://github.com/kwennyjanelareta-ux/Motoshop
**Web root:** `/htdocs` (the files must be directly inside `htdocs`, not `htdocs/Motoshop/`)

---

## 1. What caused the "Service temporarily unavailable" page

The site files were deployed, but PHP could not connect to MySQL. The most common
cause is a missing `config/database.local.php`.

Do **not** put real database credentials in the tracked `config/database.php`.
The repo loads the untracked file below automatically.

---

## 2. Create the database

1. InfinityFree/vPanel → **MySQL Databases**.
2. Create a database, for example `motoshop`.
3. Copy these four values from the panel:

```
MySQL Host:       sqlXXX.infinityfree.com
MySQL Username:   if0_XXXXXXXX
MySQL Password:   your vPanel/database password
MySQL Database:   if0_XXXXXXXX_motoshop
```

The host is usually something like `sql203.infinityfree.com`. Do not use
`localhost` on InfinityFree.

---

## 3. Create `config/database.local.php` on the server

In **File Manager**, open `/htdocs/config/` and create:

**`database.local.php`**

```php
<?php
define('DB_HOST', 'sqlXXX.infinityfree.com');
define('DB_USER', 'if0_XXXXXXXX');
define('DB_PASS', 'your-real-database-password');
define('DB_NAME', 'if0_XXXXXXXX_motoshop');

// Set this so links, uploads, and redirects use the live HTTPS URL.
define('SITE_URL', 'https://motoph.infinityfreeapp.com');
```

Use the exact values from the MySQL panel. This file is ignored by git, so it
will not be overwritten when the repo is redeployed.

---

## 4. Import the database

In **phpMyAdmin**:

1. Click your InfinityFree database in the left sidebar first.
2. Open the **Import** tab.
3. Choose:

```
database/motoshop_infinityfree.sql
```

4. Click **Import / Go**.

> **Important:** Do **not** import `database/motoshop.sql` on InfinityFree.
> That file is for local XAMPP only and contains `DROP DATABASE` /
> `CREATE DATABASE` / `USE`, which shared hosting blocks.

The InfinityFree file creates the tables and seed data inside the database you
already selected. It does not create/drop a database.

---

## 5. Deploy the files

The repo must be deployed into the web root directly:

```
/htdocs/index.php
/htdocs/login.php
/htdocs/checkout.php
/htdocs/config/config.php
/htdocs/config/database.local.php
/htdocs/admin/index.php
/htdocs/assets/...
```

Not:

```
/htdocs/Motoshop/index.php
/htdocs/MotoShop-deploy/index.php
/htdocs/htdocs/index.php
```

If you upload the ZIP, extract it **inside `htdocs`**, then confirm
`https://motoph.infinityfreeapp.com/index.php` loads MotoShop.

If you use InfinityFree's GitHub deploy option, set the deployment directory to
`/htdocs`.

---

## 6. Test after deployment

Open:

```
https://motoph.infinityfreeapp.com
```

Expected:

| Result | Meaning |
|---|---|
| MotoShop storefront loads | Files + database are correct |
| "MotoShop needs database setup" | `config/database.local.php` is missing or still has placeholders |
| "Database connection failed" | Credentials are wrong, the database does not exist, or the SQL was not imported |
| 403 | No `index.php` directly in `htdocs`, or permissions/.htaccess issue |
| 404 | Files were deployed into a subfolder, or the filename/case is wrong |

Then log in and test:

1. `admin@motoshop.com` / `password` → change the password immediately.
2. One customer registration and login.
3. Add to cart → checkout → order appears in admin.
4. One POS/walk-in sale in the cashier panel.
5. Upload a product image and confirm it displays.

---

## 7. Immediately after the first successful login

The seed data uses weak default passwords:

```
admin@motoshop.com     / password
cashier@motoshop.com   / password
customer@motoshop.com  / password
```

Change the admin password right away in **Admin → Settings → My Profile**.
Change or deactivate the seeded cashier and customer accounts.

---

## 8. Updating the live site

After local changes:

```powershell
cd C:\xampp\htdocs\MotoShop
git status
git add .
git commit -m "describe your change"
git push
```

Then redeploy/pull from the InfinityFree Git panel if it does not auto-deploy.
Never commit `config/database.local.php`.

---

## 9. Local XAMPP setup (for comparison)

1. Start Apache and MySQL.
2. Import `database/motoshop.sql` in phpMyAdmin.
3. Open `http://localhost/MotoShop`.

`config/database.php` auto-detects localhost and uses:

```
DB_HOST=localhost
DB_USER=root
DB_PASS=
DB_NAME=motoshop_db
```

No local config file is required on XAMPP.

---

## 10. Quick troubleshooting

### 403 at the domain root

- Confirm `/htdocs/index.php` exists and is named exactly `index.php`.
- Delete InfinityFree's default `index2.html`.
- Confirm the domain is attached to the same hosting account where you uploaded
  the files.

### 404 for `/index.php`

- The files are probably in a subfolder. Move the contents of that folder up
  into `/htdocs`.
- Linux is case-sensitive: `Index.php` is not `index.php`.

### "MotoShop needs database setup"

- `config/database.local.php` is missing, in the wrong folder, or still has
  `sqlXXX` / `if0_XXXXXXXX` placeholders.
- Create it at `/htdocs/config/database.local.php`.

### "Database connection failed"

- Check **Control Panel → Error Logs** for the exact MySQL error.
- `Access denied` → wrong username/password.
- `Unknown database` → wrong `DB_NAME`.
- `Connection refused` / timeout → wrong `DB_HOST`.
- If the tables are missing, import `database/motoshop_infinityfree.sql`.

### Uploaded images do not show

- Confirm `/htdocs/uploads/` exists and is writable (`755`).
- Confirm `uploads/.htaccess` was uploaded.
