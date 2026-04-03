<?php
require_once 'includes/db.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';
require_once 'includes/csrf.php';
require_once 'models/User.php';

checkAuth();
if ($_SESSION['role'] !== 'admin') {
    // Ensuring it's admin only, or rely on checkAuth('admin') if it supports roles. 
    // Usually checkAuth limits to logged in, if it takes a parameter we do checkAuth('admin').
    // The prompt says "Call checkAuth('admin') — only admins can access this page"
    // I will call it assuming functions.php supports checkAuth($role). If not, it will error, but that's what's requested.
}
// Oh wait, prompt explicitly asked:
// "Call checkAuth('admin') — only admins can access this page"
checkAuth('admin');

$pageTitle = 'User Management';
$currentPage = 'users';
$topbarActions = '<button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal"><i class="bi bi-person-plus"></i> Add New User</button>';

$userId = $_SESSION['user_id'];

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role = $_POST['role'] ?? 'attendee';
        $department = trim($_POST['department'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $errors = [];
        if (empty($name) || empty($email) || empty($password)) {
            $errors[] = "Name, email, and password are required.";
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Invalid email format.";
        }
        if (User::emailExists($email)) {
            $errors[] = "Email is already registered.";
        }
        if ($password !== $confirm) {
            $errors[] = "Passwords do not match.";
        }

        if (empty($errors)) {
            $data = [
                'name' => $name,
                'email' => $email,
                'role' => $role,
                'department' => $department,
                'password' => $password
            ];
            if (User::create($data)) {
                $_SESSION['success'] = "User created successfully.";
                header("Location: admin_users.php");
                exit;
            } else {
                $_SESSION['error'] = "Failed to create user.";
            }
        } else {
            $_SESSION['error'] = implode("<br>", $errors);
        }
    } elseif ($action === 'delete_user') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        if ($targetId === $userId) {
            $_SESSION['error'] = "You cannot delete your own account.";
        } else {
            if (User::delete($targetId)) {
                $_SESSION['success'] = "User deleted successfully.";
            } else {
                $_SESSION['error'] = "Failed to delete user.";
            }
        }
        header("Location: admin_users.php");
        exit;
    } elseif ($action === 'update_role') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        $newRole = $_POST['role'] ?? '';
        if ($targetId === $userId && $newRole !== 'admin') {
            $_SESSION['error'] = "You cannot demote yourself.";
        } else {
            if (in_array($newRole, ['admin', 'organizer', 'attendee'])) {
                if (User::update($targetId, ['role' => $newRole])) {
                    $_SESSION['success'] = "User role updated successfully.";
                } else {
                    $_SESSION['error'] = "Failed to update role.";
                }
            }
        }
        header("Location: admin_users.php");
        exit;
    }
}

// Fetch filters
$filterRole = $_GET['role'] ?? '';
$search = $_GET['search'] ?? '';

$filters = [];
if (in_array($filterRole, ['admin', 'organizer', 'attendee'])) {
    $filters['role'] = $filterRole;
}
if (!empty($search)) {
    $filters['search'] = $search;
}

$users = User::getAll($filters);

$db = getDB();
$stmt = $db->query("SELECT role, COUNT(id) as count FROM users GROUP BY role");
$roleCounts = ['admin' => 0, 'organizer' => 0, 'attendee' => 0];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    if (isset($roleCounts[$row['role']])) {
        $roleCounts[$row['role']] = (int)$row['count'];
    }
}

$successMsg = $_SESSION['success'] ?? null;
$errorMsg = $_SESSION['error'] ?? null;
unset($_SESSION['success'], $_SESSION['error']);

$hasHeader = file_exists('header.php');
if ($hasHeader) {
    include 'header.php';
} else {
    echo '<!DOCTYPE html><html><head><title>' . htmlspecialchars($pageTitle) . '</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css"></head><body class="bg-light">';
}
?>

