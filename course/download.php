<?php
declare(strict_types=1);

session_start();

/*
 * Authorised file gateway for course materials and assignment files.
 * It checks the signed-in user's access, records the view/download in
 * activity_logs (read by student/trackstudentactivity.php and
 * instructor/studentinteraction.php) and then streams the file.
 *
 * Usage: download.php?type=material|assignment&id=123[&download=1]
 */

function downloadFail(int $status, string $message): void
{
  http_response_code($status);
  header('Content-Type: text/plain; charset=UTF-8');
  exit($message);
}

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($userId === false) {
  header('Location: ../login.php');
  exit;
}

$userRole = strtolower((string) ($_SESSION['role'] ?? ''));
$isAdministrator = in_array($userRole, ['admin', 'administrator', 'system administrator'], true);
$type = is_string($_GET['type'] ?? null) ? $_GET['type'] : '';
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$forceDownload = ($_GET['download'] ?? '') === '1';

if (!in_array($type, ['material', 'assignment'], true) || $id === false) {
  downloadFail(400, 'Invalid file request.');
}
if (!in_array($userRole, ['student', 'instructor'], true) && !$isAdministrator) {
  downloadFail(403, 'Your account cannot open course files.');
}

try {
  $pdo = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';

  if ($type === 'material') {
    $lookup = $pdo->prepare('SELECT module_id, file_path FROM course_materials WHERE material_id = ? LIMIT 1');
  } else {
    $lookup = $pdo->prepare('SELECT module_id, file_path FROM assignments WHERE assignment_id = ? LIMIT 1');
  }
  $lookup->execute([$id]);
  $record = $lookup->fetch();
  if (!$record || !is_string($record['file_path'])) {
    downloadFail(404, 'File not found.');
  }
  $moduleId = (int) $record['module_id'];

  $studentId = null;
  if ($userRole === 'student') {
    $studentLookup = $pdo->prepare('SELECT student_id FROM students WHERE user_id = ? LIMIT 1');
    $studentLookup->execute([$userId]);
    $studentId = $studentLookup->fetchColumn();
    $access = false;
    if ($studentId !== false) {
      $access = $pdo->prepare('SELECT 1 FROM student_modules WHERE student_id = ? AND module_id = ? LIMIT 1');
      $access->execute([$studentId, $moduleId]);
      $access = $access->fetchColumn() !== false;
    }
    if (!$access) {
      downloadFail(403, 'You are not enrolled in this module.');
    }
  } elseif ($userRole === 'instructor') {
    $access = $pdo->prepare(
      'SELECT 1 FROM instructor_modules im
       INNER JOIN instructors i ON i.instructor_id = im.instructor_id
       WHERE i.user_id = ? AND im.module_id = ? LIMIT 1'
    );
    $access->execute([$userId, $moduleId]);
    if ($access->fetchColumn() === false) {
      downloadFail(403, 'This module is not assigned to you.');
    }
  }

  $folder = $type === 'material' ? 'course_materials' : 'assignments';
  $relativePath = $record['file_path'];
  if (!preg_match('#^uploads/' . $folder . '/[a-f0-9]{32}\.(pdf|doc|docx|ppt|pptx|xls|xlsx|txt|zip)$#D', $relativePath, $m)) {
    downloadFail(404, 'File not found.');
  }
  $absolutePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
  if (!is_file($absolutePath)) {
    downloadFail(404, 'File not found.');
  }

  // Log student activity; a logging failure must never block the file.
  if ($userRole === 'student') {
    try {
      $actionType = $type === 'material'
        ? ($forceDownload ? 'material_download' : 'material_view')
        : 'assignment_download';
      $log = $pdo->prepare(
        'INSERT INTO activity_logs (user_id, material_id, assignment_id, action_type, ip_address)
         VALUES (?, ?, ?, ?, ?)'
      );
      $log->execute([
        $userId,
        $type === 'material' ? $id : null,
        $type === 'assignment' ? $id : null,
        $actionType,
        substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
      ]);
    } catch (PDOException $error) {
      error_log('Activity log error: ' . $error->getMessage());
    }
  }
} catch (PDOException $error) {
  error_log('File download database error: ' . $error->getMessage());
  downloadFail(500, 'The file could not be opened.');
}

$extension = strtolower($m[1]);
$inlineTypes = ['pdf' => 'application/pdf', 'txt' => 'text/plain; charset=UTF-8'];
$downloadName = ($type === 'material' ? 'material-' : 'assignment-') . $id . '.' . $extension;

header('X-Content-Type-Options: nosniff');
if (!$forceDownload && isset($inlineTypes[$extension])) {
  header('Content-Type: ' . $inlineTypes[$extension]);
  header('Content-Disposition: inline; filename="' . $downloadName . '"');
} else {
  header('Content-Type: application/octet-stream');
  header('Content-Disposition: attachment; filename="' . $downloadName . '"');
}
header('Content-Length: ' . (string) filesize($absolutePath));
readfile($absolutePath);
exit;
