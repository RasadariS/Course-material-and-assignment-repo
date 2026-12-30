<?php
/* Public landing page; the shared navigation changes according to the active session. */
session_start();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=1024">
  <title>Welcome - DTET</title>
  <link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32.png?v=1">
  <link rel="icon" type="image/x-icon" href="assets/images/favicon.ico?v=1">
  <link rel="apple-touch-icon" href="assets/images/apple-touch-icon.png?v=1">

  <!-- Bootstrap CSS from local assets folder -->
  <link href="assets/css/bootstrap.min.css" rel="stylesheet">


  <link href="assets/css/common.css" rel="stylesheet">
</head>
<body class="bg-white page-index-html">

  <?php
  $headerBasePath = '';
  require __DIR__ . DIRECTORY_SEPARATOR . 'layouts' . DIRECTORY_SEPARATOR . 'header.php';
  ?>

  <!-- Main Content -->
  <main>
    <!-- H1 Text Section Above the Image -->
    <div class="container-fluid px-4 py-4 text-center bg-white">
      <h1 class="h3 font-weight-bold mb-0">
        Welcome...!!<br>
        Technical College Warakapola Virtual Learning Environment
      </h1>
    </div>

    <!-- Full Area Image Section -->
    <div class="hero-container">
      <img src="assets/images/Front.jpg" alt="Welcome" class="hero-image">
    </div>
  </main>

  <?php require __DIR__ . DIRECTORY_SEPARATOR . 'layouts' . DIRECTORY_SEPARATOR . 'footer.php'; ?>

  <!-- Pure JavaScript to load header and footer partials -->
  <script src="assets/js/common.js" data-page="index.php"></script>

</body>
</html>