<?php
// content_moderation.php - Review and moderate uploaded notes & group chat messages
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';
require_once 'includes/notes_helpers.php';
require_once 'includes/moderation_helpers.php';
require_once 'includes/teacher_sidebar.php';

$actor = require_staff($pdo);
$isAccAdmin = is_account_admin($pdo);
$msgPk = group_message_pk($pdo);

// Handle POST moderation actions (remove_note or remove_group_message)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tab = ($_POST['return_tab'] ?? 'notes') === 'messages' ? 'messages' : 'notes';
    $rawReturn = trim((string)($_POST['return_to'] ?? ''));
    $redirectUrl = 'content_moderation.php?tab=' . $tab;
    if (preg_match('/^group_view\.php\?id=(\d+)$/', $rawReturn, $m)) {
        $redirectUrl = 'group_view.php?id=' . (int)$m[1];
    } elseif ($rawReturn === 'notes.php') {
        $redirectUrl = 'notes.php';
    }

    if (!function_exists('csrf_valid') || !csrf_valid()) {
        flash_set('error', 'Your session expired. Please try again.');
        header('Location: ' . $redirectUrl);
        exit();
    }

    $action = trim($_POST['action'] ?? '');
    $reason = trim($_POST['reason'] ?? '');
    $confirmed = ($_POST['confirm_action'] ?? '') === '1';

    if (!$confirmed) {
        flash_set('error', 'Please confirm the moderation action before proceeding.');
        header('Location: ' . $redirectUrl);
        exit();
    }
    if ($reason === '' || mb_strlen($reason) > 500) {
        flash_set('error', 'A moderation reason is required (max 500 characters).');
        header('Location: ' . $redirectUrl);
        exit();
    }

    try {
        if ($action === 'remove_note') {
            $noteId = (int)($_POST['note_id'] ?? 0);
            $pdo->beginTransaction();

            $st = $pdo->prepare(
                'SELECT n.note_id, n.user_id, n.title, n.category, n.file_path, u.full_name AS author_name
                 FROM notes n
                 LEFT JOIN users u ON u.user_id = n.user_id
                 WHERE n.note_id = ?
                 FOR UPDATE'
            );
            $st->execute([$noteId]);
            $note = $st->fetch(PDO::FETCH_ASSOC);

            if (!$note) {
                $pdo->rollBack();
                flash_set('error', 'That note does not exist or has already been removed.');
                header('Location: ' . $redirectUrl);
                exit();
            }

            $del = $pdo->prepare('DELETE FROM notes WHERE note_id = ?');
            $del->execute([$noteId]);

            // Resolve any pending reports targeting this note
            try {
                $pdo->prepare(
                    "UPDATE content_reports
                     SET status = 'action_taken', reviewed_by = ?, reviewed_at = NOW(), resolution_note = ?
                     WHERE content_type = 'note' AND content_id = ? AND status = 'pending'"
                )->execute([(int)$actor['user_id'], 'Note removed: ' . $reason, $noteId]);
            } catch (PDOException $e) {
                // ignore if content_reports not yet migrated
            }

            log_moderation_action($pdo, [
                'target_user_id'     => $note['user_id'] ?: null,
                'target_user_name'   => $note['author_name'] ?? 'Unknown Student',
                'action_type'        => 'remove_note',
                'reason'             => $reason . ' [Note: ' . mb_strimwidth((string)$note['title'], 0, 120, '...') . ']',
                'content_type'       => 'note',
                'related_content_id' => $noteId,
            ]);

            $pdo->commit();

            // Remove physical file on disk after commit
            if (!empty($note['file_path']) && ($abs = note_abs_path($note['file_path']))) {
                @unlink($abs);
            }

            flash_set('success', 'Inappropriate note removed and logged in moderation history.');
            header('Location: ' . $redirectUrl);
            exit();
        }

        if ($action === 'remove_group_message') {
            $messageId = (int)($_POST['message_id'] ?? 0);
            $pdo->beginTransaction();

            $st = $pdo->prepare(
                "SELECT gm.{$msgPk} AS msg_id, gm.group_id, gm.user_id, gm.message,
                        COALESCE(gm.is_removed, 0) AS is_removed,
                        u.full_name AS author_name, g.group_name
                 FROM group_messages gm
                 LEFT JOIN users u ON u.user_id = gm.user_id
                 LEFT JOIN `groups` g ON g.group_id = gm.group_id
                 WHERE gm.{$msgPk} = ?
                 FOR UPDATE"
            );
            $st->execute([$messageId]);
            $msg = $st->fetch(PDO::FETCH_ASSOC);

            if (!$msg || (int)$msg['is_removed'] === 1) {
                $pdo->rollBack();
                flash_set('error', 'That message does not exist or has already been removed.');
                header('Location: ' . $redirectUrl);
                exit();
            }

            // Soft-remove the message to preserve shared group discussion integrity & audit reference
            $pdo->prepare(
                "UPDATE group_messages
                 SET is_removed = 1, removed_by = ?, removed_at = NOW(), removal_reason = ?
                 WHERE {$msgPk} = ?"
            )->execute([(int)$actor['user_id'], $reason, $messageId]);

            // Resolve any pending reports targeting this message
            try {
                $pdo->prepare(
                    "UPDATE content_reports
                     SET status = 'action_taken', reviewed_by = ?, reviewed_at = NOW(), resolution_note = ?
                     WHERE content_type = 'group_message' AND content_id = ? AND status = 'pending'"
                )->execute([(int)$actor['user_id'], 'Message removed: ' . $reason, $messageId]);
            } catch (PDOException $e) {
                // ignore if content_reports not yet migrated
            }

            log_moderation_action($pdo, [
                'target_user_id'     => $msg['user_id'] ?: null,
                'target_user_name'   => $msg['author_name'] ?? 'Unknown Student',
                'action_type'        => 'remove_group_message',
                'reason'             => $reason . ' [Group: ' . ($msg['group_name'] ?? 'Study Group') . ' | Msg: "' . mb_strimwidth((string)$msg['message'], 0, 100, '...') . '"]',
                'content_type'       => 'group_message',
                'related_content_id' => $messageId,
            ]);

            $pdo->commit();
            flash_set('success', 'Group message removed and recorded in moderation history.');
            header('Location: ' . $redirectUrl);
            exit();
        }

        flash_set('error', 'Unknown moderation action.');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        app_log('content_moderation: ' . $e->getMessage());
        flash_set('error', 'Database error while moderating content. Did you run moderation_update.sql?');
    }
    header('Location: ' . $redirectUrl);
    exit();
}

