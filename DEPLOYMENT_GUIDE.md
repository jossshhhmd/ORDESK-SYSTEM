# ORDESK Live Deployment Guide

Use this guide when moving the local XAMPP ORDESK system to a live domain or subdomain.

## Recommended Hosting

- PHP 8.2 or newer
- MySQL or MariaDB
- Apache with `.htaccess` support
- SSL/HTTPS enabled
- File Manager, FTP/SFTP, or SSH access
- phpMyAdmin or MySQL import access
- Writable `uploads` and `private_storage` folders

Recommended live URL format:

```text
https://ordesk.yourdomain.com
```

## Local Export

Run the SQL export from the ORDESK project root:

```powershell
C:\xampp\php\php.exe tools\export_database.php
```

Then create the deployment package:

```powershell
C:\xampp\php\php.exe tools\create_deployment_package.php
```

If the PHP zip extension is not enabled, use the PowerShell package builder:

```powershell
powershell -ExecutionPolicy Bypass -File tools\create_deployment_package.ps1
```

Generated files will be saved in:

```text
deployment_exports/
```

## Upload Steps

1. Upload the generated ORDESK code package to the live document root or subdomain folder.
2. Extract the package.
3. Create a live MySQL database.
4. Import the latest `.sql` backup in phpMyAdmin.
5. Set production environment values from `.env.production.example`.
6. Confirm these folders exist and are writable by PHP:
   - `uploads`
   - `uploads/pouch_attachments`
   - `uploads/billing_attachments`
   - `uploads/card_ticketing`
   - `uploads/jobs`
   - `uploads/hr_requests`
   - `uploads/hr_inventory`
   - `uploads/audit`
   - `uploads/creatives`
   - `private_storage`
7. Open `system_check.php` as an admin and review all warnings.
8. Test login, uploads, secure file preview/download, pouch flow, HR requests, and materials inventory.

## Production Environment Values

Minimum required values:

```text
ORDESK_ENV=production
ORDESK_FORCE_SECURE_COOKIES=1
ORDESK_ALLOW_SEED_ACCOUNTS=0
ORDESK_DB_HOST=your_live_db_host
ORDESK_DB_PORT=3306
ORDESK_DB_NAME=your_live_db_name
ORDESK_DB_USER=your_live_db_user
ORDESK_DB_PASS=your_live_db_password
```

## Safety Notes

- Do not upload real passwords in `.env.production.example`.
- Do not expose `private_storage` directly in the browser.
- Keep `.htaccess` files during upload.
- Change demo or temporary passwords before users go live.
- Keep a copy of the SQL backup before importing to the live server.
