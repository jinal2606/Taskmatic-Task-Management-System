<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');
$service = new TaskmaticService(db());
$id = max(0, (int) ($_GET['id'] ?? 0));
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif (isset($_POST['delete_employee'])) {
        $result = $service->deleteEmployee($id);
        if ($result['ok']) {
            flash('success', 'Employee and their dependent task and attendance records were deleted.');
            redirect('admin/employees.php');
        }
        $error = $result['message'];
    } else {
        $result = $service->updateEmployee($id, $_POST);
        if ($result['ok']) {
            flash('success', 'Employee profile updated.');
            redirect('admin/employee.php?id=' . $id);
        }
        $error = $result['message'];
    }
}

$stmt = db()->prepare(
    "SELECT u.id, u.full_name, u.username, u.email, u.created_at, e.phone, e.department, e.designation
     FROM users u JOIN employees e ON e.user_id = u.id
     WHERE u.id = :id AND u.role = 'employee'"
);
$stmt->execute([':id' => $id]);
$employee = $stmt->fetch();
if (!$employee) {
    flash('danger', 'Employee was not found.');
    redirect('admin/employees.php');
}
$tasks = db()->prepare('SELECT id, title, status, progress, due_date FROM tasks WHERE assigned_employee_id = :id ORDER BY updated_at DESC LIMIT 8');
$tasks->execute([':id' => $id]);
$taskRows = $tasks->fetchAll();

render_header('Employee details');
render_page_title($employee['full_name'], 'Employee profile and assigned task overview.');
?>
<a class="btn btn-outline-secondary" href="<?php echo e(url('admin/employees.php')); ?>"><i class="bi bi-arrow-left"></i> Back to employees</a>
<?php render_page_title_end(); ?>
<?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
<div class="content-grid">
  <section class="panel-card">
    <div class="card-heading"><div><h2>Profile details</h2><p>Joined <?php echo e(date('M j, Y', strtotime($employee['created_at']))); ?></p></div></div>
    <form method="post" action="" class="row g-3">
      <?php echo csrf_input(); ?>
      <div class="col-md-6"><label class="form-label" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" value="<?php echo e($employee['full_name']); ?>" maxlength="120" required></div>
      <div class="col-md-6"><label class="form-label" for="username">Username</label><input class="form-control" id="username" name="username" value="<?php echo e($employee['username']); ?>" minlength="3" maxlength="60" required></div>
      <div class="col-md-6"><label class="form-label" for="email">Email</label><input class="form-control" id="email" name="email" type="email" value="<?php echo e($employee['email']); ?>" maxlength="190" required></div>
      <div class="col-md-6"><label class="form-label" for="phone">Phone</label><input class="form-control" id="phone" name="phone" value="<?php echo e($employee['phone']); ?>" maxlength="30"></div>
      <div class="col-md-6"><label class="form-label" for="department">Department</label><input class="form-control" id="department" name="department" value="<?php echo e($employee['department']); ?>" maxlength="100"></div>
      <div class="col-md-6"><label class="form-label" for="designation">Designation</label><input class="form-control" id="designation" name="designation" value="<?php echo e($employee['designation']); ?>" maxlength="100"></div>
      <div class="col-12"><button class="btn btn-primary" type="submit">Save profile</button></div>
    </form>
    <hr class="section-rule">
    <form method="post" action="" data-confirm="Delete this employee and all assigned tasks and attendance records?">
      <?php echo csrf_input(); ?><button class="btn btn-outline-danger" type="submit" name="delete_employee">Delete employee</button>
    </form>
  </section>
  <section class="panel-card">
    <div class="card-heading"><div><h2>Recent assigned tasks</h2><p>Latest task activity for this employee</p></div></div>
    <div class="stack-list">
    <?php foreach ($taskRows as $task): ?>
      <a class="stack-item" href="<?php echo e(url('admin/task.php?id=' . (int) $task['id'])); ?>"><span><strong><?php echo e($task['title']); ?></strong><small><?php echo $task['due_date'] ? 'Due ' . e(date('M j, Y', strtotime($task['due_date']))) : 'No due date'; ?> · <?php echo (int) $task['progress']; ?>%</small></span><?php echo status_badge($task['status']); ?></a>
    <?php endforeach; ?>
    <?php if (!$taskRows): ?><p class="empty-state">No tasks assigned yet.</p><?php endif; ?>
    </div>
  </section>
</div>
<?php render_footer(); ?>
