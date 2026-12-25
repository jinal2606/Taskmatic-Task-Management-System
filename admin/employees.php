<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');
$service = new TaskmaticService(db());
$demoCsvPath = TASKMATIC_ROOT . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'demo_employee_credentials.csv';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        flash('danger', 'Your session expired. Refresh the page and try again.');
    } elseif (isset($_POST['clear_session_credentials'])) {
        unset($_SESSION['recent_employee_credentials']);
        flash('info', 'Session credential list cleared. Stored password hashes remain unchanged.');
    } elseif (isset($_POST['delete_demo_csv'])) {
        if (is_file($demoCsvPath) && @unlink($demoCsvPath)) {
            flash('success', 'Demo credentials CSV file removed from storage.');
        } else {
            flash('warning', 'Demo credentials CSV file was not found or could not be deleted.');
        }
    } else {
        $result = $service->createEmployee($_POST);
        if ($result['ok']) {
            $emp = $result['employee'] ?? [];
            $_SESSION['recent_employee_credentials'][] = [
                'id' => (int) $result['id'],
                'full_name' => (string) ($emp['full_name'] ?? ''),
                'username' => (string) ($emp['username'] ?? ''),
                'email' => (string) ($emp['email'] ?? ''),
                'phone' => (string) ($emp['phone'] ?? ''),
                'department' => (string) ($emp['department'] ?? ''),
                'designation' => (string) ($emp['designation'] ?? ''),
                'temporary_password' => (string) $result['temporary_password'],
                'created_at' => date('Y-m-d H:i:s'),
            ];
            flash('success', 'Employee created. Temporary password: ' . $result['temporary_password'] . ' (also shown below with CSV download). They must change it on first login.');
        } else {
            flash('danger', $result['message']);
        }
    }
    redirect('admin/employees.php');
}

$sessionCredentials = $_SESSION['recent_employee_credentials'] ?? [];
if (!is_array($sessionCredentials)) {
    $sessionCredentials = [];
}

$demoCredentials = [];
if (is_file($demoCsvPath) && is_readable($demoCsvPath)) {
    $handle = fopen($demoCsvPath, 'rb');
    if ($handle !== false) {
        $headers = fgetcsv($handle);
        if (is_array($headers)) {
            $headers = array_map(static function ($h): string {
                return ltrim((string) $h, "\xEF\xBB\xBF");
            }, $headers);
            while (($row = fgetcsv($handle)) !== false) {
                if (count($row) === count($headers)) {
                    $demoCredentials[] = array_combine($headers, $row);
                }
            }
        }
        fclose($handle);
    }
}

// Check current must_change_password status from database for displayed usernames
$mustChangeMap = [];
$lookupUsernames = [];
foreach ($sessionCredentials as $cred) {
    if (!empty($cred['username'])) {
        $lookupUsernames[] = (string) $cred['username'];
    }
}
foreach ($demoCredentials as $cred) {
    if (!empty($cred['Username'])) {
        $lookupUsernames[] = (string) $cred['Username'];
    }
}
$lookupUsernames = array_values(array_unique($lookupUsernames));
if ($lookupUsernames) {
    $placeholders = implode(',', array_fill(0, count($lookupUsernames), '?'));
    $statusStmt = db()->prepare("SELECT username, must_change_password FROM users WHERE username IN ({$placeholders})");
    $statusStmt->execute($lookupUsernames);
    foreach ($statusStmt->fetchAll() as $statusRow) {
        $mustChangeMap[(string) $statusRow['username']] = (int) $statusRow['must_change_password'];
    }
}

$search = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$pageSize = 10;
$where = "u.role = 'employee'";
$params = [];
if ($search !== '') {
    $where .= ' AND (u.full_name LIKE :name OR u.username LIKE :username OR u.email LIKE :email OR e.department LIKE :department)';
    $term = '%' . $search . '%';
    $params = [':name' => $term, ':username' => $term, ':email' => $term, ':department' => $term];
}
$count = db()->prepare("SELECT COUNT(*) FROM users u JOIN employees e ON e.user_id = u.id WHERE {$where}");
$count->execute($params);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $pageSize));
$page = min($page, $pages);
$query = db()->prepare(
    "SELECT u.id, u.full_name, u.username, u.email, u.must_change_password, u.created_at, e.department, e.designation,
        (SELECT COUNT(*) FROM tasks t WHERE t.assigned_employee_id = u.id) AS task_count,
        (SELECT COUNT(*) FROM tasks t WHERE t.assigned_employee_id = u.id AND t.status = 'Completed') AS completed_count
     FROM users u JOIN employees e ON e.user_id = u.id
     WHERE {$where} ORDER BY u.created_at DESC LIMIT {$pageSize} OFFSET " . (($page - 1) * $pageSize)
);
$query->execute($params);
$employees = $query->fetchAll();

