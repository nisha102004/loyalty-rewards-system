# LoyaltyLoop - Customer Loyalty Rewards System

A web app for a factory that sells products in boxes. Each box has a unique secret code printed **inside** it.
Customers register, enter the code to earn points, and swap points for rewards. The factory owner generates
code batches for printing, manages rewards, fulfils claims and monitors fraud from an admin panel.

## Features
**Customer:** register/login, redeem box codes, points balance + history, rewards catalog, claim rewards.
**Owner (admin):** dashboard (codes issued/redeemed, points issued/outstanding, failed attempts), generate code batches
and download a printing CSV, revoke batches, add/edit rewards and stock, fulfil or cancel+refund claims,
fraud monitor (suspicious users/IPs, attempt log), block/unblock customers.

## Tech stack
PHP 8+ (no framework), MySQL/MariaDB via PDO, plain HTML/CSS. Runs on XAMPP.

## Setup (XAMPP on Windows)
1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Put this folder at `C:\xampp\htdocs\loyaltyloop\`.
3. Copy `.env.example` to `.env` and edit it (set a long random `APP_SECRET`, admin email/password).
4. Open a terminal in the project folder and run:
   ```
   C:\xampp\php\php.exe database\setup.php
   ```
   This creates the database, tables, the admin account and 3 sample rewards.
5. Open http://localhost/loyaltyloop/ in your browser.
   Admin login: the `ADMIN_EMAIL` / `ADMIN_PASSWORD` from your `.env`.

## Run the tests
```
C:\xampp\php\php.exe tests\run_tests.php
```
See `TEST_PLAN.md` for the manual end-to-end checklist.

## Demo flow
1. Log in as admin -> **Code Batches** -> generate 10 codes (30 points each) -> download CSV.
2. Log out, register a customer, paste a code on **My Points**. Points go up.
3. Try the same code again -> rejected. Try 5 wrong codes -> temporary lockout.
4. Claim a reward; log in as admin -> **Claims** -> mark delivered or cancel & refund.
5. Check **Fraud Monitor** to see the failed attempts.

## Docs
`ASSUMPTIONS.md`, `ARCHITECTURE.md`, `AI_LOG.md`, `TEST_PLAN.md`.

Deployed link: _(add here if you deploy)_
