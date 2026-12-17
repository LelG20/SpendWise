<?php
// =============================================================
// Database queries used by more than one page.
// Every query filters by user_id, so a user only ever sees
// their own data.
// =============================================================

// All of a user's accounts, each with its current balance.
// The balance is calculated, never stored:
//   opening balance + income - expenses + transfers in - transfers out
// COALESCE(x, 0) turns "no rows" (NULL) into 0.
function get_accounts($db, $userId)
{
    $sql = "
        SELECT a.id, a.name, a.type, a.icon, a.opening_balance,
               a.opening_balance
             + COALESCE((SELECT SUM(t.amount) FROM transactions t
                         JOIN categories c ON c.id = t.category_id
                         WHERE t.account_id = a.id AND c.type = 'income'), 0)
             - COALESCE((SELECT SUM(t.amount) FROM transactions t
                         JOIN categories c ON c.id = t.category_id
                         WHERE t.account_id = a.id AND c.type = 'expense'), 0)
             + COALESCE((SELECT SUM(amount) FROM transfers WHERE to_account_id   = a.id), 0)
             - COALESCE((SELECT SUM(amount) FROM transfers WHERE from_account_id = a.id), 0)
               AS balance
        FROM accounts a
        WHERE a.user_id = ?
        ORDER BY a.id";
    $stmt = $db->prepare($sql);
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

// All of a user's categories in dropdown order: each main category
// followed by its sub-categories. Each row gets a "label" like
// "Food" or "Food › Groceries".
function get_category_options($db, $userId)
{
    $stmt = $db->prepare("
        SELECT c.id, c.name, c.icon, c.type, c.parent_id, p.name AS parent_name
        FROM categories c
        LEFT JOIN categories p ON p.id = c.parent_id   -- LEFT JOIN: main categories have no parent
        WHERE c.user_id = ?
        ORDER BY c.type DESC,                          -- 'expense' before 'income'
                 COALESCE(p.name, c.name),             -- keep each family together
                 c.parent_id IS NOT NULL,              -- the main category first
                 c.name");
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row['label'] = $row['parent_name'] === null ? $row['name'] : $row['parent_name'] . ' › ' . $row['name'];
    }
    return $rows;
}

// Every budget with how much was spent against it in one month
// ('2026-12'). Spending in a sub-category counts toward its main
// category: Groceries counts toward Food's budget.
function get_budget_progress($db, $userId, $month)
{
    $stmt = $db->prepare("
        SELECT b.id, b.category_id, b.monthly_limit, c.name, c.icon,
               COALESCE(s.spent, 0) AS spent
        FROM budgets b
        JOIN categories c ON c.id = b.category_id
        LEFT JOIN (
            -- Spending per main category: a sub-category's money is grouped under its parent.
            SELECT COALESCE(cat.parent_id, cat.id) AS main_id, SUM(t.amount) AS spent
            FROM transactions t
            JOIN categories cat ON cat.id = t.category_id
            WHERE t.user_id = ? AND cat.type = 'expense'
              AND DATE_FORMAT(t.transaction_date, '%Y-%m') = ?
            GROUP BY main_id
        ) s ON s.main_id = b.category_id
        WHERE b.user_id = ?
        ORDER BY (COALESCE(s.spent, 0) / b.monthly_limit) DESC, c.name   -- closest to the limit first
    ");
    $stmt->execute([$userId, $month, $userId]);
    return $stmt->fetchAll();
}

// Money in and out for each month from $fromMonth to $toMonth ('2026-07' to '2026-12').
// Returns ['2026-07' => ['income' => 0, 'expense' => 0, 'income_count' => 0, 'expense_count' => 0], ...]
// with every month present, even months with nothing recorded.
// Transfers are not included: moving money between accounts isn't income or spending.
function get_monthly_totals($db, $userId, $fromMonth, $toMonth)
{
    $totals = [];
    for ($m = $fromMonth; $m <= $toMonth; $m = shift_month($m, 1)) {   // 'YYYY-MM' strings compare in date order
        $totals[$m] = ['income' => 0, 'expense' => 0, 'income_count' => 0, 'expense_count' => 0];
    }

    $stmt = $db->prepare("
        SELECT DATE_FORMAT(t.transaction_date, '%Y-%m') AS month, c.type,
               SUM(t.amount) AS total, COUNT(*) AS how_many
        FROM transactions t
        JOIN categories c ON c.id = t.category_id
        WHERE t.user_id = ?
          AND t.transaction_date >= ?   -- first day of the first month
          AND t.transaction_date < ?    -- first day of the month after the last one
        GROUP BY month, c.type");
    $stmt->execute([$userId, $fromMonth . '-01', shift_month($toMonth, 1) . '-01']);
    foreach ($stmt->fetchAll() as $row) {
        $totals[$row['month']][$row['type']] = (float) $row['total'];
        $totals[$row['month']][$row['type'] . '_count'] = (int) $row['how_many'];
    }
    return $totals;
}

// How much was spent in each main spending category in one month ('2026-12'),
// biggest first. Sub-categories are added to their parent (Groceries counts as Food).
// Categories with no spending that month are left out.
function get_spending_by_category($db, $userId, $month)
{
    $stmt = $db->prepare("
        SELECT main.id, main.name, main.icon, SUM(t.amount) AS spent
        FROM transactions t
        JOIN categories c    ON c.id = t.category_id
        JOIN categories main ON main.id = COALESCE(c.parent_id, c.id)   -- the main category
        WHERE t.user_id = ? AND c.type = 'expense'
          AND DATE_FORMAT(t.transaction_date, '%Y-%m') = ?
        GROUP BY main.id, main.name, main.icon
        ORDER BY spent DESC");
    $stmt->execute([$userId, $month]);
    return $stmt->fetchAll();
}

// Adds a transaction for every recurring payment whose day has come,
// then moves each rule's next_date forward. If a rule was due several
// times since the user's last visit (e.g. a weekly payment, 3 weeks
// away), it adds one transaction per missed date.
// XAMPP has no scheduler to do this at midnight, so pages that show
// money call this first: entries appear the first time the user looks.
function post_due_recurring($db, $userId)
{
    $today = date('Y-m-d');
    $db->beginTransaction();
    try {
        // FOR UPDATE locks these rules until commit(), so two tabs opening
        // at the same moment can't both add the same transaction.
        $stmt = $db->prepare('SELECT * FROM recurring_transactions WHERE user_id = ? AND next_date <= ? FOR UPDATE');
        $stmt->execute([$userId, $today]);
        $due = $stmt->fetchAll();

        $insert = $db->prepare('INSERT INTO transactions (user_id, category_id, account_id, recurring_id, amount, description, transaction_date)
                                VALUES (?, ?, ?, ?, ?, ?, ?)');
        $moveOn = $db->prepare('UPDATE recurring_transactions SET next_date = ? WHERE id = ?');

        foreach ($due as $rule) {
            $date = $rule['next_date'];
            while ($date <= $today) {   // 'YYYY-MM-DD' text compares in date order
                $insert->execute([$userId, $rule['category_id'], $rule['account_id'], $rule['id'],
                                  $rule['amount'], $rule['description'], $date]);
                $date = next_due_date($date, $rule['frequency'], (int) $rule['day_of_month']);
            }
            $moveOn->execute([$date, $rule['id']]);
        }
        $db->commit();
    } catch (PDOException $e) {
        // Undo the half-done work; the page still loads and we try again next visit.
        $db->rollBack();
        error_log('SpendWise recurring payments failed: ' . $e->getMessage());
    }
}
