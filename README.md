# ORDESK SYSTEM

ORDESK is a PHP/MySQL internal operations and monitoring system.

## Included modules

- Dashboard and authentication
- Jobs and ticketing
- HR requests and inventory
- Audit and reports
- Stock control and reimbursements
- Creative materials and file handling
- Telegram integrations

## Repository safety

This repository tracks application source code and deployment documentation only.
Runtime data is intentionally excluded from Git:

- `uploads/`
- `private_storage/`
- `storage/`
- `deployment_exports/`
- `_codex_backups/`
- `.env` files and database exports

Never commit real passwords, database dumps, API keys, bot tokens, or user-uploaded files.

## Local setup

1. Install PHP 8.2+ with MySQLi and Apache/XAMPP.
2. Create a local MySQL database.
3. Configure the environment variables from `.env.production.example` for your local setup.
4. Keep `uploads/` and `private_storage/` writable by PHP.
5. Use `DEPLOYMENT_GUIDE.md` for live deployment steps.

## Git workflow

```powershell
git switch -c develop
git add .
git commit -m "Initial ORDESK SYSTEM source"
git push -u origin develop
```

Use pull requests from `develop` into `main` for reviewed changes.
