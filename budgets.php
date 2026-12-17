<?php
// =============================================================
// Budgets page: a monthly spending limit per main spending
// category. The same limit applies every month; this page shows
// how much of it has been used in the chosen month.
//
// Budgets go on main categories only. Spending in a sub-category
// counts toward its parent (Groceries counts toward Food), so a
// separate Groceries budget would count the same money twice.
//
// Forms post back here with a hidden "action" field: save or remove.
// =============================================================
session_start();
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/queries.php';
$userId = require_login();
post_due_recurring($db, $userId);   // add any recurring payments due by today

$month = month_from_url();
$errors = [];
$form = ['category_id' => '', 'monthly_limit' => ''];

// ============================ Handle forms ============================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    // ---------- Set or change a limit ----------
    if ($action === 'save') {
        $form = [
            'category_id'   => (int) ($_POST['category_id'] ?? 0),
            'monthly_limit' => trim($_POST['monthly_limit'] ?? ''),
        ];

        // Must be one of this user's MAIN spending categories.
        $stmt = $db->prepare("SELECT COUNT(*) FROM categories WHERE id = ? AND user_id = ? AND type = 'expense' AND parent_id IS NULL");
        $stmt->execute([$form['category_id'], $userId]);
        if ((int) $stmt->fetchColumn() !== 1) {
            $errors['category_id'] = 'Choose a spending category.';
        }
        $limit = parse_amount($form['monthly_limit']);
        if ($limit === null) {
            $errors['monthly_limit'] = 'Enter a limit above 0, like 3000.';
        }

        if (empty($errors)) {
            // One budget per category (UNIQUE user_id + category_id in the database).
            // ON DUPLICATE KEY UPDATE: add it if new, otherwise change the existing limit.
            $stmt = $db->prepare('INSERT INTO budgets (user_id, category_id, monthly_limit) VALUES (?, ?, ?)
                                  ON DUPLICATE KEY UPDATE monthly_limit = VALUES(monthly_limit)');
            $stmt->execute([$userId, $form['category_id'], $limit]);
            flash('Budget saved.');
            redirect('budgets.php?month=' . $month);
        }
    }

    // ---------- Remove a limit ----------
    if ($action === 'remove') {
        $stmt = $db->prepare('DELETE FROM budgets WHERE id = ? AND user_id = ?');
        $stmt->execute([(int) ($_POST['id'] ?? 0), $userId]);
        flash('Budget removed.');
        redirect('budgets.php?month=' . $month);
    }
}

// ============================ Load the page ============================
$budgets = get_budget_progress($db, $userId, $month);

// Editing? (budgets.php?edit=4, where 4 is the category id) Fill the form.
if (isset($_GET['edit']) && empty($errors)) {
    foreach ($budgets as $budget) {
        if ((int) $budget['category_id'] === (int) $_GET['edit']) {
            $form = ['category_id' => $budget['category_id'], 'monthly_limit' => money($budget['monthly_limit'])];
        }
    }
}

// Main spending categories for the dropdown, marking the ones that already have a limit.
$budgetedIds = array_column($budgets, 'category_id');
$mainExpenseCategories = array_filter(get_category_options($db, $userId), function ($category) {
    return $category['type'] === 'expense' && $category['parent_id'] === null;
});

$totalLimit = array_sum(array_column($budgets, 'monthly_limit'));
$totalSpent = array_sum(array_column($budgets, 'spent'));
$isCurrentMonth = $month === date('Y-m');

$pageTitle = 'Budgets';
$activePage = 'budgets';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <h1>Budgets</h1>
</div>

