<?php
// =============================================================
// Log-in page.
//   GET  -> show the form.
//   POST -> check the email and password, start the session.
// =============================================================
session_start();
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/functions.php';

if (isset($_SESSION['user_id'])) {
    redirect('dashboard.php');
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Enter your email and password.';
    } else {
        // Find the user by email (prepared statement: safe from SQL injection).
        $stmt = $db->prepare('SELECT id, full_name, password_hash FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // password_verify() hashes what was typed and compares it with the stored hash.
        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);   // new session id on login (stops session fixation)
            $_SESSION['user_id']   = (int) $user['id'];
            $_SESSION['user_name'] = $user['full_name'];
            redirect('dashboard.php');
        }

        // Same message whether the email or the password was wrong,
        // so nobody can use this form to find out who has an account.
        $error = 'That email and password don\'t match an account.';
    }
}

$pageTitle = 'Log in';
require __DIR__ . '/includes/auth_top.php';
?>
        <form class="auth-form" action="login.php" method="post" data-validate>
            <?= csrf_field() ?>
            <h2>Welcome back</h2>
            <p class="lead">Log in to see where your money is going.</p>

            <?php if ($error !== ''): ?>
                <p class="form-error" role="alert"><?= e($error) ?></p>
            <?php endif; ?>

            <div class="field">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" autocomplete="email" required
                       value="<?= e($email) ?>" data-error="Enter an email like name@example.com.">
            </div>

            <div class="field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" autocomplete="current-password" required
                       data-error="Enter your password.">
            </div>

            <button type="submit" class="btn btn-block">Log in</button>

            <p class="switch">New to SpendWise? <a href="register.php">Create an account</a></p>
        </form>
<?php require __DIR__ . '/includes/auth_bottom.php'; ?>
