-- =============================================================
-- SpendWise database
-- Import this file in phpMyAdmin (XAMPP) or run:
--   mysql -u root < database/spendwise.sql
-- WARNING: it drops and recreates the database, erasing its data.
-- =============================================================

DROP DATABASE IF EXISTS spendwise;
CREATE DATABASE spendwise CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE spendwise;

-- -------------------------------------------------------------
-- users: one row per person who signs up.
-- We store a password HASH (from PHP's password_hash), never the
-- real password, so a leaked database does not leak passwords.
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
-- The list is shared by all users and filled in below.
-- -------------------------------------------------------------
CREATE TABLE categories (
    id    INT AUTO_INCREMENT PRIMARY KEY,
    name  VARCHAR(50) NOT NULL,
    type  ENUM('income', 'expense') NOT NULL,
    icon  VARCHAR(10) NOT NULL                    -- an emoji shown in the UI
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
    amount           DECIMAL(10,2) NOT NULL CHECK (amount > 0),
    description      VARCHAR(255),
    transaction_date DATE NOT NULL,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- Deleting a user deletes their transactions too (CASCADE).
    FOREIGN KEY (user_id)     REFERENCES users(id)      ON DELETE CASCADE,
    -- A category in use cannot be deleted (RESTRICT).
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
    -- Speeds up "this user's transactions for this month", the dashboard's main query.
    INDEX idx_user_date (user_id, transaction_date)
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- budgets: a monthly spending limit a user sets for one expense
-- category. The same limit applies every month; the dashboard
-- compares it with that month's spending.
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

-- -------------------------------------------------------------
-- Starting categories every user can pick from.
-- -------------------------------------------------------------
INSERT INTO categories (name, type, icon) VALUES
    ('Allowance',      'income',  '💵'),
    ('Part-time Job',  'income',  '💼'),
    ('Scholarship',    'income',  '🎓'),
    ('Other Income',   'income',  '➕'),
    ('Food',           'expense', '🍔'),
    ('Rent',           'expense', '🏠'),
    ('Transport',      'expense', '🚌'),
    ('School Supplies','expense', '📚'),
    ('Airtime & Data', 'expense', '📱'),
    ('Entertainment',  'expense', '🎬'),
    ('Health',         'expense', '💊'),
    ('Other Expense',  'expense', '🧾');
