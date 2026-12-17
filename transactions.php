<?php
// =============================================================
// Transactions page: record money coming in (income) and going
// out (expenses), then edit, delete and filter them by month.
//
// A transaction has no "type" column of its own: its category
// decides it. Spending under "Food" is an expense because Food
// is an expense category. That way the two can never disagree.
//
// Forms post back here with a hidden "action" field:
// add, update or delete.
// =============================================================
session_start();
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/queries.php';
$userId = require_login();
post_due_recurring($db, $userId);   // add any recurring payments due by today

$errors = [];
$form = ['id' => '', 'type' => 'expense', 'category_id' => '', 'account_id' => '',
         'amount' => '', 'transaction_date' => date('Y-m-d'), 'description' => ''];

// ============================ Handle forms ============================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    // ---------- Add or update a transaction ----------
    if ($action === 'add' || $action === 'update') {
        $form = [
            'id'               => (int) ($_POST['id'] ?? 0),
            'type'             => ($_POST['type'] ?? '') === 'income' ? 'income' : 'expense',
            'category_id'      => (int) ($_POST['category_id'] ?? 0),
            'account_id'       => (int) ($_POST['account_id'] ?? 0),
            'amount'           => trim($_POST['amount'] ?? ''),
            'transaction_date' => $_POST['transaction_date'] ?? '',
            'description'      => trim($_POST['description'] ?? ''),
        ];

        // The category and the account must both belong to this user.
        $stmt = $db->prepare('SELECT type FROM categories WHERE id = ? AND user_id = ?');
        $stmt->execute([$form['category_id'], $userId]);
        $categoryType = $stmt->fetchColumn();   // false if not found
        if ($categoryType === false) {
            $errors['category_id'] = 'Choose a category.';
        } elseif ($categoryType !== $form['type']) {
            // Someone sent an income category with "Spending" ticked (JS stops this normally).
            $errors['category_id'] = 'Choose a ' . ($form['type'] === 'income' ? 'income' : 'spending') . ' category.';
        }

        $stmt = $db->prepare('SELECT COUNT(*) FROM accounts WHERE id = ? AND user_id = ?');
        $stmt->execute([$form['account_id'], $userId]);
        if ((int) $stmt->fetchColumn() !== 1) {
            $errors['account_id'] = 'Choose an account.';
        }

        $amount = parse_amount($form['amount']);
        if ($amount === null) {
            $errors['amount'] = 'Enter an amount above 0, like 250.';
        }
        if (!valid_date($form['transaction_date'])) {
            $errors['transaction_date'] = 'Choose a date.';
        } elseif (is_future($form['transaction_date'])) {
            // Money can't move on a day that hasn't happened. Payments that
            // repeat are set up as recurring and added when their day comes.
            $errors['transaction_date'] = "That day hasn't happened yet. For a payment that repeats, use Recurring.";
        }
        if (mb_strlen($form['description']) > 255) {
            $errors['description'] = 'Keep the description under 255 characters.';
        }

        if (empty($errors)) {
            $description = $form['description'] === '' ? null : $form['description'];
            if ($action === 'add') {
                $stmt = $db->prepare('INSERT INTO transactions (user_id, category_id, account_id, amount, description, transaction_date) VALUES (?, ?, ?, ?, ?, ?)');
                $stmt->execute([$userId, $form['category_id'], $form['account_id'], $amount, $description, $form['transaction_date']]);
                flash($form['type'] === 'income' ? 'Income saved.' : 'Expense saved.');
            } else {
                // "AND user_id = ?" so nobody can change another person's transaction.
                $stmt = $db->prepare('UPDATE transactions SET category_id = ?, account_id = ?, amount = ?, description = ?, transaction_date = ? WHERE id = ? AND user_id = ?');
                $stmt->execute([$form['category_id'], $form['account_id'], $amount, $description, $form['transaction_date'], $form['id'], $userId]);
                flash('Transaction updated.');
            }
            // Show the month the transaction is in, so the user sees it in the list.
            redirect('transactions.php?month=' . substr($form['transaction_date'], 0, 7));
        }
    }

    // ---------- Delete a transaction ----------
    if ($action === 'delete') {
        $stmt = $db->prepare('DELETE FROM transactions WHERE id = ? AND user_id = ?');
        $stmt->execute([(int) ($_POST['id'] ?? 0), $userId]);
        flash('Transaction deleted.');
        redirect('transactions.php?month=' . month_from_url());
    }
}

// ============================ Load the page ============================

