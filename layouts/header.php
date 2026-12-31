<?php
/* Shared role-aware navigation, profile link, and logout form for application pages. */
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
  <nav class="navbar lg:navbar-expand" aria-label="Main">
    <div class="container-fluid">

      <a class="navbar-brand" href="<?php echo $headerEscape($headerBasePath . 'index.php'); ?>">
        <img src="<?php echo $headerEscape($headerBasePath . 'assets/images/DTET logo.jpg'); ?>" alt="DTET home" height="50">
      </a>

      <button class="btn-icon navbar-toggler" type="button" data-bs-toggle="drawer" data-bs-target="#navbarDrawer"
              aria-controls="navbarDrawer" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon" aria-hidden="true"></span>
      </button>

      <dialog class="drawer drawer-end" id="navbarDrawer" aria-labelledby="navbarDrawerLabel">
        <div class="drawer-header">
          <h5 class="drawer-title" id="navbarDrawerLabel">Menu</h5>
          <button type="button" class="btn-close" data-bs-dismiss="drawer" aria-label="Close"></button>
        </div>
        <div class="drawer-body">
          <ul class="nav navbar-nav ms-auto">
            <li class="nav-item">
              <a class="nav-link<?php echo $headerIsCurrent('index.php') ? ' active' : ''; ?>"
                 href="<?php echo $headerEscape($headerBasePath . 'index.php'); ?>"
                 <?php echo $headerIsCurrent('index.php') ? 'aria-current="page"' : ''; ?>>Home</a>
            </li>

            <?php foreach ($headerMenu as $entry): ?>
              <?php if ($entry[0] === 'link'): ?>
                <?php $isCurrent = $headerIsCurrent($entry[2]); ?>
                <li class="nav-item">
                  <a class="nav-link<?php echo $isCurrent ? ' active' : ''; ?>"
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
                <li class="nav-item">
                  <button class="nav-link<?php echo $groupCurrent ? ' active' : ''; ?>" type="button"
                          data-bs-toggle="menu" aria-expanded="false"><?php echo $headerEscape($entry[1]); ?></button>
                  <div class="menu">
                    <?php foreach ($entry[2] as $child): ?>
                      <?php $childCurrent = $headerIsCurrent($child[1]); ?>
                      <a class="menu-item<?php echo $childCurrent ? ' active' : ''; ?>"
                         href="<?php echo $headerEscape($headerBasePath . $child[1]); ?>"
                         <?php echo $childCurrent ? 'aria-current="page"' : ''; ?>><?php echo $headerEscape($child[0]); ?></a>
                    <?php endforeach; ?>
                  </div>
                </li>
              <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($userId !== false && $userRole === 'student'): ?>
              <li class="nav-item nav-item-icon deadline-notifications">
                <button class="notification-button" id="bellBtn" type="button" aria-label="Assignment deadline notifications"
                        aria-haspopup="true" aria-expanded="false" aria-controls="deadlineNotificationsPanel"
                        data-endpoint="<?php echo $headerEscape($headerBasePath . 'student/assignmentnotifications.php'); ?>"
                        data-course-path="<?php echo $headerEscape($headerBasePath . 'course/course.php'); ?>">
                  <img src="<?php echo $headerEscape($headerBasePath . 'assets/images/bell-fill.svg'); ?>" alt="" aria-hidden="true"
                       class="common-inline-layouts-header-html-1">
                  <span class="notification-count" id="deadlineNotificationCount" hidden></span>
                </button>
                <section class="notification-panel" id="deadlineNotificationsPanel" hidden
                         aria-labelledby="deadlineNotificationsTitle">
                  <h2 class="notification-heading" id="deadlineNotificationsTitle">Upcoming deadlines</h2>
                  <p class="notification-status" id="deadlineNotificationStatus" role="status" aria-live="polite">Loading deadlines...</p>
                  <ul class="notification-list" id="deadlineNotificationList"></ul>
                </section>
              </li>
            <?php endif; ?>

            <li class="nav-item nav-item-icon">
              <a class="user-box" href="<?php echo $headerEscape($profilePath); ?>" aria-label="<?php echo $userId !== false ? 'User profile' : 'Sign in'; ?>">
                <img src="<?php echo $headerEscape($headerBasePath . 'assets/images/person-fill.svg'); ?>" alt="User profile" class="common-inline-layouts-header-html-2">
              </a>
            </li>

            <?php if ($userId !== false): ?>
              <li class="nav-item">
                <form action="<?php echo $headerEscape($headerBasePath . 'logout.php'); ?>" method="post" class="mb-0">
                  <input type="hidden" name="csrf_token" value="<?php echo $headerEscape($_SESSION['logout_csrf']); ?>">
                  <button class="nav-link" type="submit">Logout</button>
                </form>
              </li>
            <?php endif; ?>
          </ul>
        </div>
      </dialog>

    </div>
  </nav>
</header>
<script>
  /* Navbar behaviour (drawer + menus) without jQuery or the Bootstrap 6 alpha scripts. */
  (function () {
    var nav = document.querySelector('.site-header .navbar');
    if (!nav || nav.getAttribute('data-ready')) return;
    nav.setAttribute('data-ready', '1');

    var drawer = nav.querySelector('dialog.drawer');
    var toggler = nav.querySelector('[data-bs-toggle="drawer"]');
    var wide = window.matchMedia('(min-width: 992px)');

    function openDrawer() {
      if (typeof drawer.showModal === 'function') drawer.showModal(); else drawer.setAttribute('open', '');
      toggler.setAttribute('aria-expanded', 'true');
    }
    function closeDrawer() {
      if (typeof drawer.close === 'function') drawer.close(); else drawer.removeAttribute('open');
      toggler.setAttribute('aria-expanded', 'false');
    }
    toggler.setAttribute('aria-expanded', 'false');
    toggler.addEventListener('click', openDrawer);
    nav.querySelectorAll('[data-bs-dismiss="drawer"]').forEach(function (button) {
      button.addEventListener('click', closeDrawer);
    });
    drawer.addEventListener('click', function (event) {      /* click on the dimmed backdrop */
      if (event.target === drawer) closeDrawer();
    });
    drawer.addEventListener('close', function () { toggler.setAttribute('aria-expanded', 'false'); });
    wide.addEventListener('change', function () { if (wide.matches && drawer.open) closeDrawer(); });

    var toggles = nav.querySelectorAll('[data-bs-toggle="menu"]');
    function setMenu(toggle, open) {
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      toggle.nextElementSibling.classList.toggle('show', open);
    }
    function closeMenus(except) {
      toggles.forEach(function (toggle) { if (toggle !== except) setMenu(toggle, false); });
    }
    toggles.forEach(function (toggle) {
      toggle.addEventListener('click', function (event) {
        event.stopPropagation();
        var open = toggle.getAttribute('aria-expanded') !== 'true';
        closeMenus(toggle);
        setMenu(toggle, open);
      });
    });
    document.addEventListener('click', function (event) {
      if (!nav.contains(event.target) || !event.target.closest('.nav-item')) closeMenus(null);
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') closeMenus(null);
    });
  }());
</script>
<script src="<?php echo $headerEscape($headerBasePath . 'assets/js/alerts.js'); ?>"></script>
<?php if ($userId !== false && $userRole === 'student'): ?>
  <script src="<?php echo $headerEscape($headerBasePath . 'assets/js/notifications.js'); ?>"></script>
<?php endif; ?>