<div class="split">
    <!-- Left: the month, totals and each budget's progress -->
    <div>
        <div class="tile">
            <div class="month-nav">
                <a class="btn-ghost" href="budgets.php?month=<?= shift_month($month, -1) ?>" aria-label="Previous month">‹</a>
                <h2><?= e(month_label($month)) ?></h2>
                <a class="btn-ghost" href="budgets.php?month=<?= shift_month($month, 1) ?>" aria-label="Next month">›</a>
            </div>
            <div class="totals">
                <div><p class="tile-title">Budgeted</p><p class="num"><?= money($totalLimit) ?></p></div>
                <div><p class="tile-title">Spent</p><p class="num"><?= money($totalSpent) ?></p></div>
                <div>
                    <p class="tile-title"><?= $totalSpent > $totalLimit ? 'Over by' : 'Left to spend' ?></p>
                    <p class="num <?= $totalSpent > $totalLimit ? 'over' : '' ?>"><?= money(abs($totalLimit - $totalSpent)) ?></p>
                </div>
            </div>
        </div>

        <div class="tile">
            <?php if (empty($budgets)): ?>
                <p class="empty"><strong>No budgets yet</strong>Set a monthly limit for a category, like 4,000 for Food.</p>
            <?php else: ?>
                <ul class="budget-list">
                    <?php foreach ($budgets as $budget):
                        $percent = $budget['spent'] / $budget['monthly_limit'] * 100;
                        $isOver = $budget['spent'] > $budget['monthly_limit'];
                        // "Close" from 80% on, to warn before the limit is reached.
                        $state = $isOver ? 'is-over' : ($percent >= 80 ? 'is-close' : '');
                    ?>
                        <li class="budget-row <?= $state ?>">
                            <div class="budget-top">
                                <span class="icon-circle small" aria-hidden="true"><?= e($budget['icon']) ?></span>
                                <strong><?= e($budget['name']) ?></strong>
                                <span class="num budget-amounts">
                                    <?= money($budget['spent']) ?> <span class="muted">of <?= money($budget['monthly_limit']) ?></span>
                                </span>
                            </div>
                            <!-- The bar's width is the percentage used, capped at 100% so it never sticks out. -->
                            <div class="bar" aria-hidden="true"><span style="width: <?= min(100, round($percent, 1)) ?>%"></span></div>
                            <div class="budget-bottom">
                                <?php if ($isOver): ?>
                                    <span class="over">Over by <?= money($budget['spent'] - $budget['monthly_limit']) ?></span>
                                <?php else: ?>
                                    <span class="muted"><?= money($budget['monthly_limit'] - $budget['spent']) ?> left<?= $isCurrentMonth ? '' : ' that month' ?></span>
                                <?php endif; ?>
                                <div class="row-actions">
                                    <a class="btn-ghost" href="budgets.php?month=<?= e($month) ?>&amp;edit=<?= $budget['category_id'] ?>">Edit</a>
                                    <form method="post" action="budgets.php?month=<?= e($month) ?>" data-confirm="Remove the budget for “<?= e($budget['name']) ?>”?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="remove">
                                        <input type="hidden" name="id" value="<?= $budget['id'] ?>">
                                        <button type="submit" class="btn-ghost danger">Remove</button>
                                    </form>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right: set a limit -->
    <div class="stack">
        <form class="tile" id="budget-form" method="post" action="budgets.php?month=<?= e($month) ?>" data-validate>
            <h2><?= $form['category_id'] ? 'Change a limit' : 'Set a monthly limit' ?></h2>
            <p class="muted form-lead">The limit repeats every month. Sub-categories count toward their main category.</p>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">

            <div class="field">
                <label for="bg_category">Category</label>
                <select id="bg_category" name="category_id" required <?= invalid_attr($errors, 'category_id') ?> data-error="Choose a spending category.">
                    <option value="">Choose…</option>
                    <?php foreach ($mainExpenseCategories as $category): ?>
                        <option value="<?= $category['id'] ?>" <?= (int) $form['category_id'] === (int) $category['id'] ? 'selected' : '' ?>>
                            <?= e($category['icon'] . ' ' . $category['name']) ?><?= in_array($category['id'], $budgetedIds) ? ' (has a limit)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'category_id', 'bg_category') ?>
            </div>

            <div class="field">
                <label for="bg_limit">Monthly limit (KSh)</label>
                <input type="text" inputmode="decimal" id="bg_limit" name="monthly_limit" required data-amount
                       class="amount-input" placeholder="0"
                       value="<?= e($form['monthly_limit']) ?>" <?= invalid_attr($errors, 'monthly_limit') ?>
                       data-error="Enter a limit above 0, like 3000.">
                <?= field_error($errors, 'monthly_limit', 'bg_limit') ?>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn">Save limit</button>
                <?php if ($form['category_id']): ?><a class="btn-ghost" href="budgets.php?month=<?= e($month) ?>">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
