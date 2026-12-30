# Course Material and Assignment Repository

This PHP/MySQL application is a virtual learning environment for Technical College Warakapola (MIT4301 Independent Study, Topic 18). It organizes courses, semesters, modules, course materials, and assignments, and supports assignment submission, grading, and learning-activity tracking.

## Requirements

- Windows with XAMPP (or another Apache/PHP/MySQL stack)
- PHP with PDO MySQL and the Fileinfo extension enabled
- MySQL
- A database schema compatible with the application

## Run locally

1. Place the repository in the web server's document root, such as `C:\xampp\htdocs`.
2. Start Apache and MySQL from the XAMPP Control Panel.
3. Create the MySQL database and configure its schema. The application expects tables for users and roles, student and instructor profiles, system administrators, courses, semesters, modules, student and instructor module assignments, course materials, assignments, submissions, and activity logs. The schema must also support the optional `form_access` and `password_reset_tokens` tables.
4. Configure the database connection (see below).
5. Open the project through Apache, for example: `http://localhost/Course%20material%20and%20assignment%20repo/`.

**Database setup note:** This repository does not currently include a schema dump or SQL migration files. The application cannot initialize a new database by itself; use a compatible project database before signing in. The `form_access` table is initialized by the administrator's User Privileges page if it does not exist, but the core application tables must already be present.

## Configuration

The database connection defaults to:

| Environment variable | Default |
| --- | --- |
| `DB_HOST` | `localhost` |
| `DB_NAME` | `course_repository_db` |
| `DB_USER` | `root` |
| `DB_PASSWORD` | *(empty)* |

Set these environment variables in the Apache/PHP environment to use different database credentials. Avoid putting production credentials in source control.

Password reset emails additionally require:

- `APP_BASE_URL`: the application's full public base URL, without a trailing slash
- `PASSWORD_RESET_FROM_EMAIL`: the sender address
- Working PHP email delivery configured on the server
- A `password_reset_tokens` table in the database

The reset form uses a one-time link sent to the email address saved on the account. Reset requests identify students by registration number and instructors/administrators by employee code.

## Features by role

### Students

- View courses and modules they are enrolled in.
- Open course pages to view or download materials and assignment files.
- Submit assignment files before or after the deadline; submissions are marked on time or late.
- Review submission status, grades, and instructor feedback.
- View and filter their learning-activity log by action and date.
- View and update their profile.

### Instructors

- View their assigned courses and modules.
- Upload, edit, and delete course materials for assigned modules.
- Create and manage assignments, including deadlines, maximum marks, and submission-size limits.
- Review submissions for their assigned modules and save marks and feedback.
- View and filter student material interactions and assignment-submission timing for their modules.
- View and update their profile.

### Administrators

- Create student and instructor accounts; create administrator accounts while signed in as an administrator.
- Manage student and instructor profiles and update their own administrator profile.
- Create and manage courses, semesters, and modules.
- Enroll students in modules and assign instructors to modules.
- Configure access to application forms by role. Administrators always retain access to login and password reset.
- View student interaction reports across modules.

## Sign-in and file handling

Students sign in with their registration number. Instructors and administrators sign in with their employee code. Passwords are stored as hashes and verified by PHP; account creation requires a password of at least eight characters.

Course materials, assignment files, and submissions support PDF, Word, PowerPoint, Excel, text, and ZIP files. Course materials and assignment uploads are limited to 20 MB each. Student submissions are checked against the size limit configured for the assignment. Files are stored under `uploads/` and opened through access-controlled course pages; ensure the web server can write to the upload folders.

## Main application pages

- `login.php` — sign in
- `admin/signup.php` — create an account
- `admin/resetcredentials.php` — request or complete a password reset
- `course/mycourses.php` — view enrolled or assigned courses
- `course/course.php` — view course materials and assignments; students submit work here
- `course/coursemanagement.php` — manage courses, semesters, and modules
- `course/courseupload.php` — instructors manage course materials and assignments
- `instructor/assignmentsubmissions.php` — instructors grade submissions
- `student/trackstudentactivity.php` — students review their activity
- `instructor/studentinteraction.php` — instructors and authorized administrators view interactions

Access to many pages is controlled by role and, where configured, by the administrator's form-access settings.