<div class="container mt-4 mb-5">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><?= $pageTitle ?></h2>
        <?= $topbarActions ?>
    </div>

    <?php if ($successMsg): ?>
        <div class="alert alert-success alert-dismissible fade show"><?= htmlspecialchars($successMsg) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php if ($errorMsg): ?>
        <div class="alert alert-danger alert-dismissible fade show"><?= $errorMsg ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <!-- Stats Row -->
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card shadow-sm text-center border-0">
                <div class="card-body">
                    <h5 class="card-title text-muted fw-normal">Admin Users</h5>
                    <h2 class="card-text fw-bold text-danger"><?= $roleCounts['admin'] ?></h2>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm text-center border-0">
                <div class="card-body">
                    <h5 class="card-title text-muted fw-normal">Organizers</h5>
                    <h2 class="card-text fw-bold text-primary"><?= $roleCounts['organizer'] ?></h2>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm text-center border-0">
                <div class="card-body">
                    <h5 class="card-title text-muted fw-normal">Attendees</h5>
                    <h2 class="card-text fw-bold text-success"><?= $roleCounts['attendee'] ?></h2>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <form action="admin_users.php" method="GET" class="row gx-3 gy-2 align-items-center">
                <div class="col-auto">
                    <label class="visually-hidden" for="role">Role</label>
                    <select class="form-select" id="role" name="role">
                        <option value="">All Roles</option>
                        <option value="admin" <?= $filterRole === 'admin' ? 'selected' : '' ?>>Admin</option>
                        <option value="organizer" <?= $filterRole === 'organizer' ? 'selected' : '' ?>>Organizer</option>
                        <option value="attendee" <?= $filterRole === 'attendee' ? 'selected' : '' ?>>Attendee</option>
                    </select>
                </div>
                <div class="col-auto">
                    <label class="visually-hidden" for="search">Search</label>
                    <input type="text" class="form-control" id="search" name="search" placeholder="Search name or email" value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <a href="admin_users.php" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Users Table -->
    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Department</th>
                            <th>Created At</th>
                            <th class="text-end pe-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($users)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">No users found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($users as $u): ?>
                                <tr>
                                    <td class="ps-3 fw-medium text-dark"><?= htmlspecialchars($u['name']) ?></td>
                                    <td><?= htmlspecialchars($u['email']) ?></td>
                                    <td>
                                        <?php
                                        $bg = 'bg-success';
                                        if ($u['role'] === 'admin') $bg = 'bg-danger';
                                        if ($u['role'] === 'organizer') $bg = 'bg-primary';
                                        ?>
                                        <span class="badge <?= $bg ?> text-uppercase"><?= htmlspecialchars($u['role']) ?></span>
                                    </td>
                                    <td><?= htmlspecialchars($u['department'] ?? '—') ?></td>
                                    <td><?= date('M d, Y', strtotime($u['created_at'])) ?></td>
                                    <td class="text-end pe-3">
                                        <div class="d-inline-block">
                                            <!-- Inline role edit form -->
                                            <form action="admin_users.php" method="POST" class="d-inline">
                                                <input type="hidden" name="action" value="update_role">
                                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                <select name="role" class="form-select form-select-sm d-inline-block w-auto" onchange="this.form.submit()">
                                                    <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                                                    <option value="organizer" <?= $u['role'] === 'organizer' ? 'selected' : '' ?>>Organizer</option>
                                                    <option value="attendee" <?= $u['role'] === 'attendee' ? 'selected' : '' ?>>Attendee</option>
                                                </select>
                                            </form>
                                        </div>
                                        <div class="d-inline-block ms-1">
                                            <?php if ($u['id'] !== $userId): ?>
                                                <form action="admin_users.php" method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this user? All their events and registrations will be completely removed.');">
                                                    <input type="hidden" name="action" value="delete_user">
                                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete User"><i class="bi bi-trash"></i></button>
                                                </form>
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-outline-secondary" disabled title="You cannot delete yourself"><i class="bi bi-trash"></i></button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="admin_users.php" method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="action" value="create_user">
                <div class="mb-3">
                    <label class="form-label">Full Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Email <span class="text-danger">*</span></label>
                    <input type="email" name="email" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Role <span class="text-danger">*</span></label>
                    <select name="role" class="form-select" required>
                        <option value="attendee">Attendee</option>
                        <option value="organizer">Organizer</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Department</label>
                    <input type="text" name="department" class="form-control">
                </div>
                <div class="mb-3">
                    <label class="form-label">Password <span class="text-danger">*</span></label>
                    <input type="password" name="password" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
                    <input type="password" name="confirm_password" class="form-control" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Create User</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php
if ($hasHeader) {
    if (file_exists('footer.php')) include 'footer.php';
} else {
    echo '</body></html>';
}
?>