<?php
declare(strict_types=1);

/*
 * Compares the live database with the project's reference schema (course_repository_db.sql)
 * and tells you what is missing or different. Command line only.
 *
 *   php database/check_schema.php              Report differences and suggested SQL (changes nothing).
 *   php database/check_schema.php fix-users    Apply the safe fixes to the `users` table:
 *                                              status -> ENUM('active','inactive'), role_id without a
 *                                              default, missing unique keys, and drop the unused
 *                                              users.profile_photo column when it is empty.
 */

if (PHP_SAPI !== 'cli') {
  http_response_code(404);
  exit;
}

$expected = json_decode(<<<'JSON'
{"activity_logs": {"columns": {"log_id": "int(11) NOT NULL", "user_id": "int(11) NOT NULL", "material_id": "int(11) DEFAULT NULL", "assignment_id": "int(11) DEFAULT NULL", "action_type": "varchar(100) NOT NULL", "timestamp": "timestamp NULL DEFAULT current_timestamp()", "ip_address": "varchar(45) DEFAULT NULL"}, "unique": []}, "admins": {"columns": {"admin_id": "int(11) NOT NULL", "user_id": "int(11) NOT NULL", "access_level": "varchar(50) NOT NULL", "profile_photo": "varchar(255) DEFAULT NULL"}, "unique": []}, "assignments": {"columns": {"assignment_id": "int(11) NOT NULL", "module_id": "int(11) NOT NULL", "created_by_instructor_id": "int(11) NOT NULL", "title": "varchar(150) NOT NULL", "instructions": "text DEFAULT NULL", "week_number": "int(11) NOT NULL", "file_path": "varchar(255) DEFAULT NULL", "file_size_limit_mb": "decimal(6,2) DEFAULT NULL", "deadline": "datetime NOT NULL", "max_marks": "decimal(5,2) NOT NULL"}, "unique": []}, "courses": {"columns": {"course_id": "int(11) NOT NULL", "course_code": "varchar(50) NOT NULL", "course_name": "varchar(150) NOT NULL", "duration_months": "int(11) NOT NULL", "total_semesters": "int(11) NOT NULL"}, "unique": [["course_code"]]}, "course_materials": {"columns": {"material_id": "int(11) NOT NULL", "module_id": "int(11) NOT NULL", "uploaded_by_instructor_id": "int(11) NOT NULL", "title": "varchar(150) NOT NULL", "week_number": "int(11) NOT NULL", "file_path": "varchar(255) NOT NULL", "file_size_mb": "decimal(6,2) NOT NULL", "upload_timestamp": "timestamp NULL DEFAULT current_timestamp()"}, "unique": []}, "instructors": {"columns": {"instructor_id": "int(11) NOT NULL", "user_id": "int(11) NOT NULL", "employee_code": "varchar(50) NOT NULL", "department": "varchar(100) NOT NULL", "profile_photo": "varchar(255) DEFAULT NULL"}, "unique": [["employee_code"]]}, "instructor_modules": {"columns": {"instructor_id": "int(11) NOT NULL", "module_id": "int(11) NOT NULL", "assigned_date": "date NOT NULL"}, "unique": []}, "modules": {"columns": {"module_id": "int(11) NOT NULL", "semester_id": "int(11) NOT NULL", "module_code": "varchar(50) NOT NULL", "module_name": "varchar(150) NOT NULL", "description": "text DEFAULT NULL"}, "unique": [["module_code"]]}, "password_reset_tokens": {"columns": {"user_id": "int(11) NOT NULL", "token_hash": "char(64) NOT NULL", "expires_at": "datetime NOT NULL"}, "unique": [["token_hash"]]}, "roles": {"columns": {"role_id": "int(11) NOT NULL", "role_name": "varchar(50) NOT NULL", "description": "text DEFAULT NULL"}, "unique": [["role_name"]]}, "semesters": {"columns": {"semester_id": "int(11) NOT NULL", "course_id": "int(11) NOT NULL", "semester_number": "int(11) NOT NULL", "academic_year": "varchar(20) NOT NULL"}, "unique": []}, "students": {"columns": {"student_id": "int(11) NOT NULL", "user_id": "int(11) NOT NULL", "registration_number": "varchar(50) NOT NULL", "intake_year": "year(4) NOT NULL", "semester_enrolled": "int(11) NOT NULL", "profile_photo": "varchar(255) DEFAULT NULL"}, "unique": [["registration_number"]]}, "student_modules": {"columns": {"student_id": "int(11) NOT NULL", "module_id": "int(11) NOT NULL", "enrollment_date": "date NOT NULL"}, "unique": []}, "submissions": {"columns": {"submission_id": "int(11) NOT NULL", "assignment_id": "int(11) NOT NULL", "student_id": "int(11) NOT NULL", "graded_by_instructor_id": "int(11) DEFAULT NULL", "file_path": "varchar(255) NOT NULL", "file_size_mb": "decimal(6,2) NOT NULL", "submission_timestamp": "timestamp NULL DEFAULT current_timestamp()", "marks_obtained": "decimal(5,2) DEFAULT NULL", "feedback": "text DEFAULT NULL", "is_late": "tinyint(1) DEFAULT 0"}, "unique": []}, "system_administrators": {"columns": {"admin_id": "int(11) NOT NULL", "user_id": "int(11) NOT NULL", "employee_code": "varchar(50) NOT NULL", "access_level": "varchar(50) NOT NULL", "profile_photo": "varchar(255) DEFAULT NULL"}, "unique": [["employee_code"]]}, "users": {"columns": {"user_id": "int(11) NOT NULL", "nic_number": "varchar(20) NOT NULL", "full_name": "varchar(150) NOT NULL", "email": "varchar(150) NOT NULL", "contact_number": "varchar(20) DEFAULT NULL", "password_hash": "varchar(255) NOT NULL", "role_id": "int(11) NOT NULL", "role": "varchar(50) NOT NULL", "created_at": "timestamp NULL DEFAULT current_timestamp()", "status": "enum('active','inactive') NOT NULL DEFAULT 'active'"}, "unique": [["nic_number"], ["email"]]}}
JSON, true);

