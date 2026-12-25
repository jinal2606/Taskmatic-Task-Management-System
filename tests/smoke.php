<?php
declare(strict_types=1);

ob_start();
require_once __DIR__ . '/../includes/bootstrap.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS: {$message}\n";
}

$db = db();
$service = new TaskmaticService($db);
$suffix = bin2hex(random_bytes(4));
$adminId = 0;
$employeeId = 0;
$otherEmployeeId = 0;

try {
    $insertAdmin = $db->prepare(
        "INSERT INTO users (role, full_name, username, email, password_hash)
         VALUES ('admin', :name, :username, :email, :password)"
    );
    $insertAdmin->execute([
        ':name' => 'Taskmatic Smoke Admin',
        ':username' => 'smokeadmin' . $suffix,
        ':email' => 'smoke-admin-' . $suffix . '@example.test',
        ':password' => password_hash('SmokeTestPassword1!', PASSWORD_DEFAULT),
    ]);
    $adminId = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO admins (user_id) VALUES (:id)')->execute([':id' => $adminId]);

    $_SESSION['user_id'] = $adminId;
    $_SESSION['role'] = 'admin';
    check(TaskmaticService::signIn('smokeadmin' . $suffix, 'SmokeTestPassword1!') !== null, 'Admin username/password authentication');

    $employee = $service->createEmployee([
        'full_name' => 'Smoke Test Employee',
        'username' => 'smokeemployee' . $suffix,
        'email' => 'smoke-employee-' . $suffix . '@example.test',
        'department' => 'Testing',
    ]);
    check($employee['ok'], 'Create employee with hashed temporary password');
    $employeeId = (int) $employee['id'];
    $employeeRow = $db->prepare('SELECT password_hash, must_change_password FROM users WHERE id = :id');
    $employeeRow->execute([':id' => $employeeId]);
    $savedEmployee = $employeeRow->fetch();
    check(password_verify($employee['temporary_password'], $savedEmployee['password_hash']) && (int) $savedEmployee['must_change_password'] === 1, 'Employee starter password is hashed and requires first-login change');

    $employeeUpdate = $service->updateEmployee($employeeId, [
        'full_name' => 'Smoke Test Employee Updated',
        'username' => 'smokeemployee' . $suffix,
        'email' => 'smoke-employee-' . $suffix . '@example.test',
        'department' => 'Operations',
        'designation' => 'Coordinator',
    ]);
    check($employeeUpdate['ok'], 'Update employee identity and profile');

    $other = $service->createEmployee([
        'full_name' => 'Other Smoke Employee',
        'username' => 'smokeother' . $suffix,
        'email' => 'smoke-other-' . $suffix . '@example.test',
    ]);
    check($other['ok'], 'Create second employee for access-scope verification');
    $otherEmployeeId = (int) $other['id'];

    $task = $service->createTask([
        'title' => 'Smoke test task',
        'description' => 'Integration test',
        'assigned_employee_id' => $employeeId,
        'start_date' => date('Y-m-d\TH:i'),
        'due_date' => date('Y-m-d\TH:i', time() + 3600),
        'priority' => 'High',
    ], $adminId);
    check($task['ok'] && $task['email']['sent'] === false, 'Create assigned task and accurately report unavailable SMTP');
    $taskId = (int) $task['id'];

    $updated = $service->updateTaskAsAdmin($taskId, [
        'title' => 'Updated smoke task',
        'assigned_employee_id' => $employeeId,
        'start_date' => date('Y-m-d\TH:i'),
        'due_date' => date('Y-m-d\TH:i', time() + 7200),
        'priority' => 'Urgent',
        'status' => 'Pending',
        'progress' => 0,
        'remarks' => 'Admin update',
    ]);
    check($updated['ok'], 'Update task details as Admin');

    $wrongOwner = $service->updateTaskAsEmployee($taskId, $otherEmployeeId, [
        'status' => 'In Progress',
        'progress' => 20,
        'remarks' => 'Should not be accepted',
    ]);
    check(!$wrongOwner['ok'], 'Reject task progress update from a non-assigned employee');
    check(!$service->updateTaskAsEmployee($taskId, $employeeId, [
        'status' => 'Invalid',
        'progress' => 20,
    ])['ok'], 'Reject invalid task status');

    $_SESSION['user_id'] = $employeeId;
    $_SESSION['role'] = 'employee';
    check(TaskmaticService::signIn('smokeemployee' . $suffix, 'incorrect') === null, 'Reject invalid Employee password');
    check(TaskmaticService::signIn('smokeemployee' . $suffix, $employee['temporary_password']) !== null, 'Employee username/password authentication');
    $progress = $service->updateTaskAsEmployee($taskId, $employeeId, [
        'status' => 'In Progress',
        'progress' => 40,
        'remarks' => 'Work underway',
    ]);
    check($progress['ok'], 'Update assigned task progress and remarks');
    $taskState = $db->prepare('SELECT status, progress, remarks FROM tasks WHERE id = :id');
    $taskState->execute([':id' => $taskId]);
    $savedTask = $taskState->fetch();
    check($savedTask['status'] === 'In Progress' && (int) $savedTask['progress'] === 40 && $savedTask['remarks'] === 'Work underway', 'Persist task state consistently');

    check($service->clockIn($employeeId)['ok'], 'Employee check-in');
    check(!$service->clockIn($employeeId)['ok'], 'Prevent duplicate daily check-in');
    $attendanceQuery = $db->prepare('SELECT id FROM attendance WHERE employee_id = :id AND attendance_date = :date');
    $attendanceQuery->execute([':id' => $employeeId, ':date' => date('Y-m-d')]);
    $attendanceId = (int) $attendanceQuery->fetchColumn();
    check(!$service->clockOut($attendanceId, $otherEmployeeId)['ok'], 'Reject check-out by a different employee');
    check($service->clockOut($attendanceId, $employeeId)['ok'], 'Employee check-out with working-time calculation');
    check(!$service->clockOut($attendanceId, $employeeId)['ok'], 'Reject duplicate check-out');
    check(!$service->clockIn($employeeId)['ok'], 'Prevent a second check-in after checking out');

    $activityCount = $db->prepare('SELECT COUNT(*) FROM task_activity_logs WHERE task_id = :id');
    $activityCount->execute([':id' => $taskId]);
    check((int) $activityCount->fetchColumn() >= 3, 'Record task creation and subsequent activity history');
    $notificationCount = $db->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :id');
    $notificationCount->execute([':id' => $employeeId]);
    check((int) $notificationCount->fetchColumn() >= 1, 'Create in-app assignment notification');

    $_SESSION['user_id'] = $adminId;
    $_SESSION['role'] = 'admin';
    check($service->deleteTask($taskId)['ok'], 'Delete task');
    check($service->deleteEmployee($otherEmployeeId)['ok'], 'Delete employee');
    $otherEmployeeId = 0;
    check($service->deleteEmployee($employeeId)['ok'], 'Delete employee and related attendance');
    $employeeId = 0;
    echo "Integration smoke tests completed successfully.\n";
} finally {
    if ($adminId > 0) {
        $db->prepare('DELETE FROM tasks WHERE created_by_admin_id = :id')->execute([':id' => $adminId]);
    }
    if ($employeeId > 0) {
        $db->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $employeeId]);
    }
    if ($otherEmployeeId > 0) {
        $db->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $otherEmployeeId]);
    }
    if ($adminId > 0) {
        $db->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $adminId]);
    }
    ob_end_flush();
}
