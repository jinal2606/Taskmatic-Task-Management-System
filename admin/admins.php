<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
$user = require_role('admin');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Refresh the page and try again.';
    } else {
        $name = trim((string) ($_POST['full_name'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        if ($name === '' || strlen($name) > 120 || !preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $username) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid name, username, and email address.';
        } elseif (strlen($password) < 12) {
            $error = 'Admin passwords must contain at least 12 characters.';
        } else {
            try {
                db()->beginTransaction();
                $insert = db()->prepare(
                    "INSERT INTO users (role, full_name, username, email, password_hash)
                     VALUES ('admin', :name, :username, :email, :hash)"
                );
                $insert->execute([
                    ':name' => $name,
                    ':username' => $username,
                    ':email' => $email,
                    ':hash' => password_hash($password, PASSWORD_DEFAULT),
                ]);
                $adminId = (int) db()->lastInsertId();
                db()->prepare('INSERT INTO admins (user_id) VALUES (:id)')->execute([':id' => $adminId]);
                db()->commit();
                flash('success', 'Admin account created.');
                redirect('admin/admins.php');
            } catch (PDOException $exception) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }
                if ($exception->getCode() === '23000') {
                    $error = 'That username or email is already in use.';
                } else {
                    error_log('Taskmatic Admin creation failed: ' . $exception->getMessage());
                    $error = 'The Admin account could not be created because of a database error.';
                }
            }
        }
    }
}
$admins = db()->query(
    "SELECT u.id, u.full_name, u.username, u.email, u.created_at
     FROM users u JOIN admins a ON a.user_id = u.id ORDER BY u.full_name"
)->fetchAll();

render_header('Admin accounts');
render_page_title('Admin accounts', 'Manage trusted administrators for this Taskmatic workspace.');
render_page_title_end();
?>
<?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
<section class="panel-card">
  <div class="card-heading"><div><h2>Add an administrator</h2><p>Use a unique account and a strong password of at least 12 characters.</p></div></div>
  <form method="post" action="" class="row g-3">
    <?php echo csrf_input(); ?>
    <div class="col-md-3"><label class="form-label" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" maxlength="120" required></div>
    <div class="col-md-3"><label class="form-label" for="username">Username</label><input class="form-control" id="username" name="username" minlength="3" maxlength="60" required></div>
    <div class="col-md-3"><label class="form-label" for="email">Email</label><input class="form-control" id="email" name="email" type="email" maxlength="190" required></div>
    <div class="col-md-3"><label class="form-label" for="password">Initial password</label><input class="form-control" id="password" name="password" type="password" minlength="12" required></div>
    <div class="col-12"><button class="btn btn-primary" type="submit">Create Admin account</button></div>
  </form>
</section>
<section class="panel-card">
  <div class="card-heading"><div><h2>Administrators</h2><p><?php echo count($admins); ?> account<?php echo count($admins) === 1 ? '' : 's'; ?></p></div></div>
  <div class="table-responsive"><table class="table align-middle task-table"><thead><tr><th>Name</th><th>Email</th><th>Username</th><th>Created</th><th></th></tr></thead><tbody>
  <?php foreach ($admins as $admin): ?><tr><td><strong><?php echo e($admin['full_name']); ?></strong><?php echo (int) $admin['id'] === $user['id'] ? ' <span class="status-badge badge-progress">You</span>' : ''; ?></td><td><?php echo e($admin['email']); ?></td><td><?php echo e($admin['username']); ?></td><td><?php echo e(date('M j, Y', strtotime($admin['created_at']))); ?></td><td><a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('admin/admin-account.php?id=' . (int) $admin['id'])); ?>">Edit</a></td></tr><?php endforeach; ?>
  </tbody></table></div>
</section>
<?php render_footer(); ?>
