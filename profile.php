<?php
require_once 'includes/db.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';
require_once 'includes/csrf.php';
require_once 'models/User.php';
require_once 'models/Registration.php';

checkAuth();

$userId = $_SESSION['user_id'];
$user = User::getById($userId);
if (!$user) {
    header("Location: login.php");
    exit;
}

$activityLog = User::getActivityLog($userId);

$pageTitle = 'My Profile';
$currentPage = 'profile';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? $user['email']);
        $department = trim($_POST['department'] ?? '');
        $identifier = trim($_POST['identifier'] ?? '');

        $errors = [];
        if (empty($name) || strlen($name) > 150) {
            $errors[] = "Name is required and must be under 150 characters.";
        }

        if ($email !== $user['email']) {
            if (User::emailExists($email, $userId)) {
                $errors[] = "Email is already in use.";
            }
        }

        if (empty($errors)) {
            $data = [
                'name' => $name,
                'email' => $email,
                'department' => $department
            ];
            if ($user['role'] === 'attendee') {
                $data['student_id'] = $identifier;
            } else {
                $data['employee_id'] = $identifier;
            }

            if (User::update($userId, $data)) {
                $_SESSION['name'] = $name; // Update session
                $_SESSION['success'] = "Profile updated successfully.";
                header("Location: profile.php");
                exit;
            } else {
                $_SESSION['error'] = "Failed to update profile.";
            }
        } else {
            $_SESSION['error'] = implode("<br>", $errors);
        }
    } elseif ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        // Refetch user to get password_hash since getById omits it
        $dbUser = User::getByEmail($user['email']);
        $errors = [];

        if (!$dbUser || !password_verify($current, $dbUser['password_hash'] ?? '')) {
            $errors[] = "Current password is incorrect.";
        }

        if (strlen($new) < 8 || !preg_match('/[A-Z]/', $new) || !preg_match('/[0-9]/', $new)) {
            $errors[] = "New password must be at least 8 characters long, contain an uppercase letter, and a number.";
        }

        if ($new !== $confirm) {
            $errors[] = "Passwords do not match.";
        }

        if (empty($errors)) {
            if (User::updatePassword($userId, $new)) {
                $_SESSION['success'] = "Password changed successfully.";
                header("Location: profile.php");
                exit;
            } else {
                $_SESSION['error'] = "Failed to change password.";
            }
        } else {
            $_SESSION['error'] = implode("<br>", $errors);
        }
    } elseif ($action === 'upload_avatar') {
        if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['avatar'];

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);
            $allowedTypes = ['image/jpeg', 'image/png'];

            if (!in_array($mime, $allowedTypes)) {
                $_SESSION['error'] = "Only JPEG and PNG images are allowed.";
            } elseif ($file['size'] > 1048576) { // 1MB
                $_SESSION['error'] = "File size must be under 1MB.";
            } else {
                $ext = ($mime === 'image/jpeg') ? 'jpg' : 'png';
                $dir = 'uploads/avatars';
                if (!is_dir($dir)) mkdir($dir, 0777, true);

                $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex(random_bytes(16)), 4));
                $safeName = $uuid . '.' . $ext;
                $path = "$dir/$safeName";

                if (!empty($user['avatar_path']) && file_exists($user['avatar_path'])) {
                    @unlink($user['avatar_path']);
                }

                if (move_uploaded_file($file['tmp_name'], $path)) {
                    User::updateAvatar($userId, $path);
                    $_SESSION['success'] = "Avatar updated successfully.";
                    header("Location: profile.php");
                    exit;
                } else {
                    $_SESSION['error'] = "Failed to upload avatar.";
                }
            }
        } else {
            $_SESSION['error'] = "No valid file uploaded.";
        }
    } elseif ($action === 'cancel_registration') {
        $regId = $_POST['registration_id'] ?? 0;
        getDB()->prepare("UPDATE registrations SET status = 'cancelled' WHERE id = ? AND user_id = ?")->execute([$regId, $userId]);
        $_SESSION['success'] = "Registration cancelled successfully.";
        header("Location: profile.php");
        exit;
    }
}

// Check flash messages
$successMsg = $_SESSION['success'] ?? null;
$errorMsg = $_SESSION['error'] ?? null;
unset($_SESSION['success'], $_SESSION['error']);

