<?php
/* Lists the courses and modules enrolled by the student or assigned to the instructor. */
session_start();

function myCoursesEscape($value): string
{
  return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, [
  'options' => ['min_range' => 1],
]);

if ($userId === false) {
  header('Location: ../login.php');
  exit;
}

$courses = [];
$errorMessage = '';
$userRole = strtolower((string) ($_SESSION['role'] ?? ''));

if (!in_array($userRole, ['student', 'instructor'], true)) {
  http_response_code(403);
  $errorMessage = 'This page is available to student and instructor accounts only.';
} else {
  try {
    $pdo = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
    $courseRows = [];
    if ($userRole === 'student') {
      $courseLookup = $pdo->prepare(
        'SELECT c.course_id, c.course_code, c.course_name,
                s.semester_number, m.module_id, m.module_code, m.module_name
         FROM students st
         INNER JOIN student_modules sm ON sm.student_id = st.student_id
         INNER JOIN modules m ON m.module_id = sm.module_id
         INNER JOIN semesters s ON s.semester_id = m.semester_id
         INNER JOIN courses c ON c.course_id = s.course_id
         WHERE st.user_id = ?
         ORDER BY c.course_name, s.semester_number, m.module_name'
      );
      $courseLookup->execute([$userId]);
      $courseRows = $courseLookup->fetchAll();
    } else {
      $instructorLookup = $pdo->prepare('SELECT instructor_id FROM instructors WHERE user_id = ? LIMIT 1');
      $instructorLookup->execute([$userId]);
      $instructorId = $instructorLookup->fetchColumn();

      if ($instructorId === false) {
        http_response_code(404);
        $errorMessage = 'No instructor profile was found for this account.';
      } else {
        $courseLookup = $pdo->prepare(
          'SELECT c.course_id, c.course_code, c.course_name,
                  s.semester_number, m.module_id, m.module_code, m.module_name
           FROM instructor_modules im
           INNER JOIN modules m ON m.module_id = im.module_id
           INNER JOIN semesters s ON s.semester_id = m.semester_id
           INNER JOIN courses c ON c.course_id = s.course_id
           WHERE im.instructor_id = ?
           ORDER BY c.course_name, s.semester_number, m.module_name'
        );
        $courseLookup->execute([$instructorId]);
        $courseRows = $courseLookup->fetchAll();
      }
    }

    foreach ($courseRows as $row) {
      $courseId = (int) $row['course_id'];

      if (!isset($courses[$courseId])) {
        $courses[$courseId] = [
          'course_code' => $row['course_code'],
          'course_name' => $row['course_name'],
          'modules' => [],
        ];
      }

      $courses[$courseId]['modules'][] = [
        'module_id' => (int) $row['module_id'],
        'semester_number' => $row['semester_number'],
        'module_code' => $row['module_code'],
        'module_name' => $row['module_name'],
      ];
    }
  } catch (PDOException $error) {
    error_log('My courses database error: ' . $error->getMessage());
    http_response_code(500);
    $errorMessage = 'Your courses could not be loaded. Check the database setup and PHP error log.';
  }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My Courses - DTET</title>
  <link rel="icon" type="image/png" sizes="32x32" href="../assets/images/favicon-32.png?v=1">
  <link rel="icon" type="image/x-icon" href="../assets/images/favicon.ico?v=1">
  <link rel="apple-touch-icon" href="../assets/images/apple-touch-icon.png?v=1">
  <link href="../assets/css/bootstrap.min.css" rel="stylesheet">
  <link href="../assets/css/common.css" rel="stylesheet">
</head>
<body class="bg-white d-flex flex-column min-vh-100 page-course-mycourses-php">
  <?php
  $headerBasePath = '../';
  require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'layouts' . DIRECTORY_SEPARATOR . 'header.php';
  ?>

  <main class="container-fluid px-5 py-4 flex-fill">
    <h1 class="page-title">My Courses</h1>
    <p class="page-subtitle">Course Overview</p>

    <?php if ($errorMessage !== ''): ?>
      <div class="alert alert-danger" role="alert"><?php echo myCoursesEscape($errorMessage); ?></div>
    <?php elseif (!$courses): ?>
      <p class="text-muted" role="status">
        <?php echo $userRole === 'instructor'
          ? 'No modules are assigned to your instructor account yet.'
          : 'You are not enrolled in any modules yet.'; ?>
      </p>
    <?php else: ?>
      <?php foreach ($courses as $courseId => $course): ?>
        <section class="course-group" aria-labelledby="course-<?php echo (int) $courseId; ?>">
          <h2 class="course-heading" id="course-<?php echo (int) $courseId; ?>">
            <?php echo myCoursesEscape($course['course_name']); ?>
            <span class="course-heading-code"><?php echo myCoursesEscape($course['course_code']); ?></span>
          </h2>

          <div class="course-row">
            <?php foreach ($course['modules'] as $module): ?>
              <a href="course.php?course_id=<?php echo (int) $courseId; ?>&amp;module_id=<?php echo (int) $module['module_id']; ?>" class="card border-success module-card"
                 aria-label="<?php echo myCoursesEscape($module['module_code'] . ' ' . $module['module_name'] . ', semester ' . $module['semester_number']); ?>">
                <img src="../assets/images/hat.jpg" class="card-img-top" alt="">
                <div class="card-body">
                  <span class="badge badge-success module-semester">Semester <?php echo myCoursesEscape($module['semester_number']); ?></span>
                  <h3 class="card-title"><?php echo myCoursesEscape($module['module_name']); ?></h3>
                  <p class="module-code"><?php echo myCoursesEscape($module['module_code']); ?></p>
                </div>
              </a>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endforeach; ?>
    <?php endif; ?>
  </main>

  <?php require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'layouts' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
</body>
</html>
