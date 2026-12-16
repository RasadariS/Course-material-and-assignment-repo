<?php
if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'access.php';

$headerBasePath = isset($headerBasePath) ? $headerBasePath : '../';
$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$userRole = strtolower((string) ($_SESSION['role'] ?? ''));
$isAdminRole = $userId !== false && in_array($userRole, ['admin', 'administrator', 'system administrator'], true);
$profilePath = $headerBasePath . 'login.php';
if ($userId !== false) {
  if (empty($_SESSION['logout_csrf'])) {
    $_SESSION['logout_csrf'] = bin2hex(random_bytes(32));
  }
  if ($userRole === 'student') {
    $profilePath = $headerBasePath . 'admin/studentprofile.php';
  } elseif ($userRole === 'instructor') {
    $profilePath = $headerBasePath . 'admin/instructorprofile.php';
  } elseif ($isAdminRole) {
    $profilePath = $headerBasePath . 'admin/adminprofile.php';
  }
}
$headerCan = function ($key) use ($userId, $userRole) {
  return $userId !== false && formAccessCan($key, $userRole);
};
$headerEscape = function ($value) {
  return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};

/* Which page is open? ("studentprofileview.php" counts as "studentprofile.php".) */
$headerNormalize = function ($path) {
  return preg_replace('/view\.php$/', '.php', ltrim(str_replace('\\', '/', (string) $path), '/'));
};
$headerCurrentPage = $headerNormalize($_SERVER['SCRIPT_NAME'] ?? '');
$headerIsCurrent = function ($path) use ($headerNormalize, $headerCurrentPage) {
  $path = $headerNormalize($path);
  $length = strlen($path);
  return $headerCurrentPage === $path ||
    (strlen($headerCurrentPage) > $length && substr($headerCurrentPage, -($length + 1)) === '/' . $path);
};

