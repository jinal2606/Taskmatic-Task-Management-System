<?php
declare(strict_types=1);

/**
 * Taskmatic - Idempotent CLI Demo Data Seeder
 *
 * Usage:
 *   C:\xampp\php\php.exe database\seed_demo.php
 *   C:\xampp\php\php.exe database\seed_demo.php --reset-demo-passwords
 *
 * Safety guarantees:
 * - CLI-only (HTTP access returns 403).
 * - Preserves all existing Admin accounts and passwords.
 * - Stores ONLY password_hash() values in MySQL with must_change_password = 1.
 * - Never sends real emails (demo addresses use RFC 2606 .example domain).
 * - Exports generated credentials to protected storage/demo_employee_credentials.csv
 *   (blocked from public web access by .htaccess; downloadable only by Admin).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the command line.');
}

require_once __DIR__ . '/../includes/bootstrap.php';

$resetPasswords = in_array('--reset-demo-passwords', $argv ?? [], true);

function seed_csv_safe(string $value): string
{
    if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $value;
    }
    return $value;
}

$pdo = db();

// 1. Find existing Admin account (NEVER modify or delete it)
$admin = $pdo->query(
    "SELECT u.id, u.full_name, u.username, u.email
     FROM users u
     JOIN admins a ON a.user_id = u.id
     ORDER BY u.id ASC
     LIMIT 1"
)->fetch();

if (!$admin) {
    fwrite(STDERR, "ERROR: No Admin account found in database '" . DB_NAME . "'.\n");
    fwrite(STDERR, "Please create your initial Admin account via setup_admin.php first, then re-run this script.\n");
    exit(1);
}

$adminId = (int) $admin['id'];
echo "=========================================================\n";
echo "  TASKMATIC DEMO DATA SEEDER\n";
echo "=========================================================\n";
echo "Database : " . DB_NAME . "\n";
echo "Admin    : {$admin['full_name']} (@{$admin['username']} / {$admin['email']}) [ID #{$adminId}]\n";
echo "           (Existing Admin account and password preserved.)\n\n";

// 2. Define 8 demo employees across diverse departments
$demoEmployees = [
    [
        'full_name' => 'Aarav Mehta',
        'username' => 'aarav.mehta',
        'email' => 'aarav.mehta@taskmatic-demo.example',
        'phone' => '+91-98201-10001',
        'department' => 'IT',
        'designation' => 'Senior Systems Administrator',
    ],
    [
        'full_name' => 'Priya Nair',
        'username' => 'priya.nair',
        'email' => 'priya.nair@taskmatic-demo.example',
        'phone' => '+91-98201-10002',
        'department' => 'HR',
        'designation' => 'HR Specialist',
    ],
    [
        'full_name' => 'Rohan Kulkarni',
        'username' => 'rohan.kulkarni',
        'email' => 'rohan.kulkarni@taskmatic-demo.example',
        'phone' => '+91-98201-10003',
        'department' => 'Marketing',
        'designation' => 'Digital Marketing Lead',
    ],
    [
        'full_name' => 'Ananya Iyer',
        'username' => 'ananya.iyer',
        'email' => 'ananya.iyer@taskmatic-demo.example',
        'phone' => '+91-98201-10004',
        'department' => 'Finance',
        'designation' => 'Financial Analyst',
    ],
    [
        'full_name' => 'Vikram Desai',
        'username' => 'vikram.desai',
        'email' => 'vikram.desai@taskmatic-demo.example',
        'phone' => '+91-98201-10005',
        'department' => 'Development',
        'designation' => 'Full-Stack Developer',
    ],
    [
        'full_name' => 'Sneha Joshi',
        'username' => 'sneha.joshi',
        'email' => 'sneha.joshi@taskmatic-demo.example',
        'phone' => '+91-98201-10006',
        'department' => 'Quality Assurance',
        'designation' => 'QA Engineer',
    ],
    [
        'full_name' => 'Kabir Sharma',
        'username' => 'kabir.sharma',
        'email' => 'kabir.sharma@taskmatic-demo.example',
        'phone' => '+91-98201-10007',
        'department' => 'Design',
        'designation' => 'UI/UX Designer',
    ],
    [
        'full_name' => 'Meera Verma',
        'username' => 'meera.verma',
        'email' => 'meera.verma@taskmatic-demo.example',
        'phone' => '+91-98201-10008',
        'department' => 'Operations',
        'designation' => 'Operations Coordinator',
    ],
];

$employeeIds = [];
$generatedCredentials = [];
$employeesCreated = 0;
$employeesSkipped = 0;

$findUser = $pdo->prepare('SELECT id, role, must_change_password FROM users WHERE username = :username OR email = :email LIMIT 1');
$insertUser = $pdo->prepare(
    "INSERT INTO users (role, full_name, username, email, password_hash, must_change_password)
     VALUES ('employee', :name, :username, :email, :hash, 1)"
);
$insertEmp = $pdo->prepare(
    'INSERT INTO employees (user_id, phone, department, designation)
     VALUES (:id, :phone, :department, :designation)'
);
$updatePass = $pdo->prepare(
    "UPDATE users SET password_hash = :hash, must_change_password = 1 WHERE id = :id AND role = 'employee'"
);

foreach ($demoEmployees as $emp) {
    $findUser->execute([':username' => $emp['username'], ':email' => $emp['email']]);
    $existing = $findUser->fetch();

    if ($existing) {
        if ($existing['role'] !== 'employee') {
            fwrite(STDERR, "WARNING: Skipping '{$emp['username']}' — exists with non-employee role.\n");
            continue;
        }
        $userId = (int) $existing['id'];
        $employeeIds[$emp['username']] = $userId;

        if ($resetPasswords) {
            $tempPassword = TaskmaticService::generateTemporaryPassword(14);
            $updatePass->execute([
                ':hash' => password_hash($tempPassword, PASSWORD_DEFAULT),
                ':id' => $userId,
            ]);
            $generatedCredentials[] = [
                'full_name' => $emp['full_name'],
                'username' => $emp['username'],
                'email' => $emp['email'],
                'phone' => $emp['phone'],
                'department' => $emp['department'],
                'designation' => $emp['designation'],
                'temporary_password' => $tempPassword,
                'created_at' => date('Y-m-d H:i:s'),
            ];
            echo "  [RESET] Employee @{$emp['username']} password regenerated (must_change_password=1)\n";
        } else {
            $employeesSkipped++;
        }
        continue;
    }

    $tempPassword = TaskmaticService::generateTemporaryPassword(14);
    $pdo->beginTransaction();
    try {
        $insertUser->execute([
            ':name' => $emp['full_name'],
            ':username' => $emp['username'],
            ':email' => $emp['email'],
            ':hash' => password_hash($tempPassword, PASSWORD_DEFAULT),
        ]);
        $userId = (int) $pdo->lastInsertId();
        $insertEmp->execute([
            ':id' => $userId,
            ':phone' => $emp['phone'],
            ':department' => $emp['department'],
            ':designation' => $emp['designation'],
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $employeeIds[$emp['username']] = $userId;
    $employeesCreated++;
    $generatedCredentials[] = [
        'full_name' => $emp['full_name'],
        'username' => $emp['username'],
        'email' => $emp['email'],
        'phone' => $emp['phone'],
        'department' => $emp['department'],
        'designation' => $emp['designation'],
        'temporary_password' => $tempPassword,
        'created_at' => date('Y-m-d H:i:s'),
    ];
}

// Write protected credentials CSV only when new/reset credentials were generated
$csvDir = TASKMATIC_ROOT . DIRECTORY_SEPARATOR . 'storage';
$csvPath = $csvDir . DIRECTORY_SEPARATOR . 'demo_employee_credentials.csv';
if ($generatedCredentials) {
    if (!is_dir($csvDir)) {
        mkdir($csvDir, 0750, true);
    }
    $fp = fopen($csvPath, 'wb');
    if ($fp === false) {
        throw new RuntimeException('Could not write CSV file: ' . $csvPath);
    }
    fwrite($fp, "\xEF\xBB\xBF");
    fputcsv($fp, ['Full Name', 'Username', 'Email', 'Phone', 'Department', 'Designation', 'Temporary Password', 'Must Change Password', 'Created At']);
    foreach ($generatedCredentials as $row) {
        fputcsv($fp, [
            seed_csv_safe($row['full_name']),
            seed_csv_safe($row['username']),
            seed_csv_safe($row['email']),
            seed_csv_safe($row['phone']),
            seed_csv_safe($row['department']),
            seed_csv_safe($row['designation']),
            seed_csv_safe($row['temporary_password']),
            'Yes',
            seed_csv_safe($row['created_at']),
        ]);
    }
    fclose($fp);
    @chmod($csvPath, 0600);
}

// 3. Seed 16 realistic tasks distributed across all 8 employees
$now = new DateTimeImmutable('now');
$dt = static function (int $dayOffset, string $time = '09:00:00') use ($now): string {
    return $now->modify(($dayOffset >= 0 ? '+' : '') . $dayOffset . ' days')->format('Y-m-d') . ' ' . $time;
};

$demoTasks = [
    [
        'employee' => 'aarav.mehta',
        'title' => 'Configure automated MySQL daily backups',
        'description' => 'Set up scheduled compressed backups for taskmatic_rebuilt with 14-day retention and verify a restore test.',
        'start_date' => $dt(-6, '09:30:00'),
        'due_date' => $dt(-1, '18:00:00'),
        'priority' => 'High',
        'status' => 'Completed',
        'progress' => 100,
        'remarks' => 'Backup script scheduled and restore verified successfully on staging schema.',
        'completed_at' => $dt(-1, '16:20:00'),
        'created_at' => $dt(-6, '09:15:00'),
        'updated_by_admin' => true,
    ],
    [
        'employee' => 'aarav.mehta',
        'title' => 'Audit Apache TLS and security headers',
        'description' => 'Review XAMPP Apache configuration for HSTS, X-Frame-Options, directory listing protection, and .env blocking.',
        'start_date' => $dt(-2, '10:00:00'),
        'due_date' => $dt(2, '17:00:00'),
        'priority' => 'Urgent',
        'status' => 'In Progress',
        'progress' => 60,
        'remarks' => '.htaccess rules verified; finalizing Content-Security-Policy header recommendations.',
        'completed_at' => null,
        'created_at' => $dt(-2, '09:45:00'),
        'updated_by_admin' => false,
    ],
    [
        'employee' => 'priya.nair',
        'title' => 'Finalize Q1 employee onboarding checklist',
        'description' => 'Update first-day IT provisioning, policy acknowledgements, and mentor assignment steps for new hires.',
        'start_date' => $dt(-5, '10:00:00'),
        'due_date' => $dt(-2, '17:00:00'),
        'priority' => 'Medium',
        'status' => 'Completed',
        'progress' => 100,
        'remarks' => 'Approved by HR Director and uploaded to the internal knowledge base.',
        'completed_at' => $dt(-2, '15:10:00'),
        'created_at' => $dt(-5, '09:50:00'),
        'updated_by_admin' => false,
    ],
    [
        'employee' => 'priya.nair',
        'title' => 'Schedule annual performance review cycle',
        'description' => 'Coordinate review windows with department heads and prepare self-evaluation templates.',
        'start_date' => $dt(0, '10:00:00'),
        'due_date' => $dt(5, '18:00:00'),
        'priority' => 'Low',
        'status' => 'Pending',
        'progress' => 0,
        'remarks' => null,
        'completed_at' => null,
        'created_at' => $dt(-1, '11:00:00'),
        'updated_by_admin' => false,
    ],
    [
        'employee' => 'rohan.kulkarni',
        'title' => 'Launch product demo email campaign',
        'description' => 'Prepare segmented copy, subject-line A/B variants, and tracking UTM parameters for upcoming Taskmatic launch.',
        'start_date' => $dt(-3, '09:30:00'),
        'due_date' => $dt(1, '17:00:00'),
        'priority' => 'High',
        'status' => 'In Progress',
        'progress' => 75,
        'remarks' => 'Copy approved and UTM tags configured; awaiting final hero banner asset.',
        'completed_at' => null,
        'created_at' => $dt(-3, '09:00:00'),
        'updated_by_admin' => true,
    ],
    [
        'employee' => 'rohan.kulkarni',
        'title' => 'Compile competitor feature comparison brief',
        'description' => 'Summarize pricing, mobile experience, and reporting features across four leading task management tools.',
        'start_date' => $dt(1, '10:00:00'),
        'due_date' => $dt(7, '18:00:00'),
        'priority' => 'Low',
        'status' => 'Pending',
        'progress' => 0,
        'remarks' => null,
        'completed_at' => null,
        'created_at' => $dt(-1, '14:30:00'),
        'updated_by_admin' => false,
    ],
    [
        'employee' => 'ananya.iyer',
        'title' => 'Reconcile monthly cloud infrastructure invoices',
        'description' => 'Match hosting, email gateway, and storage invoices against approved departmental budgets.',
        'start_date' => $dt(-6, '09:00:00'),
        'due_date' => $dt(-1, '17:00:00'),
        'priority' => 'High',
        'status' => 'Completed',
        'progress' => 100,
        'remarks' => 'All line items reconciled with zero variance; signed off by Finance Controller.',
        'completed_at' => $dt(-1, '14:40:00'),
        'created_at' => $dt(-6, '08:50:00'),
        'updated_by_admin' => false,
    ],
    [
        'employee' => 'ananya.iyer',
        'title' => 'Prepare Q1 departmental budget forecast',
        'description' => 'Project hiring, software license renewals, and marketing campaign spend for the upcoming quarter.',
        'start_date' => $dt(-2, '09:30:00'),
        'due_date' => $dt(4, '18:00:00'),
        'priority' => 'Medium',
        'status' => 'In Progress',
        'progress' => 45,
        'remarks' => 'IT and Operations inputs collected; awaiting updated Marketing projections.',
        'completed_at' => null,
        'created_at' => $dt(-2, '09:15:00'),
        'updated_by_admin' => false,
    ],
    [
        'employee' => 'vikram.desai',
        'title' => 'Implement date-range filters in Admin reports',
        'description' => 'Support custom from/to filtering alongside quick month selection for task and attendance reports.',
        'start_date' => $dt(-4, '10:00:00'),
        'due_date' => $dt(-1, '19:00:00'),
        'priority' => 'High',
        'status' => 'Completed',
        'progress' => 100,
        'remarks' => 'Added completed tasks, pending tasks, and date-range filtering with print support.',
        'completed_at' => $dt(-1, '17:30:00'),
        'created_at' => $dt(-4, '09:40:00'),
        'updated_by_admin' => true,
    ],
    [
        'employee' => 'vikram.desai',
        'title' => 'Optimize SQL indexes for task dashboard queries',
        'description' => 'Review EXPLAIN plans on tasks, attendance, and notifications queries under high row counts.',
        'start_date' => $dt(-1, '10:00:00'),
        'due_date' => $dt(3, '18:00:00'),
        'priority' => 'Urgent',
        'status' => 'In Progress',
        'progress' => 35,
        'remarks' => 'Benchmarked dashboard queries; drafting composite index proposal for updated_at.',
        'completed_at' => null,
        'created_at' => $dt(-1, '09:45:00'),
        'updated_by_admin' => false,
    ],
    [
        'employee' => 'sneha.joshi',
        'title' => 'Execute regression test suite for RBAC rules',
        'description' => 'Verify employees cannot access Admin pages or other employees’ tasks, attendance, or profiles.',
        'start_date' => $dt(-5, '09:30:00'),
        'due_date' => $dt(-2, '18:00:00'),
        'priority' => 'Urgent',
        'status' => 'Completed',
        'progress' => 100,
        'remarks' => 'All role boundary and direct URL access checks passed without bypass.',
        'completed_at' => $dt(-2, '16:50:00'),
        'created_at' => $dt(-5, '09:15:00'),
        'updated_by_admin' => false,
    ],
    [
        'employee' => 'sneha.joshi',
        'title' => 'Verify mobile responsiveness of Employee portal',
        'description' => 'Test sidebar drawer, task progress slider, attendance buttons, and tables at 360px and 768px viewports.',
        'start_date' => $dt(0, '09:30:00'),
        'due_date' => $dt(2, '17:00:00'),
        'priority' => 'Medium',
        'status' => 'Pending',
        'progress' => 0,
        'remarks' => null,
        'completed_at' => null,
        'created_at' => $dt(-1, '16:00:00'),
        'updated_by_admin' => false,
    ],
    [
        'employee' => 'kabir.sharma',
        'title' => 'Design empty-state illustrations for dashboards',
        'description' => 'Create lightweight SVG illustrations for empty task lists, notifications, and report results.',
        'start_date' => $dt(-2, '10:30:00'),
        'due_date' => $dt(3, '17:00:00'),
        'priority' => 'Medium',
        'status' => 'In Progress',
        'progress' => 55,
        'remarks' => 'Completed drafts for tasks and notifications; refining color contrast for print mode.',
        'completed_at' => null,
        'created_at' => $dt(-2, '10:15:00'),
        'updated_by_admin' => false,
    ],
    [
        'employee' => 'kabir.sharma',
        'title' => 'Refresh printable report stylesheet',
        'description' => 'Improve typography spacing, header alignment, and page-break rules for PDF/print exports.',
        'start_date' => $dt(1, '09:30:00'),
        'due_date' => $dt(6, '18:00:00'),
        'priority' => 'Low',
        'status' => 'Pending',
        'progress' => 0,
        'remarks' => null,
        'completed_at' => null,
        'created_at' => $dt(0, '09:30:00'),
        'updated_by_admin' => false,
    ],
    [
        'employee' => 'meera.verma',
        'title' => 'Standardize weekly team standup agenda',
        'description' => 'Define a 20-minute template covering blockers, overdue tasks, attendance anomalies, and next-week goals.',
        'start_date' => $dt(-3, '09:00:00'),
        'due_date' => $dt(1, '16:00:00'),
        'priority' => 'Medium',
        'status' => 'In Progress',
        'progress' => 80,
        'remarks' => 'Shared draft agenda with department leads and incorporated feedback.',
        'completed_at' => null,
        'created_at' => $dt(-3, '08:45:00'),
        'updated_by_admin' => true,
    ],
    [
        'employee' => 'meera.verma',
        'title' => 'Review vendor SLA renewal documents',
        'description' => 'Check uptime guarantees, support response windows, and renewal pricing deadlines for Q2 vendors.',
        'start_date' => $dt(0, '11:00:00'),
        'due_date' => $dt(4, '17:00:00'),
        'priority' => 'High',
        'status' => 'Pending',
        'progress' => 0,
        'remarks' => null,
        'completed_at' => null,
        'created_at' => $dt(-1, '15:20:00'),
        'updated_by_admin' => false,
    ],
];

$findTask = $pdo->prepare('SELECT id FROM tasks WHERE title = :title AND assigned_employee_id = :employee_id LIMIT 1');
$insertTask = $pdo->prepare(
    "INSERT INTO tasks
        (title, description, assigned_employee_id, created_by_admin_id, start_date, due_date, priority, status, progress, remarks, completed_at, created_at, updated_at)
     VALUES
        (:title, :description, :employee_id, :admin_id, :start_date, :due_date, :priority, :status, :progress, :remarks, :completed_at, :created_at, :updated_at)"
);
$countActivity = $pdo->prepare('SELECT COUNT(*) FROM task_activity_logs WHERE task_id = :task_id');
$insertActivity = $pdo->prepare(
    'INSERT INTO task_activity_logs (task_id, actor_user_id, action, old_status, new_status, progress, remarks, created_at)
     VALUES (:task_id, :actor_id, :action, :old_status, :new_status, :progress, :remarks, :created_at)'
);
$insertNotif = $pdo->prepare(
    'INSERT IGNORE INTO notifications (user_id, task_id, title, message, type, is_read, dedupe_key, created_at)
     VALUES (:user_id, :task_id, :title, :message, :type, :is_read, :dedupe_key, :created_at)'
);

$tasksCreated = 0;
$tasksSkipped = 0;
$activitiesCreated = 0;
$notificationsCreated = 0;

foreach ($demoTasks as $task) {
    $empId = $employeeIds[$task['employee']] ?? 0;
    if ($empId < 1) {
        continue;
    }

    $findTask->execute([':title' => $task['title'], ':employee_id' => $empId]);
    $existingTaskId = $findTask->fetchColumn();

    if ($existingTaskId) {
        $taskId = (int) $existingTaskId;
        $tasksSkipped++;
    } else {
        $updatedAt = $task['completed_at'] ?? ($task['status'] === 'In Progress' ? $dt(0, '10:30:00') : $task['created_at']);
        $insertTask->execute([
            ':title' => $task['title'],
            ':description' => $task['description'],
            ':employee_id' => $empId,
            ':admin_id' => $adminId,
            ':start_date' => $task['start_date'],
            ':due_date' => $task['due_date'],
            ':priority' => $task['priority'],
            ':status' => $task['status'],
            ':progress' => $task['progress'],
            ':remarks' => $task['remarks'],
            ':completed_at' => $task['completed_at'],
            ':created_at' => $task['created_at'],
            ':updated_at' => $updatedAt,
        ]);
        $taskId = (int) $pdo->lastInsertId();
        $tasksCreated++;
    }

    // Seed Activity Logs if none exist for this task yet
    $countActivity->execute([':task_id' => $taskId]);
    if ((int) $countActivity->fetchColumn() === 0) {
        $createdAt = new DateTimeImmutable($task['created_at']);

        // 1. Task Created & Assigned
        $insertActivity->execute([
            ':task_id' => $taskId,
            ':actor_id' => $adminId,
            ':action' => 'Task created',
            ':old_status' => null,
            ':new_status' => 'Pending',
            ':progress' => 0,
            ':remarks' => 'Task created by Admin.',
            ':created_at' => $createdAt->format('Y-m-d H:i:s'),
        ]);
        $activitiesCreated++;

        $insertActivity->execute([
            ':task_id' => $taskId,
            ':actor_id' => $adminId,
            ':action' => 'Task assigned',
            ':old_status' => 'Pending',
            ':new_status' => 'Pending',
            ':progress' => 0,
            ':remarks' => 'Assigned to ' . $task['employee'] . ' with ' . $task['priority'] . ' priority.',
            ':created_at' => $createdAt->modify('+2 minutes')->format('Y-m-d H:i:s'),
        ]);
        $activitiesCreated++;

        if (!empty($task['updated_by_admin'])) {
            $insertActivity->execute([
                ':task_id' => $taskId,
                ':actor_id' => $adminId,
                ':action' => 'Task details updated by Admin',
                ':old_status' => 'Pending',
                ':new_status' => 'Pending',
                ':progress' => 0,
                ':remarks' => 'Confirmed scope, milestones, and target deadline.',
                ':created_at' => $createdAt->modify('+2 hours')->format('Y-m-d H:i:s'),
            ]);
            $activitiesCreated++;
        }

        if ($task['status'] === 'In Progress') {
            $insertActivity->execute([
                ':task_id' => $taskId,
                ':actor_id' => $empId,
                ':action' => 'Status changed',
                ':old_status' => 'Pending',
                ':new_status' => 'In Progress',
                ':progress' => 15,
                ':remarks' => 'Work started on this task.',
                ':created_at' => $createdAt->modify('+5 hours')->format('Y-m-d H:i:s'),
            ]);
            $activitiesCreated++;

            $insertActivity->execute([
                ':task_id' => $taskId,
                ':actor_id' => $empId,
                ':action' => 'Progress updated',
                ':old_status' => 'In Progress',
                ':new_status' => 'In Progress',
                ':progress' => $task['progress'],
                ':remarks' => $task['remarks'],
                ':created_at' => $dt(0, '10:30:00'),
            ]);
            $activitiesCreated++;
        } elseif ($task['status'] === 'Completed') {
            $completedAt = new DateTimeImmutable((string) $task['completed_at']);
            $insertActivity->execute([
                ':task_id' => $taskId,
                ':actor_id' => $empId,
                ':action' => 'Status changed',
                ':old_status' => 'Pending',
                ':new_status' => 'In Progress',
                ':progress' => 40,
                ':remarks' => 'Initial draft and setup underway.',
                ':created_at' => $createdAt->modify('+1 day')->format('Y-m-d H:i:s'),
            ]);
            $activitiesCreated++;

            $insertActivity->execute([
                ':task_id' => $taskId,
                ':actor_id' => $empId,
                ':action' => 'Progress updated',
                ':old_status' => 'In Progress',
                ':new_status' => 'In Progress',
                ':progress' => 80,
                ':remarks' => 'Core work finished; performing final checks.',
                ':created_at' => $completedAt->modify('-4 hours')->format('Y-m-d H:i:s'),
            ]);
            $activitiesCreated++;

            $insertActivity->execute([
                ':task_id' => $taskId,
                ':actor_id' => $empId,
                ':action' => 'Task completed',
                ':old_status' => 'In Progress',
                ':new_status' => 'Completed',
                ':progress' => 100,
                ':remarks' => $task['remarks'],
                ':created_at' => $completedAt->format('Y-m-d H:i:s'),
            ]);
            $activitiesCreated++;
        }
    }

    // Seed Notifications (dedupe_key prevents duplicates on re-run)
    $insertNotif->execute([
        ':user_id' => $empId,
        ':task_id' => $taskId,
        ':title' => 'New task assigned',
        ':message' => 'A new ' . $task['priority'] . ' priority task has been assigned to you: ' . $task['title'],
        ':type' => 'task_assigned',
        ':is_read' => $task['status'] === 'Completed' ? 1 : 0,
        ':dedupe_key' => 'seed:task_assigned:' . $taskId,
        ':created_at' => $task['created_at'],
    ]);
    $notificationsCreated += $insertNotif->rowCount();

    if (!empty($task['updated_by_admin'])) {
        $insertNotif->execute([
            ':user_id' => $empId,
            ':task_id' => $taskId,
            ':title' => 'Task updated',
            ':message' => 'Admin updated the scope or deadline for: ' . $task['title'],
            ':type' => 'task_updated',
            ':is_read' => $task['status'] === 'Completed' ? 1 : 0,
            ':dedupe_key' => 'seed:task_updated:' . $taskId,
            ':created_at' => (new DateTimeImmutable($task['created_at']))->modify('+2 hours')->format('Y-m-d H:i:s'),
        ]);
        $notificationsCreated += $insertNotif->rowCount();
    }

    if ($task['status'] === 'In Progress') {
        $insertNotif->execute([
            ':user_id' => $adminId,
            ':task_id' => $taskId,
            ':title' => 'Task progress updated',
            ':message' => '"' . $task['title'] . '" is now In Progress (' . $task['progress'] . '%).',
            ':type' => 'task_progress',
            ':is_read' => 0,
            ':dedupe_key' => 'seed:task_progress:' . $taskId,
            ':created_at' => $dt(0, '10:30:00'),
        ]);
        $notificationsCreated += $insertNotif->rowCount();
    } elseif ($task['status'] === 'Completed') {
        $insertNotif->execute([
            ':user_id' => $adminId,
            ':task_id' => $taskId,
            ':title' => 'Task completed',
            ':message' => 'Task completed (100%): ' . $task['title'],
            ':type' => 'task_progress',
            ':is_read' => 0,
            ':dedupe_key' => 'seed:task_completed:' . $taskId,
            ':created_at' => $task['completed_at'],
        ]);
        $notificationsCreated += $insertNotif->rowCount();
    }

    if ($task['status'] !== 'Completed' && strtotime($task['due_date']) <= time() + 172800) {
        $insertNotif->execute([
            ':user_id' => $empId,
            ':task_id' => $taskId,
            ':title' => 'Upcoming task deadline',
            ':message' => 'Reminder: "' . $task['title'] . '" is due ' . date('M j, Y g:i a', strtotime($task['due_date'])) . '.',
            ':type' => 'deadline_reminder',
            ':is_read' => 0,
            ':dedupe_key' => 'seed:deadline:' . $taskId,
            ':created_at' => $dt(0, '08:30:00'),
        ]);
        $notificationsCreated += $insertNotif->rowCount();
    }
}

// System notifications
$insertNotif->execute([
    ':user_id' => $adminId,
    ':task_id' => null,
    ':title' => 'Demo workspace initialized',
    ':message' => 'Sample employees, tasks, 7-day attendance, and activity logs are ready in taskmatic_rebuilt. Review generated employee credentials under Employees.',
    ':type' => 'system',
    ':is_read' => 0,
    ':dedupe_key' => 'seed:system:admin:' . $adminId,
    ':created_at' => $now->format('Y-m-d H:i:s'),
]);
$notificationsCreated += $insertNotif->rowCount();

foreach ($employeeIds as $uname => $empId) {
    $insertNotif->execute([
        ':user_id' => $empId,
        ':task_id' => null,
        ':title' => 'Welcome to Taskmatic',
        ':message' => 'For account security, you must change your temporary password on your first sign-in.',
        ':type' => 'system',
        ':is_read' => 0,
        ':dedupe_key' => 'seed:system:welcome:' . $empId,
        ':created_at' => $dt(-6, '08:45:00'),
    ]);
    $notificationsCreated += $insertNotif->rowCount();
}

// 4. Seed last 7 days of attendance records (duplicate-safe via unique key)
$insertAttendance = $pdo->prepare(
    'INSERT IGNORE INTO attendance (employee_id, attendance_date, check_in_at, check_out_at, working_seconds, status, note)
     VALUES (:employee_id, :attendance_date, :check_in_at, :check_out_at, :working_seconds, :status, :note)'
);

$attendanceCreated = 0;
$attendanceSkipped = 0;
$orderedUsernames = array_keys($employeeIds);

foreach ($orderedUsernames as $idx => $uname) {
    $empId = $employeeIds[$uname];
    for ($d = 6; $d >= 0; $d--) {
        $dayDate = $now->modify("-{$d} days")->format('Y-m-d');
        $pattern = ($idx + $d) % 7;

        if ($d === 0 && ($idx === 1 || $idx === 4)) {
            // Leave two shifts active today so live "Checked in" UI is demonstrated
            $checkInStr = $dayDate . ' 09:' . sprintf('%02d', 5 + ($idx * 4)) . ':00';
            $checkOutStr = null;
            $workingSeconds = 0;
            $status = 'Present';
            $note = 'Active shift in progress.';
        } elseif ($pattern === 5) {
            // Late arrival
            $checkInStr = $dayDate . ' 10:' . sprintf('%02d', 10 + ($idx * 3)) . ':00';
            $checkOutStr = $dayDate . ' 18:' . sprintf('%02d', 20 + ($idx * 2)) . ':00';
            $workingSeconds = strtotime($checkOutStr) - strtotime($checkInStr);
            $status = 'Late';
            $note = 'Traffic delay reported.';
        } elseif ($pattern === 6) {
            // Half Day
            $checkInStr = $dayDate . ' 09:15:00';
            $checkOutStr = $dayDate . ' 13:30:00';
            $workingSeconds = strtotime($checkOutStr) - strtotime($checkInStr);
            $status = 'Half Day';
            $note = 'Approved half-day leave.';
        } else {
            // Present (full shift)
            $inMin = ($idx * 5 + $d * 3) % 25;
            $outMin = ($idx * 4 + $d * 7) % 45;
            $checkInStr = $dayDate . ' 09:' . sprintf('%02d', $inMin) . ':00';
            $checkOutStr = $dayDate . ' 18:' . sprintf('%02d', $outMin) . ':00';
            $workingSeconds = strtotime($checkOutStr) - strtotime($checkInStr);
            $status = 'Present';
            $note = null;
        }

        $insertAttendance->execute([
            ':employee_id' => $empId,
            ':attendance_date' => $dayDate,
            ':check_in_at' => $checkInStr,
            ':check_out_at' => $checkOutStr,
            ':working_seconds' => $workingSeconds,
            ':status' => $status,
            ':note' => $note,
        ]);
        if ($insertAttendance->rowCount() === 1) {
            $attendanceCreated++;
        } else {
            $attendanceSkipped++;
        }
    }
}

echo "\nSEED SUMMARY\n";
echo "---------------------------------------------------------\n";
echo "Employees created      : {$employeesCreated} (skipped existing: {$employeesSkipped})\n";
echo "Tasks created          : {$tasksCreated} (skipped existing: {$tasksSkipped})\n";
echo "Attendance created     : {$attendanceCreated} (skipped duplicate: {$attendanceSkipped})\n";
echo "Notifications created  : {$notificationsCreated}\n";
echo "Activity logs created  : {$activitiesCreated}\n";

if ($generatedCredentials) {
    echo "\nGENERATED EMPLOYEE TEMPORARY CREDENTIALS (must_change_password = 1)\n";
    echo "---------------------------------------------------------\n";
    printf("%-18s %-17s %-38s %-16s\n", 'Name', 'Username', 'Email', 'Temp Password');
    echo str_repeat('-', 92) . "\n";
    foreach ($generatedCredentials as $cred) {
        printf("%-18s %-17s %-38s %-16s\n", $cred['full_name'], $cred['username'], $cred['email'], $cred['temporary_password']);
    }
    echo str_repeat('-', 92) . "\n";
    echo "Protected CSV saved to : {$csvPath}\n";
    echo "Admin download URL     : /taskmatic_new1/admin/download-credentials.php?source=demo\n";
    echo "                         (Also visible in Admin -> Employees)\n";
} else {
    echo "\nNo new employee passwords were generated (all demo employees already existed).\n";
    if (is_file($csvPath)) {
        echo "Existing CSV location  : {$csvPath}\n";
    }
    echo "Tip: Pass --reset-demo-passwords only if you intentionally want new starter passwords.\n";
}
echo "\nDone. Only password hashes were stored in MySQL.\n";
