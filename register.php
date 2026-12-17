<?php
// =============================================================
// Sign-up page.
//   Opened normally (GET)  -> show the empty form.
//   Form submitted (POST)  -> check the data, create the account,
//                             log the user in, go to the dashboard.
// =============================================================
session_start();
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/functions.php';

// Already logged in? Then there is nothing to sign up for.
if (isset($_SESSION['user_id'])) {
    redirect('dashboard.php');
}

$errors = [];                                // field name => message shown under that field
$old = ['full_name' => '', 'email' => ''];   // what the user typed, to refill the form (never the password)

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    // ---- 1. Read the form ----
    // ?? '' means: use empty text if the field was not sent at all.
    $fullName = trim($_POST['full_name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';
    $old = ['full_name' => $fullName, 'email' => $email];

    // ---- 2. Check everything again (same rules as register.js) ----
    // JavaScript can be switched off or skipped, so the server never trusts it.
    if (mb_strlen($fullName) < 2) {
        $errors['full_name'] = 'Enter your name (at least 2 characters).';
    } elseif (mb_strlen($fullName) > 100) {
        $errors['full_name'] = 'Your name must be 100 characters or fewer.';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {   // PHP's built-in email check
        $errors['email'] = 'Enter an email like name@example.com.';
    } elseif (strlen($email) > 150) {
        $errors['email'] = 'Your email must be 150 characters or fewer.';
    }

    if (strlen($password) < 8) {
        $errors['password'] = 'Use at least 8 characters.';
    }

    if ($confirm !== $password) {
        $errors['confirm_password'] = "The passwords don't match.";
    }

    // ---- 3. Is the email already registered? ----
    // Prepared statement: the ? is filled with $email as plain data,
    // so it can never be run as SQL (prevents SQL injection).
    if (empty($errors)) {
        $stmt = $db->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors['email'] = 'An account with this email already exists. Log in instead.';
        }
    }

    // ---- 4. Create the account ----
    if (empty($errors)) {
        // A database transaction: either ALL the inserts below are saved,
        // or (if any fails) NONE are. No half-made accounts.
        $db->beginTransaction();
        try {
            // The user. password_hash() scrambles the password one way;
            // we can check a password against it later but never read it back.
            $stmt = $db->prepare('INSERT INTO users (full_name, email, password_hash) VALUES (?, ?, ?)');
            $stmt->execute([$fullName, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int) $db->lastInsertId();   // the id MySQL just gave the new user

            // Their own copy of the default categories.
            // Each main category is inserted first, so its new id can be
            // used as the parent_id of its sub-categories.
            $defaults = require __DIR__ . '/includes/default_categories.php';
            $insertCategory = $db->prepare(
                'INSERT INTO categories (user_id, parent_id, name, type, icon) VALUES (?, ?, ?, ?, ?)'
            );
            foreach ($defaults as $category) {
                $insertCategory->execute([$userId, null, $category['name'], $category['type'], $category['icon']]);
                $parentId = (int) $db->lastInsertId();

                foreach ($category['subs'] as $sub) {
                    // A sub-category always has its parent's type.
                    $insertCategory->execute([$userId, $parentId, $sub['name'], $category['type'], $sub['icon']]);
                }
            }

            // A starter "Cash" account, so the first transaction has somewhere to go.
            $stmt = $db->prepare("INSERT INTO accounts (user_id, name, type, icon) VALUES (?, 'Cash', 'cash', '💵')");
            $stmt->execute([$userId]);

            $db->commit();   // save everything
        } catch (PDOException $e) {
            $db->rollBack(); // undo everything from this sign-up

            if ($e->getCode() === '23000') {
                // Duplicate email: someone registered it a moment after our check above.
                $errors['email'] = 'An account with this email already exists. Log in instead.';
            } else {
                error_log('SpendWise sign-up failed: ' . $e->getMessage());
                $errors['form'] = 'Something went wrong creating your account. Please try again.';
            }
        }
    }

    // ---- 5. Log in and go to the dashboard ----
    if (empty($errors)) {
        // New session id on login, so an old (possibly stolen) id can't be reused.
        session_regenerate_id(true);
        $_SESSION['user_id']   = $userId;
        $_SESSION['user_name'] = $fullName;

        // Redirect after a successful POST, so refreshing the next page
        // can't submit the form a second time.
        redirect('dashboard.php');
    }
}

$pageTitle = 'Create your account';
require __DIR__ . '/includes/auth_top.php';
?>
        <!-- method="post": send the data in the request body, not the URL,
             so the password never appears in the address bar or history. -->
        <form class="auth-form" id="register-form" action="register.php" method="post">
            <?= csrf_field() ?>
            <h2>Create your account</h2>
            <p class="lead">It takes less than a minute.</p>

            <div class="field">
                <label for="full_name">Full name</label>
                <input type="text" id="full_name" name="full_name" autocomplete="name" required maxlength="100" aria-describedby="full_name-error"
                       value="<?= e($old['full_name']) ?>" <?= isset($errors['full_name']) ? 'aria-invalid="true"' : '' ?>>
                <p class="error" id="full_name-error"><?= e($errors['full_name'] ?? '') ?></p>
            </div>

            <div class="field">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" autocomplete="email" required maxlength="150" aria-describedby="email-error"
                       value="<?= e($old['email']) ?>" <?= isset($errors['email']) ? 'aria-invalid="true"' : '' ?>>
                <p class="error" id="email-error"><?= e($errors['email'] ?? '') ?></p>
            </div>

            <div class="field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" autocomplete="new-password" required minlength="8" aria-describedby="password-hint password-error"
                       <?= isset($errors['password']) ? 'aria-invalid="true"' : '' ?>>
                <p class="hint" id="password-hint">At least 8 characters.</p>
                <p class="error" id="password-error"><?= e($errors['password'] ?? '') ?></p>
            </div>

            <div class="field">
                <label for="confirm_password">Confirm password</label>
                <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required minlength="8" aria-describedby="confirm_password-error"
                       <?= isset($errors['confirm_password']) ? 'aria-invalid="true"' : '' ?>>
                <p class="error" id="confirm_password-error"><?= e($errors['confirm_password'] ?? '') ?></p>
            </div>

            <?php if (isset($errors['form'])): ?>
                <p class="form-error" role="alert"><?= e($errors['form']) ?></p>
            <?php endif; ?>

            <button type="submit" class="btn btn-block">Create account</button>

            <p class="switch">Already have an account? <a href="login.php">Log in</a></p>
        </form>
        <!-- Sign-up has its own checks (e.g. matching passwords), so it uses register.js, not forms.js. -->
        <script src="<?= asset('assets/js/register.js') ?>" defer></script>
<?php require __DIR__ . '/includes/auth_bottom.php'; ?>