$activeTab = ($_GET['tab'] ?? 'notes') === 'messages' ? 'messages' : 'notes';
$search = trim($_GET['q'] ?? '');

// Load notes for review
$notes = [];
try {
    $nSql = "SELECT n.note_id, n.user_id, n.title, n.category, n.description, n.file_path, n.file_size, n.created_at,
                    u.full_name AS author_name, COALESCE(u.account_status, 'active') AS author_status
             FROM notes n
             LEFT JOIN users u ON u.user_id = n.user_id
             WHERE 1=1";
    $nParams = [];
    if ($search !== '' && $activeTab === 'notes') {
        $nSql .= " AND (n.title LIKE ? OR n.category LIKE ? OR u.full_name LIKE ?)";
        $like = '%' . $search . '%';
        $nParams = [$like, $like, $like];
    }
    $nSql .= " ORDER BY n.created_at DESC, n.note_id DESC LIMIT 100";
    $nst = $pdo->prepare($nSql);
    $nst->execute($nParams);
    $notes = $nst->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    app_log('content_moderation notes: ' . $e->getMessage());
}

// Load active group messages for review
$messages = [];
$msgLoadError = false;
try {
    $mSql = "SELECT gm.{$msgPk} AS msg_id, gm.group_id, gm.user_id, gm.message, gm.created_at,
                    g.group_name, u.full_name AS author_name, COALESCE(u.account_status, 'active') AS author_status
             FROM group_messages gm
             LEFT JOIN `groups` g ON g.group_id = gm.group_id
             LEFT JOIN users u ON u.user_id = gm.user_id
             WHERE COALESCE(gm.is_removed, 0) = 0";
    $mParams = [];
    if ($search !== '' && $activeTab === 'messages') {
        $mSql .= " AND (gm.message LIKE ? OR g.group_name LIKE ? OR u.full_name LIKE ?)";
        $like = '%' . $search . '%';
        $mParams = [$like, $like, $like];
    }
    $mSql .= " ORDER BY gm.created_at DESC LIMIT 120";
    $mst = $pdo->prepare($mSql);
    $mst->execute($mParams);
    $messages = $mst->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    app_log('content_moderation messages: ' . $e->getMessage());
    $msgLoadError = true;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Content Moderation – SmartStudy</title>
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

  <?php render_teacher_sidebar($pdo, 'moderation'); ?>

  <div class="main-content">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
      <div>
        <h3 class="fw-bold text-dark mb-1">Content Moderation</h3>
        <p class="text-muted small mb-0">Review uploaded notes and study group messages, and remove inappropriate or inaccurate content.</p>
      </div>
      <a href="admin_reports.php" class="btn btn-outline-primary rounded-pill px-4 py-2 fw-semibold small">
        <i class="bi bi-flag me-1"></i> Review Submitted Reports (<?php echo pending_reports_count($pdo); ?>)
      </a>
    </div>

    <?php echo flash_html(); ?>

    <?php if ($msgLoadError): ?>
      <div class="alert alert-warning rounded-4 border-0 shadow-sm small mb-4">
        Group message moderation requires running <code>moderation_update.sql</code> in phpMyAdmin.
      </div>
    <?php endif; ?>

    <!-- Tabs & Search -->
    <div class="card border-0 shadow-sm rounded-4 p-3 bg-white mb-4">
      <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
        <ul class="nav nav-pills gap-2">
          <li class="nav-item">
            <a class="nav-link rounded-pill px-4 fw-semibold <?php echo $activeTab === 'notes' ? 'active' : 'text-secondary bg-light'; ?>"
               style="<?php echo $activeTab === 'notes' ? 'background-color: var(--primary-color);' : ''; ?>"
               href="content_moderation.php?tab=notes">
              <i class="bi bi-journal-text me-1"></i> Uploaded Notes (<?php echo count($notes); ?>)
            </a>
          </li>
          <li class="nav-item">
            <a class="nav-link rounded-pill px-4 fw-semibold <?php echo $activeTab === 'messages' ? 'active' : 'text-secondary bg-light'; ?>"
               style="<?php echo $activeTab === 'messages' ? 'background-color: var(--primary-color);' : ''; ?>"
               href="content_moderation.php?tab=messages">
              <i class="bi bi-chat-dots me-1"></i> Group Chat Messages (<?php echo count($messages); ?>)
            </a>
          </li>
        </ul>

        <form method="GET" action="content_moderation.php" class="d-flex gap-2">
          <input type="hidden" name="tab" value="<?php echo e($activeTab); ?>">
          <input type="text" name="q" class="form-control form-control-sm rounded-pill bg-light px-3" placeholder="Filter <?php echo $activeTab === 'notes' ? 'notes' : 'messages'; ?>..." value="<?php echo e($search); ?>">
          <button type="submit" class="btn btn-sm btn-purple rounded-pill px-3 border-0 fw-semibold">Filter</button>
        </form>
      </div>
    </div>

    <?php if ($activeTab === 'notes'): ?>
      <!-- Uploaded Notes Moderation Table -->
      <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
        <h5 class="fw-bold text-dark mb-3">Uploaded Notes &amp; Materials</h5>
        <div class="table-responsive">
          <table class="table table-hover align-middle small mb-0">
            <thead class="table-light">
              <tr>
                <th>Note Title &amp; Description</th>
                <th>Course / Category</th>
                <th>Uploaded By</th>
                <th>Date</th>
                <th class="text-end">Moderation</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($notes): foreach ($notes as $n):
                $nid = (int)$n['note_id'];
                $hasFile = !empty($n['file_path']) && note_abs_path($n['file_path']);
              ?>
                <tr>
                  <td style="max-width: 340px;">
                    <div class="fw-semibold text-dark"><?php echo e($n['title']); ?></div>
                    <?php if (!empty($n['description'])): ?>
                      <div class="text-muted text-truncate" style="max-width: 320px;"><?php echo e($n['description']); ?></div>
                    <?php endif; ?>
                    <?php if ($hasFile): ?>
                      <a href="download_note.php?id=<?php echo $nid; ?>" class="text-decoration-none small fw-semibold" style="color: var(--primary-color);">
                        <i class="bi bi-paperclip me-1"></i><?php echo e(note_original_name($n['file_path'])); ?>
                      </a>
                    <?php endif; ?>
                  </td>
                  <td><span class="badge bg-primary-subtle text-primary rounded-pill px-2"><?php echo e($n['category']); ?></span></td>
                  <td>
                    <div class="fw-semibold"><?php echo e($n['author_name'] ?? 'Unknown'); ?></div>
                    <?php echo account_status_badge($n['author_status'] ?? 'active'); ?>
                  </td>
                  <td class="text-muted"><?php echo e(date('M d, Y', strtotime($n['created_at']))); ?></td>
                  <td class="text-end">
                    <div class="d-inline-flex gap-1">
                      <?php if (!empty($n['user_id'])): ?>
                        <a href="manage_students.php?view=<?php echo (int)$n['user_id']; ?>" class="btn btn-sm btn-light border rounded-pill px-3 fw-semibold">Author</a>
                      <?php endif; ?>
                      <button type="button"
                              class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-semibold open-mod-modal"
                              data-bs-toggle="modal"
                              data-bs-target="#modRemoveModal"
                              data-action="remove_note"
                              data-target-id="<?php echo $nid; ?>"
                              data-target-label="<?php echo e($n['title']); ?>">
                        <i class="bi bi-trash me-1"></i> Remove Note
                      </button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; else: ?>
                <tr><td colspan="5" class="text-center text-muted py-5">No uploaded notes found.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php else: ?>
      <!-- Group Chat Messages Moderation Table -->
      <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
        <h5 class="fw-bold text-dark mb-3">Study Group Chat Messages</h5>
        <div class="table-responsive">
          <table class="table table-hover align-middle small mb-0">
            <thead class="table-light">
              <tr>
                <th>Study Group</th>
                <th>Sender</th>
                <th>Message</th>
                <th>Posted</th>
                <th class="text-end">Moderation</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($messages): foreach ($messages as $m):
                $mid = (int)$m['msg_id'];
              ?>
                <tr>
                  <td>
                    <a href="group_view.php?id=<?php echo (int)$m['group_id']; ?>" class="fw-semibold text-decoration-none" style="color: var(--primary-color);">
                      <?php echo e($m['group_name'] ?? ('Group #' . (int)$m['group_id'])); ?>
                    </a>
                  </td>
                  <td>
                    <div class="fw-semibold"><?php echo e($m['author_name'] ?? 'Unknown'); ?></div>
                    <?php echo account_status_badge($m['author_status'] ?? 'active'); ?>
                  </td>
                  <td style="max-width: 380px;">
                    <div class="text-dark"><?php echo e(mb_strimwidth((string)$m['message'], 0, 180, '...')); ?></div>
                  </td>
                  <td class="text-muted"><?php echo e(date('M d, Y g:i A', strtotime($m['created_at']))); ?></td>
                  <td class="text-end">
                    <button type="button"
                            class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-semibold open-mod-modal"
                            data-bs-toggle="modal"
                            data-bs-target="#modRemoveModal"
                            data-action="remove_group_message"
                            data-target-id="<?php echo $mid; ?>"
                            data-target-label="<?php echo e(mb_strimwidth((string)$m['message'], 0, 80, '...')); ?>">
                      <i class="bi bi-trash me-1"></i> Remove Message
                    </button>
                  </td>
                </tr>
              <?php endforeach; else: ?>
                <tr><td colspan="5" class="text-center text-muted py-5">No group messages found.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <!-- Remove Content Modal -->
  <div class="modal fade" id="modRemoveModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 shadow rounded-4 p-3">
        <div class="modal-header border-0 pb-0">
          <h5 class="fw-bold text-dark mb-0" id="modModalTitle">Remove Content</h5>
          <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal"></button>
        </div>
        <form action="content_moderation.php" method="POST">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" id="modActionInput">
          <input type="hidden" name="note_id" id="modNoteIdInput">
          <input type="hidden" name="message_id" id="modMessageIdInput">
          <input type="hidden" name="return_tab" value="<?php echo e($activeTab); ?>">
          <input type="hidden" name="return_to" value="content_moderation.php?tab=<?php echo e($activeTab); ?>">
          <div class="modal-body">
            <div class="p-3 bg-light rounded-3 small mb-3">
              <strong>Target:</strong> <span id="modTargetPreview"></span>
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold small">Reason for Removal *</label>
              <textarea name="reason" id="modReasonInput" class="form-control rounded-3" rows="3" maxlength="500" required placeholder="Explain why this content violates academic integrity or platform rules..."></textarea>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="confirm_action" value="1" id="modConfirmCheck" required>
              <label class="form-check-label small fw-semibold text-dark" for="modConfirmCheck">
                I confirm removal of this content and want to log the action.
              </label>
            </div>
          </div>
          <div class="modal-footer border-0 pt-0">
            <button type="button" class="btn btn-light border rounded-pill px-4 fw-semibold" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-danger rounded-pill px-4 fw-semibold">Remove Content</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    document.querySelectorAll('.open-mod-modal').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var action = this.getAttribute('data-action');
        var id = this.getAttribute('data-target-id');
        var label = this.getAttribute('data-target-label');

        document.getElementById('modActionInput').value = action;
        document.getElementById('modNoteIdInput').value = action === 'remove_note' ? id : '';
        document.getElementById('modMessageIdInput').value = action === 'remove_group_message' ? id : '';
        document.getElementById('modTargetPreview').textContent = label;
        document.getElementById('modModalTitle').textContent = action === 'remove_note' ? 'Remove Uploaded Note' : 'Remove Group Chat Message';
        document.getElementById('modReasonInput').value = '';
        document.getElementById('modConfirmCheck').checked = false;
      });
    });
  </script>
</body>
</html>