// Editing? (transactions.php?edit=12) Fill the form with that transaction.
if (isset($_GET['edit']) && empty($errors)) {
    $stmt = $db->prepare('
        SELECT t.id, t.category_id, t.account_id, t.amount, t.transaction_date, t.description, c.type
        FROM transactions t JOIN categories c ON c.id = t.category_id
        WHERE t.id = ? AND t.user_id = ?');
    $stmt->execute([(int) $_GET['edit'], $userId]);
    $editing = $stmt->fetch();
    if ($editing) {
        $form = $editing;
        $form['amount'] = money($editing['amount']);
        $form['description'] = $editing['description'] ?? '';
    }
}
$isEditing = !empty($form['id']);

$accounts   = get_accounts($db, $userId);
$categories = get_category_options($db, $userId);

// ---------- Filters (from the address bar) ----------
$month      = month_from_url();
$accountId  = (int) ($_GET['account'] ?? 0);
$categoryId = (int) ($_GET['category'] ?? 0);

// Build the WHERE clause step by step. Only values go in $params,
// never into the SQL text, so the query stays safe from SQL injection.
$where  = ['t.user_id = ?', "DATE_FORMAT(t.transaction_date, '%Y-%m') = ?"];
$params = [$userId, $month];
if ($accountId > 0) {
    $where[]  = 't.account_id = ?';
    $params[] = $accountId;
}
if ($categoryId > 0) {
    // Choosing a main category also shows its sub-categories (Food shows Groceries too).
    $where[]  = '(c.id = ? OR c.parent_id = ?)';
    $params[] = $categoryId;
    $params[] = $categoryId;
}

$stmt = $db->prepare('
    SELECT t.id, t.amount, t.description, t.transaction_date, t.recurring_id,
           c.name AS category_name, c.icon AS category_icon, c.type,
           p.name AS parent_name,
           a.name AS account_name, a.icon AS account_icon
    FROM transactions t
    JOIN categories c ON c.id = t.category_id
    LEFT JOIN categories p ON p.id = c.parent_id
    JOIN accounts a ON a.id = t.account_id
    WHERE ' . implode(' AND ', $where) . '
    ORDER BY t.transaction_date DESC, t.id DESC');
$stmt->execute($params);
$transactions = $stmt->fetchAll();

// Totals for what is shown.
$moneyIn = 0;
$moneyOut = 0;
foreach ($transactions as $row) {
    if ($row['type'] === 'income') {
        $moneyIn += $row['amount'];
    } else {
        $moneyOut += $row['amount'];
    }
}

// Links to the previous and next month keep the other filters.
function month_link($month, $accountId, $categoryId)
{
    $query = ['month' => $month];
    if ($accountId)  { $query['account'] = $accountId; }
    if ($categoryId) { $query['category'] = $categoryId; }
    return 'transactions.php?' . http_build_query($query);
}

$pageTitle = 'Transactions';
$activePage = 'transactions';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <h1>Transactions</h1>
</div>

<div class="split">
    <!-- Left: month, filters, totals and the list -->
    <div>
        <div class="tile">
            <div class="month-nav">
                <a class="btn-ghost" href="<?= e(month_link(shift_month($month, -1), $accountId, $categoryId)) ?>" aria-label="Previous month">‹</a>
                <h2><?= e(month_label($month)) ?></h2>
                <a class="btn-ghost" href="<?= e(month_link(shift_month($month, 1), $accountId, $categoryId)) ?>" aria-label="Next month">›</a>
            </div>

            <!-- A GET form: filtering only reads data, so the choices go in the address bar. -->
            <form class="filters" method="get" action="transactions.php">
                <input type="hidden" name="month" value="<?= e($month) ?>">
                <label class="sr-only" for="f_account">Account</label>
                <select id="f_account" name="account">
                    <option value="0">All accounts</option>
                    <?php foreach ($accounts as $account): ?>
                        <option value="<?= $account['id'] ?>" <?= $accountId === (int) $account['id'] ? 'selected' : '' ?>><?= e($account['icon'] . ' ' . $account['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="sr-only" for="f_category">Category</label>
                <select id="f_category" name="category">
                    <option value="0">All categories</option>
                    <?php foreach ($categories as $category): ?>
                        <?php if ($category['parent_id'] === null): // sub-categories are included with their parent ?>
                            <option value="<?= $category['id'] ?>" <?= $categoryId === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['icon'] . ' ' . $category['name']) ?></option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-small btn-secondary">Filter</button>
                <?php if ($accountId || $categoryId): ?>
                    <a class="btn-ghost" href="transactions.php?month=<?= e($month) ?>">Clear</a>
                <?php endif; ?>
            </form>

            <div class="totals">
                <div><p class="tile-title">Money in</p><p class="num in">+<?= money($moneyIn) ?></p></div>
                <div><p class="tile-title">Money out</p><p class="num"><?= $moneyOut > 0 ? "−" : "" ?><?= money($moneyOut) ?></p></div>
                <div><p class="tile-title">Difference</p><p class="num <?= $moneyIn - $moneyOut < 0 ? 'over' : '' ?>"><?= money($moneyIn - $moneyOut) ?></p></div>
            </div>
        </div>

        <div class="tile">
            <?php if (empty($transactions)): ?>
                <p class="empty"><strong>Nothing here yet</strong>No transactions in <?= e(month_label($month)) ?><?= ($accountId || $categoryId) ? ' that match the filters' : '' ?>.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Date</th><th>What</th><th>Account</th><th class="right">Amount (KSh)</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($transactions as $row): ?>
                            <tr>
                                <td class="num muted nowrap"><?= date('j M', strtotime($row['transaction_date'])) ?></td>
                                <td>
                                    <div class="txn-what">
                                        <span class="icon-circle small" aria-hidden="true"><?= e($row['category_icon']) ?></span>
                                        <div>
                                            <strong><?= e($row['description'] ?? $row['category_name']) ?></strong>
                                            <span class="muted"><?= e($row['parent_name'] === null ? $row['category_name'] : $row['parent_name'] . ' › ' . $row['category_name']) ?><?= $row['recurring_id'] !== null ? ' · ↻ Recurring' : '' ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td><span class="chip"><?= e($row['account_icon'] . ' ' . $row['account_name']) ?></span></td>
                                <td class="right num <?= $row['type'] === 'income' ? 'in' : '' ?>"><?= $row['type'] === 'income' ? '+' : '−' ?><?= money($row['amount']) ?></td>
                                <td>
                                    <div class="row-actions">
                                        <a class="btn-ghost" href="<?= e(month_link($month, $accountId, $categoryId)) ?>&amp;edit=<?= $row['id'] ?>">Edit</a>
                                        <form method="post" action="transactions.php?month=<?= e($month) ?>" data-confirm="Delete this transaction?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                            <button type="submit" class="btn-ghost danger">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right: add / edit form -->
    <div class="stack">
        <?php if (empty($accounts)): ?>
            <div class="tile empty"><strong>Add an account first</strong>Every transaction comes from or goes into an account. <a href="accounts.php">Add one</a>.</div>
        <?php else: ?>
        <form class="tile" id="transaction-form" method="post" action="transactions.php" data-validate>
            <h2><?= $isEditing ? 'Edit transaction' : 'Add a transaction' ?></h2>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $isEditing ? 'update' : 'add' ?>">
            <input type="hidden" name="id" value="<?= e($form['id']) ?>">

            <div class="field">
                <div class="segmented" role="radiogroup" aria-label="Kind of transaction">
                    <input type="radio" id="type_expense" name="type" value="expense" <?= $form['type'] === 'expense' ? 'checked' : '' ?>>
                    <label for="type_expense">Spending</label>
                    <input type="radio" id="type_income" name="type" value="income" <?= $form['type'] === 'income' ? 'checked' : '' ?>>
                    <label for="type_income">Income</label>
                </div>
            </div>

            <div class="field">
                <label for="tx_amount">Amount (KSh)</label>
                <input type="text" inputmode="decimal" id="tx_amount" name="amount" required data-amount
                       class="amount-input" placeholder="0"
                       value="<?= e($form['amount']) ?>" <?= invalid_attr($errors, 'amount') ?>
                       data-error="Enter an amount above 0, like 250.">
                <?= field_error($errors, 'amount', 'tx_amount') ?>
            </div>

            <div class="field">
                <label for="tx_category">Category</label>
                <!-- Both groups are sent; transactions.js hides the group that doesn't match the type above. -->
                <select id="tx_category" name="category_id" required <?= invalid_attr($errors, 'category_id') ?> data-error="Choose a category.">
                    <option value="">Choose…</option>
                    <?php foreach (['expense' => 'Spending', 'income' => 'Income'] as $type => $groupLabel): ?>
                        <optgroup label="<?= $groupLabel ?>" data-type="<?= $type ?>">
                            <?php foreach ($categories as $category): ?>
                                <?php if ($category['type'] === $type): ?>
                                    <option value="<?= $category['id'] ?>" <?= (int) $form['category_id'] === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['icon'] . ' ' . $category['label']) ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'category_id', 'tx_category') ?>
            </div>

            <div class="field-row">
                <div class="field">
                    <label for="tx_account">Account</label>
                    <select id="tx_account" name="account_id" required <?= invalid_attr($errors, 'account_id') ?> data-error="Choose an account.">
                        <?php foreach ($accounts as $account): ?>
                            <option value="<?= $account['id'] ?>" <?= (int) $form['account_id'] === (int) $account['id'] ? 'selected' : '' ?>><?= e($account['icon'] . ' ' . $account['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'account_id', 'tx_account') ?>
                </div>
                <div class="field">
                    <label for="tx_date">Date</label>
                    <!-- max = today: the browser won't accept a later date. PHP checks again. -->
                    <input type="date" id="tx_date" name="transaction_date" required max="<?= date('Y-m-d') ?>"
                           value="<?= e($form['transaction_date']) ?>" <?= invalid_attr($errors, 'transaction_date') ?>
                           data-error="Choose today or an earlier date.">
                    <?= field_error($errors, 'transaction_date', 'tx_date') ?>
                </div>
            </div>

            <div class="field">
                <label for="tx_description">Description <span class="muted">(optional)</span></label>
                <input type="text" id="tx_description" name="description" maxlength="255" placeholder="e.g. Lunch at the cafeteria"
                       value="<?= e($form['description']) ?>" <?= invalid_attr($errors, 'description') ?>>
                <?= field_error($errors, 'description', 'tx_description') ?>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn"><?= $isEditing ? 'Save changes' : 'Save' ?></button>
                <?php if ($isEditing): ?><a class="btn-ghost" href="transactions.php?month=<?= e($month) ?>">Cancel</a><?php endif; ?>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>
<script src="<?= asset('assets/js/transactions.js') ?>" defer></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
