# SpendWise: Student Budget & Expense Tracker

SpendWise is a web app for students and beginner budgeters with limited or irregular income. It shows where your money goes each month and helps you stay within your limits.

Final assessment project for BIT221 Internet Programming. Sector: Finance and Financial Literacy.

## Features

- **Accounts:** keep money in several places (M-Pesa, Cash, Bank) and see each balance.
- **Transfers:** move money between your accounts. A transfer is not spending, so it never counts as an expense.
- **Transactions:** record income and expenses. Edit or delete them, and filter by month, account or category. A transaction can't be dated after today: money can't move on a day that hasn't happened.
- **Recurring payments:** set up rent, a data bundle or a subscription once (weekly, monthly or yearly). SpendWise adds it to Transactions on each date it's due.
- **Categories:** edit the default categories or add your own, with one level of sub-categories (Food › Groceries).
- **Budgets:** set a monthly spending limit per category. Spending in a sub-category counts toward its main category.
- **Savings goals:** save toward a target. Add money as you go. If you set a date, SpendWise works out how much to save each month.
- **Dashboard:** shows your total balance, money in and out, and how much is left to spend. It also shows where the month's money went by category, a six-month cash-flow chart, spending against each budget, recent transactions, a savings goal and your accounts.

SpendWise is manual entry only: it does not connect to banks or M-Pesa. It does not give financial advice.

## Technologies

| Technology | What it does in SpendWise |
|---|---|
| HTML | Structures every page: forms, tables, and the dashboard's SVG chart |
| CSS | Plain CSS with custom properties (`assets/css/style.css`). The layout is responsive: on phones the sidebar becomes a top bar with a hamburger menu. |
| JavaScript | Plain JS. It validates forms in the browser, asks before deleting, filters the category list by type, and fades the success messages. |
| PHP | Server logic: sessions and log-in, validation, database queries, and drawing the chart |
| MySQL | Stores all data. PHP talks to it through PDO with prepared statements. |

## Run it locally (XAMPP)

1. Install [XAMPP](https://www.apachefriends.org/), then start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Put the project in XAMPP's web folder, for example `C:\xampp\htdocs\SpendWise`.
3. Open phpMyAdmin (http://localhost/phpmyadmin), go to **Import** and choose `database/spendwise.sql`.
   The file creates the `spendwise` database, its tables and a demo account. It deletes any existing `spendwise` database first.
4. Open http://localhost/SpendWise/.

**Demo log-in:** `demo@spendwise.test` / `demo1234`

The demo account belongs to a made-up student and holds six months of synthetic data. The dates are calculated from the day you import the file, so the dashboard always shows the current month. You can also sign up for a new, empty account.

The database settings are in `includes/db.php`. They use XAMPP's defaults (user `root`, no password).

## Project structure

```
SpendWise/
├── index.php            Front door: sends you to the dashboard
├── register.php         Sign up (also creates default categories and a Cash account)
├── login.php            Log in
├── logout.php           Log out (POST only)
├── dashboard.php        The month at a glance
├── transactions.php     Add, edit, delete and filter income and expenses
├── recurring.php        Payments that repeat (rent, subscriptions)
├── accounts.php         Accounts and transfers between them
├── categories.php       Categories and sub-categories
├── budgets.php          Monthly limits per category
├── goals.php            Savings goals
├── includes/
│   ├── db.php           Database connection (PDO)
│   ├── functions.php    Shared helpers: escaping, CSRF, flash messages, money and month formatting, validation
│   ├── queries.php      Database queries used by more than one page (balances, budgets, monthly totals, adding due recurring payments)
│   ├── default_categories.php  The categories every new user starts with
│   ├── header.php / footer.php       Layout around logged-in pages (sidebar)
│   └── auth_top.php / auth_bottom.php  Layout around the sign-up and log-in pages
├── assets/
│   ├── css/style.css    All styles; fonts.css loads the two local fonts
│   ├── fonts/           Hanken Grotesk and Instrument Serif (open-source, SIL OFL)
│   └── js/              forms.js (validation), app.js (messages, delete confirm), plus one file per page that needs it
├── database/spendwise.sql   Database schema and demo data
└── docs/design/         The design mockup the interface was built from
```

### How a page works

Each page follows the same pattern, from top to bottom:

1. `session_start()`, connect to the database, and `require_login()` to get the logged-in user's id.
2. If a form was posted: check the CSRF token, validate every field, then save and redirect back to the page (Post/Redirect/Get, so refreshing doesn't submit the form twice). If validation fails, the page shows the form again with the errors.
3. Load the data the page needs.
4. Output the HTML, escaping every value from the database with `e()` to prevent XSS.

## Database design

```
users ─┬─< accounts ──────┬─< transactions >── categories ─┐
       │                  │        └── recurring_id ─> recurring_transactions (the rule that added it)
       │                  └─< transfers (from / to)        │ parent_id
       ├─< categories ─────────────────────────────────────┘ (one level of sub-categories)
       ├─< recurring_transactions >── categories, accounts
       ├─< budgets >── categories   (one per category, UNIQUE user + category)
       └─< savings_goals
```

- **Balances are never stored.** An account's balance is calculated each time: opening balance + income − expenses + transfers in − transfers out. A stored balance could drift out of step with the transactions.
- **A transaction's type comes from its category.** An expense is anything in an expense category, so the two can never disagree.
- **Transfers have their own table.** Moving money between accounts changes balances but is never counted as income or spending.
- **Recurring payments are rules, not money.** `recurring_transactions` stores what repeats and its `next_date`. When the user opens a page, `post_due_recurring()` adds a normal transaction for every date that has come and moves `next_date` on. XAMPP has no scheduler to do this at midnight, so it runs on the next visit instead. It runs inside a database transaction with `SELECT … FOR UPDATE`, so two tabs opening at once can't add the same payment twice. This keeps the rule that no transaction is dated after today.
- **Foreign keys protect the data.** You can't delete an account or category that transactions still use. A user's rows are deleted with the user (`ON DELETE CASCADE`).
- **Every query includes the user's id** (`WHERE ... AND user_id = ?`), so users can only see and change their own data.

## Validation and security

- **Two layers of validation:** JavaScript checks each form before it is sent, then PHP checks everything again. JavaScript can be turned off or bypassed, so the server never trusts the browser.
- **Passwords** are stored as hashes made with `password_hash()`, never as plain text.
- **SQL injection:** every query uses prepared statements with `?` placeholders.
- **XSS:** every value shown on a page is escaped with `htmlspecialchars()` (the `e()` helper).
- **CSRF:** every form carries a secret token that the server checks.
- **Errors:** if the database is down, users see a friendly message and the details go to the server log.

## AI acknowledgement

I used Claude (Anthropic) as a coding assistant on this project, under the course's rules on AI use. It helped me:

- design the database schema
- write and explain the PHP, JavaScript and CSS
- design the interface (a mockup first, then the real styles)
- test the pages in an automated browser
- debug problems along the way
- create the synthetic demo data

I set the requirements, chose the features and design direction, and tested the app in XAMPP myself. I have reviewed the code and can explain how every part works. The Git history shows the project being built step by step.
