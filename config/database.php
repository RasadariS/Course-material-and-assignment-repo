<?php
declare(strict_types=1);

/*
 * Returns the PDO connection.
 *
 * Everything runs inside a function so the variables below ($host, $database,
 * $username, $password) never leak into the page that calls
 * `require '.../config/database.php'`. Before, the database $password
 * overwrote the password typed on the login/signup forms.
 */
return (function (): PDO {
  $host = getenv('DB_HOST') ?: 'localhost';
  $database = getenv('DB_NAME') ?: 'course_repository_db';
  $username = getenv('DB_USER') ?: 'root';
  $dbPassword = getenv('DB_PASSWORD');
  if ($dbPassword === false) {
    $dbPassword = '';
  }

  return new PDO(
    'mysql:host=' . $host . ';dbname=' . $database . ';charset=utf8mb4',
    $username,
    $dbPassword,
    [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_EMULATE_PREPARES => false,
    ]
  );
})();
