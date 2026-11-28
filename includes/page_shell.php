<?php
// includes/page_shell.php
// Shared page frame (sidebar + top header) for the NEW SmartStudy pages.
// It reproduces the look of dashboard.php / notes.php (same colours, fonts, sidebar, pills)
// so the new pages match the existing ones without copying the layout into every file.
//
// Usage in a page:
//   require_once 'includes/auth_check.php';
//   require_once 'includes/page_shell.php';
//   shell_head('Page title', 'progress');   // second argument = which sidebar link is highlighted
//   ... page content ...
//   shell_foot();
require_once __DIR__ . '/helpers.php';

/** Small helper: URL of the logged-in user's avatar (or null) */
function shell_avatar_url(?string $path): ?string
{
    if ($path && preg_match('#^assets/avatars/[A-Za-z0-9_.-]+$#', $path)) {
        return $path;
    }
    return null;
}

function shell_head(string $title, string $active = ''): void
{
    $role   = $_SESSION['role'] ?? 'student';
    $home   = home_for_role($role);
    $name   = $_SESSION['full_name'] ?? 'Student';
    $avatar = shell_avatar_url($_SESSION['profile_image'] ?? null);

    $links = [
        'dashboard'    => [$home,                'bi-grid-1x2',          'Dashboard'],
        'notes'        => ['notes.php',          'bi-journal-text',      'Notes &amp; Materials'],
        'groups'       => ['groups.php',         'bi-people',            'Study Groups'],
        'quizzes'      => ['quizzes.php',        'bi-file-earmark-text', 'Quiz'],
        'flashcards'   => ['flashcards.php',     'bi-card-text',         'Flashcards'],
        'quiz_history' => ['quiz_history.php',   'bi-clock-history',     'Quiz History'],
        'progress'     => ['progress.php',       'bi-graph-up-arrow',    'Learning Progress'],
        'leaderboard'  => ['leaderboard.php',    'bi-trophy',            'Leaderboard'],
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo e($title); ?> – SmartStudy</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    :root { --primary-color: #6366f1; --primary-hover: #4f46e5; --bg-light: #f8fafc; --sidebar-width: 260px; }
    body { background-color: var(--bg-light); font-family: 'Inter', system-ui, -apple-system, sans-serif; color: #334155; }
    .app-container { display: flex; min-height: 100vh; }
    .sidebar { width: var(--sidebar-width); background-color: #ffffff; border-right: 1px solid #e2e8f0; display: flex; flex-direction: column; justify-content: space-between; position: fixed; top: 0; bottom: 0; left: 0; z-index: 1000; padding: 1.5rem 1rem; overflow-y: auto; }
    .main-wrapper { margin-left: var(--sidebar-width); flex: 1; display: flex; flex-direction: column; min-width: 0; }
    .nav-pill-link { display: flex; align-items: center; gap: 12px; padding: 10px 16px; color: #64748b; font-weight: 500; border-radius: 12px; text-decoration: none; transition: all 0.2s ease; margin-bottom: 4px; }
    .nav-pill-link:hover { color: var(--primary-color); background-color: #f1f5f9; }
    .nav-pill-link.active { background-color: var(--primary-color); color: #ffffff; }
    .top-header { background: #ffffff; border-bottom: 1px solid #e2e8f0; padding: 12px 32px; display: flex; align-items: center; justify-content: space-between; }
    .stat-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 20px; height: 100%; }
    .panel-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 24px; }
    .btn-brand { background-color: var(--primary-color); border: none; color: #fff; }
    .btn-brand:hover { background-color: var(--primary-hover); color: #fff; }
    .avatar-img { width: 28px; height: 28px; border-radius: 50%; object-fit: cover; }
    @media (max-width: 991.98px) {
      .app-container { flex-direction: column; }
      .sidebar { position: static; width: 100%; border-right: 0; border-bottom: 1px solid #e2e8f0; padding: 1rem; }
      .main-wrapper { margin-left: 0; }
      .top-header { padding: 12px 16px; }
    }
  </style>
</head>
<body>
<div class="app-container">
  <aside class="sidebar">
    <div>
      <a href="<?php echo e($home); ?>" class="d-flex align-items-center gap-2 text-decoration-none text-dark mb-4 px-2">
        <span class="badge bg-primary rounded-3 p-2" style="background-color: var(--primary-color) !important;"><i class="bi bi-journal-bookmark-fill fs-5 text-white"></i></span>
        <span class="fw-bold fs-5 tracking-tight" style="color: var(--primary-color);">SmartStudy</span>
      </a>
      <nav>
        <?php foreach ($links as $key => [$href, $icon, $label]): ?>
          <a href="<?php echo e($href); ?>" class="nav-pill-link<?php echo $key === $active ? ' active' : ''; ?>"><i class="bi <?php echo $icon; ?>"></i> <?php echo $label; ?></a>
        <?php endforeach; ?>
      </nav>
    </div>
    <div>
      <a href="profile.php" class="nav-pill-link<?php echo $active === 'profile' ? ' active' : ''; ?>"><i class="bi bi-person-circle"></i> My Profile</a>
      <a href="auth/logout.php" class="nav-pill-link text-danger"><i class="bi bi-box-arrow-right"></i> Log Out</a>
    </div>
  </aside>

  <div class="main-wrapper">
    <header class="top-header">
      <span class="text-muted small d-none d-md-inline">SmartStudy – Student Learning &amp; Collaboration Platform</span>
      <a href="profile.php" class="d-flex align-items-center gap-2 bg-light px-3 py-1 rounded-pill border text-decoration-none ms-auto">
        <?php if ($avatar): ?>
          <img src="<?php echo e($avatar); ?>" alt="" class="avatar-img">
        <?php else: ?>
          <i class="bi bi-person-circle fs-5 text-secondary"></i>
        <?php endif; ?>
        <span class="fw-semibold small text-dark"><?php echo e($name); ?></span>
      </a>
    </header>
    <main class="p-4 p-xl-5">
<?php
    echo flash_html();
}

function shell_foot(): void
{
    ?>
    </main>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php
}
