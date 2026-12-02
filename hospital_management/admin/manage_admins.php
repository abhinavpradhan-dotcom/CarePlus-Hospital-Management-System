
<?php

require_once "../includes/auth.php";
requireRole('admin');

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$current_admin_id = (int)($_SESSION['user']['id'] ?? 0);

$message = "";
$message_type = "success";


// PROCESS ADMIN ACTIONS

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {

        $message = "Invalid request. Please refresh the page.";
        $message_type = "danger";

    } else {

        $action = $_POST['action'] ?? '';

        // --------------------------------------------------
        // 1. CREATE NEW ADMIN
        // --------------------------------------------------

        if ($action === 'create') {

            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';

            if (
                $name === '' ||
                !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                strlen($password) < 8
            ) {

                $message = "Enter a valid name, email and password of at least 8 characters.";
                $message_type = "danger";

            } elseif ($password !== $confirm_password) {

                $message = "Password and confirm password do not match.";
                $message_type = "danger";

            } else {

                // Check duplicate email
                $stmt = $conn->prepare("
                    SELECT id
                    FROM users
                    WHERE email = ?
                    LIMIT 1
                ");

                $stmt->bind_param("s", $email);
                $stmt->execute();

                $existing = $stmt->get_result()->fetch_assoc();

                $stmt->close();

                if ($existing) {

                    $message = "This email address is already registered.";
                    $message_type = "danger";

                } else {

                    $hashed_password = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $status = 'active';

                    $stmt = $conn->prepare("
                        INSERT INTO users
                        (name, email, password, role, status)
                        VALUES (?, ?, ?, 'admin', ?)
                    ");

                    $stmt->bind_param(
                        "ssss",
                        $name,
                        $email,
                        $hashed_password,
                        $status
                    );

                    try {

                        if ($stmt->execute()) {
                            $message = "New admin account created successfully.";
                            $message_type = "success";
                        } else {
                            $message = "Unable to create admin account.";
                            $message_type = "danger";
                        }

                    } catch (mysqli_sql_exception $ex) {

                        $message = "Unable to create admin. This email may already be registered.";
                        $message_type = "danger";

                    }

                    $stmt->close();
                }
            }
        }


        // --------------------------------------------------
        // 2. ACTIVATE / DEACTIVATE ADMIN
        // --------------------------------------------------

        elseif ($action === 'toggle_status') {

            $admin_id = (int)($_POST['admin_id'] ?? 0);

            if ($admin_id <= 0) {

                $message = "Invalid admin account.";
                $message_type = "danger";

            } elseif ($admin_id === $current_admin_id) {

                $message = "You cannot deactivate your own admin account.";
                $message_type = "warning";

            } else {

                try {

                    $conn->begin_transaction();

                    // Lock admin rows while checking active accounts.
                    $lock_result = $conn->query("
                        SELECT id, status
                        FROM users
                        WHERE role = 'admin'
                        FOR UPDATE
                    ");

                    $admins = [];

                    while ($row = $lock_result->fetch_assoc()) {
                        $admins[] = $row;
                    }

                    $target = null;
                    $active_count = 0;

                    foreach ($admins as $admin) {

                        if ((int)$admin['id'] === $admin_id) {
                            $target = $admin;
                        }

                        if ($admin['status'] === 'active') {
                            $active_count++;
                        }
                    }

                    if (!$target) {

                        $conn->rollback();

                        $message = "Admin account not found.";
                        $message_type = "danger";

                    } else {

                        $new_status = (
                            $target['status'] === 'active'
                        ) ? 'inactive' : 'active';

                        if (
                            $new_status === 'inactive' &&
                            $active_count <= 1
                        ) {

                            $conn->rollback();

                            $message = "You cannot deactivate the last active administrator.";
                            $message_type = "warning";

                        } else {

                            $stmt = $conn->prepare("
                                UPDATE users
                                SET status = ?
                                WHERE id = ?
                                  AND role = 'admin'
                            ");

                            $stmt->bind_param(
                                "si",
                                $new_status,
                                $admin_id
                            );

                            $stmt->execute();
                            $stmt->close();

                            $conn->commit();

                            $message = (
                                $new_status === 'active'
                            )
                                ? "Admin account activated successfully."
                                : "Admin account deactivated successfully.";

                            $message_type = "success";
                        }
                    }

                } catch (Throwable $ex) {

                    $conn->rollback();

                    $message = "Unable to update admin status.";
                    $message_type = "danger";
                }
            }
        }


        // --------------------------------------------------
        // 3. DELETE ADMIN
        // --------------------------------------------------

        elseif ($action === 'delete') {

            $admin_id = (int)($_POST['admin_id'] ?? 0);

            if ($admin_id <= 0) {

                $message = "Invalid admin account.";
                $message_type = "danger";

            } elseif ($admin_id === $current_admin_id) {

                $message = "You cannot delete your own admin account.";
                $message_type = "warning";

            } else {

                try {

                    $conn->begin_transaction();

                    // Lock admin rows before deletion checks.
                    $lock_result = $conn->query("
                        SELECT id, status
                        FROM users
                        WHERE role = 'admin'
                        FOR UPDATE
                    ");

                    $admins = [];

                    while ($row = $lock_result->fetch_assoc()) {
                        $admins[] = $row;
                    }

                    $target = null;
                    $active_count = 0;
                    $total_count = count($admins);

                    foreach ($admins as $admin) {

                        if ((int)$admin['id'] === $admin_id) {
                            $target = $admin;
                        }

                        if ($admin['status'] === 'active') {
                            $active_count++;
                        }
                    }

                    if (!$target) {

                        $conn->rollback();

                        $message = "Admin account not found.";
                        $message_type = "danger";

                    } elseif ($total_count <= 1) {

                        $conn->rollback();

                        $message = "You cannot delete the last administrator account.";
                        $message_type = "warning";

                    } elseif (
                        $target['status'] === 'active' &&
                        $active_count <= 1
                    ) {

                        $conn->rollback();

                        $message = "You cannot delete the last active administrator.";
                        $message_type = "warning";

                    } else {

                        $stmt = $conn->prepare("
                            DELETE FROM users
                            WHERE id = ?
                              AND role = 'admin'
                        ");

                        $stmt->bind_param("i", $admin_id);
                        $stmt->execute();

                        if ($stmt->affected_rows === 1) {

                            $conn->commit();

                            $message = "Admin account deleted successfully.";
                            $message_type = "success";

                        } else {

                            $conn->rollback();

                            $message = "Unable to delete admin account.";
                            $message_type = "danger";
                        }

                        $stmt->close();
                    }

                } catch (Throwable $ex) {

                    $conn->rollback();

                    $message = "Unable to delete admin account. Check whether this account is linked to other records.";
                    $message_type = "danger";
                }
            }
        }

        else {

            $message = "Invalid action.";
            $message_type = "danger";
        }
    }
}


// --------------------------------------------------
// FETCH ALL ADMIN ACCOUNTS
// --------------------------------------------------

$result = $conn->query("
    SELECT
        id,
        name,
        email,
        status
    FROM users
    WHERE role = 'admin'
    ORDER BY id ASC
");

$admins = [];

while ($row = $result->fetch_assoc()) {
    $admins[] = $row;
}

$total_admins = count($admins);
$active_admins = 0;
$inactive_admins = 0;

foreach ($admins as $admin) {

    if ($admin['status'] === 'active') {
        $active_admins++;
    } else {
        $inactive_admins++;
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Manage Admins | CarePlus</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

</head>

<body class="bg-light">

<nav class="navbar navbar-dark bg-primary">

    <div class="container-fluid px-4">

        <a class="navbar-brand fw-bold" href="dashboard.php">
            CarePlus Admin
        </a>

        <div class="d-flex gap-2">

            <a href="dashboard.php" class="btn btn-light btn-sm">
                Dashboard
            </a>

            <a href="../logout.php" class="btn btn-danger btn-sm">
                Logout
            </a>

        </div>

    </div>

</nav>


<div class="container py-4">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">

        <div>

            <h2>Manage Admins</h2>

            <p class="text-muted mb-0">
                Create and manage CarePlus administrator accounts.
            </p>

        </div>

    </div>


    <?php if ($message): ?>

        <div class="alert alert-<?php echo e($message_type); ?> alert-dismissible fade show">

            <?php echo e($message); ?>

            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>

        </div>

    <?php endif; ?>


    <!-- ADMIN STATISTICS -->

    <div class="row g-3 mb-4">

        <div class="col-md-4">

            <div class="card shadow-sm border-0">

                <div class="card-body">

                    <p class="text-muted mb-1">Total Admins</p>

                    <h3><?php echo e($total_admins); ?></h3>

                </div>

            </div>

        </div>


        <div class="col-md-4">

            <div class="card shadow-sm border-0">

                <div class="card-body">

                    <p class="text-muted mb-1">Active Admins</p>

                    <h3 class="text-success">
                        <?php echo e($active_admins); ?>
                    </h3>

                </div>

            </div>

        </div>


        <div class="col-md-4">

            <div class="card shadow-sm border-0">

                <div class="card-body">

                    <p class="text-muted mb-1">Inactive Admins</p>

                    <h3 class="text-danger">
                        <?php echo e($inactive_admins); ?>
                    </h3>

                </div>

            </div>

        </div>

    </div>


    <!-- CREATE ADMIN FORM -->

    <div class="card shadow-sm border-0 mb-4">

        <div class="card-body p-4">

            <h5 class="mb-3">Create New Admin</h5>

            <form method="POST">

                <input type="hidden" name="csrf_token"
                       value="<?php echo e(csrfToken()); ?>">

                <input type="hidden" name="action" value="create">


                <div class="row g-3">

                    <div class="col-md-6">

                        <label class="form-label">Admin Name</label>

                        <input type="text"
                               name="name"
                               class="form-control"
                               maxlength="100"
                               required>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">Admin Email</label>

                        <input type="email"
                               name="email"
                               class="form-control"
                               required>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">Password</label>

                        <input type="password"
                               name="password"
                               class="form-control"
                               minlength="8"
                               required>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">Confirm Password</label>

                        <input type="password"
                               name="confirm_password"
                               class="form-control"
                               minlength="8"
                               required>

                    </div>

                </div>


                <button type="submit" class="btn btn-primary mt-3">

                    Create Admin Account

                </button>

            </form>

        </div>

    </div>


    <!-- ADMIN LIST -->

    <div class="card shadow-sm border-0">

        <div class="card-body p-4">

            <h5 class="mb-3">All Admin Accounts</h5>

            <div class="table-responsive">

                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-light">

                        <tr>

                            <th>ID</th>

                            <th>Name</th>

                            <th>Email</th>

                            <th>Status</th>

                            <th>Account</th>

                            <th>Actions</th>

                        </tr>

                    </thead>


                    <tbody>

                    <?php if ($total_admins > 0): ?>

                        <?php foreach ($admins as $admin): ?>

                            <tr>

                                <td>
                                    <?php echo e($admin['id']); ?>
                                </td>


                                <td>

                                    <?php echo e($admin['name']); ?>

                                    <?php if ((int)$admin['id'] === $current_admin_id): ?>

                                        <span class="badge bg-primary">
                                            You
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <td>
                                    <?php echo e($admin['email']); ?>
                                </td>


                                <td>

                                    <?php if ($admin['status'] === 'active'): ?>

                                        <span class="badge bg-success">
                                            Active
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-danger">
                                            Inactive
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <td>

                                    <?php if ((int)$admin['id'] === $current_admin_id): ?>

                                        <span class="text-primary">
                                            Current Account
                                        </span>

                                    <?php else: ?>

                                        <span class="text-muted">
                                            Other Admin
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <td>

                                    <?php if ((int)$admin['id'] !== $current_admin_id): ?>

                                        <div class="d-flex gap-2 flex-wrap">

                                            <!-- ACTIVATE / DEACTIVATE -->

                                            <form method="POST">

                                                <input type="hidden" name="csrf_token"
                                                       value="<?php echo e(csrfToken()); ?>">

                                                <input type="hidden" name="action"
                                                       value="toggle_status">

                                                <input type="hidden" name="admin_id"
                                                       value="<?php echo e($admin['id']); ?>">

                                                <?php if ($admin['status'] === 'active'): ?>

                                                    <button type="submit"
                                                            class="btn btn-warning btn-sm"
                                                            onclick="return confirm('Deactivate this admin account?')">

                                                        Deactivate

                                                    </button>

                                                <?php else: ?>

                                                    <button type="submit"
                                                            class="btn btn-success btn-sm">

                                                        Activate

                                                    </button>

                                                <?php endif; ?>

                                            </form>


                                            <!-- DELETE ADMIN -->

                                            <form method="POST">

                                                <input type="hidden" name="csrf_token"
                                                       value="<?php echo e(csrfToken()); ?>">

                                                <input type="hidden" name="action"
                                                       value="delete">

                                                <input type="hidden" name="admin_id"
                                                       value="<?php echo e($admin['id']); ?>">

                                                <button type="submit"
                                                        class="btn btn-danger btn-sm"
                                                        onclick="return confirm('Are you sure you want to permanently delete this admin account?')">

                                                    Delete

                                                </button>

                                            </form>

                                        </div>

                                    <?php else: ?>

                                        <span class="text-muted">
                                            Protected
                                        </span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="6" class="text-center">
                                No admin accounts found.
                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>


    <div class="alert alert-info mt-4">

        <strong>Security information:</strong>

        You cannot deactivate or delete your own account.
        The system also prevents deactivation or deletion of the last active administrator.

    </div>

</div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
