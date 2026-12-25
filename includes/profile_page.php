<?php
declare(strict_types=1);

$user = current_user();
if (!$user) {
    redirect('index.php');
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Refresh the page and try again.';
    } else {
        $name = trim((string) ($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $department = trim((string) ($_POST['department'] ?? ''));
        $designation = trim((string) ($_POST['designation'] ?? ''));
        if ($name === '' || strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $error = 'Enter a name (120 characters maximum) and a valid email address.';
        } elseif (strlen($phone) > 30 || strlen($department) > 100 || strlen($designation) > 100) {
            $error = 'Phone, department, or designation exceeds the allowed length.';
        } else {
            try {
                db()->beginTransaction();
                $stmt = db()->prepare('UPDATE users SET full_name = :name, email = :email WHERE id = :id');
                $stmt->execute([':name' => $name, ':email' => $email, ':id' => $user['id']]);
                if ($user['role'] === 'employee') {
                    $profile = db()->prepare('UPDATE employees SET phone = :phone, department = :department, designation = :designation WHERE user_id = :id');
                    $profile->execute([
                        ':phone' => $phone !== '' ? $phone : null,
                        ':department' => $department !== '' ? $department : null,
                        ':designation' => $designation !== '' ? $designation : null,
                        ':id' => $user['id'],
                    ]);
                } else {
                    $profile = db()->prepare('UPDATE admins SET phone = :phone, department = :department, designation = :designation WHERE user_id = :id');
                    $profile->execute([
                        ':phone' => $phone !== '' ? $phone : null,
                        ':department' => $department !== '' ? $department : null,
                        ':designation' => $designation !== '' ? $designation : null,
                        ':id' => $user['id'],
                    ]);
                }
                db()->commit();
                $_SESSION['user_name'] = $name;
                flash('success', 'Your profile was updated.');
                redirect($user['role'] . '/profile.php');
            } catch (PDOException $exception) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }
                if ($exception->getCode() === '23000') {
                    $error = 'That email address is already in use.';
                } else {
                    error_log('Taskmatic profile update failed: ' . $exception->getMessage());
                    $error = 'Your profile could not be updated because of a database error.';
                }
            }
        }
    }
}
$table = $user['role'] === 'employee' ? 'employees' : 'admins';
$stmt = db()->prepare(
    'SELECT u.full_name, u.username, u.email, u.created_at, p.phone, p.department, p.designation
     FROM users u JOIN ' . $table . ' p ON p.user_id = u.id WHERE u.id = :id'
);
$stmt->execute([':id' => $user['id']]);
$profile = $stmt->fetch();

render_header('My profile');
render_page_title('My profile', 'Keep your personal and contact details up to date.');
?>
<a class="btn btn-outline-secondary" href="<?php echo e(url($user['role'] . '/change-password.php')); ?>"><i class="bi bi-key"></i> Change password</a>
<?php render_page_title_end(); ?>
<?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
<section class="panel-card profile-card">
  <div class="profile-summary"><span class="avatar"><?php echo e(strtoupper(substr($profile['full_name'], 0, 1))); ?></span><div><h2><?php echo e($profile['full_name']); ?></h2><p><?php echo e(ucfirst($user['role'])); ?> · Member since <?php echo e(date('M Y', strtotime($profile['created_at']))); ?></p></div></div>
  <form method="post" action="" class="row g-3">
    <?php echo csrf_input(); ?>
    <div class="col-md-6"><label class="form-label" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" value="<?php echo e($profile['full_name']); ?>" maxlength="120" required></div>
    <div class="col-md-6"><label class="form-label" for="username">Username</label><input class="form-control" id="username" value="<?php echo e($profile['username']); ?>" disabled></div>
    <div class="col-md-6"><label class="form-label" for="email">Email</label><input class="form-control" id="email" name="email" type="email" value="<?php echo e($profile['email']); ?>" maxlength="190" required></div>
    <div class="col-md-6"><label class="form-label" for="phone">Phone</label><input class="form-control" id="phone" name="phone" value="<?php echo e($profile['phone']); ?>" maxlength="30"></div>
    <div class="col-md-6"><label class="form-label" for="department">Department</label><input class="form-control" id="department" name="department" value="<?php echo e($profile['department']); ?>" maxlength="100"></div>
    <div class="col-md-6"><label class="form-label" for="designation">Designation</label><input class="form-control" id="designation" name="designation" value="<?php echo e($profile['designation']); ?>" maxlength="100"></div>
    <div class="col-12"><button class="btn btn-primary" type="submit">Save profile</button></div>
  </form>
</section>
<?php render_footer(); ?>
