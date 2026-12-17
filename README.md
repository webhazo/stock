# Emergency supply plan

Checklist website for a 3-day, 7-day and 1-month emergency supply, saved to a MySQL database.

## Deploying
Every push to `main` uploads the site to `/public_html/stock/` over FTP (see `.github/workflows/deploy.yml`).
Add these repository secrets under Settings → Secrets and variables → Actions:
`FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`.

## First-time setup on the host
1. Create a MySQL database and user, then run `setup.sql` in phpMyAdmin.
2. Copy `config.example.php` to `/public_html/stock/config.php` on the host and fill it in.
   `config.php` is never stored in this repository and deploys never overwrite it.
3. The site password is set in `config.php`. After 5 wrong tries the site locks for 15 minutes.
