<?php
// admin_reports.php - Review submitted content reports, dismiss or take moderation/account action (idempotent)
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';
require_once 'includes/notes_helpers.php';
require_once 'includes/moderation_helpers.php';
require_once 'includes/teacher_sidebar.php';

$actor = require_staff($pdo);
$isAccAdmin = is_account_admin($pdo);
$msgPk = group_message_pk($pdo);

// Handle POST report resolution
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $returnFilter = trim($_POST['return_status'] ?? 'pending');
    if (!in_array($returnFilter, ['all', 'pending', 'action_taken', 'dismissed'], true)) {
        $returnFilter = 'pending';
    }
    $backUrl = 'admin_reports.php?status=' . urlencode($returnFilter);

    // Only authorized administrators (or explicitly authorized teachers) can resolve/dismiss reports
    $admin = require_account_admin($pdo);

    if (!function_exists('csrf_valid') || !csrf_valid()) {
        flash_set('error', 'Your session expired. Please try again.');
        header('Location: ' . $backUrl);
        exit();
    }

    $reportId  = (int)($_POST['report_id'] ?? 0);
    $decision  = trim($_POST['decision'] ?? '');
    $noteText  = trim($_POST['resolution_note'] ?? '');
    $confirmed = ($_POST['confirm_action'] ?? '') === '1';

    if ($reportId <= 0 || !in_array($decision, ['dismiss', 'remove_content', 'remove_and_suspend', 'mark_reviewed'], true)) {
        flash_set('error', 'Invalid report action.');
        header('Location: ' . $backUrl);
        exit();
    }
    if (!$confirmed) {
        flash_set('error', 'Please confirm the report decision before submitting.');
        header('Location: ' . $backUrl);
        exit();
    }
    if ($noteText === '' || mb_strlen($noteText) > 500) {
        flash_set('error', 'Please enter a short review note (max 500 characters).');
        header('Location: ' . $backUrl);
        exit();
    }

    $fileToDelete = null;

    try {
        $pdo->beginTransaction();

        // Lock the report row so the same report can never be processed twice concurrently
        $rst = $pdo->prepare(
            'SELECT r.*, rep.full_name AS reporter_name, target.full_name AS target_name, target.role AS target_role,
                    COALESCE(target.account_status, "active") AS target_status
             FROM content_reports r
             LEFT JOIN users rep ON rep.user_id = r.reporter_id
             LEFT JOIN users target ON target.user_id = r.reported_user_id
             WHERE r.report_id = ?
             FOR UPDATE'
        );
        $rst->execute([$reportId]);
        $report = $rst->fetch(PDO::FETCH_ASSOC);

        if (!$report) {
            $pdo->rollBack();
            flash_set('error', 'Report not found.');
            header('Location: ' . $backUrl);
            exit();
        }

        if ($report['status'] !== 'pending') {
            $pdo->rollBack();
            flash_set('warning', 'Report #' . $reportId . ' has already been processed (' . $report['status'] . ') and cannot be processed again.');
            header('Location: ' . $backUrl);
            exit();
        }

        $targetUid  = !empty($report['reported_user_id']) ? (int)$report['reported_user_id'] : null;
        $targetName = $report['target_name'] ?? 'Unknown';
        $cType      = $report['content_type'];
        $cId        = !empty($report['content_id']) ? (int)$report['content_id'] : null;

        if ($decision === 'dismiss') {
            $upd = $pdo->prepare(
                "UPDATE content_reports
                 SET status = 'dismissed', reviewed_by = ?, reviewed_at = NOW(), resolution_note = ?
                 WHERE report_id = ? AND status = 'pending'"
            );
            $upd->execute([(int)$admin['user_id'], $noteText, $reportId]);

            if ($upd->rowCount() !== 1) {
                $pdo->rollBack();
                flash_set('warning', 'Report #' . $reportId . ' was already processed.');
                header('Location: ' . $backUrl);
                exit();
            }

            log_moderation_action($pdo, [
                'target_user_id'     => $targetUid,
                'target_user_name'   => $targetName,
                'action_type'        => 'dismiss_report',
                'reason'             => $noteText,
                'content_type'       => $cType,
                'related_content_id' => $cId,
                'related_report_id'  => $reportId,
            ]);

            $pdo->commit();
            flash_set('success', 'Report #' . $reportId . ' has been dismissed.');
            header('Location: ' . $backUrl);
            exit();
        }

        // Remove reported content if applicable
        if (in_array($decision, ['remove_content', 'remove_and_suspend'], true)) {
            if ($cType === 'note' && $cId !== null) {
                $nst = $pdo->prepare('SELECT note_id, file_path, user_id FROM notes WHERE note_id = ? FOR UPDATE');
                $nst->execute([$cId]);
                $noteRow = $nst->fetch(PDO::FETCH_ASSOC);
                if ($noteRow) {
                    $pdo->prepare('DELETE FROM notes WHERE note_id = ?')->execute([$cId]);
                    if (!empty($noteRow['file_path'])) {
                        $fileToDelete = note_abs_path($noteRow['file_path']);
                    }
                    log_moderation_action($pdo, [
                        'target_user_id'     => $targetUid ?? (int)$noteRow['user_id'],
                        'target_user_name'   => $targetName,
                        'action_type'        => 'remove_note',
                        'reason'             => $noteText,
                        'content_type'       => 'note',
                        'related_content_id' => $cId,
                        'related_report_id'  => $reportId,
                    ]);
                }
            } elseif ($cType === 'group_message' && $cId !== null) {
                $mst = $pdo->prepare("SELECT {$msgPk} AS msg_id, user_id, COALESCE(is_removed, 0) AS is_removed FROM group_messages WHERE {$msgPk} = ? FOR UPDATE");
                $mst->execute([$cId]);
                $msgRow = $mst->fetch(PDO::FETCH_ASSOC);
                if ($msgRow && (int)$msgRow['is_removed'] === 0) {
                    $pdo->prepare(
                        "UPDATE group_messages
                         SET is_removed = 1, removed_by = ?, removed_at = NOW(), removal_reason = ?
                         WHERE {$msgPk} = ?"
                    )->execute([(int)$admin['user_id'], $noteText, $cId]);

                    log_moderation_action($pdo, [
                        'target_user_id'     => $targetUid ?? (int)$msgRow['user_id'],
                        'target_user_name'   => $targetName,
                        'action_type'        => 'remove_group_message',
                        'reason'             => $noteText,
                        'content_type'       => 'group_message',
                        'related_content_id' => $cId,
                        'related_report_id'  => $reportId,
                    ]);
                }
            }
        }

        // Suspend reported student account if requested and eligible
        if ($decision === 'remove_and_suspend' && $targetUid !== null && ($report['target_role'] ?? '') === 'student') {
            if (($report['target_status'] ?? 'active') === 'active') {
                $pdo->prepare(
                    "UPDATE users
                     SET account_status = 'suspended', status_reason = ?, status_updated_at = NOW(), status_updated_by = ?
                     WHERE user_id = ?"
                )->execute([$noteText, (int)$admin['user_id'], $targetUid]);

                log_moderation_action($pdo, [
                    'target_user_id'     => $targetUid,
                    'target_user_name'   => $targetName,
                    'action_type'        => 'suspend_student',
                    'reason'             => $noteText,
                    'content_type'       => $cType,
                    'related_content_id' => $cId,
                    'related_report_id'  => $reportId,
                ]);
            }
        }

        $upd = $pdo->prepare(
            "UPDATE content_reports
             SET status = 'action_taken', reviewed_by = ?, reviewed_at = NOW(), resolution_note = ?
             WHERE report_id = ? AND status = 'pending'"
        );
        $upd->execute([(int)$admin['user_id'], $noteText, $reportId]);

        if ($upd->rowCount() !== 1) {
            $pdo->rollBack();
            flash_set('warning', 'Report #' . $reportId . ' was already processed.');
            header('Location: ' . $backUrl);
            exit();
        }

        log_moderation_action($pdo, [
            'target_user_id'     => $targetUid,
            'target_user_name'   => $targetName,
            'action_type'        => 'resolve_report',
            'reason'             => $noteText,
            'content_type'       => $cType,
            'related_content_id' => $cId,
            'related_report_id'  => $reportId,
        ]);

        $pdo->commit();

        if ($fileToDelete) {
            @unlink($fileToDelete);
        }

        flash_set('success', 'Action taken on Report #' . $reportId . ' and recorded in moderation history.');
        header('Location: ' . $backUrl);
        exit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        app_log('admin_reports: ' . $e->getMessage());
        flash_set('error', 'Database error while processing report.');
        header('Location: ' . $backUrl);
        exit();
    }
}

