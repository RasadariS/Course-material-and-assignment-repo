<?php
declare(strict_types=1);

/*
 * Role-based form access.
 *
 * The administrator ticks boxes on admin/userprevilage.php; each tick is a row
 * in the `form_access` table (form_key + role -> allowed). Every page asks
 *
 *     formAccessCan('student-profile', $userRole)
 *
 * If the table does not exist yet (or the database cannot be read) the built-in
 * defaults below are used, which match how the system worked before this table
 * existed, so nobody is locked out.
 */

if (!function_exists('formAccessForms')) {

  function formAccessRoles(): array
  {
    return ['student', 'instructor', 'admin'];
  }

  /* form_key => label, link (relative to admin/), default roles */
  function formAccessForms(): array
  {
    return [
      'login' => ['label' => 'Login', 'link' => '../login.php',
        'defaults' => ['student', 'instructor', 'admin']],
      'signup' => ['label' => 'Create account', 'link' => 'signup.php',
        'defaults' => ['student', 'instructor', 'admin']],
      'reset-password' => ['label' => 'Request password reset', 'link' => 'resetcredentials.php',
        'defaults' => ['student', 'instructor', 'admin']],
      'student-profile' => ['label' => 'Student profile', 'link' => 'studentprofile.php',
        'defaults' => ['student', 'admin']],
      'instructor-profile' => ['label' => 'Instructor profile', 'link' => 'instructorprofile.php',
        'defaults' => ['instructor', 'admin']],
      'course' => ['label' => 'Course', 'link' => '../course/coursemanagement.php#courseForm',
        'defaults' => ['admin']],
      'semester' => ['label' => 'Semester', 'link' => '../course/coursemanagement.php#semesterForm',
        'defaults' => ['admin']],
      'module' => ['label' => 'Module', 'link' => '../course/coursemanagement.php#moduleForm',
        'defaults' => ['admin']],
      'material-upload' => ['label' => 'Upload course material', 'link' => '../course/courseupload.php#materialForm',
        'defaults' => ['instructor']],
      'assignment-create' => ['label' => 'Create assignment', 'link' => '../course/courseupload.php#assignmentForm',
        'defaults' => ['instructor']],
      'assignment-submit' => ['label' => 'Submit assignment', 'link' => '../course/course.php#submissionTitle',
        'defaults' => ['student']],
      'student-module-enrollment' => ['label' => 'Student module enrollment', 'link' => '../student/studentenrolement.php',
        'defaults' => ['admin']],
      'instructor-module-assignment' => ['label' => 'Instructor module assignment', 'link' => '../instructor/instructorenrolement.php',
        'defaults' => ['admin']],
      'student-interaction-report' => ['label' => 'Student interaction report', 'link' => '../instructor/studentinteraction.php',
        'defaults' => ['instructor', 'admin']],
    ];
  }

  function formAccessNormalizeRole(string $role): string
  {
    $role = strtolower(trim($role));
    return in_array($role, ['admin', 'administrator', 'system administrator'], true) ? 'admin' : $role;
  }

  /* Administrators can never lose these two, otherwise nobody could sign in or recover a password. */
  function formAccessLocked(string $formKey, string $role): bool
  {
    return $role === 'admin' && in_array($formKey, ['login', 'reset-password'], true);
  }

  function formAccessDefaults(): array
  {
    $matrix = [];
    foreach (formAccessForms() as $key => $form) {
      foreach (formAccessRoles() as $role) {
        $matrix[$key][$role] = in_array($role, $form['defaults'], true);
      }
    }
    return $matrix;
  }

  function formAccessConnection(): ?PDO
  {
    static $pdo = null;
    static $tried = false;
    if (!$tried) {
      $tried = true;
      try {
        $pdo = require __DIR__ . DIRECTORY_SEPARATOR . 'database.php';
      } catch (Throwable $error) {
        error_log('Form access: database unavailable: ' . $error->getMessage());
        $pdo = null;
      }
    }
    return $pdo;
  }

  function formAccessMatrix(?PDO $pdo = null, bool $refresh = false): array
  {
    static $cache = null;
    if ($cache !== null && !$refresh) {
      return $cache;
    }

    $matrix = formAccessDefaults();
    $pdo = $pdo ?: formAccessConnection();
    if ($pdo !== null) {
      try {
        foreach ($pdo->query('SELECT form_key, role, is_allowed FROM form_access')->fetchAll() as $row) {
          if (isset($matrix[$row['form_key']][$row['role']])) {
            $matrix[$row['form_key']][$row['role']] = (int) $row['is_allowed'] === 1;
          }
        }
      } catch (PDOException $error) {
        // Table not created yet: keep the defaults.
        error_log('Form access: using defaults (' . $error->getMessage() . ')');
      }
    }

    $cache = $matrix;
    return $cache;
  }

  function formAccessCan(string $formKey, string $role): bool
  {
    $role = formAccessNormalizeRole($role);
    if (!in_array($role, formAccessRoles(), true) || !isset(formAccessForms()[$formKey])) {
      return false;
    }
    if (formAccessLocked($formKey, $role)) {
      return true;
    }
    return formAccessMatrix()[$formKey][$role] ?? false;
  }

  /* Creates the table and fills in any missing rows with the defaults. Used by the privileges page. */
  function formAccessEnsureTable(PDO $pdo): void
  {
    $pdo->exec(
      'CREATE TABLE IF NOT EXISTS form_access (
         form_key VARCHAR(50) NOT NULL,
         role VARCHAR(20) NOT NULL,
         is_allowed TINYINT(1) NOT NULL DEFAULT 0,
         updated_by INT NULL,
         updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
         PRIMARY KEY (form_key, role)
       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    $insert = $pdo->prepare('INSERT IGNORE INTO form_access (form_key, role, is_allowed) VALUES (?, ?, ?)');
    foreach (formAccessDefaults() as $key => $roles) {
      foreach ($roles as $role => $allowed) {
        $insert->execute([$key, $role, $allowed ? 1 : 0]);
      }
    }
  }

  function formAccessSave(PDO $pdo, string $formKey, string $role, bool $allowed, int $userId): void
  {
    if (!isset(formAccessForms()[$formKey]) || !in_array($role, formAccessRoles(), true)) {
      throw new InvalidArgumentException('Unknown form or role.');
    }
    if (formAccessLocked($formKey, $role)) {
      throw new InvalidArgumentException('Administrators always keep access to this form.');
    }

    $save = $pdo->prepare(
      'INSERT INTO form_access (form_key, role, is_allowed, updated_by)
       VALUES (?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE is_allowed = VALUES(is_allowed), updated_by = VALUES(updated_by)'
    );
    $save->execute([$formKey, $role, $allowed ? 1 : 0, $userId]);
  }

  function formAccessDeny(string $message = 'You do not have access to this page. Ask an administrator to grant access.'): void
  {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit($message);
  }
}
