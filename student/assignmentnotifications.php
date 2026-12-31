<?php
declare(strict_types=1);

/* Returns upcoming unsubmitted assignment deadlines for the signed-in student. */
session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');

function assignmentNotificationsReply(int $status, array $payload): void
{
  http_response_code($status);
  echo json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
  exit;
}

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, [
  'options' => ['min_range' => 1],
]);
$userRole = strtolower((string) ($_SESSION['role'] ?? ''));

if ($userId === false) {
  assignmentNotificationsReply(401, ['ok' => false, 'error' => 'Sign in to view assignment deadlines.']);
}
if ($userRole !== 'student') {
  assignmentNotificationsReply(403, ['ok' => false, 'error' => 'Assignment deadline notifications are available to students only.']);
}

try {
  $pdo = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
  $lookup = $pdo->prepare(
    'SELECT a.assignment_id, a.title, a.deadline, c.course_id, c.course_name,
            m.module_id, m.module_code
     FROM students st
     INNER JOIN student_modules sm ON sm.student_id = st.student_id
     INNER JOIN modules m ON m.module_id = sm.module_id
     INNER JOIN semesters sem ON sem.semester_id = m.semester_id
     INNER JOIN courses c ON c.course_id = sem.course_id
     INNER JOIN assignments a ON a.module_id = m.module_id
     LEFT JOIN submissions sub
       ON sub.assignment_id = a.assignment_id AND sub.student_id = st.student_id
     WHERE st.user_id = ?
       AND a.deadline > CURRENT_TIMESTAMP
       AND a.deadline <= DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 7 DAY)
       AND sub.submission_id IS NULL
     ORDER BY a.deadline, a.title
     LIMIT 20'
  );
  $lookup->execute([$userId]);
  assignmentNotificationsReply(200, ['ok' => true, 'notifications' => $lookup->fetchAll()]);
} catch (PDOException $error) {
  error_log('Assignment deadline notification error: ' . $error->getMessage());
  assignmentNotificationsReply(500, ['ok' => false, 'error' => 'Assignment deadlines could not be loaded.']);
}