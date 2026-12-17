<?php
// =============================================================
// Categories page: the user's own categories and sub-categories.
//
// Rules (checked here in PHP, because the database can't):
//   - only one level: a sub-category's parent must be a main category
//   - a sub-category always has its parent's type (income/expense)
//   - the type can't be changed after creating a category, because that
//     would silently turn its past expenses into income (or the reverse)
// =============================================================
session_start();
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/functions.php';
$userId = require_login();

$errors = [];
$form = ['id' => '', 'name' => '', 'icon' => '', 'type' => 'expense', 'parent_id' => ''];

// Fetch one of this user's categories by id (or false if it isn't theirs).
function find_category($db, $userId, $id)
{
    $stmt = $db->prepare('SELECT id, name, icon, type, parent_id FROM categories WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $userId]);
    return $stmt->fetch();
}

// Prints the Edit and Delete buttons for one category row.
function category_actions($category)
{
    ?>
    <div class="row-actions">
        <a class="btn-ghost" href="categories.php?edit=<?= $category['id'] ?>">Edit</a>
        <form method="post" action="categories.php"
              data-confirm="Delete “<?= e($category['name']) ?>”? Its sub-categories and budget go too.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= $category['id'] ?>">
            <button type="submit" class="btn-ghost danger">Delete</button>
        </form>
    </div>
    <?php
}

// ============================ Handle forms ============================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';

    // ---------- Add or update a category ----------
    if ($action === 'add' || $action === 'update') {
        $form = [
            'id'        => (int) ($_POST['id'] ?? 0),
            'name'      => trim($_POST['name'] ?? ''),
            'icon'      => trim($_POST['icon'] ?? ''),
            'type'      => $_POST['type'] ?? '',
            'parent_id' => (int) ($_POST['parent_id'] ?? 0),   // 0 = main category
        ];

        $existing = null;
        if ($action === 'update') {
            $existing = find_category($db, $userId, $form['id']);
            if (!$existing) {
                redirect('categories.php');   // not this user's category
            }
            $form['type'] = $existing['type'];   // type is fixed after creation
        }

        if ($form['name'] === '' || mb_strlen($form['name']) > 50) {
            $errors['name'] = 'Enter a name of up to 50 characters.';
        }
        if ($form['icon'] === '') {
            $form['icon'] = '🏷️';
        } elseif (mb_strlen($form['icon']) > 10) {
            $errors['icon'] = 'Use one emoji.';
        }
        if (!in_array($form['type'], ['income', 'expense'], true)) {
            $errors['type'] = 'Choose income or expense.';
        }

        // Checking the parent (only when one was chosen).
        if ($form['parent_id'] !== 0) {
            $parent = find_category($db, $userId, $form['parent_id']);
            if (!$parent || $parent['parent_id'] !== null) {
                $errors['parent_id'] = 'Choose a main category as the parent.';
            } elseif ($existing && $parent['id'] == $existing['id']) {
                $errors['parent_id'] = "A category can't be inside itself.";
            } elseif ($existing && $parent['type'] !== $existing['type']) {
                $errors['parent_id'] = 'Choose a parent of the same type (' . $existing['type'] . ').';
            } else {
                $form['type'] = $parent['type'];   // sub-categories take the parent's type
            }

            // A category that has its own sub-categories can't become one (that would be 2 levels).
            if ($existing && empty($errors['parent_id'])) {
                $stmt = $db->prepare('SELECT COUNT(*) FROM categories WHERE parent_id = ?');
                $stmt->execute([$existing['id']]);
                if ($stmt->fetchColumn() > 0) {
                    $errors['parent_id'] = 'This category has its own sub-categories, so it must stay a main category.';
                }
            }
        }

        // No two categories with the same name in the same place.
        if (empty($errors)) {
            $stmt = $db->prepare('SELECT COUNT(*) FROM categories
                                  WHERE user_id = ? AND name = ? AND id <> ?
                                  AND (parent_id = ? OR (parent_id IS NULL AND ? = 0))');
            $stmt->execute([$userId, $form['name'], $form['id'] ?: 0, $form['parent_id'], $form['parent_id']]);
            if ($stmt->fetchColumn() > 0) {
                $errors['name'] = 'You already have a category with this name here.';
            }
        }

        if (empty($errors)) {
            $parentId = $form['parent_id'] === 0 ? null : $form['parent_id'];
            if ($action === 'add') {
                $stmt = $db->prepare('INSERT INTO categories (user_id, parent_id, name, type, icon) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$userId, $parentId, $form['name'], $form['type'], $form['icon']]);
                flash('Category added.');
            } else {
                $stmt = $db->prepare('UPDATE categories SET parent_id = ?, name = ?, icon = ? WHERE id = ? AND user_id = ?');
                $stmt->execute([$parentId, $form['name'], $form['icon'], $form['id'], $userId]);
                flash('Category updated.');
            }
            redirect('categories.php');
        }
    }

    // ---------- Delete a category ----------
    // Its sub-categories go too (ON DELETE CASCADE), and so do any budgets
    // on them. If any of them has transactions or recurring payments, the database refuses and we
    // undo everything (rollBack).
    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('DELETE FROM budgets WHERE user_id = ? AND category_id IN
                                    (SELECT id FROM categories WHERE id = ? OR parent_id = ?)');
            $stmt->execute([$userId, $id, $id]);
            $stmt = $db->prepare('DELETE FROM categories WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            $db->commit();
            flash('Category deleted.');
        } catch (PDOException $e) {
            $db->rollBack();
            flash("That category (or one of its sub-categories) has transactions or recurring payments, so it can't be deleted.");
        }
        redirect('categories.php');
    }
}

// ============================ Load the page ============================

// Editing? (categories.php?edit=5)
if (isset($_GET['edit']) && empty($errors)) {
    $editing = find_category($db, $userId, (int) $_GET['edit']);
    if ($editing) {
        $form = $editing;
        $form['parent_id'] = (int) $editing['parent_id'];
    }
}
$isEditing = !empty($form['id']);

// All categories, then grouped: main categories, and sub-categories by parent.
$stmt = $db->prepare('SELECT id, name, icon, type, parent_id FROM categories WHERE user_id = ? ORDER BY name');
$stmt->execute([$userId]);
$mains = ['expense' => [], 'income' => []];
$subsByParent = [];
foreach ($stmt->fetchAll() as $category) {
    if ($category['parent_id'] === null) {
        $mains[$category['type']][] = $category;
    } else {
        $subsByParent[$category['parent_id']][] = $category;
    }
}

// Emoji the user can tap instead of typing one.
$iconChoices = ['🍔', '🛒', '🍕', '☕', '🏠', '🚌', '🚐', '🏍️', '⛽', '📚', '📱', '💡', '🎬', '🎮', '🎵', '👕',
                '💊', '💇', '🎁', '⛪', '🐶', '✈️', '💵', '💼', '🎓', '🏦', '💰', '🧾', '➕', '🏷️'];

$pageTitle = 'Categories';
$activePage = 'categories';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <h1>Categories</h1>
</div>

<div class="split">
    <div>
        <?php foreach (['expense' => 'Spending categories', 'income' => 'Income categories'] as $type => $title): ?>
            <section class="tile">
                <h2><?= $title ?></h2>
                <?php if (empty($mains[$type])): ?>
                    <p class="empty"><strong>None yet</strong>Add one with the form.</p>
                <?php endif; ?>
                <ul class="cat-list">
                    <?php foreach ($mains[$type] as $main): ?>
                        <li>
                            <div class="cat-row">
                                <span class="icon-circle" aria-hidden="true"><?= e($main['icon']) ?></span>
                                <span class="cat-name"><?= e($main['name']) ?></span>
                                <?php $subCount = count($subsByParent[$main['id']] ?? []); ?>
                                <?php if ($subCount > 0): ?>
                                    <span class="muted cat-count"><?= $subCount ?> sub-categor<?= $subCount === 1 ? 'y' : 'ies' ?></span>
                                <?php endif; ?>
                                <?php category_actions($main); ?>
                            </div>
                            <?php if ($subCount > 0): ?>
                                <ul class="cat-subs">
                                    <?php foreach ($subsByParent[$main['id']] as $sub): ?>
                                        <li class="cat-row">
                                            <span class="icon-circle small" aria-hidden="true"><?= e($sub['icon']) ?></span>
                                            <span class="cat-name"><?= e($sub['name']) ?></span>
                                            <?php category_actions($sub); ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
    </div>

    <form class="tile" id="category-form" method="post" action="categories.php" data-validate>
        <h2><?= $isEditing ? 'Edit category' : 'Add a category' ?></h2>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $isEditing ? 'update' : 'add' ?>">
        <input type="hidden" name="id" value="<?= e($form['id']) ?>">

        <div class="field">
            <label for="cat_name">Name</label>
            <input type="text" id="cat_name" name="name" required maxlength="50" placeholder="e.g. Snacks"
                   value="<?= e($form['name']) ?>" <?= invalid_attr($errors, 'name') ?>
                   data-error="Enter a name of up to 50 characters.">
            <?= field_error($errors, 'name', 'cat_name') ?>
        </div>

        <div class="field">
            <label for="cat_icon">Icon</label>
            <input type="text" id="cat_icon" name="icon" maxlength="10" class="icon-input" placeholder="🏷️"
                   value="<?= e($form['icon']) ?>" <?= invalid_attr($errors, 'icon') ?>>
            <!-- Tapping one of these fills the box above (categories.js). -->
            <div class="icon-picker" role="group" aria-label="Choose an icon">
                <?php foreach ($iconChoices as $icon): ?>
                    <button type="button" data-icon="<?= $icon ?>" aria-label="Use <?= $icon ?>"><?= $icon ?></button>
                <?php endforeach; ?>
            </div>
            <?= field_error($errors, 'icon', 'cat_icon') ?>
        </div>

        <div class="field">
            <label for="cat_parent">Put it inside</label>
            <select id="cat_parent" name="parent_id" <?= invalid_attr($errors, 'parent_id') ?>>
                <option value="0">Nothing: it's a main category</option>
                <?php foreach ($mains as $type => $list): ?>
                    <optgroup label="<?= $type === 'expense' ? 'Spending' : 'Income' ?>">
                        <?php foreach ($list as $main): ?>
                            <?php if ($isEditing && $main['id'] == $form['id']) continue; // can't be inside itself ?>
                            <option value="<?= $main['id'] ?>" data-type="<?= $main['type'] ?>"
                                <?= (int) $form['parent_id'] === (int) $main['id'] ? 'selected' : '' ?>><?= e($main['icon'] . ' ' . $main['name']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
            <p class="hint">Choose a category to make this a sub-category of it, e.g. Snacks inside Food.</p>
            <?= field_error($errors, 'parent_id', 'cat_parent') ?>
        </div>

        <div class="field" id="type-field">
            <span class="label">Type</span>
            <?php if ($isEditing): ?>
                <p class="muted"><?= $form['type'] === 'expense' ? 'Spending' : 'Income' ?> (can't be changed once created)</p>
                <input type="hidden" name="type" value="<?= e($form['type']) ?>">
            <?php else: ?>
                <div class="segmented" role="radiogroup">
                    <input type="radio" id="type_expense" name="type" value="expense" <?= $form['type'] === 'expense' ? 'checked' : '' ?>>
                    <label for="type_expense">Spending</label>
                    <input type="radio" id="type_income" name="type" value="income" <?= $form['type'] === 'income' ? 'checked' : '' ?>>
                    <label for="type_income">Income</label>
                </div>
                <p class="hint" id="type-follows" hidden>A sub-category always has its parent's type.</p>
            <?php endif; ?>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn"><?= $isEditing ? 'Save changes' : 'Add category' ?></button>
            <?php if ($isEditing): ?><a class="btn-ghost" href="categories.php">Cancel</a><?php endif; ?>
        </div>
    </form>
</div>
<script src="<?= asset('assets/js/categories.js') ?>" defer></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
