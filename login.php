<?php
declare(strict_types=1);

/* Authenticates students, instructors, and administrators using their role-specific identifier. */
session_start();

require_once __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'access.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'validation.php';

function loginEscapeHtml($value): string
{
  return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($userId !== false) {
  header('Location: index.php');
  exit;
}

if (empty($_SESSION['login_csrf'])) {
  $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

$errorMessage = '';
$identifier = '';
$registrationSuccess = ($_GET['registered'] ?? '') === '1';
$accountDeactivated = ($_GET['deactivated'] ?? '') === '1';

// Verify the request and credentials before replacing the session with authenticated state.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $submittedToken = $_POST['csrf_token'] ?? '';
  if (!is_string($submittedToken) || !hash_equals($_SESSION['login_csrf'], $submittedToken)) {
    http_response_code(400);
    $errorMessage = 'Your login form expired. Reload the page and try again.';
  } else {
    $identifierInput = $_POST['identifier'] ?? '';
    $password = $_POST['password'] ?? '';
    if (!is_string($identifierInput) || !is_string($password)) {
      $errorMessage = 'Enter a valid user name and password.';
    } else {
      $identifier = trim($identifierInput);
      if (validationCheck('login_id', $identifier) !== null || $password === '' || strlen($password) > 72) {
        $errorMessage = 'Enter a valid user name and password.';
      } elseif (($_SESSION['login_locked_until'] ?? 0) > time()) {
        $errorMessage = 'Too many failed attempts. Wait a minute and try again.';
      } else {
        try {
          $pdo = require __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
          $lookup = $pdo->prepare(
            'SELECT u.user_id, u.full_name, u.password_hash, u.role, u.status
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
          $matches = $lookup->fetchAll();

          // Always run one password_verify() so response time does not reveal whether the account exists.
          $storedHash = count($matches) === 1 ? $matches[0]['password_hash'] : null;
          $hashToCheck = is_string($storedHash) && $storedHash !== ''
            ? $storedHash
            : '$2y$10$usesomesillystringforsaltuQ8nR9m0x2yqJ1Zk3sVf6bX7cWdY5eOa';
          $passwordOk = password_verify($password, $hashToCheck)
            && is_string($storedHash) && $storedHash !== '';

          if ($passwordOk && !formAccessCan('login', (string) $matches[0]['role'])) {
            throw new RuntimeException('Sign-in is turned off for this account type. Contact an administrator.');
          }

          if ($passwordOk) {
            if (password_needs_rehash($storedHash, PASSWORD_DEFAULT)) {
              $rehash = $pdo->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?');
              $rehash->execute([password_hash($password, PASSWORD_DEFAULT), $matches[0]['user_id']]);
            }
            if (!session_regenerate_id(true)) {
              throw new RuntimeException('The login session could not be secured. Please try again.');
            }

            $_SESSION = [];
            $_SESSION['user_id'] = (int) $matches[0]['user_id'];
            $_SESSION['full_name'] = $matches[0]['full_name'];
            $_SESSION['role'] = $matches[0]['role'];
            header('Location: index.php');
            exit;
          }

          if (count($matches) > 1) {
            error_log('Login rejected because the submitted identifier matches multiple user records.');
          }
          $_SESSION['login_failures'] = (int) ($_SESSION['login_failures'] ?? 0) + 1;
          if ($_SESSION['login_failures'] >= 5) {
            $_SESSION['login_failures'] = 0;
            $_SESSION['login_locked_until'] = time() + 60;
          }
          $errorMessage = 'Invalid user name or password.';
        } catch (RuntimeException $exception) {
          $errorMessage = $exception->getMessage();
        } catch (PDOException $exception) {
          error_log('Login database error: ' . $exception->getMessage());
          http_response_code(500);
          $errorMessage = 'Login is temporarily unavailable. Check the server configuration and PHP error log.';
        }
      }
    }
  }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login - DTET</title>
  <link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32.png?v=1">
  <link rel="icon" type="image/x-icon" href="assets/images/favicon.ico?v=1">
  <link rel="apple-touch-icon" href="assets/images/apple-touch-icon.png?v=1">
  <link href="assets/css/bootstrap.min.css" rel="stylesheet">

  <link href="assets/css/common.css" rel="stylesheet">
</head>
<body class="page-login-html">
  <main class="login-card" aria-label="Login">
    <img class="image-placeholder" src="assets/images/DTET logo.jpg" alt="DTET Sri Lanka logo">

    <form class="login-form" action="login.php" method="post">
      <input type="hidden" name="csrf_token" value="<?php echo loginEscapeHtml($_SESSION['login_csrf']); ?>">
      <?php if ($errorMessage !== ''): ?>
        <div class="alert alert-danger" role="alert"><?php echo loginEscapeHtml($errorMessage); ?></div>
      <?php endif; ?>
      <?php if ($registrationSuccess): ?>
        <div class="alert alert-success" role="status">Your account was created. Sign in to continue.</div>
      <?php endif; ?>
      <?php if ($accountDeactivated): ?>
        <div class="alert alert-info" role="status">Your administrator account is now inactive.</div>
      <?php endif; ?>
      <div class="field-group">
        <div class="field-control">
          <label for="loginName">User Name</label>
          <input id="loginName" name="identifier" type="text" maxlength="50" required <?php echo validationAttributes('login_id'); ?>
                 value="<?php echo loginEscapeHtml($identifier); ?>"
                 autocomplete="username" aria-describedby="loginNameHelp">
          <button class="clear-field" type="button" aria-label="Clear user name" data-clear="loginName">&times;</button>
        </div>
        <p class="field-help" id="loginNameHelp">
          Students: enter your registration number. Instructors and administrators: enter your employee code.
        </p>
      </div>

      <div class="field-group">
        <div class="field-control has-toggle">
          <label for="password">Password</label>
          <input id="password" name="password" type="password" maxlength="72" required
                 autocomplete="current-password" aria-describedby="passwordHelp">
          <button class="toggle-password" type="button" aria-label="Show password" aria-pressed="false"
                  aria-controls="password" data-toggle-password="password">
            <svg class="icon-eye" xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
              <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5s3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5s-3.879-1.168-5.168-2.457A13 13 0 0 1 1.172 8z"/>
              <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/>
            </svg>
            <svg class="icon-eye-off" xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
              <path d="M13.359 11.238C15.06 9.72 16 8 16 8s-3-5.5-8-5.5a7 7 0 0 0-2.79.588l.77.771A6 6 0 0 1 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755q-.247.248-.517.486z"/>
              <path d="M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823.823a2.5 2.5 0 0 1 2.829 2.829zm-2.943 1.299.822.822a3.5 3.5 0 0 1-4.474-4.474l.823.823a2.5 2.5 0 0 0 2.829 2.829"/>
              <path d="M3.35 5.47q-.27.24-.518.487A13 13 0 0 0 1.172 8l.195.288c.335.48.83 1.12 1.465 1.755C4.121 11.332 5.881 12.5 8 12.5c.716 0 1.39-.133 2.02-.36l.77.772A7 7 0 0 1 8 13.5C3 13.5 0 8 0 8s.939-1.721 2.641-3.238l.708.709zm10.296 8.884-12-12 .708-.708 12 12z"/>
            </svg>
          </button>
          <button class="clear-field" type="button" aria-label="Clear password" data-clear="password">&times;</button>
        </div>
        <p class="field-help" id="passwordHelp">Type your password</p>
      </div>

      <button class="btn-login" type="submit">Login</button>
      <a class="forgot-password" href="admin/resetcredentials.php">Forgot your password?</a>
    </form>
  </main>

  <script src="assets/js/alerts.js"></script>
  <script src="assets/js/common.js" data-page="login.php"></script>
  <script>
    /* Show / hide the password with the eye button. */
    document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
      var input = document.getElementById(button.getAttribute('data-toggle-password'));
      if (!input) return;
      button.addEventListener('click', function () {
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.classList.toggle('is-visible', show);
        button.setAttribute('aria-pressed', show ? 'true' : 'false');
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        input.focus();
      });
    });
  </script>
</body>
</html>
