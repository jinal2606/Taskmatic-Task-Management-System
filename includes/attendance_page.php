<?php
declare(strict_types=1);

$user = current_user();
if (!$user) {
    redirect('index.php');
}
$service = new TaskmaticService(db());
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif ($user['role'] === 'employee' && isset($_POST['check_in'])) {
        $result = $service->clockIn($user['id']);
        flash($result['ok'] ? 'success' : 'warning', $result['ok'] ? 'Check-in recorded.' : $result['message']);
        redirect('employee/attendance.php');
    } elseif ($user['role'] === 'employee' && isset($_POST['check_out'])) {
        $result = $service->clockOut((int) ($_POST['attendance_id'] ?? 0), $user['id']);
        flash($result['ok'] ? 'success' : 'danger', $result['ok'] ? 'Check-out recorded. Total: ' . gmdate('H:i:s', (int) $result['working_seconds']) . '.' : $result['message']);
        redirect('employee/attendance.php');
    } elseif ($user['role'] === 'admin' && isset($_POST['delete_attendance'])) {
        $delete = db()->prepare('DELETE FROM attendance WHERE id = :id');
        $delete->execute([':id' => (int) ($_POST['attendance_id'] ?? 0)]);
        flash($delete->rowCount() === 1 ? 'success' : 'warning', $delete->rowCount() === 1 ? 'Attendance record deleted.' : 'Attendance record was not found.');
        $redirectQuery = http_build_query([
            'month' => (string) ($_GET['month'] ?? date('Y-m')),
            'employee_id' => (int) ($_GET['employee_id'] ?? 0),
        ]);
        redirect('admin/attendance.php?' . $redirectQuery);
    } elseif ($user['role'] === 'admin' && isset($_POST['update_attendance_status'])) {
        $status = (string) ($_POST['status'] ?? '');
        if (!in_array($status, ['Present', 'Late', 'Half Day'], true)) {
            $error = 'Choose a valid attendance status.';
        } else {
            $update = db()->prepare('UPDATE attendance SET status = :status WHERE id = :id');
            $update->execute([':status' => $status, ':id' => (int) ($_POST['attendance_id'] ?? 0)]);
            flash($update->rowCount() > 0 ? 'success' : 'info', $update->rowCount() > 0 ? 'Attendance status updated.' : 'No change to attendance status.');
            $redirectQuery = http_build_query([
                'month' => (string) ($_GET['month'] ?? date('Y-m')),
                'employee_id' => (int) ($_GET['employee_id'] ?? 0),
            ]);
            redirect('admin/attendance.php?' . $redirectQuery);
        }
    }
}

$month = (string) ($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
    $month = date('Y-m');
}
$employeeFilter = (int) ($_GET['employee_id'] ?? 0);
$page = max(1, (int) ($_GET['page'] ?? 1));
$pageSize = 20;
$conditions = ['a.attendance_date >= :month_start', 'a.attendance_date < :month_end'];
$params = [
    ':month_start' => $month . '-01',
    ':month_end' => date('Y-m-d', strtotime($month . '-01 +1 month')),
];
if ($user['role'] === 'employee') {
    $conditions[] = 'a.employee_id = :employee_id';
    $params[':employee_id'] = $user['id'];
} elseif ($employeeFilter > 0) {
    $conditions[] = 'a.employee_id = :employee_id';
    $params[':employee_id'] = $employeeFilter;
}
$where = implode(' AND ', $conditions);
$count = db()->prepare('SELECT COUNT(*) FROM attendance a WHERE ' . $where);
$count->execute($params);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $pageSize));
$page = min($page, $pages);
$stmt = db()->prepare(
    'SELECT a.*, u.full_name FROM attendance a JOIN users u ON u.id = a.employee_id
     WHERE ' . $where . ' ORDER BY a.attendance_date DESC, a.check_in_at DESC
     LIMIT ' . $pageSize . ' OFFSET ' . (($page - 1) * $pageSize)
);
$stmt->execute($params);
$records = $stmt->fetchAll();
$active = null;
$todayAttendance = null;
if ($user['role'] === 'employee') {
    $todayStmt = db()->prepare(
        'SELECT id, check_in_at, check_out_at FROM attendance
         WHERE employee_id = :id AND attendance_date = :today LIMIT 1'
    );
    $todayStmt->execute([':id' => $user['id'], ':today' => date('Y-m-d')]);
    $todayAttendance = $todayStmt->fetch() ?: null;
    if ($todayAttendance && $todayAttendance['check_out_at'] === null) {
        $active = $todayAttendance;
    }
}
$employees = $user['role'] === 'admin'
    ? db()->query("SELECT u.id, u.full_name FROM users u JOIN employees e ON e.user_id = u.id ORDER BY u.full_name")->fetchAll()
    : [];

render_header('Attendance');
render_page_title($user['role'] === 'admin' ? 'Attendance' : 'My attendance', $user['role'] === 'admin'
    ? 'Monitor attendance and review monthly work records.'
    : 'Record your daily check-in and check-out, then review your history.');
if ($user['role'] === 'employee'): ?>
  <span class="status-badge <?php echo $active ? 'badge-progress' : 'badge-completed'; ?>"><?php echo $active ? 'Checked in' : ($todayAttendance ? 'Completed today' : 'Not checked in'); ?></span>