$optionalTables = ['admins']; // old table no page uses
$pdo = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
$dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();

function normType(string $type): string
{
  $type = strtolower(trim($type));
  $type = preg_replace('/\s+/', '', $type);
  $type = preg_replace('/^(tinyint|smallint|mediumint|int|bigint|year)\(\d+\)/', '$1', $type);
  return preg_replace('/unsigned|zerofill/', '', $type);
}

function parseDefinition(string $def): array
{
  preg_match('/^([a-z]+(?:\([^)]*\))?(?:\s+unsigned)?)/i', $def, $m);
  $type = normType($m[1] ?? $def);
  $nullable = stripos($def, 'NOT NULL') === false;
  $default = null;
  if (preg_match('/DEFAULT\s+(.+?)(?:\s+ON UPDATE.*)?$/i', $def, $d)) {
    $default = normDefault($d[1]);
  }
  return ['type' => $type, 'nullable' => $nullable, 'default' => $default];
}

function normDefault($value): ?string
{
  if ($value === null) {
    return null;
  }
  $value = trim((string) $value);
  if (strtoupper($value) === 'NULL') {
    return null;
  }
  $value = trim($value, "'");
  $value = strtolower(str_replace('()', '', $value));
  return $value;
}

$actualTables = $pdo->query(
  'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
)->fetchAll(PDO::FETCH_COLUMN);

$problems = 0;
$notes = 0;
$sql = [];