render_header('Employees');
render_page_title('Employees', 'Manage your team, starter credentials, and individual task assignments.');
?>
<a class="btn btn-primary" href="#new-employee"><i class="bi bi-person-plus"></i> Add employee</a>
<?php render_page_title_end(); ?>

<?php if ($sessionCredentials): ?>
<section class="panel-card credentials-card">
  <div class="card-heading">
    <div>
      <h2>Recently created credentials</h2>
      <p>Only hashed passwords are stored in MySQL. Download the CSV and share starter passwords securely.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-primary btn-sm" href="<?php echo e(url('admin/download-credentials.php?source=session')); ?>"><i class="bi bi-download"></i> Download CSV</a>
      <form method="post" action="" data-confirm="Clear this session credential list? You can no longer view these temporary passwords afterward."><?php echo csrf_input(); ?><button class="btn btn-outline-secondary btn-sm" type="submit" name="clear_session_credentials">Clear list</button></form>
    </div>
  </div>
  <div class="table-responsive"><table class="table align-middle task-table"><thead><tr><th>Name</th><th>Username</th><th>Email</th><th>Department</th><th>Temporary Password</th><th>First Login</th></tr></thead><tbody>
  <?php foreach ($sessionCredentials as $cred): $pending = ($mustChangeMap[(string) ($cred['username'] ?? '')] ?? 1) === 1; ?>
    <tr>
      <td><strong><?php echo e($cred['full_name'] ?? ''); ?></strong></td>
      <td><code><?php echo e($cred['username'] ?? ''); ?></code></td>
      <td><?php echo e($cred['email'] ?? ''); ?></td>
      <td><?php echo e(($cred['department'] ?? '') ?: '—'); ?></td>
      <td><code class="temp-password"><?php echo e($cred['temporary_password'] ?? ''); ?></code></td>
      <td><span class="status-badge <?php echo $pending ? 'badge-progress' : 'badge-completed'; ?>"><?php echo $pending ? 'Change required' : 'Updated'; ?></span></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif; ?>

<?php if ($demoCredentials): ?>
<section class="panel-card credentials-card">
  <div class="card-heading">
    <div>
      <h2>Seeded demo employee credentials</h2>
      <p>Protected in <code>storage/demo_employee_credentials.csv</code> (blocked from public web access). Admin-only download.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-primary btn-sm" href="<?php echo e(url('admin/download-credentials.php?source=demo')); ?>"><i class="bi bi-download"></i> Download CSV</a>
      <form method="post" action="" data-confirm="Delete the stored demo credentials CSV file permanently?"><?php echo csrf_input(); ?><button class="btn btn-outline-danger btn-sm" type="submit" name="delete_demo_csv">Delete CSV</button></form>
    </div>
  </div>
  <div class="table-responsive"><table class="table align-middle task-table"><thead><tr><th>Name</th><th>Username</th><th>Email</th><th>Department</th><th>Temporary Password</th><th>First Login</th></tr></thead><tbody>
  <?php foreach ($demoCredentials as $cred):
      $uname = (string) ($cred['Username'] ?? '');
      $pending = ($mustChangeMap[$uname] ?? 1) === 1;
  ?>
    <tr>
      <td><strong><?php echo e($cred['Full Name'] ?? ''); ?></strong><small class="table-subtext"><?php echo e($cred['Designation'] ?? ''); ?></small></td>
      <td><code><?php echo e($uname); ?></code></td>
      <td><?php echo e($cred['Email'] ?? ''); ?></td>
      <td><?php echo e(($cred['Department'] ?? '') ?: '—'); ?></td>
      <td><code class="temp-password"><?php echo e($cred['Temporary Password'] ?? ''); ?></code></td>
      <td><span class="status-badge <?php echo $pending ? 'badge-progress' : 'badge-completed'; ?>"><?php echo $pending ? 'Change required' : 'Updated'; ?></span></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif; ?>

