<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$state = $_SESSION['password_reset'] ?? null;
if (!is_array($state)) {
    redirect('forgot-password.php');
}
$error = '';
$verified = !empty($state['verified_at']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$verified) {
    $otp = trim((string) ($_POST['otp'] ?? ''));
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif (!preg_match('/^\d{6}$/', $otp)) {
        $error = 'Enter the six-digit code from your email.';
    } elseif ((int) ($state['user_id'] ?? 0) < 1 || (int) ($state['otp_id'] ?? 0) < 1) {
        $error = 'The code is invalid or expired. Request a new code and try again.';
    } else {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'SELECT id, otp_hash, attempts, expires_at, verified_at, used_at, (expires_at > NOW()) AS is_unexpired
                 FROM password_reset_otps WHERE id = :otp_id AND user_id = :user_id FOR UPDATE'
            );
            $stmt->execute([':otp_id' => $state['otp_id'], ':user_id' => $state['user_id']]);
            $record = $stmt->fetch();
            if (!$record || $record['used_at'] !== null || $record['verified_at'] !== null || (int) $record['is_unexpired'] !== 1) {
                $pdo->rollBack();
                $error = 'The code is invalid, expired, or has already been used. Request a new code.';
            } elseif ((int) $record['attempts'] >= OTP_MAX_ATTEMPTS) {
                $pdo->prepare('UPDATE password_reset_otps SET used_at = NOW() WHERE id = :id')->execute([':id' => $record['id']]);
                $pdo->commit();
                $error = 'Too many incorrect attempts. Request a new verification code.';
            } elseif (!password_verify($otp, (string) $record['otp_hash'])) {
                $attempts = (int) $record['attempts'] + 1;
                $update = $pdo->prepare(
                    'UPDATE password_reset_otps SET attempts = :attempts_set, used_at = IF(:attempts_check >= :max_attempts, NOW(), used_at) WHERE id = :id'
                );
                $update->execute([':attempts_set' => $attempts, ':attempts_check' => $attempts, ':max_attempts' => OTP_MAX_ATTEMPTS, ':id' => $record['id']]);
                $pdo->commit();
                $error = $attempts >= OTP_MAX_ATTEMPTS
                    ? 'Too many incorrect attempts. Request a new verification code.'
                    : 'That code does not match. ' . (OTP_MAX_ATTEMPTS - $attempts) . ' attempt(s) remain.';
            } else {
                $pdo->prepare('UPDATE password_reset_otps SET verified_at = NOW() WHERE id = :id')->execute([':id' => $record['id']]);
                $pdo->commit();
                session_regenerate_id(true);
                $state['verified_at'] = time();
                $state['reset_token'] = bin2hex(random_bytes(32));
                $_SESSION['password_reset'] = $state;
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                redirect('reset-password.php');
            }
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Taskmatic OTP verification failed: ' . $exception->getMessage());
            $error = 'The code could not be verified right now. Please try again.';
        }
    }
}

render_auth_start('Verify email');
?>
<section class="auth-card">
  <div class="auth-kicker"><span class="auth-kicker-dot"></span> STEP 2 OF 3</div>
  <h1>Verify your email</h1>
  <p class="auth-subtitle">Enter the six-digit code we sent. You have <?php echo OTP_MAX_ATTEMPTS; ?> attempts before a new code is required.</p>
  <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
  <?php if ($verified): ?>
    <a class="btn btn-primary btn-lg w-100 auth-submit" href="<?php echo e(url('reset-password.php')); ?>">Continue to password reset <i class="bi bi-arrow-right"></i></a>
  <?php else: ?>
    <form method="post" action="">
      <?php echo csrf_input(); ?>
      <div class="mb-4"><label class="form-label" for="otp">6-digit code</label><input class="form-control form-control-lg otp-input" id="otp" name="otp" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus></div>
      <button class="btn btn-primary btn-lg w-100 auth-submit" type="submit">Verify code <i class="bi bi-arrow-right"></i></button>
    </form>
    <?php if (!empty($state['email'])): ?>
      <form class="mt-2" method="post" action="<?php echo e(url('forgot-password.php')); ?>">
        <?php echo csrf_input(); ?>
        <input type="hidden" name="email" value="<?php echo e($state['email']); ?>">
        <button class="btn btn-outline-secondary w-100" type="submit">Send a new code</button>
      </form>
    <?php endif; ?>
  <?php endif; ?>
  <p class="auth-footnote"><a href="<?php echo e(url('forgot-password.php')); ?>">Start over</a></p>
</section>
<?php render_auth_end(); ?>
