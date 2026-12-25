<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$error = '';
$created = false;
try {
    $adminCount = (int) db()->query('SELECT COUNT(*) FROM admins')->fetchColumn();
} catch (PDOException $exception) {
    $adminCount = -1;
}
if ($adminCount > 0) {
    redirect('index.php');
}
if ($adminCount === -1) {
    $error = 'The new database is not available yet. Import taskmatic_database.sql and configure .env first.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $adminCount === 0) {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Refresh this page and try again.';
    } else {
        $name = trim((string) ($_POST['full_name'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        if ($name === '' || strlen($name) > 120 || !preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $username) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a name, valid email, and username (3–60 letters, numbers, dots, underscores, or hyphens).';
        } elseif (strlen($password) < 12) {
            $error = 'Choose a password with at least 12 characters.';
        } elseif (!hash_equals($password, $confirm)) {
            $error = 'The passwords do not match.';
        } else {
            $pdo = db();
            $lock = (int) $pdo->query("SELECT GET_LOCK('taskmatic_initial_admin_setup', 5)")->fetchColumn();
            if ($lock !== 1) {
                $error = 'Another setup request is running. Please try again.';
            } else {
                try {
                    $pdo->beginTransaction();
                    $existing = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
                    if ($existing > 0) {
                        $pdo->rollBack();
                        redirect('index.php');
                    }
                    $stmt = $pdo->prepare(
                        "INSERT INTO users (role, full_name, username, email, password_hash)
                         VALUES ('admin', :name, :username, :email, :password_hash)"
                    );
                    $stmt->execute([
                        ':name' => $name,
                        ':username' => $username,
                        ':email' => $email,
                        ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    ]);
                    $adminId = (int) $pdo->lastInsertId();
                    $addAdmin = $pdo->prepare('INSERT INTO admins (user_id) VALUES (:id)');
                    $addAdmin->execute([':id' => $adminId]);
                    $pdo->commit();
                    $created = true;
                } catch (PDOException $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Taskmatic initial Admin setup failed: ' . $exception->getMessage());
                    $error = $exception->getCode() === '23000'
                        ? 'That username or email is already in use.'
                        : 'The Admin account could not be created. Check the database settings and try again.';
                } finally {
                    $pdo->query("SELECT RELEASE_LOCK('taskmatic_initial_admin_setup')");
                }
            }
        }
    }
}

render_auth_start('Initial Admin setup');
?>
<section class="auth-card">
  <div class="auth-kicker"><span class="auth-kicker-dot"></span> ONE-TIME SETUP</div>
  <?php if ($created): ?>
    <h1>Admin account ready</h1>
    <p class="auth-subtitle">Your password was securely hashed. You can now sign in to Taskmatic.</p>
    <a class="btn btn-primary btn-lg w-100 auth-submit" href="<?php echo e(url('index.php')); ?>">Continue to sign in <i class="bi bi-arrow-right"></i></a>
  <?php else: ?>
    <h1>Create your Admin</h1>
    <p class="auth-subtitle">This page is available only until the first Admin account is created.</p>
    <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
    <form method="post" action="">
      <?php echo csrf_input(); ?>
      <div class="mb-3"><label class="form-label" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" maxlength="120" required></div>
      <div class="mb-3"><label class="form-label" for="username">Username</label><input class="form-control" id="username" name="username" minlength="3" maxlength="60" required></div>
      <div class="mb-3"><label class="form-label" for="email">Email</label><input class="form-control" id="email" name="email" type="email" maxlength="190" required></div>
      <div class="mb-3"><label class="form-label" for="password">Password (12+ characters)</label><input class="form-control" id="password" name="password" type="password" minlength="12" required></div>
      <div class="mb-4"><label class="form-label" for="confirm_password">Confirm password</label><input class="form-control" id="confirm_password" name="confirm_password" type="password" minlength="12" required></div>
      <button class="btn btn-primary btn-lg w-100 auth-submit" type="submit">Create Admin account</button>
    </form>
    <p class="auth-footnote"><a href="<?php echo e(url('index.php')); ?>">Back to sign in</a></p>
  <?php endif; ?>
</section>
<?php render_auth_end(); ?>
