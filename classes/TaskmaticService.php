<?php
declare(strict_types=1);

final class TaskmaticService
{
    private PDO $db;
    private TaskmaticMailer $mailer;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->mailer = new TaskmaticMailer();
    }

    public static function signIn(string $identifier, string $password): ?array
    {
        $stmt = db()->prepare(
            'SELECT id, role, full_name, password_hash, must_change_password
             FROM users WHERE username = :username OR email = :email LIMIT 1'
        );
        $stmt->execute([':username' => trim($identifier), ':email' => trim($identifier)]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            return null;
        }
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $update = db()->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
            $update->execute([
                ':hash' => password_hash($password, PASSWORD_DEFAULT),
                ':id' => (int) $user['id'],
            ]);
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['role'] = (string) $user['role'];
        $_SESSION['user_name'] = (string) $user['full_name'];
        $_SESSION['must_change_password'] = (bool) $user['must_change_password'];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        return $user;
    }

    public static function generateTemporaryPassword(int $length = 14): string
    {
        $length = max(12, $length);
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnopqrstuvwxyz';
        $digits = '23456789';
        $symbols = '!@#$%*-_';
        $all = $upper . $lower . $digits . $symbols;

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $symbols[random_int(0, strlen($symbols) - 1)],
        ];
        for ($i = count($chars); $i < $length; $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        // Fisher-Yates shuffle with CSPRNG
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            $tmp = $chars[$i];
            $chars[$i] = $chars[$j];
            $chars[$j] = $tmp;
        }
        return implode('', $chars);
    }

    public function createEmployee(array $input): array
    {
        $data = $this->validateIdentity($input);
        if (isset($data['error'])) {
            return ['ok' => false, 'message' => $data['error']];
        }
        $temporaryPassword = self::generateTemporaryPassword(14);
        try {
            $this->db->beginTransaction();
            $userId = $this->insertUser('employee', $data, $temporaryPassword, true);
            $stmt = $this->db->prepare(
                'INSERT INTO employees (user_id, phone, department, designation)
                 VALUES (:id, :phone, :department, :designation)'
            );
            $stmt->execute([
                ':id' => $userId,
                ':phone' => $data['phone'] !== '' ? $data['phone'] : null,
                ':department' => $data['department'] !== '' ? $data['department'] : null,
                ':designation' => $data['designation'] !== '' ? $data['designation'] : null,
            ]);
            $this->db->commit();
            return [
                'ok' => true,
                'id' => $userId,
                'temporary_password' => $temporaryPassword,
                'employee' => $data,
            ];
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($exception->getCode() === '23000') {
                return ['ok' => false, 'message' => 'That username or email is already in use.'];
            }
            error_log('Taskmatic employee creation failed: ' . $exception->getMessage());
            return ['ok' => false, 'message' => 'Employee could not be created because of a database error.'];
        }
    }

    public function updateEmployee(int $id, array $input): array
    {
        $data = $this->validateIdentity($input);
        if (isset($data['error'])) {
            return ['ok' => false, 'message' => $data['error']];
        }
        try {
            $this->db->beginTransaction();
            $check = $this->db->prepare(
                "SELECT u.id FROM users u JOIN employees e ON e.user_id = u.id
                 WHERE u.id = :id AND u.role = 'employee' FOR UPDATE"
            );
            $check->execute([':id' => $id]);
            if (!$check->fetch()) {
                $this->db->rollBack();
                return ['ok' => false, 'message' => 'Employee was not found.'];
            }
            $stmt = $this->db->prepare(
                'UPDATE users SET full_name = :name, username = :username, email = :email WHERE id = :id'
            );
            $stmt->execute([
                ':name' => $data['full_name'],
                ':username' => $data['username'],
                ':email' => $data['email'],
                ':id' => $id,
            ]);
            $profile = $this->db->prepare(
                'UPDATE employees SET phone = :phone, department = :department, designation = :designation WHERE user_id = :id'
            );
            $profile->execute([
                ':phone' => $data['phone'] !== '' ? $data['phone'] : null,
                ':department' => $data['department'] !== '' ? $data['department'] : null,
                ':designation' => $data['designation'] !== '' ? $data['designation'] : null,
                ':id' => $id,
            ]);
            $this->db->commit();
            return ['ok' => true];
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($exception->getCode() === '23000') {
                return ['ok' => false, 'message' => 'That username or email is already in use.'];
            }
            error_log('Taskmatic employee update failed: ' . $exception->getMessage());
            return ['ok' => false, 'message' => 'Employee could not be updated because of a database error.'];
        }
    }

    public function deleteEmployee(int $id): array
    {
        try {
            $stmt = $this->db->prepare("DELETE FROM users WHERE id = :id AND role = 'employee'");
            $stmt->execute([':id' => $id]);
            return $stmt->rowCount() === 1
                ? ['ok' => true]
                : ['ok' => false, 'message' => 'Employee was not found.'];
        } catch (PDOException $exception) {
            error_log('Taskmatic employee deletion failed: ' . $exception->getMessage());
            return ['ok' => false, 'message' => 'Employee could not be deleted because related data could not be removed.'];
        }
    }

    public function createTask(array $input, int $adminId): array
    {
        $data = $this->validateTask($input);
        if (isset($data['error'])) {
            return ['ok' => false, 'message' => $data['error']];
        }
        if ($data['employee_id'] < 1 || !$this->isEmployee($data['employee_id'])) {
            return ['ok' => false, 'message' => 'Select a valid employee to assign this task to.'];
        }
        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare(
                "INSERT INTO tasks
                    (title, description, assigned_employee_id, created_by_admin_id, start_date, due_date, priority, status, progress)
                 VALUES
                    (:title, :description, :employee_id, :admin_id, :start_date, :due_date, :priority, 'Pending', 0)"
            );
            $stmt->execute([
                ':title' => $data['title'],
                ':description' => $data['description'] !== '' ? $data['description'] : null,
                ':employee_id' => $data['employee_id'],
                ':admin_id' => $adminId,
                ':start_date' => $data['start_date'],
                ':due_date' => $data['due_date'],
                ':priority' => $data['priority'],
            ]);
            $taskId = (int) $this->db->lastInsertId();
            $this->addActivity($taskId, $adminId, 'Task created and assigned', null, 'Pending', 0, 'Task assigned to an employee.');
            $this->addNotification($data['employee_id'], $taskId, 'New task assigned', 'A new task has been assigned to you: ' . $data['title'], 'task_assigned');
            $employee = $this->getEmployee($data['employee_id']);
            $this->db->commit();
            $mail = $this->mailer->sendTaskNotice($employee, $data['title'], 'A new task has been assigned to you.');
            return ['ok' => true, 'id' => $taskId, 'email' => $mail];
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Taskmatic task creation failed: ' . $exception->getMessage());
            return ['ok' => false, 'message' => 'Task could not be created because of a database error.'];
        }
    }

    public function updateTaskAsAdmin(int $taskId, array $input, ?int $actorId = null): array
    {
        $actorId = $actorId ?? (int) ($_SESSION['user_id'] ?? 0);
        if ($actorId < 1) {
            return ['ok' => false, 'message' => 'A valid administrator account is required to update tasks.'];
        }
        $data = $this->validateTask($input);
        if (isset($data['error'])) {
            return ['ok' => false, 'message' => $data['error']];
        }
        $status = (string) ($input['status'] ?? '');
        if (!in_array($status, ['Pending', 'In Progress', 'Completed'], true)) {
            return ['ok' => false, 'message' => 'Choose a valid task status.'];
        }
        $progress = filter_var($input['progress'] ?? 0, FILTER_VALIDATE_INT);
        if ($progress === false || $progress < 0 || $progress > 100) {
            return ['ok' => false, 'message' => 'Progress must be a whole number from 0 to 100.'];
        }
        if ($status === 'Completed') {
            $progress = 100;
        } elseif ($progress === 100) {
            $status = 'Completed';
        } elseif ($status === 'Pending' && $progress > 0) {
            $status = 'In Progress';
        } elseif ($status === 'In Progress' && $progress === 0) {
            $progress = 1;
        }
        if ($data['employee_id'] < 1 || !$this->isEmployee($data['employee_id'])) {
            return ['ok' => false, 'message' => 'Select a valid employee to assign this task to.'];
        }

        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare('SELECT * FROM tasks WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $taskId]);
            $old = $stmt->fetch();
            if (!$old) {
                $this->db->rollBack();
                return ['ok' => false, 'message' => 'Task was not found.'];
            }
            $completedAt = $status === 'Completed'
                ? ($old['completed_at'] ?: date('Y-m-d H:i:s'))
                : null;
            $update = $this->db->prepare(
                'UPDATE tasks SET title = :title, description = :description, assigned_employee_id = :employee_id,
                    start_date = :start_date, due_date = :due_date, priority = :priority, status = :status,
                    progress = :progress, remarks = :remarks, completed_at = :completed_at WHERE id = :id'
            );
            $update->execute([
                ':title' => $data['title'],
                ':description' => $data['description'] !== '' ? $data['description'] : null,
                ':employee_id' => $data['employee_id'],
                ':start_date' => $data['start_date'],
                ':due_date' => $data['due_date'],
                ':priority' => $data['priority'],
                ':status' => $status,
                ':progress' => $progress,
                ':remarks' => trim((string) ($input['remarks'] ?? '')) ?: null,
                ':completed_at' => $completedAt,
                ':id' => $taskId,
            ]);
            $changedAssignee = (int) $old['assigned_employee_id'] !== $data['employee_id'];
            $becameCompleted = $old['status'] !== 'Completed' && $status === 'Completed';
            if ($changedAssignee) {
                $action = 'Task details updated and reassigned';
            } elseif ($becameCompleted) {
                $action = 'Task completed';
            } elseif ($old['status'] !== $status) {
                $action = 'Status changed';
            } else {
                $action = 'Task details updated by Admin';
            }
            $this->addActivity($taskId, $actorId, $action, (string) $old['status'], $status, $progress, trim((string) ($input['remarks'] ?? '')));
            $notifTitle = $changedAssignee
                ? 'Task assigned to you'
                : ($becameCompleted ? 'Task completed' : 'Task details updated');
            $notifType = $changedAssignee ? 'task_assigned' : 'task_updated';
            $notifMsg = $becameCompleted
                ? 'Task marked as completed: ' . $data['title']
                : 'Task details were updated: ' . $data['title'];
            $this->addNotification($data['employee_id'], $taskId, $notifTitle, $notifMsg, $notifType);
            $employee = $this->getEmployee($data['employee_id']);
            $this->db->commit();
            $mail = $this->mailer->sendTaskNotice($employee, $data['title'], $changedAssignee ? 'A task has been assigned or reassigned to you.' : 'An assigned task has been updated.');
            return ['ok' => true, 'email' => $mail];
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Taskmatic task update failed: ' . $exception->getMessage());
            return ['ok' => false, 'message' => 'Task could not be updated because of a database error.'];
        }
    }

    public function updateTaskAsEmployee(int $taskId, int $employeeId, array $input): array
    {
        $status = (string) ($input['status'] ?? '');
        if (!in_array($status, ['Pending', 'In Progress', 'Completed'], true)) {
            return ['ok' => false, 'message' => 'Choose a valid task status.'];
        }
        $progress = filter_var($input['progress'] ?? null, FILTER_VALIDATE_INT);
        $remarks = trim((string) ($input['remarks'] ?? ''));
        if ($progress === false || $progress < 0 || $progress > 100) {
            return ['ok' => false, 'message' => 'Progress must be a whole number from 0 to 100.'];
        }
        if (strlen($remarks) > 5000) {
            return ['ok' => false, 'message' => 'Remarks must be no longer than 5,000 characters.'];
        }
        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare('SELECT * FROM tasks WHERE id = :id AND assigned_employee_id = :employee_id FOR UPDATE');
            $stmt->execute([':id' => $taskId, ':employee_id' => $employeeId]);
            $task = $stmt->fetch();
            if (!$task) {
                $this->db->rollBack();
                return ['ok' => false, 'message' => 'Task was not found in your assignments.'];
            }
            if ($status === 'Completed') {
                $progress = 100;
            } elseif ($progress === 100) {
                $status = 'Completed';
            } elseif ($status === 'Pending' && $progress > 0) {
                if ($task['status'] !== 'Pending') {
                    // Employee explicitly switched back to Pending
                    $progress = 0;
                } else {
                    // Employee moved progress slider above 0 while dropdown remained Pending
                    $status = 'In Progress';
                }
            } elseif ($status === 'In Progress' && $progress === 0) {
                $progress = 1;
            }
            $completedAt = $status === 'Completed'
                ? ($task['completed_at'] ?: date('Y-m-d H:i:s'))
                : null;
            $update = $this->db->prepare(
                'UPDATE tasks SET status = :status, progress = :progress, remarks = :remarks, completed_at = :completed_at
                 WHERE id = :id AND assigned_employee_id = :employee_id'
            );
            $update->execute([
                ':status' => $status,
                ':progress' => $progress,
                ':remarks' => $remarks !== '' ? $remarks : null,
                ':completed_at' => $completedAt,
                ':id' => $taskId,
                ':employee_id' => $employeeId,
            ]);
            $becameCompleted = $task['status'] !== 'Completed' && $status === 'Completed';
            $action = $becameCompleted
                ? 'Task completed'
                : ($task['status'] !== $status ? 'Status changed' : 'Employee updated task progress');
            $this->addActivity($taskId, $employeeId, $action, (string) $task['status'], $status, $progress, $remarks);
            $this->db->commit();

            $admins = $this->db->query("SELECT u.id, u.full_name, u.email FROM users u JOIN admins a ON a.user_id = u.id");
            $mailResults = [];
            $notifTitle = $becameCompleted ? 'Task completed' : 'Task progress updated';
            foreach ($admins as $admin) {
                $this->addNotification((int) $admin['id'], $taskId, $notifTitle, 'An employee updated "' . $task['title'] . '" to ' . $status . ' (' . $progress . '%).', 'task_progress');
                if ($this->mailer->isConfigured()) {
                    $mailResults[] = $this->mailer->send(
                        (string) $admin['email'],
                        (string) $admin['full_name'],
                        APP_NAME . ': ' . strtolower($notifTitle),
                        '<p>' . e($task['title']) . ' was updated to ' . e($status) . ' (' . $progress . '%).</p>',
                        $task['title'] . ' was updated to ' . $status . ' (' . $progress . '%).'
                    );
                }
            }
            return ['ok' => true, 'email_results' => $mailResults];
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Taskmatic employee task update failed: ' . $exception->getMessage());
            return ['ok' => false, 'message' => 'Task progress could not be saved because of a database error.'];
        }
    }

    public function deleteTask(int $taskId): array
    {
        try {
            $stmt = $this->db->prepare('DELETE FROM tasks WHERE id = :id');
            $stmt->execute([':id' => $taskId]);
            return $stmt->rowCount() === 1
                ? ['ok' => true]
                : ['ok' => false, 'message' => 'Task was not found.'];
        } catch (PDOException $exception) {
            error_log('Taskmatic task deletion failed: ' . $exception->getMessage());
            return ['ok' => false, 'message' => 'Task could not be deleted because of a database error.'];
        }
    }

    public function clockIn(int $employeeId): array
    {
        try {
            $now = new DateTimeImmutable('now');
            $attendanceStatus = $now->format('H:i:s') > '09:30:00' ? 'Late' : 'Present';
            $stmt = $this->db->prepare(
                'INSERT INTO attendance (employee_id, attendance_date, check_in_at, status)
                 VALUES (:employee_id, :attendance_date, :check_in, :status)'
            );
            $stmt->execute([
                ':employee_id' => $employeeId,
                ':attendance_date' => $now->format('Y-m-d'),
                ':check_in' => $now->format('Y-m-d H:i:s'),
                ':status' => $attendanceStatus,
            ]);
            return ['ok' => true, 'status' => $attendanceStatus];
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                return ['ok' => false, 'message' => 'You already have an attendance record for today.'];
            }
            error_log('Taskmatic attendance check-in failed: ' . $exception->getMessage());
            return ['ok' => false, 'message' => 'Check-in could not be recorded because of a database error.'];
        }
    }

    public function clockOut(int $attendanceId, int $employeeId): array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT check_in_at FROM attendance
                 WHERE id = :id AND employee_id = :employee_id AND check_out_at IS NULL FOR UPDATE'
            );
            $this->db->beginTransaction();
            $stmt->execute([':id' => $attendanceId, ':employee_id' => $employeeId]);
            $record = $stmt->fetch();
            if (!$record) {
                $this->db->rollBack();
                return ['ok' => false, 'message' => 'Open attendance record was not found.'];
            }
            $checkOut = new DateTimeImmutable('now');
            $checkIn = new DateTimeImmutable((string) $record['check_in_at']);
            $seconds = max(0, $checkOut->getTimestamp() - $checkIn->getTimestamp());
            $update = $this->db->prepare(
                'UPDATE attendance SET check_out_at = :check_out, working_seconds = :seconds
                 WHERE id = :id AND employee_id = :employee_id AND check_out_at IS NULL'
            );
            $update->execute([
                ':check_out' => $checkOut->format('Y-m-d H:i:s'),
                ':seconds' => $seconds,
                ':id' => $attendanceId,
                ':employee_id' => $employeeId,
            ]);
            if ($update->rowCount() !== 1) {
                $this->db->rollBack();
                return ['ok' => false, 'message' => 'This attendance session is already checked out.'];
            }
            $this->db->commit();
            return ['ok' => true, 'working_seconds' => $seconds];
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Taskmatic attendance check-out failed: ' . $exception->getMessage());
            return ['ok' => false, 'message' => 'Check-out could not be recorded because of a database error.'];
        }
    }

    public function addNotification(int $userId, ?int $taskId, string $title, string $message, string $type = 'system', ?string $dedupeKey = null): void
    {
        $insertMode = $dedupeKey === null ? 'INSERT' : 'INSERT IGNORE';
        $stmt = $this->db->prepare(
            $insertMode . ' INTO notifications (user_id, task_id, title, message, type, dedupe_key)
             VALUES (:user_id, :task_id, :title, :message, :type, :dedupe_key)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':task_id' => $taskId,
            ':title' => function_exists('mb_substr') ? mb_substr($title, 0, 160) : substr($title, 0, 160),
            ':message' => $message,
            ':type' => $type,
            ':dedupe_key' => $dedupeKey,
        ]);
    }

    public function syncDeadlineReminders(array $user): void
    {
        $params = [];
        $scope = '';
        if ($user['role'] === 'employee') {
            $scope = ' AND assigned_employee_id = :employee_id';
            $params[':employee_id'] = (int) $user['id'];
        }
        $stmt = $this->db->prepare(
            "SELECT id, title, due_date FROM tasks
             WHERE status <> 'Completed' AND due_date IS NOT NULL
               AND due_date <= DATE_ADD(NOW(), INTERVAL 48 HOUR)" . $scope
        );
        $stmt->execute($params);
        $today = date('Y-m-d');
        foreach ($stmt->fetchAll() as $task) {
            $key = 'deadline:' . (int) $user['id'] . ':' . (int) $task['id'] . ':' . $today;
            $this->addNotification(
                (int) $user['id'],
                (int) $task['id'],
                'Task deadline approaching',
                'Task "' . $task['title'] . '" is due ' . date('M j, Y g:i a', strtotime($task['due_date'])) . '.',
                'deadline_reminder',
                $key
            );
        }
    }

    public function addActivity(int $taskId, int $actorId, string $action, ?string $oldStatus, ?string $newStatus, ?int $progress, string $remarks): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO task_activity_logs (task_id, actor_user_id, action, old_status, new_status, progress, remarks)
             VALUES (:task_id, :actor_id, :action, :old_status, :new_status, :progress, :remarks)'
        );
        $stmt->execute([
            ':task_id' => $taskId,
            ':actor_id' => $actorId,
            ':action' => $action,
            ':old_status' => $oldStatus,
            ':new_status' => $newStatus,
            ':progress' => $progress,
            ':remarks' => $remarks !== '' ? $remarks : null,
        ]);
    }

    private function validateIdentity(array $input): array
    {
        $data = [
            'full_name' => trim((string) ($input['full_name'] ?? '')),
            'username' => trim((string) ($input['username'] ?? '')),
            'email' => strtolower(trim((string) ($input['email'] ?? ''))),
            'phone' => trim((string) ($input['phone'] ?? '')),
            'department' => trim((string) ($input['department'] ?? '')),
            'designation' => trim((string) ($input['designation'] ?? '')),
        ];
        if ($data['full_name'] === '' || $data['username'] === '' || $data['email'] === '') {
            return ['error' => 'Name, username, and email are required.'];
        }
        if (strlen($data['full_name']) > 120 || !preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $data['username'])) {
            return ['error' => 'Enter a name no longer than 120 characters and a username of 3–60 letters, numbers, dots, underscores, or hyphens.'];
        }
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || strlen($data['email']) > 190) {
            return ['error' => 'Enter a valid email address (190 characters maximum).'];
        }
        if (strlen($data['phone']) > 30 || strlen($data['department']) > 100 || strlen($data['designation']) > 100) {
            return ['error' => 'Phone, department, or designation exceeds its allowed length.'];
        }
        return $data;
    }

    private function insertUser(string $role, array $data, string $password, bool $mustChange): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO users (role, full_name, username, email, password_hash, must_change_password)
             VALUES (:role, :name, :username, :email, :password_hash, :must_change)'
        );
        $stmt->execute([
            ':role' => $role,
            ':name' => $data['full_name'],
            ':username' => $data['username'],
            ':email' => $data['email'],
            ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ':must_change' => $mustChange ? 1 : 0,
        ]);
        return (int) $this->db->lastInsertId();
    }

    private function validateTask(array $input): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $priority = (string) ($input['priority'] ?? 'Medium');
        $employeeId = filter_var($input['assigned_employee_id'] ?? null, FILTER_VALIDATE_INT);
        $startDate = $this->parseDateTime((string) ($input['start_date'] ?? ''));
        $dueDate = $this->parseDateTime((string) ($input['due_date'] ?? ''));
        if ($title === '' || strlen($title) > 180) {
            return ['error' => 'Task title is required and must be 180 characters or fewer.'];
        }
        if (strlen($description) > 20000) {
            return ['error' => 'Task description must be 20,000 characters or fewer.'];
        }
        if (!in_array($priority, ['Low', 'Medium', 'High', 'Urgent'], true)) {
            return ['error' => 'Choose a valid task priority.'];
        }
        if ($employeeId === false || $employeeId < 1) {
            return ['error' => 'Select an employee to assign this task to.'];
        }
        if ($startDate === false || $dueDate === false) {
            return ['error' => 'Enter valid start and due dates.'];
        }
        if ($startDate !== null && $dueDate !== null && $dueDate < $startDate) {
            return ['error' => 'The due date cannot be earlier than the start date.'];
        }
        return [
            'title' => $title,
            'description' => $description,
            'priority' => $priority,
            'employee_id' => (int) $employeeId,
            'start_date' => $startDate,
            'due_date' => $dueDate,
        ];
    }

    private function parseDateTime(string $value)
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return false;
        }
        return $date->format('Y-m-d H:i:s');
    }

    private function isEmployee(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT user_id FROM employees WHERE user_id = :id');
        $stmt->execute([':id' => $id]);
        return (bool) $stmt->fetchColumn();
    }

    private function getEmployee(int $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT u.id, u.full_name, u.email FROM users u
             JOIN employees e ON e.user_id = u.id WHERE u.id = :id AND u.role = 'employee'"
        );
        $stmt->execute([':id' => $id]);
        $employee = $stmt->fetch();
        if (!$employee) {
            throw new RuntimeException('The assigned employee was not found.');
        }
        return $employee;
    }
}
