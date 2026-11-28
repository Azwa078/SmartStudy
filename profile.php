<?php
// profile.php - shows the logged-in user's profile and the Edit Profile form
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';
require_once 'includes/page_shell.php';

$me = (int)$_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT user_id, full_name, email, student_id, department, role, profile_image, created_at FROM users WHERE user_id = ?');
$stmt->execute([$me]);
$user = $stmt->fetch();
if (!$user) {
    header('Location: auth/logout.php');
    exit();
}
$_SESSION['profile_image'] = $user['profile_image'];
$avatar  = shell_avatar_url($user['profile_image']);
$editing = isset($_GET['edit']);

// a few real numbers from the database for the profile card
$cnt = function (string $sql) use ($pdo, $me): int {
    try {
        $s = $pdo->prepare($sql);
        $s->execute([$me]);
        return (int)$s->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
};
$notesCount = $cnt('SELECT COUNT(*) FROM notes WHERE user_id = ?');
$groupCount = $cnt('SELECT COUNT(*) FROM group_members WHERE user_id = ?');
$quizCount  = $cnt('SELECT COUNT(*) FROM quiz_results WHERE user_id = ?');

shell_head('My Profile', 'profile');
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
  <div>
    <h2 class="fw-bold text-dark mb-1">My Profile</h2>
    <p class="text-muted small mb-0">Your account information on SmartStudy.</p>
  </div>
  <div class="d-flex gap-2">
    <?php if (!$editing): ?>
      <a href="profile.php?edit=1" class="btn btn-brand rounded-pill px-4 fw-semibold small"><i class="bi bi-pencil-square me-1"></i> Edit Profile</a>
    <?php endif; ?>
    <a href="change_password.php" class="btn btn-light border rounded-pill px-4 fw-semibold small"><i class="bi bi-key me-1"></i> Change Password</a>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="panel-card text-center">
      <?php if ($avatar): ?>
        <img src="<?php echo e($avatar); ?>" alt="Profile picture" class="rounded-circle mb-3" style="width:120px;height:120px;object-fit:cover;">
      <?php else: ?>
        <div class="rounded-circle mx-auto mb-3 d-flex align-items-center justify-content-center text-white fw-bold" style="width:120px;height:120px;background:var(--primary-color);font-size:2.5rem;">
          <?php echo e(mb_strtoupper(mb_substr($user['full_name'], 0, 1))); ?>
        </div>
      <?php endif; ?>
      <h5 class="fw-bold text-dark mb-1"><?php echo e($user['full_name']); ?></h5>
      <p class="text-muted small mb-2"><?php echo e($user['email']); ?></p>
      <span class="badge rounded-pill" style="background:#e0e7ff;color:#4338ca;"><?php echo $user['role'] === 'admin' ? 'Teacher / Admin' : 'Student'; ?></span>
      <hr class="my-4">
      <div class="row text-center g-2">
        <div class="col-4"><div class="fw-bold fs-5 text-dark"><?php echo $notesCount; ?></div><small class="text-muted">Notes</small></div>
        <div class="col-4"><div class="fw-bold fs-5 text-dark"><?php echo $groupCount; ?></div><small class="text-muted">Groups</small></div>
        <div class="col-4"><div class="fw-bold fs-5 text-dark"><?php echo $quizCount; ?></div><small class="text-muted">Quiz attempts</small></div>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="panel-card">
      <?php if (!$editing): ?>
        <h5 class="fw-bold text-dark mb-4">Profile information</h5>
        <dl class="row mb-0">
          <dt class="col-sm-4 text-muted fw-semibold small">Full name</dt>
          <dd class="col-sm-8"><?php echo e($user['full_name']); ?></dd>
          <dt class="col-sm-4 text-muted fw-semibold small">Email</dt>
          <dd class="col-sm-8"><?php echo e($user['email']); ?></dd>
          <dt class="col-sm-4 text-muted fw-semibold small">Student ID</dt>
          <dd class="col-sm-8"><?php echo $user['student_id'] !== '' ? e($user['student_id']) : '<span class="text-muted">Not added yet</span>'; ?></dd>
          <dt class="col-sm-4 text-muted fw-semibold small">Department</dt>
          <dd class="col-sm-8"><?php echo $user['department'] !== '' ? e($user['department']) : '<span class="text-muted">Not added yet</span>'; ?></dd>
          <dt class="col-sm-4 text-muted fw-semibold small">Role</dt>
          <dd class="col-sm-8"><?php echo $user['role'] === 'admin' ? 'Teacher / Admin' : 'Student'; ?></dd>
          <dt class="col-sm-4 text-muted fw-semibold small">Member since</dt>
          <dd class="col-sm-8 mb-0"><?php echo e(date('M d, Y', strtotime($user['created_at']))); ?></dd>
        </dl>
      <?php else: ?>
        <h5 class="fw-bold text-dark mb-4">Edit profile</h5>
        <form action="profile_action.php" method="POST" enctype="multipart/form-data">
          <?php echo csrf_field(); ?>
          <div class="mb-3">
            <label class="form-label fw-semibold small">Full name *</label>
            <input type="text" class="form-control rounded-3" name="full_name" maxlength="100" required value="<?php echo e($user['full_name']); ?>">
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold small">Email</label>
            <input type="email" class="form-control rounded-3 bg-light" value="<?php echo e($user['email']); ?>" readonly>
            <div class="form-text">Your email is your Firebase login, so it can't be changed here.</div>
          </div>
          <div class="row">
            <div class="col-md-6 mb-3">
              <label class="form-label fw-semibold small">Student ID</label>
              <input type="text" class="form-control rounded-3" name="student_id" maxlength="50" value="<?php echo e($user['student_id']); ?>">
            </div>
            <div class="col-md-6 mb-3">
              <label class="form-label fw-semibold small">Department</label>
              <input type="text" class="form-control rounded-3" name="department" maxlength="50" value="<?php echo e($user['department']); ?>">
            </div>
          </div>
          <div class="mb-4">
            <label class="form-label fw-semibold small">Profile picture (JPG, PNG, GIF or WEBP, max 2 MB)</label>
            <input type="file" class="form-control rounded-3" name="profile_image" accept="image/jpeg,image/png,image/gif,image/webp">
            <?php if ($avatar): ?>
              <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" name="remove_image" value="1" id="removeImage">
                <label class="form-check-label small" for="removeImage">Remove my current picture</label>
              </div>
            <?php endif; ?>
          </div>
          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-brand rounded-pill px-4 fw-semibold">Save changes</button>
            <a href="profile.php" class="btn btn-light border rounded-pill px-4 fw-semibold">Cancel</a>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php shell_foot();
