<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$user = current_user();
if ($user !== null) {
    redirect($user['role'] . '/index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Refresh this page and try again.';
    } else {
        try {
            $user = TaskmaticService::signIn((string) ($_POST['identifier'] ?? ''), (string) ($_POST['password'] ?? ''));
            if ($user === null) {
                $error = 'The username/email or password is incorrect.';
            } else {
                redirect((string) $user['role'] . '/index.php');
            }
        } catch (PDOException $exception) {
            error_log('Taskmatic sign-in failed: ' . $exception->getMessage());
            $error = 'Unable to sign in because the database is unavailable. Check the local database configuration.';
        }
    }
}

render_auth_start('Sign in');
?>
<section class="auth-card">
  <div class="auth-kicker"><span class="auth-kicker-dot"></span> YOUR TEAM, IN SYNC</div>
  <h1>Welcome back</h1>
  <p class="auth-subtitle">Sign in to manage your work and keep every task moving.</p>
  <?php render_alerts(); ?>
  <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
  <form method="post" action="">
    <?php echo csrf_input(); ?>
    <div class="mb-3">
      <label class="form-label" for="identifier">Username or email</label>
      <input class="form-control form-control-lg" id="identifier" name="identifier" autocomplete="username" required autofocus value="<?php echo e($_POST['identifier'] ?? ''); ?>">
    </div>
    <div class="mb-2">
      <label class="form-label" for="password">Password</label>
      <input class="form-control form-control-lg" id="password" name="password" type="password" autocomplete="current-password" required>
    </div>
    <div class="auth-links"><a href="<?php echo e(url('forgot-password.php')); ?>">Forgot password?</a></div>
    <button class="btn btn-primary btn-lg w-100 auth-submit" type="submit">Sign in <i class="bi bi-arrow-right"></i></button>
  </form>
</section>
<p class="auth-caption">A clearer way to move work forward.</p>
<?php render_auth_end(); ?>