<?php endif;
render_page_title_end();
if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?php echo e($error); ?></div><?php endif; ?>
<?php if ($user['role'] === 'employee'): ?>
<section class="panel-card attendance-quick">
  <span class="stat-icon <?php echo $active ? 'stat-amber' : 'stat-green'; ?>"><i class="bi bi-clock-history"></i></span>
  <div><h2><?php echo $active ? 'Your shift is active' : ($todayAttendance ? 'Your shift is complete' : 'Start your workday'); ?></h2><p><?php echo $active ? 'Checked in at ' . e(date('g:i a', strtotime($active['check_in_at']))) . '.' : ($todayAttendance ? 'Checked out at ' . e(date('g:i a', strtotime($todayAttendance['check_out_at']))) . '. You can check in again tomorrow.' : 'One attendance record is allowed per calendar day.'); ?></p></div>
  <?php if ($active): ?><form method="post" action="" data-confirm="Check out now?"><?php echo csrf_input(); ?><input type="hidden" name="attendance_id" value="<?php echo (int) $active['id']; ?>"><button class="btn btn-outline-danger" type="submit" name="check_out">Check out</button></form>
  <?php elseif (!$todayAttendance): ?><form method="post" action=""><?php echo csrf_input(); ?><button class="btn btn-primary" type="submit" name="check_in">Check in</button></form><?php endif; ?>
</section>
<?php endif; ?>
<section class="panel-card">
  <div class="card-heading"><div><h2>Attendance history</h2><p><?php echo $total; ?> record<?php echo $total === 1 ? '' : 's'; ?> · <?php echo e(date('F Y', strtotime($month . '-01'))); ?></p></div></div>
  <form class="filter-form row g-2 mb-3" method="get" action="">
    <div class="col-sm-4 col-md-3"><label class="form-label" for="month">Month</label><input class="form-control" id="month" name="month" type="month" value="<?php echo e($month); ?>"></div>
    <?php if ($user['role'] === 'admin'): ?><div class="col-sm-5 col-md-4"><label class="form-label" for="employee_id">Employee</label><select class="form-select" id="employee_id" name="employee_id"><option value="0">All employees</option><?php foreach ($employees as $employee): ?><option value="<?php echo (int) $employee['id']; ?>" <?php echo $employeeFilter === (int) $employee['id'] ? 'selected' : ''; ?>><?php echo e($employee['full_name']); ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <div class="col-sm-3 col-md-2 d-flex align-items-end"><button class="btn btn-outline-primary" type="submit">Apply</button></div>
  </form>
  <div class="table-responsive"><table class="table align-middle task-table"><thead><tr><?php if ($user['role'] === 'admin'): ?><th>Employee</th><?php endif; ?><th>Date</th><th>Check in</th><th>Check out</th><th>Working time</th><th>Status</th><?php if ($user['role'] === 'admin'): ?><th></th><?php endif; ?></tr></thead><tbody>
  <?php foreach ($records as $record):
      $seconds = (int) $record['working_seconds'];
      if ($record['check_out_at'] && $seconds === 0) {
          $seconds = max(0, strtotime($record['check_out_at']) - strtotime($record['check_in_at']));
      } elseif (!$record['check_out_at']) {
          $seconds = max(0, time() - strtotime($record['check_in_at']));
      }
      $hours = sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
  ?>
    <tr><?php if ($user['role'] === 'admin'): ?><td><?php echo e($record['full_name']); ?></td><?php endif; ?><td><?php echo e(date('M j, Y', strtotime($record['attendance_date']))); ?></td><td><?php echo e(date('g:i a', strtotime($record['check_in_at']))); ?></td><td><?php echo $record['check_out_at'] ? e(date('g:i a', strtotime($record['check_out_at']))) : '<span class="status-badge badge-progress">Active</span>'; ?></td><td><?php echo e($hours); ?></td><td>
      <?php if ($user['role'] === 'admin'): ?><form method="post" action="" class="d-flex gap-1"><?php echo csrf_input(); ?><input type="hidden" name="attendance_id" value="<?php echo (int) $record['id']; ?>"><select class="form-select form-select-sm" name="status" aria-label="Attendance status"><?php foreach (['Present', 'Late', 'Half Day'] as $value): ?><option <?php echo $record['status'] === $value ? 'selected' : ''; ?>><?php echo e($value); ?></option><?php endforeach; ?></select><button class="btn btn-sm btn-outline-primary" type="submit" name="update_attendance_status">Save</button></form>
      <?php else: ?><?php echo e($record['status']); ?><?php endif; ?></td><?php if ($user['role'] === 'admin'): ?><td><form method="post" action="" data-confirm="Delete this attendance record?"><?php echo csrf_input(); ?><input type="hidden" name="attendance_id" value="<?php echo (int) $record['id']; ?>"><button class="btn btn-sm btn-outline-danger" type="submit" name="delete_attendance" aria-label="Delete attendance"><i class="bi bi-trash"></i></button></form></td><?php endif; ?></tr>
  <?php endforeach; ?>
  <?php if (!$records): ?><tr><td class="empty-state" colspan="<?php echo $user['role'] === 'admin' ? 7 : 5; ?>">No attendance records for this month.</td></tr><?php endif; ?>
  </tbody></table></div>
  <?php if ($pages > 1): ?><nav class="pagination-row"><span>Page <?php echo $page; ?> of <?php echo $pages; ?></span><div><?php if ($page > 1): ?><a class="btn btn-sm btn-outline-secondary" href="?month=<?php echo e($month); ?>&employee_id=<?php echo $employeeFilter; ?>&page=<?php echo $page - 1; ?>">Previous</a><?php endif; ?> <?php if ($page < $pages): ?><a class="btn btn-sm btn-outline-secondary" href="?month=<?php echo e($month); ?>&employee_id=<?php echo $employeeFilter; ?>&page=<?php echo $page + 1; ?>">Next</a><?php endif; ?></div></nav><?php endif; ?>
</section>
<?php render_footer(); ?>
