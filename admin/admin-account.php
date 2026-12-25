<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');
$id = max(0, (int) ($_GET['id'] ?? 0));
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Refresh the page and try again.';
    } else {
        $name = trim((string) ($_POST['full_name'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $department = trim((string) ($_POST['department'] ?? ''));
        $designation = trim((string) ($_POST['designation'] ?? ''));
        if ($name === '' || strlen($name) > 120 || !preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $username) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $error = 'Enter a valid name, username, and email address.';
        } elseif (strlen($phone) > 30 || strlen($department) > 100 || strlen($designation) > 100) {
            $error = 'Phone, department, or designation exceeds its allowed length.';
        } else {
            try {
                db()->beginTransaction();
                $stmt = db()->prepare(
                    "UPDATE users SET full_name = :name, username = :username, email = :email
                     WHERE id = :id AND role = 'admin'"
                );
                $stmt->execute([':name' => $name, ':username' => $username, ':email' => $email, ':id' => $id]);
                if ($stmt->rowCount() === 0) {
                    $exists = db()->prepare("SELECT id FROM users WHERE id = :id AND role = 'admin'");
                    $exists->execute([':id' => $id]);
                    if ($exists->fetch()) {
                        db()->prepare('UPDATE admins SET phone = :phone, department = :department, designation = :designation WHERE user_id = :id')
                            ->execute([
                                ':phone' => $phone !== '' ? $phone : null,
                                ':department' => $department !== '' ? $department : null,
                                ':designation' => $designation !== '' ? $designation : null,
                                ':id' => $id,
                            ]);
                        db()->commit();
                        if ($id === (int) ($_SESSION['user_id'] ?? 0)) {
                            $_SESSION['user_name'] = $name;
                        }
                        flash('success', 'Admin account updated.');
                        redirect('admin/admin-account.php?id=' . $id);
                    }
                    db()->rollBack();
                    $error = 'No account was changed. Confirm the account still exists.';
                } else {
                    db()->prepare('UPDATE admins SET phone = :phone, department = :department, designation = :designation WHERE user_id = :id')
                        ->execute([
                            ':phone' => $phone !== '' ? $phone : null,
                            ':department' => $department !== '' ? $department : null,
                            ':designation' => $designation !== '' ? $designation : null,
                            ':id' => $id,
                        ]);
                    db()->commit();
                    if ($id === (int) ($_SESSION['user_id'] ?? 0)) {
                        $_SESSION['user_name'] = $name;
                    }
                    flash('success', 'Admin account updated.');
                    redirect('admin/admin-account.php?id=' . $id);
                }
            } catch (PDOException $exception) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }
                if ($exception->getCode() === '23000') {
                    $error = 'That username or email is already in use.';
                } else {
                    error_log('Taskmatic Admin update failed: ' . $exception->getMessage());
                    $error = 'The Admin account could not be updated.';
                }
            }
        }
    }
}
$stmt = db()->prepare(
    "SELECT u.id, u.full_name, u.username, u.email, a.phone, a.department, a.designation
     FROM users u JOIN admins a ON a.user_id = u.id WHERE u.id = :id AND u.role = 'admin'"
);
$stmt->execute([':id' => $id]);
$admin = $stmt->fetch();
if (!$admin) {
    flash('danger', 'Admin account was not found.');
    redirect('admin/admins.php');
}

render_header('Edit Admin account');
render_page_title('Edit Admin account', 'Update administrator contact details and sign-in identity.');
?>
<a class="btn btn-outline-secondary" href="<?php echo e(url('admin/admins.php')); ?>"><i class="bi bi-arrow-left"></i> Admin accounts</a>
<?php render_page_title_end(); ?>
<section class="panel-card profile-card">
  <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
  <form method="post" action="" class="row g-3">
    <?php echo csrf_input(); ?>
    <div class="col-md-6"><label class="form-label" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" value="<?php echo e($admin['full_name']); ?>" maxlength="120" required></div>
    <div class="col-md-6"><label class="form-label" for="username">Username</label><input class="form-control" id="username" name="username" value="<?php echo e($admin['username']); ?>" minlength="3" maxlength="60" required></div>
    <div class="col-md-6"><label class="form-label" for="email">Email</label><input class="form-control" id="email" name="email" type="email" value="<?php echo e($admin['email']); ?>" maxlength="190" required></div>
    <div class="col-md-6"><label class="form-label" for="phone">Phone</label><input class="form-control" id="phone" name="phone" value="<?php echo e($admin['phone']); ?>" maxlength="30"></div>
    <div class="col-md-6"><label class="form-label" for="department">Department</label><input class="form-control" id="department" name="department" value="<?php echo e($admin['department']); ?>" maxlength="100"></div>
    <div class="col-md-6"><label class="form-label" for="designation">Designation</label><input class="form-control" id="designation" name="designation" value="<?php echo e($admin['designation']); ?>" maxlength="100"></div>
    <div class="col-12"><button class="btn btn-primary" type="submit">Save account</button></div>
  </form>
</section>
<?php render_footer(); ?>
