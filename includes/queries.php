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
