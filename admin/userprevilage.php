<?php
declare(strict_types=1);

/* Lets administrators save per-role access to application forms. */
session_start();

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'access.php';

function privilegeEscape($value): string
{
  return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$userRole = strtolower((string) ($_SESSION['role'] ?? ''));

if ($userId === false) {
  header('Location: ../login.php');
  exit;
}

if (!in_array($userRole, ['admin', 'administrator', 'system administrator'], true)) {
  http_response_code(403);
  exit('This page is available to administrators only.');
}

if (empty($_SESSION['form_access_csrf'])) {
  $_SESSION['form_access_csrf'] = bin2hex(random_bytes(32));
}

/* Save one tick (called by the page's JavaScript). */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  header('Content-Type: application/json; charset=UTF-8');

  $reply = function (int $status, array $body): void {
    http_response_code($status);
    echo json_encode($body);
    exit;
  };

  $token = $_POST['csrf_token'] ?? '';
  if (!is_string($token) || !hash_equals($_SESSION['form_access_csrf'], $token)) {
    $reply(400, ['ok' => false, 'error' => 'Your session expired. Reload the page and try again.']);
  }

  $formKey = is_string($_POST['form_key'] ?? null) ? $_POST['form_key'] : '';
  $role = is_string($_POST['role'] ?? null) ? $_POST['role'] : '';
  $allowedValue = $_POST['allowed'] ?? '';
  if (!in_array($allowedValue, ['0', '1'], true)) {
    $reply(400, ['ok' => false, 'error' => 'Invalid selection.']);
  }

  try {
    $pdo = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
    formAccessEnsureTable($pdo);
    formAccessSave($pdo, $formKey, $role, $allowedValue === '1', $userId);
    $reply(200, ['ok' => true]);
  } catch (InvalidArgumentException $error) {
    $reply(400, ['ok' => false, 'error' => $error->getMessage()]);
  } catch (PDOException $error) {
    error_log('Form access save error: ' . $error->getMessage());
    $reply(500, ['ok' => false, 'error' => 'The change could not be saved. Check the database and PHP error log.']);
  }
}

$loadError = '';
try {
  $pdo = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
  formAccessEnsureTable($pdo);
  $matrix = formAccessMatrix($pdo, true);
} catch (PDOException $error) {
  error_log('Form access load error: ' . $error->getMessage());
  $matrix = formAccessDefaults();
  $loadError = 'The saved permissions could not be loaded, so the built-in defaults are shown. Changes cannot be saved until the database is fixed.';
}

$roleHeadings = ['student' => 'Student', 'instructor' => 'Instructor', 'admin' => 'Administrator'];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>User Privileges - DTET</title>
  <link rel="icon" type="image/png" sizes="32x32" href="../assets/images/favicon-32.png?v=1">
  <link rel="icon" type="image/x-icon" href="../assets/images/favicon.ico?v=1">
  <link rel="apple-touch-icon" href="../assets/images/apple-touch-icon.png?v=1">
  <link href="../assets/css/bootstrap.min.css" rel="stylesheet">

  <link href="../assets/css/common.css" rel="stylesheet">
</head>
<body class="bg-light d-flex flex-column min-vh-100 page-admin-userprevilage-php">
  <?php
  $headerBasePath = '../';
  require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'layouts' . DIRECTORY_SEPARATOR . 'header.php';
  ?>

  <main class="container-fluid px-4 py-4 flex-fill">
    <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
      <div>
        <h1 class="page-title mb-1">Form Access by Role</h1>
        <p class="text-muted mb-0">Tick a box to give that role access to the form. Each change is saved to the database immediately.</p>
      </div>
      <span class="badge badge-primary">Admin only</span>
    </div>

    <?php if ($loadError !== ''): ?>
      <div class="alert alert-danger" role="alert"><?php echo privilegeEscape($loadError); ?></div>
    <?php endif; ?>
    <div class="alert d-none" id="pageStatus" role="status" aria-live="polite"></div>

    <section class="card shadow-sm" aria-labelledby="formAccessHeading">
      <div class="card-header bg-white">
        <h2 class="h5 mb-0" id="formAccessHeading">HTML Forms</h2>
      </div>
      <div class="table-responsive">
        <table class="table table-hover form-access-table mb-0"
               data-csrf="<?php echo privilegeEscape($_SESSION['form_access_csrf']); ?>">
          <thead class="thead-light">
            <tr>
              <th class="form-access-name" scope="col">HTML Form</th>
              <?php foreach ($roleHeadings as $heading): ?>
                <th scope="col"><?php echo privilegeEscape($heading); ?></th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach (formAccessForms() as $formKey => $form): ?>
              <tr>
                <th class="form-access-name" scope="row">
                  <a href="<?php echo privilegeEscape($form['link']); ?>"><?php echo privilegeEscape($form['label']); ?></a>
                </th>
                <?php foreach ($roleHeadings as $role => $heading): ?>
                  <?php $locked = formAccessLocked($formKey, $role); ?>
                  <td>
                    <input class="form-access-checkbox" type="checkbox"
                           data-form="<?php echo privilegeEscape($formKey); ?>"
                           data-role="<?php echo privilegeEscape($role); ?>"
                           aria-label="<?php echo privilegeEscape($heading . ' access to ' . $form['label']); ?>"
                           <?php echo !empty($matrix[$formKey][$role]) || $locked ? 'checked' : ''; ?>
                           <?php echo $locked ? 'disabled title="Administrators always keep this access"' : ''; ?>>
                  </td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="card-footer bg-white small text-muted">
        Administrators always keep Login and Password reset so they cannot lock themselves out.
        A role can only use a form that matches its own data (for example, an instructor needs an instructor profile to upload materials).
      </div>
    </section>
  </main>

  <?php require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'layouts' . DIRECTORY_SEPARATOR . 'footer.php'; ?>

  <script>
    (function () {
      var table = document.querySelector('.form-access-table');
      var status = document.getElementById('pageStatus');
      var footerYear = document.getElementById('footerYear');
      if (footerYear) footerYear.textContent = new Date().getFullYear();

      function show(message, type) {
        status.textContent = message;
        status.className = 'alert alert-' + type;
      }

      document.querySelectorAll('.form-access-checkbox').forEach(function (checkbox) {
        checkbox.addEventListener('change', function () {
          var allowed = checkbox.checked;
          var label = checkbox.getAttribute('aria-label');
          checkbox.disabled = true;

          var body = new URLSearchParams();
          body.set('csrf_token', table.getAttribute('data-csrf'));
          body.set('form_key', checkbox.getAttribute('data-form'));
          body.set('role', checkbox.getAttribute('data-role'));
          body.set('allowed', allowed ? '1' : '0');

          fetch('userprevilage.php', {
            method: 'POST',
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin',
            body: body
          })
            .then(function (response) {
              return response.json().then(function (data) {
                if (!response.ok || !data.ok) throw new Error(data.error || 'The change could not be saved.');
              });
            })
            .then(function () {
              show('Saved: ' + label + (allowed ? ' granted.' : ' removed.'), 'success');
            })
            .catch(function (error) {
              checkbox.checked = !allowed;
              show(error.message || 'The change could not be saved.', 'danger');
            })
            .then(function () {
              checkbox.disabled = false;
            });
        });
      });
    }());
  </script>
</body>
</html>
