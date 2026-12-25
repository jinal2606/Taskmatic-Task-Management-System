<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

if (current_user() !== null) {
    redirect((string) current_user()['role'] . '/index.php');
}
$error = '';
$submitted = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } elseif (!(new TaskmaticMailer())->isConfigured()) {
        $error = 'SMTP is not configured. Set SMTP credentials in .env before requesting a password reset.';
    } else {
        try {
            $pdo = db();
            $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
            $ipLimit = $pdo->prepare(
                'SELECT COUNT(*) FROM password_reset_otps
                 WHERE request_ip = :ip AND created_at >= DATE_SUB(NOW(), INTERVAL ' . OTP_RATE_LIMIT_WINDOW_MINUTES . ' MINUTE)'
            );
            $ipLimit->execute([':ip' => $ip]);
            if ((int) $ipLimit->fetchColumn() >= OTP_REQUEST_LIMIT) {
                $error = 'Too many reset requests from this connection. Wait a while and try again.';
            } else {
                $lookup = $pdo->prepare('SELECT id, role, full_name, email FROM users WHERE email = :email LIMIT 1');
                $lookup->execute([':email' => $email]);
                $account = $lookup->fetch();
                if ($account) {
                    $accountLimit = $pdo->prepare(
                        'SELECT COUNT(*) FROM password_reset_otps
                         WHERE user_id = :id AND created_at >= DATE_SUB(NOW(), INTERVAL ' . OTP_RATE_LIMIT_WINDOW_MINUTES . ' MINUTE)'
                    );
                    $accountLimit->execute([':id' => $account['id']]);
                    if ((int) $accountLimit->fetchColumn() >= OTP_REQUEST_LIMIT) {
                        $error = 'Too many reset requests for this account. Wait a while and try again.';
                    } else {
                        $recent = $pdo->prepare(
                            'SELECT TIMESTAMPDIFF(SECOND, created_at, NOW())
                             FROM password_reset_otps WHERE user_id = :id ORDER BY id DESC LIMIT 1'
                        );
                        $recent->execute([':id' => $account['id']]);
                        $secondsSinceRequest = $recent->fetchColumn();
                        if ($secondsSinceRequest !== false && (int) $secondsSinceRequest < OTP_RESEND_COOLDOWN_SECONDS) {
                            $error = 'Please wait before requesting another verification code.';
                        } else {
                            $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                            $pdo->beginTransaction();
                            $invalidate = $pdo->prepare(
                                'UPDATE password_reset_otps SET used_at = NOW() WHERE user_id = :id AND used_at IS NULL'
                            );
                            $invalidate->execute([':id' => $account['id']]);
                            $insert = $pdo->prepare(
                                'INSERT INTO password_reset_otps (user_id, otp_hash, expires_at, request_ip)
                                 VALUES (:id, :hash, DATE_ADD(NOW(), INTERVAL ' . OTP_EXPIRY_MINUTES . ' MINUTE), :ip)'
                            );
                            $insert->execute([
                                ':id' => $account['id'],
                                ':hash' => password_hash($otp, PASSWORD_DEFAULT),
                                ':ip' => $ip,
                            ]);
                            $otpId = (int) $pdo->lastInsertId();
                            $pdo->commit();
                            $delivery = (new TaskmaticMailer())->sendOtp($account, $otp);
                            $otp = '';
                            if (!$delivery['sent']) {
                                $failed = $pdo->prepare('UPDATE password_reset_otps SET used_at = NOW() WHERE id = :id');
                                $failed->execute([':id' => $otpId]);
                                $error = 'The verification email was not delivered. ' . $delivery['message'];
                            } else {
                                $_SESSION['password_reset'] = [
                                    'user_id' => (int) $account['id'],
                                    'otp_id' => $otpId,
                                    'email' => $email,
                                    'verified_at' => 0,
                                    'reset_token' => '',
                                ];
                                $submitted = true;
                            }
                        }
                    }
                } else {
                    $_SESSION['password_reset'] = ['user_id' => 0, 'otp_id' => 0, 'email' => $email, 'verified_at' => 0, 'reset_token' => ''];
                    $submitted = true;
                }
            }
        } catch (PDOException $exception) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            error_log('Taskmatic password reset request failed: ' . $exception->getMessage());
            $error = 'The password reset request could not be processed. Please try again later.';
        }
    }
}

render_auth_start('Password recovery');
?>
<section class="auth-card">
  <div class="auth-kicker"><span class="auth-kicker-dot"></span> ACCOUNT RECOVERY</div>
  <?php if ($submitted): ?>
    <h1>Check your inbox</h1>
    <p class="auth-subtitle">If that email belongs to a Taskmatic account, a one-time verification code has been sent. It expires in <?php echo OTP_EXPIRY_MINUTES; ?> minutes.</p>
    <a class="btn btn-primary btn-lg w-100 auth-submit" href="<?php echo e(url('verify-otp.php')); ?>">Continue to verification <i class="bi bi-arrow-right"></i></a>
  <?php else: ?>
    <h1>Forgot your password?</h1>
    <p class="auth-subtitle">Enter your account email and we’ll send you a secure, one-time code.</p>
    <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
    <form method="post" action="">
      <?php echo csrf_input(); ?>
      <div class="mb-4"><label class="form-label" for="email">Email address</label><input class="form-control form-control-lg" id="email" name="email" type="email" autocomplete="email" maxlength="190" required autofocus></div>
      <button class="btn btn-primary btn-lg w-100 auth-submit" type="submit">Send verification code <i class="bi bi-arrow-right"></i></button>
    </form>
  <?php endif; ?>
  <p class="auth-footnote"><a href="<?php echo e(url('index.php')); ?>">Back to sign in</a></p>
</section>
<?php render_auth_end(); ?>