$statusFilter = trim($_GET['status'] ?? 'pending');
if (!in_array($statusFilter, ['all', 'pending', 'action_taken', 'dismissed'], true)) {
    $statusFilter = 'pending';
}

$reports = [];
$counts = ['all' => 0, 'pending' => 0, 'action_taken' => 0, 'dismissed' => 0];
$dbError = false;
try {
    foreach ($pdo->query('SELECT status, COUNT(*) AS c FROM content_reports GROUP BY status')->fetchAll(PDO::FETCH_ASSOC) as $cr) {
        $stKey = $cr['status'];
        if (isset($counts[$stKey])) {
            $counts[$stKey] = (int)$cr['c'];
        }
        $counts['all'] += (int)$cr['c'];
    }

    $sql = "SELECT r.*,
                   rep.full_name AS reporter_name, rep.email AS reporter_email,
                   tgt.full_name AS target_name, tgt.role AS target_role, COALESCE(tgt.account_status, 'active') AS target_status,
                   rev.full_name AS reviewer_name
            FROM content_reports r
            LEFT JOIN users rep ON rep.user_id = r.reporter_id
            LEFT JOIN users tgt ON tgt.user_id = r.reported_user_id
            LEFT JOIN users rev ON rev.user_id = r.reviewed_by";
    $params = [];
    if ($statusFilter !== 'all') {
        $sql .= ' WHERE r.status = ?';
        $params[] = $statusFilter;
    }
    $sql .= ' ORDER BY FIELD(r.status, "pending", "action_taken", "dismissed"), r.created_at DESC, r.report_id DESC';

    $st = $pdo->prepare($sql);
    $st->execute($params);
    $reports = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    app_log('admin_reports list: ' . $e->getMessage());
    $dbError = true;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Reports – SmartStudy</title>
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

  <?php render_teacher_sidebar($pdo, 'reports'); ?>

  <div class="main-content">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
      <div>
        <h3 class="fw-bold text-dark mb-1">Admin Reports</h3>
        <p class="text-muted small mb-0">Review reported notes, group messages, and rule violations. Each report can only be processed once.</p>
      </div>
      <?php if (!$isAccAdmin): ?>
        <span class="badge bg-warning-subtle text-warning-emphasis px-3 py-2 rounded-pill fw-semibold">
          Teacher View (Dismiss/Suspend restricted to Administrators)
        </span>
      <?php endif; ?>
    </div>

    <?php echo flash_html(); ?>

    <?php if ($dbError): ?>
      <div class="alert alert-warning rounded-4 border-0 shadow-sm small mb-4">
        Could not load reports. Please run <code>moderation_update.sql</code> in phpMyAdmin.
      </div>
    <?php endif; ?>

    <!-- Filter Pills -->
    <div class="card border-0 shadow-sm rounded-4 p-3 bg-white mb-4">
      <div class="d-flex flex-wrap gap-2">
        <?php foreach ([
            'pending' => 'Pending (' . $counts['pending'] . ')',
            'action_taken' => 'Action Taken (' . $counts['action_taken'] . ')',
            'dismissed' => 'Dismissed (' . $counts['dismissed'] . ')',
            'all' => 'All Reports (' . $counts['all'] . ')',
        ] as $key => $label): ?>
          <a href="admin_reports.php?status=<?php echo $key; ?>"
             class="btn btn-sm rounded-pill px-3 fw-semibold <?php echo $statusFilter === $key ? 'btn-purple border-0' : 'btn-light border text-secondary'; ?>">
            <?php echo e($label); ?>
          </a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Reports List -->
    <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
      <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
          <thead class="table-light">
            <tr>
              <th>ID &amp; Type</th>
              <th>Reported Content</th>
              <th>Reason &amp; Details</th>
              <th>Reporter</th>
              <th>Status</th>
              <th class="text-end">Review</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($reports): foreach ($reports as $r):
              $rid = (int)$r['report_id'];
              $isPending = $r['status'] === 'pending';
              $hasTargetItem = in_array($r['content_type'], ['note', 'group_message'], true) && !empty($r['content_id']);
              $canSuspendTarget = !empty($r['reported_user_id']) && ($r['target_role'] ?? '') === 'student' && ($r['target_status'] ?? 'active') === 'active';
            ?>
              <tr>
                <td>
                  <div class="fw-bold text-dark">#<?php echo $rid; ?></div>
                  <span class="badge bg-light text-secondary border"><?php echo e(ucwords(str_replace('_', ' ', $r['content_type']))); ?></span>
                </td>
                <td style="max-width: 280px;">
                  <div class="fw-semibold text-dark"><?php echo e($r['content_snapshot'] ?? 'Reported item'); ?></div>
                  <?php if (!empty($r['target_name'])): ?>
                    <div class="text-muted mt-1" style="font-size: 0.75rem;">
                      Author: <?php echo e($r['target_name']); ?> <?php echo account_status_badge($r['target_status'] ?? 'active'); ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td style="max-width: 260px;">
                  <div class="fw-semibold text-danger"><?php echo e($r['reason']); ?></div>
                  <?php if (!empty($r['details'])): ?>
                    <div class="text-muted"><?php echo e($r['details']); ?></div>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="fw-semibold"><?php echo e($r['reporter_name'] ?? 'Student'); ?></div>
                  <div class="text-muted" style="font-size: 0.75rem;"><?php echo e(date('M d, Y g:i A', strtotime($r['created_at']))); ?></div>
                </td>
                <td>
                  <?php echo report_status_badge($r['status']); ?>
                  <?php if (!$isPending && !empty($r['reviewer_name'])): ?>
                    <div class="text-muted mt-1" style="font-size: 0.75rem;">
                      By <?php echo e($r['reviewer_name']); ?>
                      <?php if (!empty($r['resolution_note'])): ?>
                        &middot; <?php echo e(mb_strimwidth($r['resolution_note'], 0, 50, '...')); ?>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td class="text-end">
                  <?php if ($isPending): ?>
                    <?php if ($isAccAdmin): ?>
                      <button type="button"
                              class="btn btn-sm btn-purple rounded-pill px-3 fw-semibold border-0 open-report-modal"
                              data-bs-toggle="modal"
                              data-bs-target="#resolveReportModal"
                              data-report-id="<?php echo $rid; ?>"
                              data-summary="<?php echo e(($r['content_snapshot'] ?? '') . ' — ' . $r['reason']); ?>"
                              data-has-item="<?php echo $hasTargetItem ? '1' : '0'; ?>"
                              data-can-suspend="<?php echo $canSuspendTarget ? '1' : '0'; ?>">
                        Review &amp; Act
                      </button>
                    <?php else: ?>
                      <span class="text-muted small">Admin action required</span>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="badge bg-light text-muted border rounded-pill px-3 py-2">Processed</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; else: ?>
              <tr>
                <td colspan="6" class="text-center text-muted py-5">
                  <i class="bi bi-flag fs-2 d-block mb-2"></i>
                  No reports found in this view.
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <?php if ($isAccAdmin): ?>
  <!-- Resolve Report Modal -->
  <div class="modal fade" id="resolveReportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 shadow rounded-4 p-3">
        <div class="modal-header border-0 pb-0">
          <h5 class="fw-bold text-dark mb-0">Review Report #<span id="repIdLabel"></span></h5>
          <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal"></button>
        </div>
        <form action="admin_reports.php" method="POST">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="report_id" id="repIdInput">
          <input type="hidden" name="return_status" value="<?php echo e($statusFilter); ?>">
          <div class="modal-body">
            <div class="p-3 bg-light rounded-3 small mb-3" id="repSummaryBox"></div>

            <div class="mb-3">
              <label class="form-label fw-semibold small">Resolution Action *</label>
              <select name="decision" id="repDecisionSelect" class="form-select rounded-3" required>
                <option value="dismiss">Dismiss Report (No violation found)</option>
                <option value="remove_content" id="optRemoveContent">Remove Reported Content</option>
                <option value="remove_and_suspend" id="optRemoveSuspend">Remove Content &amp; Suspend Author Account</option>
                <option value="mark_reviewed" id="optMarkReviewed">Mark Violation Handled (Other / Policy Warning)</option>
              </select>
            </div>

            <div class="mb-3">
              <label class="form-label fw-semibold small">Resolution Reason / Audit Note *</label>
              <textarea name="resolution_note" id="repNoteInput" class="form-control rounded-3" rows="3" maxlength="500" required placeholder="Explain the decision for the moderation history log..."></textarea>
            </div>

            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="confirm_action" value="1" id="repConfirmCheck" required>
              <label class="form-check-label small fw-semibold text-dark" for="repConfirmCheck">
                I confirm this decision. Processed reports cannot be re-run.
              </label>
            </div>
          </div>
          <div class="modal-footer border-0 pt-0">
            <button type="button" class="btn btn-light border rounded-pill px-4 fw-semibold" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-purple rounded-pill px-4 fw-semibold border-0">Submit Decision</button>
          </div>
        </form>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    document.querySelectorAll('.open-report-modal').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var rid = this.getAttribute('data-report-id');
        var summary = this.getAttribute('data-summary');
        var hasItem = this.getAttribute('data-has-item') === '1';
        var canSuspend = this.getAttribute('data-can-suspend') === '1';

        document.getElementById('repIdLabel').textContent = rid;
        document.getElementById('repIdInput').value = rid;
        document.getElementById('repSummaryBox').textContent = summary;
        document.getElementById('repNoteInput').value = '';
        document.getElementById('repConfirmCheck').checked = false;

        document.getElementById('optRemoveContent').disabled = !hasItem;
        document.getElementById('optRemoveSuspend').disabled = !(hasItem && canSuspend);
        document.getElementById('repDecisionSelect').value = hasItem ? 'remove_content' : 'mark_reviewed';
      });
    });
  </script>
</body>
</html>