foreach ($expected as $table => $spec) {
  if (!in_array($table, $actualTables, true)) {
    if (in_array($table, $optionalTables, true)) {
      continue;
    }
    $problems++;
    echo "MISSING TABLE: $table  (import it from course_repository_db.sql)\n";
    continue;
  }

  $cols = [];
  $stmt = $pdo->prepare(
    'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA
     FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
  );
  $stmt->execute([$table]);
  foreach ($stmt->fetchAll() as $row) {
    $cols[$row['COLUMN_NAME']] = $row;
  }

  foreach ($spec['columns'] as $name => $def) {
    if (!isset($cols[$name])) {
      $problems++;
      echo "MISSING COLUMN: $table.$name\n";
      $sql[] = "ALTER TABLE `$table` ADD COLUMN `$name` $def;" .
        (stripos($def, 'NOT NULL') !== false && stripos($def, 'DEFAULT') === false
          ? '  -- existing rows get an empty value: fill in real values afterwards'
          : '');
      continue;
    }
    $want = parseDefinition($def);
    $have = $cols[$name];
    $haveType = normType($have['COLUMN_TYPE']);
    $haveNullable = $have['IS_NULLABLE'] === 'YES';
    $haveDefault = normDefault($have['COLUMN_DEFAULT']);
    $auto = stripos((string) $have['EXTRA'], 'auto_increment') !== false;
    $issues = [];

    if ($haveType !== $want['type']) {
      $issues[] = "type is {$have['COLUMN_TYPE']}, expected " . $want['type'];
    }
    if ($haveNullable && !$want['nullable']) {
      $issues[] = 'allows NULL but should be NOT NULL';
    }
    if (!$auto && $haveDefault !== $want['default'] && !($haveNullable === false && $want['nullable'] === true && $want['default'] === null)) {
      $issues[] = 'default is ' . ($haveDefault ?? 'none') . ', expected ' . ($want['default'] ?? 'none');
    }
    if ($issues) {
      $problems++;
      echo "DIFFERENT: $table.$name - " . implode('; ', $issues) . "\n";
      $sql[] = "ALTER TABLE `$table` MODIFY `$name` $def;";
    } elseif (!$haveNullable && $want['nullable']) {
      $notes++;
      echo "note: $table.$name is stricter than the reference (NOT NULL instead of allowing NULL) - harmless\n";
    }
  }

  foreach ($cols as $name => $row) {
    if (!isset($spec['columns'][$name])) {
      $notes++;
      echo "note: $table.$name is not in the reference schema" .
        ($table === 'users' && $name === 'profile_photo' ? ' (unused by the code; photos are stored in the role tables)' : '') . "\n";
    }
  }

  // Unique keys the login and sign-up logic rely on
  $indexes = [];
  $ix = $pdo->prepare(
    'SELECT INDEX_NAME, COLUMN_NAME, NON_UNIQUE FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY INDEX_NAME, SEQ_IN_INDEX'
  );
  $ix->execute([$table]);
  foreach ($ix->fetchAll() as $row) {
    $indexes[$row['INDEX_NAME']]['cols'][] = $row['COLUMN_NAME'];
    $indexes[$row['INDEX_NAME']]['unique'] = (int) $row['NON_UNIQUE'] === 0;
  }
  foreach ($spec['unique'] as $wantCols) {
    $found = false;
    foreach ($indexes as $index) {
      if ($index['unique'] && $index['cols'] === $wantCols) {
        $found = true;
      }
    }
    if (!$found) {
      $problems++;
      $list = implode(', ', $wantCols);
      echo "MISSING UNIQUE KEY on $table($list) - duplicates are not blocked\n";
      $sql[] = "ALTER TABLE `$table` ADD UNIQUE KEY `" . implode('_', $wantCols) . '` (`' . implode('`, `', $wantCols) . '`);';
    }
  }
}

/* ---------- optional: apply the users-table fixes ---------- */
if (($argv[1] ?? '') === 'fix-users') {
  echo "\n== Fixing the users table ==\n";
  $bad = $pdo->query("SELECT user_id, status FROM users WHERE LOWER(TRIM(status)) NOT IN ('active','inactive')")->fetchAll();
  if ($bad) {
    echo "STOPPED: these accounts have a status other than active/inactive. Correct them first:\n";
    foreach ($bad as $row) {
      echo "  user_id {$row['user_id']}: '{$row['status']}'\n";
    }
    exit(1);
  }
  $pdo->exec('UPDATE users SET status = LOWER(TRIM(status))');
  $pdo->exec("ALTER TABLE users MODIFY status ENUM('active','inactive') NOT NULL DEFAULT 'active'");
  $pdo->exec('ALTER TABLE users MODIFY role_id INT(11) NOT NULL');
  echo "status is now ENUM('active','inactive'); role_id no longer has a default.\n";

  foreach ($expected['users']['unique'] as $wantCols) {
    $name = implode('_', $wantCols);
    $exists = $pdo->prepare(
      'SELECT COUNT(*) FROM information_schema.STATISTICS
       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND NON_UNIQUE = 0 AND COLUMN_NAME = ?'
    );
    $exists->execute(['users', $wantCols[0]]);
    if ((int) $exists->fetchColumn() === 0) {
      $pdo->exec("ALTER TABLE users ADD UNIQUE KEY `$name` (`$name`)");
      echo "added unique key on users.$name\n";
    }
  }

  $hasPhoto = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'profile_photo'")->fetchColumn();
  if ($hasPhoto) {
    $used = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE profile_photo IS NOT NULL AND profile_photo <> ''")->fetchColumn();
    if ($used === 0) {
      $pdo->exec('ALTER TABLE users DROP COLUMN profile_photo');
      echo "dropped the empty, unused users.profile_photo column.\n";
    } else {
      echo "users.profile_photo holds $used value(s), so it was left in place.\n";
    }
  }
  echo "Done. Run the report again to confirm.\n";
  exit(0);
}

echo "\nDatabase checked: $dbName\n";
echo $problems === 0
  ? "No differences that affect the code ($notes harmless note(s)).\n"
  : "$problems difference(s) found.\n";
if ($sql) {
  echo "\nSuggested SQL (review, then run in phpMyAdmin > SQL):\n" . implode("\n", $sql) . "\n";
}
exit($problems === 0 ? 0 : 1);
