<?php
// =============================================================
// Savings goals page: things the user is saving up for, like a
// laptop or next term's fees. Each goal has a target, the amount
// saved so far and, if the user wants, a date to reach it by.
//
// Forms post back here with a hidden "action" field:
// add, update, delete or add_money.
// =============================================================
session_start();
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/functions.php';
$userId = require_login();

$errors = [];
$form = ['id' => '', 'name' => '', 'target_amount' => '', 'saved_amount' => '', 'target_date' => ''];

// ============================ Handle forms ============================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    // ---------- Add or update a goal ----------
    if ($action === 'add' || $action === 'update') {
        $form = [
            'id'            => (int) ($_POST['id'] ?? 0),
            'name'          => trim($_POST['name'] ?? ''),
            'target_amount' => trim($_POST['target_amount'] ?? ''),
            'saved_amount'  => trim($_POST['saved_amount'] ?? ''),
            'target_date'   => $_POST['target_date'] ?? '',
        ];

        if ($form['name'] === '' || mb_strlen($form['name']) > 100) {
            $errors['name'] = 'Enter a name of up to 100 characters.';
        }
        $target = parse_amount($form['target_amount']);
        if ($target === null) {
            $errors['target_amount'] = 'Enter a target above 0, like 45000.';
        }
        // Saved so far may be empty or 0.
        $saved = 0;
        if ($form['saved_amount'] !== '' && $form['saved_amount'] !== '0') {
            $saved = parse_amount($form['saved_amount']);
            if ($saved === null) {
                $errors['saved_amount'] = 'Enter an amount like 2000, or leave it empty.';
            }
        }
        // The date is optional.
        if ($form['target_date'] !== '' && !valid_date($form['target_date'])) {
            $errors['target_date'] = 'Choose a date, or leave it empty.';
        }

        if (empty($errors)) {
            $date = $form['target_date'] === '' ? null : $form['target_date'];
            if ($action === 'add') {
                $stmt = $db->prepare('INSERT INTO savings_goals (user_id, name, target_amount, saved_amount, target_date) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$userId, $form['name'], $target, $saved, $date]);
                flash('Goal added. Good luck!');
            } else {
                $stmt = $db->prepare('UPDATE savings_goals SET name = ?, target_amount = ?, saved_amount = ?, target_date = ? WHERE id = ? AND user_id = ?');
                $stmt->execute([$form['name'], $target, $saved, $date, $form['id'], $userId]);
                flash('Goal updated.');
            }
            redirect('goals.php');
        }
    }

    // ---------- Put money toward a goal ----------
    if ($action === 'add_money') {
        $amount = parse_amount(trim($_POST['amount'] ?? ''));
        if ($amount === null) {
            flash('Enter an amount above 0 to add to the goal.');
        } else {
            // Adding in SQL (saved_amount + ?) avoids reading the old value first.
            $stmt = $db->prepare('UPDATE savings_goals SET saved_amount = saved_amount + ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$amount, (int) ($_POST['id'] ?? 0), $userId]);
            flash('Added ' . money($amount) . ' KSh to your goal.');
        }
        redirect('goals.php');
    }

    // ---------- Delete a goal ----------
    if ($action === 'delete') {
        $stmt = $db->prepare('DELETE FROM savings_goals WHERE id = ? AND user_id = ?');
        $stmt->execute([(int) ($_POST['id'] ?? 0), $userId]);
        flash('Goal deleted.');
        redirect('goals.php');
    }
}

// ============================ Load the page ============================

// Editing? (goals.php?edit=3) Fill the form with that goal.
if (isset($_GET['edit']) && empty($errors)) {
    $stmt = $db->prepare('SELECT id, name, target_amount, saved_amount, target_date FROM savings_goals WHERE id = ? AND user_id = ?');
    $stmt->execute([(int) $_GET['edit'], $userId]);
    $editing = $stmt->fetch();
    if ($editing) {
        $form = $editing;
        $form['target_amount'] = money($editing['target_amount']);
        $form['saved_amount'] = $editing['saved_amount'] == 0 ? '' : money($editing['saved_amount']);
        $form['target_date'] = $editing['target_date'] ?? '';
    }
}
$isEditing = !empty($form['id']);

// Unfinished goals first, then the nearest date.
$stmt = $db->prepare('SELECT id, name, target_amount, saved_amount, target_date FROM savings_goals WHERE user_id = ?
                      ORDER BY saved_amount >= target_amount, target_date IS NULL, target_date, id');
$stmt->execute([$userId]);
$goals = $stmt->fetchAll();

$totalSaved = array_sum(array_column($goals, 'saved_amount'));

// A friendly line about the deadline, e.g. "Save about 1,250 a month to make it by May 2027".
function goal_pace($goal)
{
    $left = $goal['target_amount'] - $goal['saved_amount'];
    if ($left <= 0) {
        return 'Reached. Well done!';
    }
    if ($goal['target_date'] === null) {
        return money($left) . ' KSh to go';
    }
    $daysLeft = (strtotime($goal['target_date']) - strtotime(date('Y-m-d'))) / 86400;
    if ($daysLeft < 0) {
        return 'The date has passed, ' . money($left) . ' KSh to go';
    }
    $monthsLeft = max(1, ceil($daysLeft / 30.4));   // 30.4 = average days in a month
    return 'Save about ' . money(ceil($left / $monthsLeft)) . ' a month to make it by ' . date('M Y', strtotime($goal['target_date']));
}

$pageTitle = 'Savings goals';
$activePage = 'goals';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <h1>Savings goals</h1>
</div>

<div class="split">
    <!-- Left: the goals -->
    <div>
        <div class="tile total-tile">
            <p class="tile-title">Saved across all goals</p>
            <p class="kpi-num num"><?= money($totalSaved) ?><small>KSh</small></p>
        </div>

        <?php if (empty($goals)): ?>
            <div class="tile empty"><strong>No goals yet</strong>What are you saving for? A laptop, fees, a trip home? Add it on the right.</div>
        <?php endif; ?>

        <?php foreach ($goals as $goal):
            $percent = $goal['saved_amount'] / $goal['target_amount'] * 100;
            $isDone = $percent >= 100;
        ?>
            <article class="tile goal-card <?= $isDone ? 'is-done' : '' ?>">
                <?= progress_ring($percent) ?>
                <div class="goal-body">
                    <h2><?= e($goal['name']) ?></h2>
                    <p class="goal-amounts num"><strong><?= money($goal['saved_amount']) ?></strong> <span class="muted">of <?= money($goal['target_amount']) ?> KSh</span></p>
                    <p class="muted goal-pace"><?= e(goal_pace($goal)) ?></p>

                    <div class="goal-actions">
                        <?php if (!$isDone): ?>
                            <form class="add-money" method="post" action="goals.php" data-validate>
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="add_money">
                                <input type="hidden" name="id" value="<?= $goal['id'] ?>">
                                <div class="field">
                                    <label class="sr-only" for="add_<?= $goal['id'] ?>">Amount to add to <?= e($goal['name']) ?></label>
                                    <input type="text" inputmode="decimal" id="add_<?= $goal['id'] ?>" name="amount" required data-amount
                                           placeholder="Amount" data-error="Enter an amount above 0.">
                                </div>
                                <button type="submit" class="btn btn-small">Add money</button>
                            </form>
                        <?php endif; ?>
                        <div class="row-actions">
                            <a class="btn-ghost" href="goals.php?edit=<?= $goal['id'] ?>">Edit</a>
                            <form method="post" action="goals.php" data-confirm="Delete the goal “<?= e($goal['name']) ?>”?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $goal['id'] ?>">
                                <button type="submit" class="btn-ghost danger">Delete</button>
                            </form>
                        </div>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <!-- Right: add / edit form -->
    <div class="stack">
        <form class="tile" id="goal-form" method="post" action="goals.php" data-validate>
            <h2><?= $isEditing ? 'Edit goal' : 'Start a goal' ?></h2>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $isEditing ? 'update' : 'add' ?>">
            <input type="hidden" name="id" value="<?= e($form['id']) ?>">

            <div class="field">
                <label for="g_name">What are you saving for?</label>
                <input type="text" id="g_name" name="name" required maxlength="100" placeholder="e.g. New laptop"
                       value="<?= e($form['name']) ?>" <?= invalid_attr($errors, 'name') ?>
                       data-error="Enter a name of up to 100 characters.">
                <?= field_error($errors, 'name', 'g_name') ?>
            </div>

            <div class="field-row">
                <div class="field">
                    <label for="g_target">Target (KSh)</label>
                    <input type="text" inputmode="decimal" id="g_target" name="target_amount" required data-amount
                           value="<?= e($form['target_amount']) ?>" <?= invalid_attr($errors, 'target_amount') ?>
                           data-error="Enter a target above 0, like 45000.">
                    <?= field_error($errors, 'target_amount', 'g_target') ?>
                </div>
                <div class="field">
                    <label for="g_saved">Saved so far</label>
                    <input type="text" inputmode="decimal" id="g_saved" name="saved_amount" data-amount="zero-ok" placeholder="0"
                           value="<?= e($form['saved_amount']) ?>" <?= invalid_attr($errors, 'saved_amount') ?>
                           data-error="Enter an amount like 2000, or leave it empty.">
                    <?= field_error($errors, 'saved_amount', 'g_saved') ?>
                </div>
            </div>

            <div class="field">
                <label for="g_date">Reach it by <span class="muted">(optional)</span></label>
                <input type="date" id="g_date" name="target_date"
                       value="<?= e($form['target_date']) ?>" <?= invalid_attr($errors, 'target_date') ?>
                       data-error="Choose a date, or leave it empty.">
                <p class="hint">Add a date and SpendWise works out how much to save each month.</p>
                <?= field_error($errors, 'target_date', 'g_date') ?>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn"><?= $isEditing ? 'Save changes' : 'Add goal' ?></button>
                <?php if ($isEditing): ?><a class="btn-ghost" href="goals.php">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
