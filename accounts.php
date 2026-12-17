<?php
// =============================================================
// Accounts page: where the user keeps money (M-Pesa, Cash, Bank)
// and moves money between those places (transfers).
//
// Every form on this page posts back here with a hidden "action"
// field that says what to do: add_account, update_account,
// delete_account, add_transfer or delete_transfer.
// =============================================================
session_start();
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/queries.php';
$userId = require_login();
post_due_recurring($db, $userId);   // add any recurring payments due by today

// The kinds of account, with a label and the icon each one gets.
$accountTypes = [
    'mobile_money' => ['Mobile money', '📱'],
    'cash'         => ['Cash',         '💵'],
    'bank'         => ['Bank',         '🏦'],
    'other'        => ['Other',        '💳'],
];

$accountErrors  = [];
$transferErrors = [];
// Values shown in the forms (refilled after an error).
$accountForm  = ['id' => '', 'name' => '', 'type' => 'mobile_money', 'opening_balance' => ''];
$transferForm = ['from_account_id' => '', 'to_account_id' => '', 'amount' => '', 'transfer_date' => date('Y-m-d'), 'note' => ''];

// ============================ Handle forms ============================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    // ---------- Add or update an account ----------
    if ($action === 'add_account' || $action === 'update_account') {
        $accountForm = [
            'id'              => (int) ($_POST['id'] ?? 0),
            'name'            => trim($_POST['name'] ?? ''),
            'type'            => $_POST['type'] ?? '',
            'opening_balance' => trim($_POST['opening_balance'] ?? ''),
        ];

        if ($accountForm['name'] === '' || mb_strlen($accountForm['name']) > 50) {
            $accountErrors['name'] = 'Enter a name of up to 50 characters.';
        }
        if (!isset($accountTypes[$accountForm['type']])) {
            $accountErrors['type'] = 'Choose a type.';
        }
        // Opening balance may be left empty or 0; otherwise it must be a valid amount.
        $opening = 0;
        if ($accountForm['opening_balance'] !== '' && $accountForm['opening_balance'] !== '0') {
            $opening = parse_amount($accountForm['opening_balance']);
            if ($opening === null) {
                $accountErrors['opening_balance'] = 'Enter an amount like 2500 or 2500.50.';
            }
        }

        if (empty($accountErrors)) {
            $icon = $accountTypes[$accountForm['type']][1];
            if ($action === 'add_account') {
                $stmt = $db->prepare('INSERT INTO accounts (user_id, name, type, icon, opening_balance) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$userId, $accountForm['name'], $accountForm['type'], $icon, $opening]);
                flash('Account added.');
            } else {
                // "AND user_id = ?" means you can only change your OWN accounts,
                // even if someone edits the hidden id in the form.
                $stmt = $db->prepare('UPDATE accounts SET name = ?, type = ?, icon = ?, opening_balance = ? WHERE id = ? AND user_id = ?');
                $stmt->execute([$accountForm['name'], $accountForm['type'], $icon, $opening, $accountForm['id'], $userId]);
                flash('Account updated.');
            }
            redirect('accounts.php');
        }
    }

    // ---------- Delete an account ----------
    if ($action === 'delete_account') {
        try {
            $stmt = $db->prepare('DELETE FROM accounts WHERE id = ? AND user_id = ?');
            $stmt->execute([(int) ($_POST['id'] ?? 0), $userId]);
            flash('Account deleted.');
        } catch (PDOException $e) {
            // The database refuses (foreign key RESTRICT) while transactions, transfers or recurring payments use it.
            flash("That account has transactions, transfers or recurring payments, so it can't be deleted. Delete those first.");
        }
        redirect('accounts.php');
    }

    // ---------- Add a transfer ----------
    if ($action === 'add_transfer') {
        $transferForm = [
            'from_account_id' => (int) ($_POST['from_account_id'] ?? 0),
            'to_account_id'   => (int) ($_POST['to_account_id'] ?? 0),
            'amount'          => trim($_POST['amount'] ?? ''),
            'transfer_date'   => $_POST['transfer_date'] ?? '',
            'note'            => trim($_POST['note'] ?? ''),
        ];

        // Both accounts must exist and belong to this user.
        $stmt = $db->prepare('SELECT COUNT(*) FROM accounts WHERE id IN (?, ?) AND user_id = ?');
        $stmt->execute([$transferForm['from_account_id'], $transferForm['to_account_id'], $userId]);
        $ownedCount = (int) $stmt->fetchColumn();

        if ($transferForm['from_account_id'] === $transferForm['to_account_id']) {
            $transferErrors['to_account_id'] = 'Choose a different account to move the money to.';
        } elseif ($ownedCount !== 2) {
            $transferErrors['from_account_id'] = 'Choose both accounts.';
        }
        $amount = parse_amount($transferForm['amount']);
        if ($amount === null) {
            $transferErrors['amount'] = 'Enter an amount above 0, like 1000.';
        }
        if (!valid_date($transferForm['transfer_date'])) {
            $transferErrors['transfer_date'] = 'Choose a date.';
        } elseif (is_future($transferForm['transfer_date'])) {
            $transferErrors['transfer_date'] = "That day hasn't happened yet.";
        }
        if (mb_strlen($transferForm['note']) > 255) {
            $transferErrors['note'] = 'Keep the note under 255 characters.';
        }

        if (empty($transferErrors)) {
            $stmt = $db->prepare('INSERT INTO transfers (user_id, from_account_id, to_account_id, amount, note, transfer_date) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute([$userId, $transferForm['from_account_id'], $transferForm['to_account_id'], $amount,
                            $transferForm['note'] === '' ? null : $transferForm['note'], $transferForm['transfer_date']]);
            flash('Transfer saved.');
            redirect('accounts.php');
        }
    }

    // ---------- Delete a transfer ----------
    if ($action === 'delete_transfer') {
        $stmt = $db->prepare('DELETE FROM transfers WHERE id = ? AND user_id = ?');
        $stmt->execute([(int) ($_POST['id'] ?? 0), $userId]);
        flash('Transfer deleted.');
        redirect('accounts.php');
    }
}

