<?php
// includes/teacher_sidebar.php
// Preserves the exact Teacher Portal sidebar design from teacher_dashboard.php
function render_teacher_sidebar(PDO $pdo, string $activePage): void
{
    $pendingCount = pending_reports_count($pdo);
    $isAccAdmin = is_account_admin($pdo);
    ?>
    <aside class="sidebar">
      <div>
        <a href="teacher_dashboard.php" class="d-flex align-items-center gap-2 text-decoration-none text-dark mb-4 px-2">
          <span class="badge bg-primary rounded-3 p-2" style="background-color: var(--primary-color) !important;"><i class="bi bi-shield-lock-fill fs-5 text-white"></i></span>
          <span class="fw-bold fs-5" style="color: var(--primary-color);">Teacher Portal</span>
        </a>
        <nav>
          <a href="teacher_dashboard.php" class="nav-pill-link <?php echo $activePage === 'dashboard' ? 'active' : ''; ?>">
            <i class="bi bi-speedometer2"></i> Teacher Dashboard
          </a>
          <a href="manage_students.php" class="nav-pill-link <?php echo $activePage === 'students' ? 'active' : ''; ?>">
            <i class="bi bi-person-gear"></i> Manage Students
          </a>
          <a href="content_moderation.php" class="nav-pill-link <?php echo $activePage === 'moderation' ? 'active' : ''; ?>">
            <i class="bi bi-shield-check"></i> Content Moderation
          </a>
          <a href="admin_reports.php" class="nav-pill-link <?php echo $activePage === 'reports' ? 'active' : ''; ?>">
            <i class="bi bi-flag"></i>
            <span class="flex-grow-1"><?php echo $isAccAdmin ? 'Admin Reports' : 'Reported Content'; ?></span>
            <?php if ($pendingCount > 0): ?>
              <span class="badge bg-danger rounded-pill" style="font-size: 0.7rem;"><?php echo $pendingCount; ?></span>
            <?php endif; ?>
          </a>
          <a href="moderation_history.php" class="nav-pill-link <?php echo $activePage === 'history' ? 'active' : ''; ?>">
            <i class="bi bi-clock-history"></i> Moderation History
          </a>
          <hr class="my-2 text-muted opacity-25">
          <a href="quizzes.php" class="nav-pill-link"><i class="bi bi-patch-question"></i> Quizzes</a>
          <a href="notes.php" class="nav-pill-link"><i class="bi bi-journal-text"></i> Notes &amp; Materials</a>
          <a href="groups.php" class="nav-pill-link"><i class="bi bi-people"></i> Study Groups</a>
          <a href="dashboard.php" class="nav-pill-link"><i class="bi bi-arrow-left-circle"></i> Student View</a>
        </nav>
      </div>
      <div>
        <a href="auth/logout.php" class="nav-pill-link text-danger"><i class="bi bi-box-arrow-right"></i> Log Out</a>
      </div>
    </aside>
    <?php
}
