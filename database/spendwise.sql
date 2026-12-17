-- =============================================================
-- SpendWise database
-- Import this file in phpMyAdmin (XAMPP) or run:
--   mysql -u root < database/spendwise.sql
-- WARNING: it drops and recreates the database, erasing its data.
-- =============================================================

DROP DATABASE IF EXISTS spendwise;
CREATE DATABASE spendwise CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE spendwise;
-- Read this file as UTF-8, so the emoji icons are stored correctly
-- whichever tool imports it (phpMyAdmin or the mysql command line).
SET NAMES utf8mb4;

-- -------------------------------------------------------------
-- users: one row per person who signs up.
-- We store a password HASH (from PHP's password_hash), never the
-- real password, so a leaked database does not leak passwords.
-- To delete a user: DELETE their transactions, transfers and
-- recurring payments first, then the user. (Deleting the user alone fails, because
-- their own categories and accounts are still in use.)
-- -------------------------------------------------------------
CREATE TABLE users (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    full_name     VARCHAR(100) NOT NULL,
    email         VARCHAR(150) NOT NULL UNIQUE,   -- UNIQUE: one account per email
    password_hash VARCHAR(255) NOT NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- categories: the labels a transaction can have (Food, Rent...).
-- "type" says whether the category is for money coming in or
-- going out, so a transaction's type comes from its category.
--
-- user_id:   the user who owns this category. Every user gets
--            their own copy of the default categories when they
--            sign up (list in includes/default_categories.php),
--            so they can rename, re-icon or delete any of them
--            without affecting anyone else.
-- parent_id: NULL = a main category (e.g. Food); a number = a
--            sub-category of that category (e.g. Food > Groceries).
--            Rules checked in PHP: only one level deep, and a
--            sub-category has the same type as its parent.
-- -------------------------------------------------------------
CREATE TABLE categories (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    user_id   INT NOT NULL,
    parent_id INT NULL,
    name      VARCHAR(50) NOT NULL,
    type      ENUM('income', 'expense') NOT NULL,
    icon      VARCHAR(10) NOT NULL,               -- an emoji shown in the UI
    FOREIGN KEY (user_id)   REFERENCES users(id)      ON DELETE CASCADE,
    -- A table can point to itself: a sub-category's parent is another category.
    -- CASCADE: deleting a category deletes its sub-categories too
    -- (still blocked if any of them has transactions, see below).
    FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- accounts: where a user keeps money (M-Pesa, Cash, Bank...).
-- Every new user gets a "Cash" account at sign-up, so their first
-- transaction always has an account to go into.
--
-- The current balance is NOT stored. It is calculated:
--   opening_balance + income - expenses + transfers in - transfers out
-- A stored balance could drift out of sync with the transactions;
-- a calculated one is always right.
-- -------------------------------------------------------------
CREATE TABLE accounts (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL,
    name            VARCHAR(50) NOT NULL,
    type            ENUM('mobile_money', 'cash', 'bank', 'other') NOT NULL,
    icon            VARCHAR(10) NOT NULL,         -- an emoji shown in the UI
    opening_balance DECIMAL(10,2) NOT NULL DEFAULT 0,  -- money already there when added
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- recurring_transactions: payments that repeat, like rent, a data
-- bundle or a subscription. A row here is a RULE, not money.
-- On the day a rule is due, PHP adds a normal transaction from it
-- and moves next_date forward (post_due_recurring() in
-- includes/queries.php). So no transaction is ever dated after
-- today, but the user never has to type the same entry again.
--
-- day_of_month: the day of the month it was set up for (1-31).
-- Kept so a payment on the 31st returns to the 31st after a short
-- month: 31 Jan -> 28 Feb -> 31 Mar.
-- -------------------------------------------------------------
CREATE TABLE recurring_transactions (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    user_id      INT NOT NULL,
    category_id  INT NOT NULL,
    account_id   INT NOT NULL,
    amount       DECIMAL(10,2) NOT NULL CHECK (amount > 0),
    description  VARCHAR(255) NOT NULL,           -- its name, e.g. "Netflix"
    frequency    ENUM('weekly', 'monthly', 'yearly') NOT NULL,
    next_date    DATE NOT NULL,                   -- the next day a transaction is due
    day_of_month TINYINT NOT NULL CHECK (day_of_month BETWEEN 1 AND 31),
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)     REFERENCES users(id)      ON DELETE CASCADE,
    -- Like transactions: a category or account used by a rule can't be deleted.
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
    FOREIGN KEY (account_id)  REFERENCES accounts(id)   ON DELETE RESTRICT,
    -- Finds "this user's rules that are due" quickly.
    INDEX idx_user_next (user_id, next_date)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- transactions: every income or expense a user records.
-- DECIMAL(10,2) stores money exactly; FLOAT would cause rounding
-- errors (0.1 + 0.2 != 0.3).
-- -------------------------------------------------------------
CREATE TABLE transactions (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    user_id          INT NOT NULL,
    category_id      INT NOT NULL,
    account_id       INT NOT NULL,                -- which account the money left or entered
    recurring_id     INT NULL,                    -- the recurring rule that added it, if any
    amount           DECIMAL(10,2) NOT NULL CHECK (amount > 0),
    description      VARCHAR(255),
    transaction_date DATE NOT NULL,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- CASCADE: deleting a user deletes their transactions too.
    FOREIGN KEY (user_id)     REFERENCES users(id)      ON DELETE CASCADE,
    -- A category in use cannot be deleted (RESTRICT).
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
    -- An account with transactions cannot be deleted (RESTRICT).
    FOREIGN KEY (account_id)  REFERENCES accounts(id)   ON DELETE RESTRICT,
    -- SET NULL: deleting a recurring rule keeps the transactions it already added.
    FOREIGN KEY (recurring_id) REFERENCES recurring_transactions(id) ON DELETE SET NULL,
    -- Speeds up "this user's transactions for this month", the dashboard's main query.
    INDEX idx_user_date (user_id, transaction_date)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- transfers: money moved between a user's own accounts, e.g.
-- withdrawing KSh 1,000 from M-Pesa as cash. It is not income or
-- spending, so it lives in its own table and never shows up in
-- the budget or "money out" totals. (A withdrawal fee is real
-- spending, so it is recorded as a normal expense.)
-- -------------------------------------------------------------
CREATE TABLE transfers (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL,
    from_account_id INT NOT NULL,
    to_account_id   INT NOT NULL,
    amount          DECIMAL(10,2) NOT NULL CHECK (amount > 0),
    note            VARCHAR(255),
    transfer_date   DATE NOT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)         REFERENCES users(id) ON DELETE CASCADE,
    -- No ON DELETE rule = RESTRICT: an account with transfers cannot be deleted.
    FOREIGN KEY (from_account_id) REFERENCES accounts(id),
    FOREIGN KEY (to_account_id)   REFERENCES accounts(id),
    -- Moving money from an account to itself makes no sense.
    CHECK (from_account_id <> to_account_id)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- budgets: a monthly spending limit a user sets for one expense
-- category. The same limit applies every month; the dashboard
-- compares it with that month's spending. A budget on a main
-- category (Food) counts spending in its sub-categories too.
-- -------------------------------------------------------------
CREATE TABLE budgets (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT NOT NULL,
    category_id   INT NOT NULL,
    monthly_limit DECIMAL(10,2) NOT NULL CHECK (monthly_limit > 0),
    FOREIGN KEY (user_id)     REFERENCES users(id)      ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
    -- One budget per category per user: setting it again updates it.
    UNIQUE (user_id, category_id)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- savings_goals: something a user is saving towards.
-- saved_amount goes up as the user adds money to the goal.
-- -------------------------------------------------------------
CREATE TABLE savings_goals (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    user_id       INT NOT NULL,
    name          VARCHAR(100) NOT NULL,
    target_amount DECIMAL(10,2) NOT NULL CHECK (target_amount > 0),
    saved_amount  DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (saved_amount >= 0),
    target_date   DATE,                           -- optional deadline
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =============================================================
-- SAMPLE DATA (synthetic, made up for the demo; no real people)
--
-- Log in with:  demo@spendwise.test  /  demo1234
--
-- Dates are worked out from today's date (CURDATE()), so the demo
-- always shows the current month plus the five before it. In the
-- current month, LEAST(..., CURDATE()) stops any date from landing
-- in the future.
-- =============================================================

-- The password hash was made with PHP: password_hash('demo1234', PASSWORD_DEFAULT)
INSERT INTO users (full_name, email, password_hash)
VALUES ('Amani Wekesa', 'demo@spendwise.test', '$2y$10$ErEohQxU1FhS13QEGX7wguQEpUYvbt5SG.24oN856t76LBxM3xrKC');
SET @u = LAST_INSERT_ID();

-- First day of this month, and of each of the five months before it.
SET @m0 = DATE_FORMAT(CURDATE(), '%Y-%m-01');
SET @m1 = @m0 - INTERVAL 1 MONTH;
SET @m2 = @m0 - INTERVAL 2 MONTH;
SET @m3 = @m0 - INTERVAL 3 MONTH;
SET @m4 = @m0 - INTERVAL 4 MONTH;
SET @m5 = @m0 - INTERVAL 5 MONTH;

-- ---------- Categories (the same defaults sign-up creates) ----------
INSERT INTO categories (user_id, name, type, icon) VALUES (@u, 'Allowance', 'income', '💵');       SET @allowance = LAST_INSERT_ID();
INSERT INTO categories (user_id, name, type, icon) VALUES (@u, 'Part-time Job', 'income', '💼');   SET @job = LAST_INSERT_ID();
INSERT INTO categories (user_id, name, type, icon) VALUES (@u, 'Scholarship', 'income', '🎓');     SET @scholarship = LAST_INSERT_ID();
INSERT INTO categories (user_id, name, type, icon) VALUES (@u, 'Other Income', 'income', '➕');
INSERT INTO categories (user_id, name, type, icon) VALUES (@u, 'Food', 'expense', '🍔');           SET @food = LAST_INSERT_ID();
INSERT INTO categories (user_id, parent_id, name, type, icon) VALUES (@u, @food, 'Groceries', 'expense', '🛒');   SET @groceries = LAST_INSERT_ID();
INSERT INTO categories (user_id, parent_id, name, type, icon) VALUES (@u, @food, 'Eating Out', 'expense', '🍕');  SET @eatingout = LAST_INSERT_ID();
INSERT INTO categories (user_id, name, type, icon) VALUES (@u, 'Rent', 'expense', '🏠');           SET @rent = LAST_INSERT_ID();
INSERT INTO categories (user_id, name, type, icon) VALUES (@u, 'Transport', 'expense', '🚌');      SET @transport = LAST_INSERT_ID();
INSERT INTO categories (user_id, parent_id, name, type, icon) VALUES (@u, @transport, 'Matatu', 'expense', '🚐');     SET @matatu = LAST_INSERT_ID();
INSERT INTO categories (user_id, parent_id, name, type, icon) VALUES (@u, @transport, 'Boda Boda', 'expense', '🏍️'); SET @boda = LAST_INSERT_ID();
INSERT INTO categories (user_id, name, type, icon) VALUES (@u, 'School Supplies', 'expense', '📚'); SET @supplies = LAST_INSERT_ID();
INSERT INTO categories (user_id, name, type, icon) VALUES (@u, 'Airtime & Data', 'expense', '📱');  SET @data = LAST_INSERT_ID();
INSERT INTO categories (user_id, name, type, icon) VALUES (@u, 'Entertainment', 'expense', '🎬');   SET @fun = LAST_INSERT_ID();
INSERT INTO categories (user_id, name, type, icon) VALUES (@u, 'Health', 'expense', '💊');          SET @health = LAST_INSERT_ID();
INSERT INTO categories (user_id, name, type, icon) VALUES (@u, 'Other Expense', 'expense', '🧾');

-- ---------- Accounts ----------
INSERT INTO accounts (user_id, name, type, icon, opening_balance) VALUES (@u, 'M-Pesa', 'mobile_money', '📱', 1200);  SET @mpesa = LAST_INSERT_ID();
INSERT INTO accounts (user_id, name, type, icon, opening_balance) VALUES (@u, 'Cash', 'cash', '💵', 300);             SET @cash = LAST_INSERT_ID();
INSERT INTO accounts (user_id, name, type, icon, opening_balance) VALUES (@u, 'Bank', 'bank', '🏦', 15000);           SET @bank = LAST_INSERT_ID();

-- ---------- Transactions ----------
-- Columns: user, category, account, amount, description, date
INSERT INTO transactions (user_id, category_id, account_id, amount, description, transaction_date) VALUES
-- five months ago
(@u, @allowance, @mpesa, 8000, 'Monthly allowance',  @m5),
(@u, @rent,      @mpesa, 4500, 'Hostel rent',        @m5 + INTERVAL 1 DAY),
(@u, @groceries, @mpesa, 1650, 'Weekly shop',        @m5 + INTERVAL 4 DAY),
(@u, @matatu,    @cash,   800, 'Fare for the month', @m5 + INTERVAL 6 DAY),
(@u, @data,      @mpesa,  500, 'Data bundle',        @m5 + INTERVAL 7 DAY),
(@u, @job,       @mpesa, 3000, 'Tutoring',           @m5 + INTERVAL 14 DAY),
(@u, @eatingout, @cash,   450, 'Lunch with friends', @m5 + INTERVAL 16 DAY),
(@u, @groceries, @mpesa, 1400, 'Weekly shop',        @m5 + INTERVAL 18 DAY),
(@u, @supplies,  @mpesa, 1200, 'Textbook',           @m5 + INTERVAL 20 DAY),
-- four months ago
(@u, @allowance, @mpesa, 8000, 'Monthly allowance',  @m4),
(@u, @rent,      @mpesa, 4500, 'Hostel rent',        @m4 + INTERVAL 1 DAY),
(@u, @groceries, @mpesa, 1800, 'Weekly shop',        @m4 + INTERVAL 3 DAY),
(@u, @matatu,    @cash,   900, 'Fare for the month', @m4 + INTERVAL 5 DAY),
(@u, @data,      @mpesa,  500, 'Data bundle',        @m4 + INTERVAL 6 DAY),
(@u, @fun,       @mpesa,  700, 'Movie night',        @m4 + INTERVAL 12 DAY),
(@u, @job,       @mpesa, 3500, 'Tutoring',           @m4 + INTERVAL 14 DAY),
(@u, @groceries, @mpesa, 1550, 'Weekly shop',        @m4 + INTERVAL 17 DAY),
(@u, @health,    @mpesa,  650, 'Pharmacy',           @m4 + INTERVAL 22 DAY),
(@u, @eatingout, @cash,   600, 'Weekend chips',      @m4 + INTERVAL 25 DAY),
-- three months ago (scholarship month)
(@u, @allowance,   @mpesa,  8000, 'Monthly allowance',   @m3),
(@u, @scholarship, @bank,  10000, 'Bursary',             @m3 + INTERVAL 2 DAY),
(@u, @rent,        @mpesa,  4500, 'Hostel rent',         @m3 + INTERVAL 1 DAY),
(@u, @supplies,    @bank,   2800, 'Lab coat and books',  @m3 + INTERVAL 4 DAY),
(@u, @groceries,   @mpesa,  1900, 'Weekly shop',         @m3 + INTERVAL 5 DAY),
(@u, @matatu,      @cash,    850, 'Fare for the month',  @m3 + INTERVAL 6 DAY),
(@u, @data,        @mpesa,   500, 'Data bundle',         @m3 + INTERVAL 7 DAY),
(@u, @job,         @mpesa,  3000, 'Tutoring',            @m3 + INTERVAL 14 DAY),
(@u, @eatingout,   @cash,    500, 'Lunch with friends',  @m3 + INTERVAL 18 DAY),
(@u, @groceries,   @mpesa,  1500, 'Weekly shop',         @m3 + INTERVAL 20 DAY),
-- two months ago
(@u, @allowance, @mpesa, 8000, 'Monthly allowance',  @m2),
(@u, @rent,      @mpesa, 4500, 'Hostel rent',        @m2 + INTERVAL 1 DAY),
(@u, @groceries, @mpesa, 1700, 'Weekly shop',        @m2 + INTERVAL 3 DAY),
(@u, @matatu,    @cash,   950, 'Fare for the month', @m2 + INTERVAL 5 DAY),
(@u, @boda,      @cash,   300, 'Late from the library', @m2 + INTERVAL 9 DAY),
(@u, @data,      @mpesa,  500, 'Data bundle',        @m2 + INTERVAL 6 DAY),
(@u, @fun,       @mpesa, 1200, 'Concert ticket',     @m2 + INTERVAL 13 DAY),
(@u, @job,       @mpesa, 4000, 'Tutoring',           @m2 + INTERVAL 14 DAY),
(@u, @groceries, @mpesa, 1600, 'Weekly shop',        @m2 + INTERVAL 18 DAY),
(@u, @eatingout, @cash,   700, 'Birthday dinner',    @m2 + INTERVAL 23 DAY),
-- last month
(@u, @allowance, @mpesa, 8000, 'Monthly allowance',  @m1),
(@u, @rent,      @mpesa, 4500, 'Hostel rent',        @m1 + INTERVAL 1 DAY),
(@u, @groceries, @mpesa, 1750, 'Weekly shop',        @m1 + INTERVAL 3 DAY),
(@u, @matatu,    @cash,   900, 'Fare for the month', @m1 + INTERVAL 5 DAY),
(@u, @data,      @mpesa,  500, 'Data bundle',        @m1 + INTERVAL 6 DAY),
(@u, @job,       @mpesa, 3500, 'Tutoring',           @m1 + INTERVAL 14 DAY),
(@u, @supplies,  @mpesa,  450, 'Printing and pens',  @m1 + INTERVAL 15 DAY),
(@u, @groceries, @mpesa, 1450, 'Weekly shop',        @m1 + INTERVAL 17 DAY),
(@u, @fun,       @mpesa,  500, 'Streaming plan',     @m1 + INTERVAL 20 DAY),
(@u, @eatingout, @cash,   550, 'Lunch with friends', @m1 + INTERVAL 24 DAY),
-- this month (never later than today)
(@u, @allowance, @mpesa, 8000, 'Monthly allowance',  @m0),
(@u, @rent,      @mpesa, 4500, 'Hostel rent',        LEAST(@m0 + INTERVAL 1 DAY, CURDATE())),
(@u, @groceries, @mpesa, 1240, 'Weekly shop',        LEAST(@m0 + INTERVAL 3 DAY, CURDATE())),
(@u, @matatu,    @cash,   160, 'Town and back',      LEAST(@m0 + INTERVAL 4 DAY, CURDATE())),
(@u, @data,      @mpesa,  250, 'Data bundle',        LEAST(@m0 + INTERVAL 5 DAY, CURDATE())),
(@u, @matatu,    @cash,   900, 'Fare for the month', LEAST(@m0 + INTERVAL 6 DAY, CURDATE())),
(@u, @eatingout, @cash,   380, 'Lunch at the cafeteria', LEAST(@m0 + INTERVAL 8 DAY, CURDATE())),
(@u, @job,       @mpesa, 3000, 'Tutoring',           LEAST(@m0 + INTERVAL 9 DAY, CURDATE())),
(@u, @boda,      @cash,   250, 'Late from the library', LEAST(@m0 + INTERVAL 10 DAY, CURDATE())),
(@u, @groceries, @mpesa, 1100, 'Weekly shop',        LEAST(@m0 + INTERVAL 11 DAY, CURDATE())),
(@u, @fun,       @mpesa,  600, 'Movie night',        LEAST(@m0 + INTERVAL 12 DAY, CURDATE()));

-- ---------- Transfers (moving money, not spending) ----------
-- Each month some M-Pesa is withdrawn as cash for fares and food.
INSERT INTO transfers (user_id, from_account_id, to_account_id, amount, note, transfer_date) VALUES
(@u, @mpesa, @cash, 2000, 'Withdrawal at agent',   @m5 + INTERVAL 2 DAY),
(@u, @mpesa, @cash, 2000, 'Withdrawal at agent',   @m4 + INTERVAL 2 DAY),
(@u, @mpesa, @cash, 2000, 'Withdrawal at agent',   @m3 + INTERVAL 2 DAY),
(@u, @mpesa, @cash, 2000, 'Withdrawal at agent',   @m2 + INTERVAL 2 DAY),
(@u, @mpesa, @cash, 2000, 'Withdrawal at agent',   @m1 + INTERVAL 2 DAY),
(@u, @mpesa, @bank, 2000, 'Saving for the laptop', @m1 + INTERVAL 15 DAY),
(@u, @mpesa, @cash, 1000, 'Withdrawal at agent',   LEAST(@m0 + INTERVAL 2 DAY, CURDATE()));

-- ---------- Recurring payments ----------
-- Allowance and rent are already recorded for this month above, so
-- their next date is next month. The streaming plan is next due on
-- the 21st of this month: once that day comes, SpendWise adds it to
-- Transactions by itself the next time the demo user opens a page.
INSERT INTO recurring_transactions (user_id, category_id, account_id, amount, description, frequency, next_date, day_of_month) VALUES
(@u, @allowance, @mpesa, 8000, 'Monthly allowance', 'monthly', @m0 + INTERVAL 1 MONTH,                  1),
(@u, @rent,      @mpesa, 4500, 'Hostel rent',       'monthly', @m0 + INTERVAL 1 MONTH + INTERVAL 1 DAY, 2),
(@u, @fun,       @mpesa,  500, 'Streaming plan',    'monthly', @m0 + INTERVAL 20 DAY,                   21);

-- ---------- Budgets (monthly limits) ----------
INSERT INTO budgets (user_id, category_id, monthly_limit) VALUES
(@u, @food,      4000),
(@u, @transport, 1200),
(@u, @rent,      4500),
(@u, @supplies,  1500),
(@u, @fun,       1000),
(@u, @data,       600);

-- ---------- Savings goals ----------
INSERT INTO savings_goals (user_id, name, target_amount, saved_amount, target_date) VALUES
(@u, 'Laptop fund',          60000, 23500, CURDATE() + INTERVAL 8 MONTH),
(@u, 'Emergency fund',       10000,  3200, NULL),
(@u, 'Bus fare home (holidays)', 2500, 2500, NULL);
