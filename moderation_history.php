<?php
// moderation_history.php - Immutable audit log of student management and content moderation actions
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';
require_once 'includes/moderation_helpers.php';
require_once 'includes/teacher_sidebar.php';

$actor = require_staff($pdo);

$search = trim($_GET['q'] ?? '');
$actionFilter = trim($_GET['action_type'] ?? 'all');
$allowedActions = [
    'all',
    'activate_student',
    'suspend_student',
    'remove_student',
    'remove_note',
    'remove_group_message',
    'dismiss_report',
    'resolve_report',
];
if (!in_array($actionFilter, $allowedActions, true)) {
    $actionFilter = 'all';
}

$records = [];
$dbError = false;
try {
    $sql = "SELECT history_id, target_user_id, target_user_name, action_type, reason,
                   performed_by, performed_by_name, performed_by_role,
                   content_type, related_content_id, related_report_id, created_at
            FROM moderation_history
            WHERE 1=1";
    $params = [];

    if ($actionFilter !== 'all') {
        $sql .= ' AND action_type = ?';
        $params[] = $actionFilter;
    }
    if ($search !== '') {
        $sql .= ' AND (target_user_name LIKE ? OR CAST(target_user_id AS CHAR) LIKE ? OR reason LIKE ? OR performed_by_name LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    $sql .= ' ORDER BY created_at DESC, history_id DESC LIMIT 200';

    $st = $pdo->prepare($sql);
    $st->execute($params);
    $records = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    app_log('moderation_history: ' . $e->getMessage());
    $dbError = true;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Moderation History – SmartStudy</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    :root {
      --primary-color: #6366f1;
      --primary-hover: #4f46e5;
      --bg-light: #f8fafc;
    }
    body { background-color: var(--bg-light); font-family: 'Inter', sans-serif; color: #334155; }
    .btn-purple { background-color: var(--primary-color); color: #fff; }
    .btn-purple:hover { background-color: var(--primary-hover); color: #fff; }
    .sidebar { width: 260px; height: 100vh; position: fixed; top: 0; left: 0; background: #fff; border-right: 1px solid #e2e8f0; padding: 1.5rem; display: flex; flex-direction: column; justify-content: space-between; z-index: 100; overflow-y: auto; }
    .main-content { margin-left: 260px; padding: 2rem; }
    .nav-pill-link { display: flex; align-items: center; gap: 12px; padding: 10px 16px; color: #64748b; text-decoration: none; font-weight: 500; border-radius: 12px; margin-bottom: 4px; }
    .nav-pill-link:hover, .nav-pill-link.active { background-color: #e0e7ff; color: var(--primary-color); }
  </style>
</head>
<body>

  <?php render_teacher_sidebar($pdo, 'history'); ?>

  <div class="main-content">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
      <div>
        <h3 class="fw-bold text-dark mb-1">Moderation History</h3>
        <p class="text-muted small mb-0">Complete audit record of student account changes, content removals, and report decisions.</p>
      </div>
      <span class="badge bg-light text-secondary border px-3 py-2 rounded-pill fw-semibold">
        <?php echo count($records); ?> Recorded Action(s)
      </span>
    </div>

    <?php echo flash_html(); ?>

    <?php if ($dbError): ?>
      <div class="alert alert-warning rounded-4 border-0 shadow-sm small mb-4">
        Could not load moderation history. Please run <code>moderation_update.sql</code> in phpMyAdmin.
      </div>
    <?php endif; ?>

    <!-- Search & Action Filter -->
    <div class="card border-0 shadow-sm rounded-4 p-3 bg-white mb-4">
      <form method="GET" action="moderation_history.php" class="row g-2 align-items-center">
        <div class="col-md-5">
          <input type="text" name="q" class="form-control rounded-pill bg-light border small px-3" placeholder="Search by student name, ID, reason, or staff name..." value="<?php echo e($search); ?>">
        </div>
        <div class="col-md-4">
          <select name="action_type" class="form-select rounded-pill bg-light border small">
            <option value="all" <?php echo $actionFilter === 'all' ? 'selected' : ''; ?>>All Action Types</option>
            <option value="suspend_student" <?php echo $actionFilter === 'suspend_student' ? 'selected' : ''; ?>>Student Suspended</option>
            <option value="activate_student" <?php echo $actionFilter === 'activate_student' ? 'selected' : ''; ?>>Student Activated</option>
            <option value="remove_student" <?php echo $actionFilter === 'remove_student' ? 'selected' : ''; ?>>Account Removed</option>
            <option value="remove_note" <?php echo $actionFilter === 'remove_note' ? 'selected' : ''; ?>>Note Removed</option>
            <option value="remove_group_message" <?php echo $actionFilter === 'remove_group_message' ? 'selected' : ''; ?>>Group Message Removed</option>
            <option value="resolve_report" <?php echo $actionFilter === 'resolve_report' ? 'selected' : ''; ?>>Report Resolved</option>
            <option value="dismiss_report" <?php echo $actionFilter === 'dismiss_report' ? 'selected' : ''; ?>>Report Dismissed</option>
          </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
          <button type="submit" class="btn btn-purple rounded-pill px-4 fw-semibold small border-0 flex-grow-1">Filter</button>
          <?php if ($search !== '' || $actionFilter !== 'all'): ?>
            <a href="moderation_history.php" class="btn btn-light border rounded-pill px-3 small fw-semibold">Reset</a>
          <?php endif; ?>
        </div>
      </form>
    </div>

    <!-- Audit Table -->
    <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
      <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
          <thead class="table-light">
            <tr>
              <th>Affected Student</th>
              <th>Action Taken</th>
              <th>Reason</th>
              <th>Admin / Teacher</th>
              <th>Related Content / Report</th>
              <th>Date &amp; Time</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($records): foreach ($records as $rec):
              [$label, $badgeCls] = moderation_action_label($rec['action_type']);
            ?>
              <tr>
                <td>
                  <?php if (!empty($rec['target_user_name']) || !empty($rec['target_user_id'])): ?>
                    <div class="fw-semibold text-dark"><?php echo e($rec['target_user_name'] ?? 'Student'); ?></div>
                    <?php if (!empty($rec['target_user_id'])): ?>
                      <div class="text-muted" style="font-size: 0.75rem;">Student ID #<?php echo (int)$rec['target_user_id']; ?></div>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="text-muted">General / N/A</span>
                  <?php endif; ?>
                </td>
                <td><span class="badge rounded-pill px-3 py-1 fw-semibold <?php echo $badgeCls; ?>"><?php echo e($label); ?></span></td>
                <td style="max-width: 300px;"><?php echo e($rec['reason']); ?></td>
                <td>
                  <div class="fw-semibold"><?php echo e($rec['performed_by_name']); ?></div>
                  <div class="text-muted" style="font-size: 0.75rem;"><?php echo e(ucfirst($rec['performed_by_role'])); ?> #<?php echo (int)$rec['performed_by']; ?></div>
                </td>
                <td>
                  <?php if (!empty($rec['related_content_id']) || !empty($rec['related_report_id'])): ?>
                    <?php if (!empty($rec['related_content_id'])): ?>
                      <span class="badge bg-light text-dark border me-1">
                        <?php echo e(ucwords(str_replace('_', ' ', $rec['content_type'] ?? 'content'))); ?> #<?php echo (int)$rec['related_content_id']; ?>
                      </span>
                    <?php endif; ?>
                    <?php if (!empty($rec['related_report_id'])): ?>
                      <span class="badge bg-primary-subtle text-primary">
                        Report #<?php echo (int)$rec['related_report_id']; ?>
                      </span>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="text-muted">–</span>
                  <?php endif; ?>
                </td>
                <td class="text-muted"><?php echo e(date('M d, Y g:i A', strtotime($rec['created_at']))); ?></td>
              </tr>
            <?php endforeach; else: ?>
              <tr>
                <td colspan="6" class="text-center text-muted py-5">
                  <i class="bi bi-clock-history fs-2 d-block mb-2"></i>
                  No moderation actions recorded yet.
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
