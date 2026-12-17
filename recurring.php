<?php
// =============================================================
// Recurring page: payments that repeat (rent, a data bundle, a
// subscription, a monthly allowance). The user sets each one up
// once; SpendWise adds it as a normal transaction on every date it
// is due, using post_due_recurring() in includes/queries.php.
//
// Ordinary transactions can't be dated after today. A recurring
// rule can be: it is a plan, not money. Its transactions are only
// added when their day comes.
//
// Forms post back here with a hidden "action": add, update or delete.
// =============================================================
session_start();
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/queries.php';
$userId = require_login();
post_due_recurring($db, $userId);   // add any recurring payments due by today

$frequencies = ['weekly' => 'Every week', 'monthly' => 'Every month', 'yearly' => 'Every year'];

$errors = [];
$form = ['id' => '', 'type' => 'expense', 'category_id' => '', 'account_id' => '',
         'amount' => '', 'description' => '', 'frequency' => 'monthly', 'next_date' => date('Y-m-d')];

// The earliest first date allowed when adding: one year ago.
// An older date would add a long list of past transactions in one go.
$earliestDate = date('Y-m-d', strtotime('-1 year'));
$tomorrow     = date('Y-m-d', strtotime('+1 day'));

// ============================ Handle forms ============================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    // ---------- Add or update a recurring payment ----------
    if ($action === 'add' || $action === 'update') {
        $form = [
            'id'          => (int) ($_POST['id'] ?? 0),
            'type'        => ($_POST['type'] ?? '') === 'income' ? 'income' : 'expense',
            'category_id' => (int) ($_POST['category_id'] ?? 0),
            'account_id'  => (int) ($_POST['account_id'] ?? 0),
            'amount'      => trim($_POST['amount'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'frequency'   => $_POST['frequency'] ?? '',
            'next_date'   => $_POST['next_date'] ?? '',
        ];

        // The same ownership checks as a normal transaction.
        $stmt = $db->prepare('SELECT type FROM categories WHERE id = ? AND user_id = ?');
        $stmt->execute([$form['category_id'], $userId]);
        $categoryType = $stmt->fetchColumn();
        if ($categoryType === false) {
            $errors['category_id'] = 'Choose a category.';
        } elseif ($categoryType !== $form['type']) {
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
        if ($form['description'] === '' || mb_strlen($form['description']) > 255) {
            $errors['description'] = 'Give it a name of up to 255 characters, like Netflix.';
        }
        if (!isset($frequencies[$form['frequency']])) {
            $errors['frequency'] = 'Choose how often it repeats.';
        }

        // Adding: the first date may be in the past (up to a year), and the
        // missed dates are added straight away. Editing: today's payment has
        // already been added, so the next one must be after today.
        if (!valid_date($form['next_date'])) {
            $errors['next_date'] = 'Choose a date.';
        } elseif ($action === 'add' && $form['next_date'] < $earliestDate) {
            $errors['next_date'] = 'Choose a date within the last year.';
        } elseif ($action === 'update' && $form['next_date'] < $tomorrow) {
            $errors['next_date'] = 'Choose a date after today. Payments up to today are already added.';
        }

        if (empty($errors)) {
            $dayOfMonth = (int) substr($form['next_date'], 8, 2);   // '2026-12-21' -> 21
            if ($action === 'add') {
                $stmt = $db->prepare('INSERT INTO recurring_transactions (user_id, category_id, account_id, amount, description, frequency, next_date, day_of_month)
                                      VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$userId, $form['category_id'], $form['account_id'], $amount, $form['description'],
                                $form['frequency'], $form['next_date'], $dayOfMonth]);
                flash(is_future($form['next_date']) ? 'Recurring payment saved.' : 'Recurring payment saved. Payments up to today were added to Transactions.');
            } else {
                // "AND user_id = ?" so nobody can change another person's rule.
                $stmt = $db->prepare('UPDATE recurring_transactions SET category_id = ?, account_id = ?, amount = ?, description = ?, frequency = ?, next_date = ?, day_of_month = ?
                                      WHERE id = ? AND user_id = ?');
                $stmt->execute([$form['category_id'], $form['account_id'], $amount, $form['description'],
                                $form['frequency'], $form['next_date'], $dayOfMonth, $form['id'], $userId]);
                flash('Recurring payment updated. Past transactions are unchanged.');
            }
            // Redirecting loads the page again, and post_due_recurring() at the
            // top adds any payments that are due by today.
            redirect('recurring.php');
        }
    }

    // ---------- Delete a recurring payment ----------
    // Stops future payments. Transactions it already added are kept
    // (ON DELETE SET NULL on transactions.recurring_id).
    if ($action === 'delete') {
        $stmt = $db->prepare('DELETE FROM recurring_transactions WHERE id = ? AND user_id = ?');
        $stmt->execute([(int) ($_POST['id'] ?? 0), $userId]);
        flash('Recurring payment deleted. Its past transactions are kept.');
        redirect('recurring.php');
    }
}

// ============================ Load the page ============================

// Editing? (recurring.php?edit=3) Fill the form with that rule.
if (isset($_GET['edit']) && empty($errors)) {
    $stmt = $db->prepare('
        SELECT r.id, r.category_id, r.account_id, r.amount, r.description, r.frequency, r.next_date, c.type
        FROM recurring_transactions r JOIN categories c ON c.id = r.category_id
        WHERE r.id = ? AND r.user_id = ?');
    $stmt->execute([(int) $_GET['edit'], $userId]);
    $editing = $stmt->fetch();
    if ($editing) {
        $form = $editing;
        $form['amount'] = money($editing['amount']);
    }
}
$isEditing = !empty($form['id']);

$accounts   = get_accounts($db, $userId);
$categories = get_category_options($db, $userId);

// Every rule, soonest first, with its category and account.
$stmt = $db->prepare('
    SELECT r.id, r.amount, r.description, r.frequency, r.next_date, r.day_of_month,
           c.name AS category_name, c.icon AS category_icon, c.type, p.name AS parent_name,
           a.name AS account_name, a.icon AS account_icon
    FROM recurring_transactions r
    JOIN categories c ON c.id = r.category_id
    LEFT JOIN categories p ON p.id = c.parent_id
    JOIN accounts a ON a.id = r.account_id
    WHERE r.user_id = ?
    ORDER BY r.next_date, r.description');
$stmt->execute([$userId]);
$rules = $stmt->fetchAll();

// Roughly how much the repeating spending costs per month:
// a weekly payment happens 52 times a year, so 52 / 12 times a month.
$perMonth = ['weekly' => 52 / 12, 'monthly' => 1, 'yearly' => 1 / 12];
$monthlyCost = 0;
foreach ($rules as $rule) {
    if ($rule['type'] === 'expense') {
        $monthlyCost += $rule['amount'] * $perMonth[$rule['frequency']];
    }
}

// "Every month on the 21st", "Every Friday", "Every year on 3 Mar"
function repeat_label($rule)
{
    $next = strtotime($rule['next_date']);
    if ($rule['frequency'] === 'weekly') {
        return 'Every ' . date('l', $next);
    }
    if ($rule['frequency'] === 'monthly') {
        // date('jS') writes a day with its ending: 1st, 2nd, 21st.
        return 'Every month on the ' . date('jS', mktime(0, 0, 0, 1, (int) $rule['day_of_month'], 2000));
    }
    return 'Every year on ' . date('j M', $next);
}

$pageTitle = 'Recurring';
$activePage = 'recurring';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <h1>Recurring</h1>
</div>

<div class="split">
    <!-- Left: the list of recurring payments -->
    <div>
        <div class="tile">
            <?php if (empty($rules)): ?>
                <p class="empty"><strong>Nothing repeats yet</strong>Add rent, a data bundle or a subscription once, and SpendWise records it on every date it's due.</p>
            <?php else: ?>
                <p class="tile-title">Repeating spending costs about <strong class="num">KSh <?= money(round($monthlyCost)) ?></strong> a month.</p>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>What</th><th class="hide-sm">Account</th><th class="right">Amount (KSh)</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($rules as $rule): ?>
                            <tr>
                                <td>
                                    <div class="txn-what">
                                        <span class="icon-circle small" aria-hidden="true"><?= e($rule['category_icon']) ?></span>
                                        <div>
                                            <strong><?= e($rule['description']) ?></strong>
                                            <span class="muted"><?= e($rule['parent_name'] === null ? $rule['category_name'] : $rule['parent_name'] . ' › ' . $rule['category_name']) ?></span>
                                            <span class="muted"><?= e(repeat_label($rule)) ?> · next <?= date('j M Y', strtotime($rule['next_date'])) ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td class="hide-sm"><span class="chip"><?= e($rule['account_icon'] . ' ' . $rule['account_name']) ?></span></td>
                                <td class="right num <?= $rule['type'] === 'income' ? 'in' : '' ?>"><?= $rule['type'] === 'income' ? '+' : '−' ?><?= money($rule['amount']) ?></td>
                                <td>
                                    <div class="row-actions">
                                        <a class="btn-ghost" href="recurring.php?edit=<?= $rule['id'] ?>">Edit</a>
                                        <form method="post" action="recurring.php" data-confirm="Stop this recurring payment? Transactions it already added are kept.">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= $rule['id'] ?>">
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
            <div class="tile empty"><strong>Add an account first</strong>Every payment comes from or goes into an account. <a href="accounts.php">Add one</a>.</div>
        <?php else: ?>
        <!-- The ids match the transaction form, so transactions.js can filter the categories here too. -->
        <form class="tile" id="recurring-form" method="post" action="recurring.php" data-validate>
            <h2><?= $isEditing ? 'Edit recurring payment' : 'Add a recurring payment' ?></h2>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $isEditing ? 'update' : 'add' ?>">
            <input type="hidden" name="id" value="<?= e($form['id']) ?>">

            <div class="field">
                <div class="segmented" role="radiogroup" aria-label="Kind of payment">
                    <input type="radio" id="type_expense" name="type" value="expense" <?= $form['type'] === 'expense' ? 'checked' : '' ?>>
                    <label for="type_expense">Spending</label>
                    <input type="radio" id="type_income" name="type" value="income" <?= $form['type'] === 'income' ? 'checked' : '' ?>>
                    <label for="type_income">Income</label>
                </div>
            </div>

            <div class="field">
                <label for="rc_description">Name</label>
                <input type="text" id="rc_description" name="description" required maxlength="255" placeholder="e.g. Netflix"
                       value="<?= e($form['description']) ?>" <?= invalid_attr($errors, 'description') ?>
                       data-error="Give it a name, like Netflix.">
                <?= field_error($errors, 'description', 'rc_description') ?>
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

            <div class="field">
                <label for="tx_account">Account</label>
                <select id="tx_account" name="account_id" required <?= invalid_attr($errors, 'account_id') ?> data-error="Choose an account.">
                    <?php foreach ($accounts as $account): ?>
                        <option value="<?= $account['id'] ?>" <?= (int) $form['account_id'] === (int) $account['id'] ? 'selected' : '' ?>><?= e($account['icon'] . ' ' . $account['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'account_id', 'tx_account') ?>
            </div>

            <div class="field-row">
                <div class="field">
                    <label for="rc_frequency">Repeats</label>
                    <select id="rc_frequency" name="frequency" required <?= invalid_attr($errors, 'frequency') ?> data-error="Choose how often it repeats.">
                        <?php foreach ($frequencies as $value => $label): ?>
                            <option value="<?= $value ?>" <?= $form['frequency'] === $value ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'frequency', 'rc_frequency') ?>
                </div>
                <div class="field">
                    <label for="rc_date"><?= $isEditing ? 'Next payment' : 'First payment' ?></label>
                    <!-- min: a year back when adding (missed dates are added now); after today when editing. -->
                    <input type="date" id="rc_date" name="next_date" required min="<?= $isEditing ? $tomorrow : $earliestDate ?>"
                           value="<?= e($form['next_date']) ?>" <?= invalid_attr($errors, 'next_date') ?>
                           data-error="<?= $isEditing ? 'Choose a date after today.' : 'Choose a date within the last year.' ?>">
                    <?= field_error($errors, 'next_date', 'rc_date') ?>
                </div>
            </div>
            <?php if (!$isEditing): ?>
                <p class="form-note">If the first payment was in the past, every payment up to today is added now.</p>
            <?php endif; ?>

            <div class="form-actions">
                <button type="submit" class="btn"><?= $isEditing ? 'Save changes' : 'Save' ?></button>
                <?php if ($isEditing): ?><a class="btn-ghost" href="recurring.php">Cancel</a><?php endif; ?>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>
<script src="<?= asset('assets/js/transactions.js') ?>" defer></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
