<?php
// manage_students.php - Student Directory, Profile Viewer & Account Management
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';
require_once 'includes/moderation_helpers.php';
require_once 'includes/teacher_sidebar.php';

$actor = require_staff($pdo);
$isAccAdmin = is_account_admin($pdo);

$search = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'active', 'suspended', 'removed'], true)) {
    $statusFilter = 'all';
}
$viewId = (int)($_GET['view'] ?? 0);

// Summary counts
$counts = ['all' => 0, 'active' => 0, 'suspended' => 0, 'removed' => 0];
try {
    $cntRows = $pdo->query(
        "SELECT COALESCE(account_status, 'active') AS st, COUNT(*) AS c
         FROM users WHERE role = 'student' GROUP BY st"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($cntRows as $r) {
        $st = strtolower((string)$r['st']);
        if (isset($counts[$st])) {
            $counts[$st] = (int)$r['c'];
        }
        $counts['all'] += (int)$r['c'];
    }
} catch (PDOException $e) {
    app_log('manage_students counts: ' . $e->getMessage());
}

// Fetch filtered students
$students = [];
$dbError = false;
try {
    $sql = "SELECT user_id, full_name, email, student_id, department, profile_image, created_at,
                   COALESCE(account_status, 'active') AS account_status,
                   status_reason, status_updated_at
            FROM users
            WHERE role = 'student'";
    $params = [];

    if ($statusFilter !== 'all') {
        $sql .= " AND COALESCE(account_status, 'active') = ?";
        $params[] = $statusFilter;
    }
    if ($search !== '') {
        $sql .= " AND (full_name LIKE ? OR email LIKE ? OR student_id LIKE ? OR department LIKE ?)";
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    $sql .= " ORDER BY created_at DESC, user_id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    app_log('manage_students list: ' . $e->getMessage());
    $dbError = true;
}

// Optional: load selected student profile details
$viewedStudent = null;
$viewedMetrics = ['notes' => 0, 'quizzes' => 0, 'groups' => 0, 'flashcards' => 0];
$viewedHistory = [];
if ($viewId > 0) {
    try {
        $st = $pdo->prepare(
            "SELECT user_id, full_name, email, student_id, department, profile_image, created_at,
                    COALESCE(account_status, 'active') AS account_status,
                    status_reason, status_updated_at
             FROM users WHERE user_id = ? AND role = 'student' LIMIT 1"
        );
        $st->execute([$viewId]);
        $viewedStudent = $st->fetch(PDO::FETCH_ASSOC);

        if ($viewedStudent) {
            $metricQuery = function (string $q) use ($pdo, $viewId): int {
                try {
                    $s = $pdo->prepare($q);
                    $s->execute([$viewId]);
                    return (int)$s->fetchColumn();
                } catch (PDOException $e) {
                    return 0;
                }
            };
            $viewedMetrics['notes']      = $metricQuery('SELECT COUNT(*) FROM notes WHERE user_id = ?');
            $viewedMetrics['quizzes']    = $metricQuery('SELECT COUNT(*) FROM quiz_results WHERE user_id = ?');
            $viewedMetrics['groups']     = $metricQuery('SELECT COUNT(*) FROM group_members WHERE user_id = ?');
            $viewedMetrics['flashcards'] = $metricQuery('SELECT COUNT(*) FROM flashcards WHERE created_by = ?');

            try {
                $hs = $pdo->prepare(
                    'SELECT action_type, reason, performed_by_name, performed_by_role, created_at
                     FROM moderation_history
                     WHERE target_user_id = ?
                     ORDER BY created_at DESC, history_id DESC
                     LIMIT 8'
                );
                $hs->execute([$viewId]);
                $viewedHistory = $hs->fetchAll(PDO::FETCH_ASSOC);
            } catch (PDOException $e) {
                $viewedHistory = [];
            }
        }
    } catch (PDOException $e) {
        app_log('manage_students view: ' . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Students – SmartStudy</title>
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

  <?php render_teacher_sidebar($pdo, 'students'); ?>

  <div class="main-content">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
      <div>
        <h3 class="fw-bold text-dark mb-1">Manage Students</h3>
        <p class="text-muted small mb-0">View registered student profiles, account statuses, and perform authorized account actions.</p>
      </div>
      <span class="badge px-3 py-2 rounded-pill fw-semibold" style="background-color: var(--primary-color);">
        Role: <?php echo $isAccAdmin ? 'Administrator' : 'Teacher (View & Moderate)'; ?>
      </span>
    </div>

    <?php if (function_exists('flash_html')) { echo flash_html(); } ?>

    <?php if ($dbError): ?>
      <div class="alert alert-warning rounded-4 border-0 shadow-sm small mb-4">
        Could not load all student moderation fields. Please ensure <code>moderation_update.sql</code> has been executed in phpMyAdmin.
      </div>
    <?php endif; ?>

    <!-- Status Summary Row -->
    <div class="row g-3 mb-4">
      <div class="col-6 col-lg-3">
        <a href="manage_students.php" class="text-decoration-none">
          <div class="card border-0 shadow-sm rounded-4 p-3 bg-white <?php echo $statusFilter === 'all' ? 'border border-primary' : ''; ?>">
            <div class="d-flex justify-content-between align-items-center">
              <span class="text-muted small fw-semibold">Total Students</span>
              <i class="bi bi-people text-primary"></i>
            </div>
            <h3 class="fw-bold text-dark mb-0 mt-1"><?php echo $counts['all']; ?></h3>
          </div>
        </a>
      </div>
      <div class="col-6 col-lg-3">
        <a href="manage_students.php?status=active" class="text-decoration-none">
          <div class="card border-0 shadow-sm rounded-4 p-3 bg-white">
            <div class="d-flex justify-content-between align-items-center">
              <span class="text-muted small fw-semibold">Active</span>
              <i class="bi bi-check-circle text-success"></i>
            </div>
            <h3 class="fw-bold text-dark mb-0 mt-1"><?php echo $counts['active']; ?></h3>
          </div>
        </a>
      </div>
      <div class="col-6 col-lg-3">
        <a href="manage_students.php?status=suspended" class="text-decoration-none">
          <div class="card border-0 shadow-sm rounded-4 p-3 bg-white">
            <div class="d-flex justify-content-between align-items-center">
              <span class="text-muted small fw-semibold">Suspended</span>
              <i class="bi bi-pause-circle text-warning"></i>
            </div>
            <h3 class="fw-bold text-dark mb-0 mt-1"><?php echo $counts['suspended']; ?></h3>
          </div>
        </a>
      </div>
      <div class="col-6 col-lg-3">
        <a href="manage_students.php?status=removed" class="text-decoration-none">
          <div class="card border-0 shadow-sm rounded-4 p-3 bg-white">
            <div class="d-flex justify-content-between align-items-center">
              <span class="text-muted small fw-semibold">Removed</span>
              <i class="bi bi-person-x text-danger"></i>
            </div>
            <h3 class="fw-bold text-dark mb-0 mt-1"><?php echo $counts['removed']; ?></h3>
          </div>
        </a>
      </div>
    </div>

    <?php if ($viewedStudent): ?>
      <!-- Student Profile Detail Panel -->
      <div class="card border-0 shadow-sm rounded-4 p-4 bg-white mb-4">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
          <div class="d-flex align-items-center gap-3">
            <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold" style="width:56px;height:56px;background:var(--primary-color);font-size:1.25rem;">
              <?php echo e(mb_strtoupper(mb_substr($viewedStudent['full_name'], 0, 1))); ?>
            </div>
            <div>
              <div class="d-flex align-items-center gap-2 flex-wrap">
                <h5 class="fw-bold text-dark mb-0"><?php echo e($viewedStudent['full_name']); ?></h5>
                <?php echo account_status_badge($viewedStudent['account_status']); ?>
              </div>
              <p class="text-muted small mb-0"><?php echo e($viewedStudent['email']); ?> &middot; Joined <?php echo e(date('M d, Y', strtotime($viewedStudent['created_at']))); ?></p>
            </div>
          </div>
          <a href="manage_students.php?status=<?php echo urlencode($statusFilter); ?>&amp;q=<?php echo urlencode($search); ?>" class="btn btn-sm btn-light border rounded-pill px-3 fw-semibold">
            <i class="bi bi-x-lg me-1"></i> Close Profile
          </a>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-3">
            <div class="p-3 bg-light rounded-3">
              <small class="text-muted d-block">Student ID</small>
              <strong><?php echo !empty($viewedStudent['student_id']) ? e($viewedStudent['student_id']) : 'Not set'; ?></strong>
            </div>
          </div>
          <div class="col-md-3">
            <div class="p-3 bg-light rounded-3">
              <small class="text-muted d-block">Department</small>
              <strong><?php echo !empty($viewedStudent['department']) ? e($viewedStudent['department']) : 'Not set'; ?></strong>
            </div>
          </div>
          <div class="col-md-6">
            <div class="p-3 bg-light rounded-3">
              <small class="text-muted d-block">Preserved Academic Records</small>
              <strong><?php echo $viewedMetrics['notes']; ?></strong> Notes &middot;
              <strong><?php echo $viewedMetrics['quizzes']; ?></strong> Quiz Attempts &middot;
              <strong><?php echo $viewedMetrics['groups']; ?></strong> Study Groups &middot;
              <strong><?php echo $viewedMetrics['flashcards']; ?></strong> Flashcards
            </div>
          </div>
        </div>

        <?php if (!empty($viewedStudent['status_reason'])): ?>
          <div class="alert alert-light border rounded-3 small mb-3">
            <strong>Status Note:</strong> <?php echo e($viewedStudent['status_reason']); ?>
            <?php if (!empty($viewedStudent['status_updated_at'])): ?>
              <span class="text-muted ms-2">(Updated <?php echo e(date('M d, Y g:i A', strtotime($viewedStudent['status_updated_at']))); ?>)</span>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if ($viewedHistory): ?>
          <h6 class="fw-bold text-dark small text-uppercase mb-2">Recent Moderation History</h6>
          <div class="table-responsive">
            <table class="table table-sm align-middle small mb-0">
              <thead class="table-light"><tr><th>Action</th><th>Reason</th><th>By</th><th>Date</th></tr></thead>
              <tbody>
                <?php foreach ($viewedHistory as $vh): [$lbl, $cls] = moderation_action_label($vh['action_type']); ?>
                  <tr>
                    <td><span class="badge rounded-pill <?php echo $cls; ?>"><?php echo e($lbl); ?></span></td>
                    <td><?php echo e($vh['reason']); ?></td>
                    <td><?php echo e($vh['performed_by_name']); ?> (<?php echo e(ucfirst($vh['performed_by_role'])); ?>)</td>
                    <td class="text-muted"><?php echo e(date('M d, Y g:i A', strtotime($vh['created_at']))); ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <!-- Search & Filter Bar -->
    <div class="card border-0 shadow-sm rounded-4 p-3 bg-white mb-4">
      <form method="GET" action="manage_students.php" class="row g-2 align-items-center">
        <div class="col-md-6">
          <div class="input-group bg-light rounded-pill border px-3 py-1">
            <span class="input-group-text bg-transparent border-0 text-muted"><i class="bi bi-search"></i></span>
            <input type="text" name="q" class="form-control bg-transparent border-0 shadow-none small" placeholder="Search by student name, email, ID, or department..." value="<?php echo e($search); ?>">
          </div>
        </div>
        <div class="col-md-3">
          <select name="status" class="form-select rounded-pill bg-light border small">
            <option value="all" <?php echo $statusFilter === 'all' ? 'selected' : ''; ?>>All Statuses</option>
            <option value="active" <?php echo $statusFilter === 'active' ? 'selected' : ''; ?>>Active Only</option>
            <option value="suspended" <?php echo $statusFilter === 'suspended' ? 'selected' : ''; ?>>Suspended Only</option>
            <option value="removed" <?php echo $statusFilter === 'removed' ? 'selected' : ''; ?>>Removed Only</option>
          </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
          <button type="submit" class="btn btn-purple rounded-pill px-4 fw-semibold small border-0 flex-grow-1">Search</button>
          <?php if ($search !== '' || $statusFilter !== 'all'): ?>
            <a href="manage_students.php" class="btn btn-light border rounded-pill px-3 small fw-semibold">Reset</a>
          <?php endif; ?>
        </div>
      </form>
    </div>

    <!-- Students Table -->
    <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold text-dark mb-0">Registered Students (<?php echo count($students); ?>)</h5>
        <?php if (!$isAccAdmin): ?>
          <span class="text-muted small"><i class="bi bi-info-circle me-1"></i> Account suspension &amp; removal are restricted to administrators.</span>
        <?php endif; ?>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
          <thead class="table-light">
            <tr>
              <th>Student</th>
              <th>Email</th>
              <th>Registration Date</th>
              <th>Account Status</th>
              <th class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($students): ?>
              <?php foreach ($students as $st):
                $sid = (int)$st['user_id'];
                $accStatus = strtolower((string)$st['account_status']);
              ?>
                <tr>
                  <td>
                    <div class="fw-semibold text-dark"><?php echo e($st['full_name']); ?></div>
                    <div class="text-muted" style="font-size: 0.75rem;">
                      ID #<?php echo $sid; ?>
                      <?php if (!empty($st['student_id'])): ?> &middot; <?php echo e($st['student_id']); ?><?php endif; ?>
                      <?php if (!empty($st['department'])): ?> &middot; <?php echo e($st['department']); ?><?php endif; ?>
                    </div>
                  </td>
                  <td><?php echo e($st['email']); ?></td>
                  <td class="text-muted"><?php echo e(date('M d, Y', strtotime($st['created_at']))); ?></td>
                  <td>
                    <?php echo account_status_badge($accStatus); ?>
                    <?php if ($accStatus !== 'active' && !empty($st['status_reason'])): ?>
                      <div class="text-muted mt-1" style="font-size: 0.75rem;" title="<?php echo e($st['status_reason']); ?>">
                        <?php echo e(mb_strimwidth($st['status_reason'], 0, 48, '...')); ?>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td class="text-end">
                    <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                      <a href="manage_students.php?view=<?php echo $sid; ?>&amp;status=<?php echo urlencode($statusFilter); ?>&amp;q=<?php echo urlencode($search); ?>" class="btn btn-sm btn-light border rounded-pill px-3 fw-semibold">
                        <i class="bi bi-person-lines-fill me-1"></i> Profile
                      </a>

                      <?php if ($isAccAdmin): ?>
                        <?php if ($accStatus === 'active'): ?>
                          <button type="button"
                                  class="btn btn-sm btn-outline-warning rounded-pill px-3 fw-semibold open-student-action"
                                  data-bs-toggle="modal"
                                  data-bs-target="#studentActionModal"
                                  data-student-id="<?php echo $sid; ?>"
                                  data-student-name="<?php echo e($st['full_name']); ?>"
                                  data-action="suspend">
                            <i class="bi bi-pause-circle me-1"></i> Suspend
                          </button>
                          <button type="button"
                                  class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-semibold open-student-action"
                                  data-bs-toggle="modal"
                                  data-bs-target="#studentActionModal"
                                  data-student-id="<?php echo $sid; ?>"
                                  data-student-name="<?php echo e($st['full_name']); ?>"
                                  data-action="remove">
                            <i class="bi bi-person-x me-1"></i> Remove
                          </button>
                        <?php elseif ($accStatus === 'suspended'): ?>
                          <button type="button"
                                  class="btn btn-sm btn-outline-success rounded-pill px-3 fw-semibold open-student-action"
                                  data-bs-toggle="modal"
                                  data-bs-target="#studentActionModal"
                                  data-student-id="<?php echo $sid; ?>"
                                  data-student-name="<?php echo e($st['full_name']); ?>"
                                  data-action="activate">
                            <i class="bi bi-check-circle me-1"></i> Activate
                          </button>
                          <button type="button"
                                  class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-semibold open-student-action"
                                  data-bs-toggle="modal"
                                  data-bs-target="#studentActionModal"
                                  data-student-id="<?php echo $sid; ?>"
                                  data-student-name="<?php echo e($st['full_name']); ?>"
                                  data-action="remove">
                            <i class="bi bi-person-x me-1"></i> Remove
                          </button>
                        <?php else: ?>
                          <span class="badge bg-light text-muted border rounded-pill px-3 py-2">Permanently Disabled</span>
                        <?php endif; ?>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="5" class="text-center text-muted py-5">
                  <i class="bi bi-people fs-2 d-block mb-2"></i>
                  No students matched your current filter.
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <?php if ($isAccAdmin): ?>
  <!-- Student Account Action Modal (Confirmation + Reason) -->
  <div class="modal fade" id="studentActionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 shadow rounded-4 p-3">
        <div class="modal-header border-0 pb-0">
          <h5 class="fw-bold text-dark mb-0" id="actionModalTitle">Confirm Account Action</h5>
          <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal"></button>
        </div>
        <form action="student_action.php" method="POST">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="student_id" id="modalStudentId">
          <input type="hidden" name="action" id="modalActionType">
          <input type="hidden" name="return_q" value="<?php echo e($search); ?>">
          <input type="hidden" name="return_status" value="<?php echo e($statusFilter); ?>">
          <div class="modal-body">
            <p class="small text-muted mb-3" id="actionModalSummary"></p>

            <div class="mb-3">
              <label class="form-label fw-semibold small" id="reasonLabel">Reason *</label>
              <textarea name="reason" id="modalReasonInput" class="form-control rounded-3" rows="3" maxlength="500" placeholder="Provide a clear reason for the moderation audit log..."></textarea>
            </div>

            <div class="form-check mb-2">
              <input class="form-check-input" type="checkbox" name="confirm_action" value="1" id="confirmActionCheck" required>
              <label class="form-check-label small fw-semibold text-dark" for="confirmActionCheck" id="confirmCheckLabel">
                I confirm that I want to perform this account action.
              </label>
            </div>
          </div>
          <div class="modal-footer border-0 pt-0">
            <button type="button" class="btn btn-light border rounded-pill px-4 fw-semibold" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn rounded-pill px-4 fw-semibold" id="modalSubmitBtn">Confirm</button>
          </div>
        </form>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    document.querySelectorAll('.open-student-action').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var sid = this.getAttribute('data-student-id');
        var name = this.getAttribute('data-student-name');
        var action = this.getAttribute('data-action');

        document.getElementById('modalStudentId').value = sid;
        document.getElementById('modalActionType').value = action;
        document.getElementById('modalReasonInput').value = '';
        document.getElementById('confirmActionCheck').checked = false;

        var title = document.getElementById('actionModalTitle');
        var summary = document.getElementById('actionModalSummary');
        var reasonLabel = document.getElementById('reasonLabel');
        var reasonInput = document.getElementById('modalReasonInput');
        var confirmLabel = document.getElementById('confirmCheckLabel');
        var submitBtn = document.getElementById('modalSubmitBtn');

        if (action === 'suspend') {
          title.textContent = 'Suspend Student Account';
          summary.textContent = 'Suspending ' + name + ' immediately blocks access to all protected pages while preserving their academic records and uploaded materials. You can reactivate this account later.';
          reasonLabel.textContent = 'Suspension Reason *';
          reasonInput.required = true;
          confirmLabel.textContent = 'I confirm I want to temporarily suspend ' + name + '.';
          submitBtn.className = 'btn btn-warning rounded-pill px-4 fw-semibold';
          submitBtn.textContent = 'Suspend Account';
        } else if (action === 'remove') {
          title.textContent = 'Permanently Remove Student Account';
          summary.textContent = 'Permanently disabling ' + name + ' blocks future access and removes active group memberships while safely preserving academic records, shared group discussions, and moderation history.';
          reasonLabel.textContent = 'Removal Reason *';
          reasonInput.required = true;
          confirmLabel.textContent = 'I understand this permanently disables ' + name + '\'s account.';
          submitBtn.className = 'btn btn-danger rounded-pill px-4 fw-semibold';
          submitBtn.textContent = 'Permanently Remove';
        } else {
          title.textContent = 'Activate Student Account';
          summary.textContent = 'Reactivating ' + name + ' restores their access to SmartStudy.';
          reasonLabel.textContent = 'Reactivation Note (optional)';
          reasonInput.required = false;
          confirmLabel.textContent = 'I confirm I want to reactivate ' + name + '.';
          submitBtn.className = 'btn btn-success rounded-pill px-4 fw-semibold';
          submitBtn.textContent = 'Activate Account';
        }
      });
    });
  </script>
</body>
</html>