/* Menu definition: [label, path, visible?]. Groups with 2+ visible links become dropdowns. */
$headerMenu = [];
if ($userId !== false && in_array($userRole, ['student', 'instructor'], true)) {
  $headerMenu[] = ['link', 'My Courses', 'course/mycourses.php'];
}
/* Student Interactions: its own link for administrators, inside "Academics" for everyone else. */
$interactionsItem = ['Student Interactions', 'instructor/studentinteraction.php', $headerCan('student-interaction-report')];
$academicsItems = [
  ['Course Management', 'course/coursemanagement.php',
    $headerCan('course') || $headerCan('semester') || $headerCan('module')],
  ['Instructor Module Assignment', 'instructor/instructorenrolement.php', $headerCan('instructor-module-assignment')],
  ['Student Module Enrollment', 'student/studentenrolement.php', $headerCan('student-module-enrollment')],
  ['Course Upload', 'course/courseupload.php', $headerCan('material-upload') || $headerCan('assignment-create')],
  ['Assignment Submissions', 'instructor/assignmentsubmissions.php', $userId !== false && $userRole === 'instructor'],
];
if (!$isAdminRole) {
  $academicsItems[] = $interactionsItem;
}
$headerGroups = [
  'User Management' => [
    ['Create User', 'admin/signup.php', $isAdminRole],
    ['Student Profiles', 'admin/studentprofile.php', $userRole !== 'student' && $headerCan('student-profile')],
    ['Instructor Profiles', 'admin/instructorprofile.php', $userRole !== 'instructor' && $headerCan('instructor-profile')],
    ['User Privileges', 'admin/userprevilage.php', $isAdminRole],
  ],
  'Academics' => $academicsItems,
];
foreach ($headerGroups as $groupLabel => $groupItems) {
  $visible = [];
  foreach ($groupItems as $item) {
    if ($item[2]) {
      $visible[] = $item;
    }
  }
  if (count($visible) === 1) {
    $headerMenu[] = ['link', $visible[0][0], $visible[0][1]];
  } elseif (count($visible) > 1) {
    $headerMenu[] = ['dropdown', $groupLabel, $visible];
  }
}
if ($isAdminRole && $interactionsItem[2]) {
  $headerMenu[] = ['link', $interactionsItem[0], $interactionsItem[1]];
}
if ($userId !== false && $userRole === 'student') {
  $headerMenu[] = ['link', 'My Activity', 'student/trackstudentactivity.php'];
}
?>
<header class="site-header">
  <nav class="navbar navbar-expand-lg navbar-light py-2" aria-label="Main">
    <div class="container-fluid px-4">

      <a class="navbar-brand d-flex align-items-center" href="<?php echo $headerEscape($headerBasePath . 'index.php'); ?>">
        <img src="<?php echo $headerEscape($headerBasePath . 'assets/images/DTET logo.jpg'); ?>" alt="DTET home" height="50" class="d-inline-block align-text-top">
      </a>

      <button class="navbar-toggler" type="button" aria-controls="mainNav" aria-expanded="false"
              aria-label="Toggle navigation" data-nav-toggle>
        <span class="navbar-toggler-icon"></span>
      </button>

      <div class="collapse navbar-collapse" id="mainNav">
        <ul class="navbar-nav align-items-lg-center ml-auto">
          <li class="nav-item<?php echo $headerIsCurrent('index.php') ? ' active' : ''; ?>">
            <a class="nav-link px-3<?php echo $headerIsCurrent('index.php') ? ' active' : ''; ?>"
               href="<?php echo $headerEscape($headerBasePath . 'index.php'); ?>"
               <?php echo $headerIsCurrent('index.php') ? 'aria-current="page"' : ''; ?>>Home</a>
          </li>

          <?php foreach ($headerMenu as $entry): ?>
            <?php if ($entry[0] === 'link'): ?>
              <?php $isCurrent = $headerIsCurrent($entry[2]); ?>
              <li class="nav-item<?php echo $isCurrent ? ' active' : ''; ?>">
                <a class="nav-link px-3<?php echo $isCurrent ? ' active' : ''; ?>"
                   href="<?php echo $headerEscape($headerBasePath . $entry[2]); ?>"
                   <?php echo $isCurrent ? 'aria-current="page"' : ''; ?>><?php echo $headerEscape($entry[1]); ?></a>
              </li>
            <?php else: ?>
              <?php
              $groupCurrent = false;
              foreach ($entry[2] as $child) {
                if ($headerIsCurrent($child[1])) {
                  $groupCurrent = true;
                }
              }
              ?>
              <li class="nav-item dropdown<?php echo $groupCurrent ? ' active' : ''; ?>">
                <a class="nav-link dropdown-toggle px-3<?php echo $groupCurrent ? ' active' : ''; ?>" href="#"
                   role="button" aria-haspopup="true" aria-expanded="false" data-nav-dropdown><?php echo $headerEscape($entry[1]); ?></a>
                <div class="dropdown-menu dropdown-menu-right">
                  <?php foreach ($entry[2] as $child): ?>
                    <?php $childCurrent = $headerIsCurrent($child[1]); ?>
                    <a class="dropdown-item<?php echo $childCurrent ? ' active' : ''; ?>"
                       href="<?php echo $headerEscape($headerBasePath . $child[1]); ?>"
                       <?php echo $childCurrent ? 'aria-current="page"' : ''; ?>><?php echo $headerEscape($child[0]); ?></a>
                  <?php endforeach; ?>
                </div>
              </li>
            <?php endif; ?>
          <?php endforeach; ?>

          <li class="nav-item mx-lg-2">
            <img src="<?php echo $headerEscape($headerBasePath . 'assets/images/bell-fill.svg'); ?>" alt="Notifications" id="bellBtn"
                 class="common-inline-layouts-header-html-1">
          </li>

          <li class="nav-item">
            <a class="user-box" href="<?php echo $headerEscape($profilePath); ?>" aria-label="<?php echo $userId !== false ? 'User profile' : 'Sign in'; ?>">
              <img src="<?php echo $headerEscape($headerBasePath . 'assets/images/person-fill.svg'); ?>" alt="User profile" class="common-inline-layouts-header-html-2">
            </a>
          </li>
          <?php if ($userId !== false): ?>
            <li class="nav-item">
              <form action="<?php echo $headerEscape($headerBasePath . 'logout.php'); ?>" method="post" class="mb-0">
                <input type="hidden" name="csrf_token" value="<?php echo $headerEscape($_SESSION['logout_csrf']); ?>">
                <button class="nav-link btn btn-link px-3" type="submit">Logout</button>
              </form>
            </li>
          <?php endif; ?>
        </ul>
      </div>

    </div>
  </nav>
</header>
<script>
  /* Menu behaviour without jQuery: hamburger toggle + dropdowns. */
  (function () {
    var nav = document.getElementById('mainNav');
    var toggler = document.querySelector('[data-nav-toggle]');
    if (!nav || !toggler || nav.getAttribute('data-ready')) return;
    nav.setAttribute('data-ready', '1');

    toggler.addEventListener('click', function () {
      var open = nav.classList.toggle('show');
      toggler.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    var toggles = nav.querySelectorAll('[data-nav-dropdown]');
    function setOpen(toggle, open) {
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      toggle.parentNode.classList.toggle('show', open);
      toggle.nextElementSibling.classList.toggle('show', open);
    }
    function closeAll(except) {
      toggles.forEach(function (toggle) {
        if (toggle !== except) setOpen(toggle, false);
      });
    }
    toggles.forEach(function (toggle) {
      toggle.addEventListener('click', function (event) {
        event.preventDefault();
        var open = toggle.getAttribute('aria-expanded') !== 'true';
        closeAll(toggle);
        setOpen(toggle, open);
      });
    });
    document.addEventListener('click', function (event) {
      if (!nav.contains(event.target)) closeAll(null);
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') closeAll(null);
    });
  }());
</script>