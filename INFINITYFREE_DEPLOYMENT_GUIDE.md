# MotoShop — InfinityFree Hosting & Deployment Guide

Dili ko direktang maka-create o maka-login sa imong InfinityFree account tungod kay nagkinahanglan kini og personal account, email verification, ug CAPTCHA, pero **gi-andam na nako ang tibuok project** para diretso na lang nimo i-upload sa InfinityFree!

---

## Step 1: Create an InfinityFree Account & Hosting Account
1. Adto sa [https://www.infinityfree.com](https://www.infinityfree.com) ug pag-register / login.
2. Click **Create Account**.
3. Pilia ang free subdomain (e.g. `motoshop.infinityfreeapp.com` o `motoshop.epizy.com`) o i-connect ang imong custom domain.
4. Human ma-create, ablihi ang **Control Panel (VistaPanel)**.

---

## Step 2: Create the MySQL Database
1. Sa Control Panel, adto sa **MySQL Databases**.
2. Paghimo og bag-ong database, pananglitan: `motoshop` (ang full name mahimong `if0_XXXXXXXX_motoshop`).
3. I-note ang imong **4 ka MySQL details** nga makita sa maong page:
   - **MySQL Hostname:** e.g. `sql203.infinityfree.com`
   - **MySQL Username:** e.g. `if0_38123456`
   - **MySQL Password:** imong vPanel / hosting password
   - **MySQL Database Name:** e.g. `if0_38123456_motoshop`

---

## Step 3: Import the Database (`motoshop_infinityfree.sql`)
> **Importante:** Ayaw gamita ang `motoshop.sql` sa InfinityFree kay gibabagan sa InfinityFree ang `CREATE DATABASE`. Gamita ang **`database/motoshop_infinityfree.sql`** nga akong gi-andam!

1. Sa **MySQL Databases**, click **phpMyAdmin** tupad sa database nga imong gihimo.
2. Sa phpMyAdmin, click **Import** tab sa taas.
3. Click **Choose File** ug pilia ang:
   `C:\xampp\htdocs\MotoShop\database\motoshop_infinityfree.sql`
4. Click **Import / Go** sa ubos.

---

## Step 4: Update `config/database.php`
Ablihi ang `C:\xampp\htdocs\MotoShop\config\database.php` ug ilisi ang live hosting credentials (lines 13–16):

```php
define('DB_HOST', 'sqlXXX.infinityfree.com'); // Imong MySQL Hostname
define('DB_USER', 'if0_XXXXXXXX');            // Imong MySQL Username
define('DB_PASS', 'YOUR_VPANEL_PASSWORD');    // Imong MySQL Password
define('DB_NAME', 'if0_XXXXXXXX_motoshop');   // Imong Database Name
```

*(Ang `SITE_URL` automatic na nga mo-detect sa imong live domain!)*

---

## Step 5: Upload Files to `htdocs/`
1. Sa InfinityFree Dashboard, adto sa **File Manager** (o gamita ang **FileZilla** gamit ang imong FTP details).
2. Sulod sa **`htdocs/`** folder sa server (ayaw i-upload sulod sa subfolder kon gusto nimo nga main site siya), i-upload ang **tanang sulod** sa `C:\xampp\htdocs\MotoShop\` (labot na ang `.htaccess`, `index.php`, `admin/`, `cashier/`, `customer/`, `assets/`, `config/`, `includes/`, `uploads/`).
3. Siguroha nga ang `uploads/` folder naay write permissions (`755`).

---

## Step 6: Setup Free SSL / HTTPS & Domain
1. Sa InfinityFree Client Area, adto sa **Free SSL Certificates** → **New SSL Certificate**.
2. I-type ang imong domain ug pilia ang **Self-Signed** or **Let's Encrypt / ZeroSSL** (i-setup ang CNAME records kung i-ask).
3. Kung active na ang SSL certificate, i-install kini sa Control Panel → **SSL/TLS**.
4. I-uncomment ang HTTPS redirect sa `.htaccess`:
   ```apache
   RewriteEngine On
   RewriteCond %{HTTPS} off
   RewriteRule ^(.*)$ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
   ```
5. Sa `config/config.php`, i-set ang `'APP_ENV'` ngadto sa `'production'` ug `'secure' => true` kung naka-HTTPS na.

---

## Default Login Credentials
- **Admin:** `admin@motoshop.com` / `password`
- **Cashier:** `cashier@motoshop.com` / `password`
- **Customer:** `customer@motoshop.com` / `password`