// Load registrations for attendee
$registrations = [];
if ($user['role'] === 'attendee') {
    $stmt = getDB()->prepare("
        SELECT r.id, e.title, e.event_date, r.status 
        FROM registrations r 
        JOIN events e ON r.event_id = e.id 
        WHERE r.user_id = ? 
        ORDER BY e.event_date DESC
    ");
    $stmt->execute([$userId]);
    $registrations = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// SSO Check (Assuming if password_hash is empty, it's an SSO user)
$isSso = false;
$dbForSso = User::getByEmail($user['email']);
if ($dbForSso && empty($dbForSso['password_hash'])) {
    $isSso = true;
}

// Display HTML Output
if (file_exists('header.php')) {
    include 'header.php';
} else {
    echo '<!DOCTYPE html><html><head><title>' . $pageTitle . '</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css"></head><body class="bg-light">';
}
?>

<div class="container mt-4 mb-5">
    <?php if ($successMsg): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($successMsg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($errorMsg): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?= $errorMsg ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row">
        <!-- LEFT COLUMN: Profile Card -->
        <div class="col-md-4 mb-4">
            <div class="card shadow-sm text-center">
                <div class="card-body">
                    <div class="position-relative d-inline-block mb-3">
                        <form id="avatarForm" action="profile.php" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="action" value="upload_avatar">
                            <input type="file" id="avatarInput" name="avatar" accept="image/jpeg, image/png" class="d-none" onchange="document.getElementById('avatarForm').submit();">

                            <?php if (!empty($user['avatar_path']) && file_exists($user['avatar_path'])): ?>
                                <img src="<?= htmlspecialchars($user['avatar_path']) . '?t=' . time() ?>" alt="Avatar" class="rounded-circle border" style="width: 120px; height: 120px; object-fit: cover; cursor: pointer;" onclick="document.getElementById('avatarInput').click();" title="Click to update avatar">
                            <?php else: ?>
                                <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center mx-auto" style="width: 120px; height: 120px; font-size: 48px; cursor: pointer;" onclick="document.getElementById('avatarInput').click();" title="Click to upload avatar">
                                    <?= strtoupper(substr($user['name'], 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                        </form>
                    </div>
                    <h4 class="card-title fw-bold mb-1"><?= htmlspecialchars($user['name']) ?></h4>
                    <p class="text-muted mb-2"><?= htmlspecialchars($user['email']) ?></p>
                    <span class="badge bg-primary text-uppercase"><?= htmlspecialchars($user['role']) ?></span>
                </div>
            </div>

            <!-- Recent Activity List -->
            <div class="card shadow-sm mt-4">
                <div class="card-header bg-white fw-bold">Recent Activity</div>
                <div class="card-body p-0">
                    <ul class="list-group list-group-flush">
                        <?php if (empty($activityLog)): ?>
                            <li class="list-group-item text-muted text-center py-3">No recent activity</li>
                        <?php else: ?>
                            <?php foreach ($activityLog as $log): ?>
                                <li class="list-group-item">
                                    <div class="d-flex w-100 justify-content-between">
                                        <small class="mb-1 text-dark fw-medium"><?= htmlspecialchars($log['action']) ?></small>
                                        <small class="text-muted" style="font-size: 0.75rem;">
                                            <?= date('M d, H:i', strtotime($log['created_at'])) ?>
                                        </small>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
        </div>

        <!-- RIGHT COLUMN: Forms -->
        <div class="col-md-8">
            <!-- Card 1: Personal Information -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-white fw-bold">Personal Information</div>
                <div class="card-body">
                    <form action="profile.php" method="POST">
                        <input type="hidden" name="action" value="update_profile">
                        <div class="row mb-3">
                            <div class="col-md-6 mb-3 mb-md-0">
                                <label class="form-label">Full Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($user['name']) ?>" required maxlength="150">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Email Address <span class="text-danger">*</span></label>
                                <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($user['email']) ?>" <?= $isSso ? 'readonly' : 'required' ?>>
                                <?php if ($isSso): ?>
                                    <small class="form-text text-muted"><i class="bi bi-info-circle"></i> Managed by SSO provider.</small>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-md-6 mb-3 mb-md-0">
                                <label class="form-label">Department</label>
                                <input type="text" name="department" class="form-control" value="<?= htmlspecialchars($user['department'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <?php $idLabel = $user['role'] === 'attendee' ? 'Student ID' : 'Employee ID'; ?>
                                <label class="form-label"><?= $idLabel ?></label>
                                <?php $ident = $user['role'] === 'attendee' ? ($user['student_id'] ?? '') : ($user['employee_id'] ?? ''); ?>
                                <input type="text" name="identifier" class="form-control" value="<?= htmlspecialchars($ident) ?>">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                    </form>
                </div>
            </div>

            <!-- Card 2: Change Password -->
            <?php if (!$isSso): ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-header bg-white fw-bold">Change Password</div>
                    <div class="card-body">
                        <form action="profile.php" method="POST">
                            <input type="hidden" name="action" value="change_password">
                            <div class="mb-3">
                                <label class="form-label">Current Password <span class="text-danger">*</span></label>
                                <input type="password" name="current_password" class="form-control" required>
                            </div>
                            <div class="row mb-3">
                                <div class="col-md-6 mb-3 mb-md-0">
                                    <label class="form-label">New Password <span class="text-danger">*</span></label>
                                    <input type="password" name="new_password" id="new_password" class="form-control" required>
                                    <div class="progress mt-2" style="height: 5px;">
                                        <div id="strength-bar" class="progress-bar" role="progressbar" style="width: 0%"></div>
                                    </div>
                                    <small id="strength-text" class="text-muted mt-1 d-block"></small>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
                                    <input type="password" name="confirm_password" class="form-control" required>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary">Update Password</button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Card 3: My Registrations (Attendees Only) -->
            <?php if ($user['role'] === 'attendee'): ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-header bg-white fw-bold">My Registrations</div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-3">Event</th>
                                        <th>Date</th>
                                        <th>Status</th>
                                        <th class="text-end pe-3">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($registrations)): ?>
                                        <tr>
                                            <td colspan="4" class="text-center text-muted py-4">
                                                You haven't registered for any events yet.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($registrations as $reg):
                                            $isPast = strtotime($reg['event_date']) < time();
                                        ?>
                                            <tr>
                                                <td class="ps-3 fw-medium text-dark"><?= htmlspecialchars($reg['title']) ?></td>
                                                <td><?= date('M d, Y H:i', strtotime($reg['event_date'])) ?></td>
                                                <td>
                                                    <?php
                                                    $bg = 'bg-secondary';
                                                    if ($reg['status'] === 'confirmed') $bg = 'bg-success';
                                                    if ($reg['status'] === 'cancelled') $bg = 'bg-danger';
                                                    if ($reg['status'] === 'pending') $bg = 'bg-warning text-dark';
                                                    ?>
                                                    <span class="badge <?= $bg ?>"><?= ucfirst(htmlspecialchars($reg['status'])) ?></span>
                                                </td>
                                                <td class="text-end pe-3">
                                                    <?php if (!$isPast && $reg['status'] !== 'cancelled'): ?>
                                                        <form action="profile.php" method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to cancel this registration?');">
                                                            <input type="hidden" name="action" value="cancel_registration">
                                                            <input type="hidden" name="registration_id" value="<?= $reg['id'] ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-danger">Cancel</button>
                                                        </form>
                                                    <?php else: ?>
                                                        <button class="btn btn-sm btn-outline-secondary" disabled>N/A</button>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const pwInput = document.getElementById('new_password');
        const stBar = document.getElementById('strength-bar');
        const stText = document.getElementById('strength-text');

        if (pwInput) {
            pwInput.addEventListener('input', function() {
                const val = pwInput.value;
                let strength = 0;

                if (val.length > 0) strength += 1;
                if (val.length >= 8) strength += 1;
                if (/[A-Z]/.test(val)) strength += 1;
                if (/[0-9]/.test(val)) strength += 1;
                if (/[^A-Za-z0-9]/.test(val)) strength += 1;

                stBar.className = 'progress-bar';
                stBar.style.width = (strength * 20) + '%';

                if (strength === 0) {
                    stText.textContent = '';
                    stBar.style.width = '0%';
                } else if (strength <= 2) {
                    stBar.classList.add('bg-danger');
                    stText.textContent = 'Weak';
                } else if (strength === 3) {
                    stBar.classList.add('bg-warning');
                    stText.textContent = 'Fair';
                } else if (strength === 4) {
                    stBar.classList.add('bg-info');
                    stText.textContent = 'Good';
                } else {
                    stBar.classList.add('bg-success');
                    stText.textContent = 'Strong';
                }
            });
        }
    });
</script>

<?php
if (file_exists('footer.php')) {
    include 'footer.php';
} else {
    echo '</body></html>';
}
?>