// ============================ Load the page ============================

// Editing an account? (accounts.php?edit=5) Fill the form with it.
if (isset($_GET['edit']) && empty($accountErrors)) {
    $stmt = $db->prepare('SELECT id, name, type, opening_balance FROM accounts WHERE id = ? AND user_id = ?');
    $stmt->execute([(int) $_GET['edit'], $userId]);
    $editing = $stmt->fetch();
    if ($editing) {
        $accountForm = $editing;
        $accountForm['opening_balance'] = $editing['opening_balance'] == 0 ? '' : money($editing['opening_balance']);
    }
}
$isEditing = !empty($accountForm['id']);

$accounts = get_accounts($db, $userId);
$total = array_sum(array_column($accounts, 'balance'));

// The 15 most recent transfers, with both account names.
$stmt = $db->prepare("
    SELECT t.id, t.amount, t.note, t.transfer_date,
           f.name AS from_name, f.icon AS from_icon,
           d.name AS to_name,   d.icon AS to_icon
    FROM transfers t
    JOIN accounts f ON f.id = t.from_account_id
    JOIN accounts d ON d.id = t.to_account_id
    WHERE t.user_id = ?
    ORDER BY t.transfer_date DESC, t.id DESC
    LIMIT 15");
$stmt->execute([$userId]);
$transfers = $stmt->fetchAll();

$pageTitle = 'Accounts';
$activePage = 'accounts';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <h1>Accounts</h1>
</div>

<div class="split">
    <!-- Left: account cards and transfer history -->
    <div>
        <div class="tile total-tile">
            <p class="tile-title">Total across all accounts</p>
            <p class="kpi-num num"><?= money($total) ?><small>KSh</small></p>
        </div>

        <div class="acct-grid">
            <?php foreach ($accounts as $account): ?>
                <article class="tile acct-card">
                    <div class="acct-top">
                        <span class="icon-circle" aria-hidden="true"><?= e($account['icon']) ?></span>
                        <div>
                            <h2><?= e($account['name']) ?></h2>
                            <p class="muted"><?= e($accountTypes[$account['type']][0]) ?></p>
                        </div>
                    </div>
                    <p class="acct-balance num <?= $account['balance'] < 0 ? 'over' : '' ?>"><?= money($account['balance']) ?> <small>KSh</small></p>
                    <div class="row-actions">
                        <a class="btn-ghost" href="accounts.php?edit=<?= $account['id'] ?>">Edit</a>
                        <form method="post" action="accounts.php" data-confirm="Delete the account “<?= e($account['name']) ?>”?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_account">
                            <input type="hidden" name="id" value="<?= $account['id'] ?>">
                            <button type="submit" class="btn-ghost danger">Delete</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if (empty($accounts)): ?>
            <div class="tile empty"><strong>No accounts yet</strong>Add where you keep your money, like M-Pesa or cash.</div>
        <?php endif; ?>

        <div class="tile">
            <h2>Transfers</h2>
            <?php if (empty($transfers)): ?>
                <p class="empty"><strong>No transfers yet</strong>Moving money between accounts, like withdrawing M-Pesa as cash, shows up here.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Date</th><th>From</th><th>To</th><th>Note</th><th class="right">Amount</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($transfers as $transfer): ?>
                            <tr>
                                <td class="num"><?= date('j M', strtotime($transfer['transfer_date'])) ?></td>
                                <td><span class="chip"><?= e($transfer['from_icon'] . ' ' . $transfer['from_name']) ?></span></td>
                                <td><span class="chip"><?= e($transfer['to_icon'] . ' ' . $transfer['to_name']) ?></span></td>
                                <td class="muted"><?= e($transfer['note'] ?? '') ?></td>
                                <td class="right num"><?= money($transfer['amount']) ?></td>
                                <td>
                                    <form class="row-actions" method="post" action="accounts.php" data-confirm="Delete this transfer?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_transfer">
                                        <input type="hidden" name="id" value="<?= $transfer['id'] ?>">
                                        <button type="submit" class="btn-ghost danger" aria-label="Delete transfer">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right: forms -->
    <div class="stack">
        <form class="tile" id="account-form" method="post" action="accounts.php" data-validate>
            <h2><?= $isEditing ? 'Edit account' : 'Add an account' ?></h2>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $isEditing ? 'update_account' : 'add_account' ?>">
            <input type="hidden" name="id" value="<?= e($accountForm['id']) ?>">

            <div class="field">
                <label for="acc_name">Name</label>
                <input type="text" id="acc_name" name="name" required maxlength="50" placeholder="e.g. M-Pesa"
                       value="<?= e($accountForm['name']) ?>" <?= invalid_attr($accountErrors, 'name') ?>
                       data-error="Enter a name of up to 50 characters.">
                <?= field_error($accountErrors, 'name', 'acc_name') ?>
            </div>

            <div class="field">
                <label for="acc_type">Type</label>
                <select id="acc_type" name="type" required <?= invalid_attr($accountErrors, 'type') ?>>
                    <?php foreach ($accountTypes as $value => [$label, $icon]): ?>
                        <option value="<?= $value ?>" <?= $accountForm['type'] === $value ? 'selected' : '' ?>><?= $icon ?> <?= $label ?></option>
                    <?php endforeach; ?>
                </select>
                <?= field_error($accountErrors, 'type', 'acc_type') ?>
            </div>

            <div class="field">
                <label for="acc_opening">Money already in it (KSh)</label>
                <input type="text" inputmode="decimal" id="acc_opening" name="opening_balance" placeholder="0"
                       data-amount="zero-ok" value="<?= e($accountForm['opening_balance']) ?>"
                       <?= invalid_attr($accountErrors, 'opening_balance') ?> data-error="Enter an amount like 2500 or 2500.50.">
                <p class="hint">The balance when you start tracking it. Leave empty for 0.</p>
                <?= field_error($accountErrors, 'opening_balance', 'acc_opening') ?>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn"><?= $isEditing ? 'Save changes' : 'Add account' ?></button>
                <?php if ($isEditing): ?><a class="btn-ghost" href="accounts.php">Cancel</a><?php endif; ?>
            </div>
        </form>

        <?php if (count($accounts) >= 2): ?>
        <form class="tile" id="transfer-form" method="post" action="accounts.php" data-validate>
            <h2>Move money</h2>
            <p class="muted form-lead">Not spending: just moving it between your accounts. Record any fee as an expense.</p>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_transfer">

            <div class="field-row">
                <div class="field">
                    <label for="tr_from">From</label>
                    <select id="tr_from" name="from_account_id" required <?= invalid_attr($transferErrors, 'from_account_id') ?> data-error="Choose an account.">
                        <option value="">Choose…</option>
                        <?php foreach ($accounts as $account): ?>
                            <option value="<?= $account['id'] ?>" <?= (int) $transferForm['from_account_id'] === (int) $account['id'] ? 'selected' : '' ?>><?= e($account['icon'] . ' ' . $account['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($transferErrors, 'from_account_id', 'tr_from') ?>
                </div>
                <div class="field">
                    <label for="tr_to">To</label>
                    <!-- data-different-from: forms.js checks it isn't the same account as "From". -->
                    <select id="tr_to" name="to_account_id" required data-different-from="tr_from"
                            <?= invalid_attr($transferErrors, 'to_account_id') ?> data-error="Choose a different account from “From”.">
                        <option value="">Choose…</option>
                        <?php foreach ($accounts as $account): ?>
                            <option value="<?= $account['id'] ?>" <?= (int) $transferForm['to_account_id'] === (int) $account['id'] ? 'selected' : '' ?>><?= e($account['icon'] . ' ' . $account['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($transferErrors, 'to_account_id', 'tr_to') ?>
                </div>
            </div>

            <div class="field-row">
                <div class="field">
                    <label for="tr_amount">Amount (KSh)</label>
                    <input type="text" inputmode="decimal" id="tr_amount" name="amount" required
                           data-amount
                           value="<?= e($transferForm['amount']) ?>" <?= invalid_attr($transferErrors, 'amount') ?>
                           data-error="Enter an amount above 0, like 1000.">
                    <?= field_error($transferErrors, 'amount', 'tr_amount') ?>
                </div>
                <div class="field">
                    <label for="tr_date">Date</label>
                    <input type="date" id="tr_date" name="transfer_date" required max="<?= date('Y-m-d') ?>"
                           value="<?= e($transferForm['transfer_date']) ?>" <?= invalid_attr($transferErrors, 'transfer_date') ?>
                           data-error="Choose today or an earlier date.">
                    <?= field_error($transferErrors, 'transfer_date', 'tr_date') ?>
                </div>
            </div>

            <div class="field">
                <label for="tr_note">Note <span class="muted">(optional)</span></label>
                <input type="text" id="tr_note" name="note" maxlength="255" placeholder="e.g. Withdrawal at agent"
                       value="<?= e($transferForm['note']) ?>">
                <?= field_error($transferErrors, 'note', 'tr_note') ?>
            </div>

            <button type="submit" class="btn">Save transfer</button>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
