<?php
declare(strict_types=1);

$user = current_user();
if (!$user) {
    redirect('index.php');
}
$firstLogin = !empty($user['must_change_password']);
$minPasswordLength = $user['role'] === 'admin' ? 12 : 8;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Refresh the page and try again.';
    } else {
        $current = (string) ($_POST['current_password'] ?? '');
        $password = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        if (strlen($password) < $minPasswordLength) {
            $error = 'The new password must contain at least ' . $minPasswordLength . ' characters.';
        } elseif (!hash_equals($password, $confirm)) {
            $error = 'The new passwords do not match.';
        } else {
            $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = :id');
            $stmt->execute([':id' => $user['id']]);
            $hash = $stmt->fetchColumn();
            if (!$firstLogin && (!$hash || !password_verify($current, (string) $hash))) {
                $error = 'The current password is incorrect.';
            } elseif ($hash && password_verify($password, (string) $hash)) {
                $error = 'Choose a password different from your current password.';
            } else {
                $pdo = db();
                $pdo->beginTransaction();
                $update = $pdo->prepare('UPDATE users SET password_hash = :hash, must_change_password = 0 WHERE id = :id');
                $update->execute([':hash' => password_hash($password, PASSWORD_DEFAULT), ':id' => $user['id']]);
                $pdo->prepare(
                    "INSERT INTO notifications (user_id, title, message, type)
                     VALUES (:id, 'Password changed', 'Your account password was changed successfully.', 'system')"
                )->execute([':id' => $user['id']]);
                $pdo->commit();
                session_regenerate_id(true);
                $_SESSION['must_change_password'] = false;
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                flash('success', 'Your password was changed.');
                redirect($user['role'] . '/index.php');
            }
        }
    }
}

render_header('Change password');
render_page_title($firstLogin ? 'Set your password' : 'Change password', $firstLogin
    ? 'Create a new password before continuing to your workspace.'
    : 'Use a unique password with at least ' . $minPasswordLength . ' characters.');
render_page_title_end();
?>
<section class="panel-card password-card">
  <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
  <form method="post" action="">
    <?php echo csrf_input(); ?>
    <?php if (!$firstLogin): ?><div class="mb-3"><label class="form-label" for="current_password">Current password</label><input class="form-control" id="current_password" name="current_password" type="password" autocomplete="current-password" required></div><?php endif; ?>
    <div class="mb-3"><label class="form-label" for="new_password">New password</label><input class="form-control" id="new_password" name="new_password" type="password" minlength="<?php echo $minPasswordLength; ?>" autocomplete="new-password" required></div>
    <div class="mb-4"><label class="form-label" for="confirm_password">Confirm new password</label><input class="form-control" id="confirm_password" name="confirm_password" type="password" minlength="<?php echo $minPasswordLength; ?>" autocomplete="new-password" required></div>
    <button class="btn btn-primary" type="submit"><?php echo $firstLogin ? 'Set password and continue' : 'Save password'; ?></button>
  </form>
</section>
<?php render_footer(); ?>
