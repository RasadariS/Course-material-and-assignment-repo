<?php
declare(strict_types=1);

/*
 * Command-line check of the passwords stored in users.password_hash.
 *
 *   php database/check_passwords.php
 *       Lists the column size and every account whose stored value is not a
 *       valid password_hash() value (such accounts can never log in).
 *
 *   php database/check_passwords.php test <user_id> <password>
 *       Tells you whether <password> matches that account, exactly as login.php does.
 *
 *   php database/check_passwords.php login <user name> <password>
 *       Runs the same lookup and password check as login.php, step by step.
 *
 *   php database/check_passwords.php set <user_id> <new_password>
 *       Stores password_hash(<new_password>) for that account (use to repair bad rows).
 */

if (PHP_SAPI !== 'cli') {
  http_response_code(404);
  exit;
}

$pdo = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
$command = $argv[1] ?? 'check';

if ($command === 'login') {
  // Same lookup as login.php: php check_passwords.php login <user name> <password>
  $identifier = trim($argv[2] ?? '');
  $password = $argv[3] ?? '';
  $lookup = $pdo->prepare(
    'SELECT u.user_id, u.role, u.status, u.password_hash
     FROM users u
     LEFT JOIN students s ON s.user_id = u.user_id
     LEFT JOIN instructors i ON i.user_id = u.user_id
     LEFT JOIN system_administrators a ON a.user_id = u.user_id
     WHERE u.status = \'active\' AND (
           (LOWER(u.role) = \'student\' AND s.registration_number = ?)
        OR (LOWER(u.role) = \'instructor\' AND i.employee_code = ?)
        OR (LOWER(u.role) IN (\'admin\', \'administrator\', \'system administrator\')
            AND a.employee_code = ?))
     LIMIT 2'
  );
  $lookup->execute([$identifier, $identifier, $identifier]);
  $rows = $lookup->fetchAll();
  if (count($rows) === 0) {
    exit("STEP 1 FAILED: no active account has the user name \"$identifier\".\n" .
         "Students use registration_number; instructors/admins use employee_code.\n");
  }
  if (count($rows) > 1) {
    exit("STEP 1 FAILED: the user name matches more than one account.\n");
  }
  echo "STEP 1 OK: found user_id {$rows[0]['user_id']} ({$rows[0]['role']}).\n";
  echo password_verify($password, (string) $rows[0]['password_hash'])
    ? "STEP 2 OK: password matches. Login would succeed.\n"
    : "STEP 2 FAILED: user name found, but the password does not match.\n";
  exit;
}

if ($command === 'test' || $command === 'set') {
  $id = (int) ($argv[2] ?? 0);
  $password = $argv[3] ?? '';
  if ($id < 1 || $password === '') {
    exit("Usage: php check_passwords.php $command <user_id> <password>\n");
  }
  if ($command === 'set') {
    $pdo->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?')
        ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
    exit("Password updated for user $id.\n");
  }
  $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE user_id = ?');
  $stmt->execute([$id]);
  $hash = $stmt->fetchColumn();
  if (!is_string($hash) || $hash === '') {
    exit("User $id has no stored password hash.\n");
  }
  echo password_verify($password, $hash) ? "MATCH\n" : "NO MATCH\n";
  exit;
}

$column = $pdo->query("SHOW COLUMNS FROM users LIKE 'password_hash'")->fetch();
echo 'password_hash column type: ' . ($column['Type'] ?? 'MISSING') . "\n";
if (preg_match('/\((\d+)\)/', (string) ($column['Type'] ?? ''), $m) && (int) $m[1] < 60) {
  echo "WARNING: column is shorter than 60 characters; hashes get cut off and no password will ever match.\n";
  echo "Fix: ALTER TABLE users MODIFY password_hash VARCHAR(255) NOT NULL;\n";
}

$bad = 0;
foreach ($pdo->query('SELECT user_id, role, password_hash FROM users') as $row) {
  $hash = $row['password_hash'];
  $info = is_string($hash) ? password_get_info($hash) : ['algo' => null];
  if ($info['algo'] === null) {
    $bad++;
    $shown = is_string($hash) ? '"' . substr($hash, 0, 6) . '..." (length ' . strlen($hash) . ')' : 'NULL';
    echo "INVALID: user_id {$row['user_id']} ({$row['role']}) stored value $shown\n";
  }
}
echo $bad === 0 ? "All stored passwords are valid hashes.\n" : "$bad account(s) need a new password (use the 'set' command).\n";