<section class="panel-card" id="new-employee">
  <div class="card-heading"><div><h2>Add an employee</h2><p>A unique 14-character temporary password is generated, hashed in MySQL, and displayed above for CSV download.</p></div></div>
  <form method="post" action="" class="row g-3">
    <?php echo csrf_input(); ?>
    <div class="col-md-4"><label class="form-label" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" maxlength="120" required></div>
    <div class="col-md-4"><label class="form-label" for="username">Username</label><input class="form-control" id="username" name="username" minlength="3" maxlength="60" required></div>
    <div class="col-md-4"><label class="form-label" for="email">Email</label><input class="form-control" id="email" name="email" type="email" maxlength="190" required></div>
    <div class="col-md-4"><label class="form-label" for="phone">Phone</label><input class="form-control" id="phone" name="phone" maxlength="30"></div>
    <div class="col-md-4"><label class="form-label" for="department">Department</label><input class="form-control" id="department" name="department" maxlength="100"></div>
    <div class="col-md-4"><label class="form-label" for="designation">Designation</label><input class="form-control" id="designation" name="designation" maxlength="100"></div>
    <div class="col-12"><button class="btn btn-primary" type="submit">Create employee</button></div>
  </form>
</section>
<section class="panel-card">
  <div class="card-heading"><div><h2>Team directory</h2><p><?php echo $total; ?> employee<?php echo $total === 1 ? '' : 's'; ?></p></div>
    <form class="search-form" method="get" action=""><label class="visually-hidden" for="employee-search">Search employees</label><i class="bi bi-search"></i><input id="employee-search" name="q" value="<?php echo e($search); ?>" placeholder="Search employees"><button class="btn btn-outline-secondary" type="submit">Search</button></form>
  </div>
  <div class="table-responsive"><table class="table align-middle task-table"><thead><tr><th>Employee</th><th>Department</th><th>Tasks</th><th>Completed</th><th>Password</th><th>Joined</th><th></th></tr></thead><tbody>
  <?php foreach ($employees as $employee): ?>
    <tr><td><strong><?php echo e($employee['full_name']); ?></strong><small class="table-subtext"><?php echo e($employee['email']); ?> · @<?php echo e($employee['username']); ?></small></td>
    <td><?php echo e($employee['department'] ?: '—'); ?><?php if ($employee['designation']): ?><small class="table-subtext"><?php echo e($employee['designation']); ?></small><?php endif; ?></td><td><?php echo (int) $employee['task_count']; ?></td><td><?php echo (int) $employee['completed_count']; ?></td>
    <td><span class="status-badge <?php echo (int) $employee['must_change_password'] === 1 ? 'badge-progress' : 'badge-completed'; ?>"><?php echo (int) $employee['must_change_password'] === 1 ? 'Temp password' : 'Set'; ?></span></td>
    <td><?php echo e(date('M j, Y', strtotime($employee['created_at']))); ?></td><td><a class="btn btn-sm btn-outline-primary" href="<?php echo e(url('admin/employee.php?id=' . (int) $employee['id'])); ?>">View / edit</a></td></tr>
  <?php endforeach; ?>
  <?php if (!$employees): ?><tr><td class="empty-state" colspan="7">No employees match your search.</td></tr><?php endif; ?>
  </tbody></table></div>
  <?php if ($pages > 1): ?><nav aria-label="Employee pages" class="pagination-row"><span>Page <?php echo $page; ?> of <?php echo $pages; ?></span><div><?php if ($page > 1): ?><a class="btn btn-sm btn-outline-secondary" href="?q=<?php echo rawurlencode($search); ?>&page=<?php echo $page - 1; ?>">Previous</a><?php endif; ?> <?php if ($page < $pages): ?><a class="btn btn-sm btn-outline-secondary" href="?q=<?php echo rawurlencode($search); ?>&page=<?php echo $page + 1; ?>">Next</a><?php endif; ?></div></nav><?php endif; ?>
</section>
<?php render_footer(); ?>
