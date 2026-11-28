# SmartStudy – new features (setup & change list)

## Setup
1. Copy this folder over `C:\xampp\htdocs\SmartStudy` (keep your existing `uploads/` files – they still work).
2. phpMyAdmin -> `smartstudy_db` -> SQL tab -> run `new_features_update.sql` ONCE (after `database_update.sql`).
3. Apache must allow `.htaccess` (default in XAMPP). `uploads/.htaccess` blocks direct URL access to notes;
   files are served only through `download_note.php`.

## New files
profile.php, profile_action.php, change_password.php, edit_note.php, delete_note.php, download_note.php,
quiz_history.php, progress.php, leaderboard.php, edit_quiz.php, delete_quiz.php,
includes/page_shell.php (sidebar/header for new pages, same look as dashboard), includes/notes_helpers.php,
new_features_update.sql, uploads/.htaccess, assets/avatars/.htaccess

## Modified existing files (minimal)
- notes_action.php: CSRF, file type/size validation (was: any file, incl. .php), saves file size/type.
- notes.php: uploader name, Download via download_note.php, Edit/Delete for own notes, CSRF field, flash message.
- quiz_action.php: new `save_result` branch (quizzes were graded in the browser and never saved).
- quizzes.php: Edit/Delete buttons (creator/teacher), saves the result after "Submit Answers".
- dashboard.php: sidebar links to Quiz History, Progress, Leaderboard, Profile.
- auth/firebase_login.php: one line, keeps profile picture in the session.

## Not changed / limitations
- groups.php, group_action.php, group_view.php already had create/join/leave/members – left untouched.
- take_quiz.php / quiz_result.php use hard-coded questions and are not linked from quizzes.php; left untouched.
- flashcard_action.php deletes any flashcard via GET without an owner check (existing issue, not changed).
- Flashcard *studying* is not recorded in the database, so Progress counts flashcards you created only.
- Edit Quiz changes title/description only; questions are added via add_question.php / teacher dashboard.
- Code was written without a PHP/MySQL runtime available: it has NOT been executed. Please run the checklist below.

## Test checklist
Login/logout · profile view/edit/picture · change password (then log in with new one) · upload note (good file,
.php file must be rejected, >10 MB rejected) · edit/delete own note, other user's note must be refused ·
download keeps original name · take a quiz then check Quiz History, Progress, Leaderboard · edit/delete quiz
(history stays) · groups join/leave.
