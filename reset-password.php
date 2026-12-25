<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$state = $_SESSION['password_reset'] ?? null;
if (
    !is_array($state)
    || empty($state['user_id'])
    || empty($state['otp_id'])
    || empty($state['verified_at'])
    || empty($state['reset_token'])
    || time() - (int) $state['verified_at'] > 600
) {
    unset($_SESSION['password_reset']);
    redirect('forgot-password.php');
}
$error = '';
$saved = false;
try {
    $validOtp = db()->prepare(
        'SELECT id FROM password_reset_otps
         WHERE id = :otp_id AND user_id = :user_id AND verified_at IS NOT NULL AND used_at IS NULL AND expires_at > NOW()'
    );
    $validOtp->execute([':otp_id' => $state['otp_id'], ':user_id' => $state['user_id']]);
    if (!$validOtp->fetch()) {
        unset($_SESSION['password_reset']);
        redirect('forgot-password.php');
    }
} catch (PDOException $exception) {
    error_log('Taskmatic password reset validation failed: ' . $exception->getMessage());
    $error = 'The reset session could not be validated. Please try again.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif (!hash_equals((string) $state['reset_token'], (string) ($_POST['reset_token'] ?? ''))) {
        $error = 'The reset session is invalid. Request a new verification code.';
    } elseif (strlen($password) < 8) {
        $error = 'Choose a password with at least 8 characters.';
    } elseif (!hash_equals($password, $confirm)) {
        $error = 'The passwords do not match.';
    } else {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $consume = $pdo->prepare(
                'UPDATE password_reset_otps SET used_at = NOW()
                 WHERE id = :otp_id AND user_id = :user_id AND verified_at IS NOT NULL AND used_at IS NULL AND expires_at > NOW()'
            );
            $consume->execute([':otp_id' => $state['otp_id'], ':user_id' => $state['user_id']]);
            if ($consume->rowCount() !== 1) {
                $pdo->rollBack();
                $error = 'The verification code has expired or has already been used. Request a new code.';
            } else {
                $update = $pdo->prepare('UPDATE users SET password_hash = :hash, must_change_password = 0 WHERE id = :id');
                $update->execute([
                    ':hash' => password_hash($password, PASSWORD_DEFAULT),
                    ':id' => $state['user_id'],
                ]);
                if ($update->rowCount() !== 1) {
                    $pdo->rollBack();
                    $error = 'The account could not be found.';
                } else {
                    $pdo->prepare(
                        "INSERT INTO notifications (user_id, title, message, type)
                         VALUES (:id, 'Password changed', 'Your account password was changed successfully.', 'system')"
                    )->execute([':id' => $state['user_id']]);
                    $pdo->commit();
                    unset($_SESSION['password_reset']);
                    flash('success', 'Your password was reset. Sign in with your new password.');
                    redirect('index.php');
                }
            }
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Taskmatic password reset failed: ' . $exception->getMessage());
            $error = 'Your password could not be updated. Please try again.';
        }
    }
}

render_auth_start('Choose a new password');
?>
<section class="auth-card">
  <div class="auth-kicker"><span class="auth-kicker-dot"></span> STEP 3 OF 3</div>
  <h1>Choose a new password</h1>
  <p class="auth-subtitle">Use at least 8 characters. Your verification code is single-use.</p>
  <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
  <form method="post" action="">
    <?php echo csrf_input(); ?><input type="hidden" name="reset_token" value="<?php echo e($state['reset_token']); ?>">
    <div class="mb-3"><label class="form-label" for="password">New password</label><input class="form-control form-control-lg" id="password" name="password" type="password" minlength="8" autocomplete="new-password" required autofocus></div>
    <div class="mb-4"><label class="form-label" for="confirm_password">Confirm new password</label><input class="form-control form-control-lg" id="confirm_password" name="confirm_password" type="password" minlength="8" autocomplete="new-password" required></div>
    <button class="btn btn-primary btn-lg w-100 auth-submit" type="submit">Save new password <i class="bi bi-arrow-right"></i></button>
  </form>
</section>
<?php render_auth_end(); ?>
