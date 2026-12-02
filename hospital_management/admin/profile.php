
<?php

require_once "../includes/auth.php";
requireRole('admin');

$message = "";
$message_type = "success";

$admin_id = (int)($_SESSION['user']['id'] ?? 0);

if ($admin_id <= 0) {
    die("Admin session not found. Please log in again.");
}

// UPDATE PROFILE

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {

        $message = "Invalid request. Please refresh the page.";
        $message_type = "danger";

    } else {

        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if ($name === '' || $email === '') {

            $message = "Name and email are required.";
            $message_type = "danger";

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $message = "Please enter a valid email address.";
            $message_type = "danger";

        } elseif (
            $new_password !== '' &&
            ($current_password === '' || $confirm_password === '')
        ) {

            $message = "Enter your current password and confirm your new password.";
            $message_type = "danger";

        } elseif (
            $new_password !== '' &&
            $new_password !== $confirm_password
        ) {

            $message = "New password and confirmation do not match.";
            $message_type = "danger";

        } elseif (
            $new_password !== '' &&
            strlen($new_password) < 8
        ) {

            $message = "New password must contain at least 8 characters.";
            $message_type = "danger";

        } else {

            // CHECK EMAIL DUPLICATION

            $check = $conn->prepare(
                "SELECT id FROM users WHERE email = ? AND id != ?"
            );

            $check->bind_param("si", $email, $admin_id);
            $check->execute();

            $duplicate = $check->get_result()->num_rows > 0;

            $check->close();

            if ($duplicate) {

                $message = "This email address is already registered.";
                $message_type = "danger";

            } else {

                // UPDATE NAME, EMAIL AND PHONE

                if ($new_password === '') {

                    $stmt = $conn->prepare(
                        "UPDATE users
                         SET name = ?, email = ?, phone = ?
                         WHERE id = ? AND role = 'admin'"
                    );

                    $stmt->bind_param(
                        "sssi",
                        $name,
                        $email,
                        $phone,
                        $admin_id
                    );

                } else {

                    // VERIFY CURRENT PASSWORD

                    $password_stmt = $conn->prepare(
                        "SELECT password FROM users
                         WHERE id = ? AND role = 'admin'"
                    );

                    $password_stmt->bind_param("i", $admin_id);
                    $password_stmt->execute();

                    $password_result = $password_stmt->get_result();
                    $admin_record = $password_result->fetch_assoc();

                    $password_stmt->close();

                    if (
                        !$admin_record ||
                        !password_verify(
                            $current_password,
                            $admin_record['password']
                        )
                    ) {

                        $message = "Your current password is incorrect.";
                        $message_type = "danger";

                    } else {

                        $hashed_password = password_hash(
                            $new_password,
                            PASSWORD_DEFAULT
                        );

                        $stmt = $conn->prepare(
                            "UPDATE users
                             SET name = ?, email = ?, phone = ?, password = ?
                             WHERE id = ? AND role = 'admin'"
                        );

                        $stmt->bind_param(
                            "ssssi",
                            $name,
                            $email,
                            $phone,
                            $hashed_password,
                            $admin_id
                        );
                    }
                }

                if (
                    !isset($message) ||
                    $message_type === 'success'
                ) {

                    if (isset($stmt) && $stmt) {

                        if ($stmt->execute()) {

                            // UPDATE SESSION INFORMATION

                            $_SESSION['user']['name'] = $name;
                            $_SESSION['user']['email'] = $email;

                            $message = "Profile updated successfully.";
                            $message_type = "success";

                        } else {

                            $message = "Unable to update profile.";
                            $message_type = "danger";

                        }

                        $stmt->close();
                    }
                }
            }
        }
    }
}

// FETCH ADMIN DETAILS

$stmt = $conn->prepare(
    "SELECT name, email, phone
     FROM users
     WHERE id = ? AND role = 'admin'"
);

$stmt->bind_param("i", $admin_id);
$stmt->execute();

$admin = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$admin) {
    die("Admin profile not found.");
}

require_once "header.php";

?>

<div class="container-fluid">

    <div class="mb-4">
        <h2>My Profile</h2>
        <p class="text-muted">
            View and update your admin account details.
        </p>
    </div>

    <?php if ($message !== ""): ?>

        <div class="alert alert-<?= htmlspecialchars($message_type) ?>">
            <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>

    <div class="row">

        <div class="col-lg-8">

            <div class="card shadow-sm">

                <div class="card-header bg-white">
                    <h5 class="mb-0">Personal Information</h5>
                </div>

                <div class="card-body">

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= htmlspecialchars(csrfToken()) ?>"
                        >

                        <div class="mb-3">

                            <label class="form-label">Full Name</label>

                            <input
                                type="text"
                                name="name"
                                class="form-control"
                                value="<?= htmlspecialchars($admin['name']) ?>"
                                required
                            >

                        </div>

                        <div class="mb-3">

                            <label class="form-label">Email Address</label>

                            <input
                                type="email"
                                name="email"
                                class="form-control"
                                value="<?= htmlspecialchars($admin['email']) ?>"
                                required
                            >

                        </div>

                        <div class="mb-4">

                            <label class="form-label">Phone Number</label>

                            <input
                                type="text"
                                name="phone"
                                class="form-control"
                                value="<?= htmlspecialchars($admin['phone'] ?? '') ?>"
                            >

                        </div>

                        <hr>

                        <h5 class="mb-3">Change Password</h5>

                        <p class="text-muted small">
                            Leave these fields empty if you do not want to
                            change your password.
                        </p>

                        <div class="mb-3">

                            <label class="form-label">Current Password</label>

                            <input
                                type="password"
                                name="current_password"
                                class="form-control"
                            >

                        </div>

                        <div class="mb-3">

                            <label class="form-label">New Password</label>

                            <input
                                type="password"
                                name="new_password"
                                class="form-control"
                                minlength="8"
                            >

                        </div>

                        <div class="mb-4">

                            <label class="form-label">
                                Confirm New Password
                            </label>

                            <input
                                type="password"
                                name="confirm_password"
                                class="form-control"
                                minlength="8"
                            >

                        </div>

                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-floppy-disk"></i>
                            Save Changes
                        </button>

                    </form>

                </div>

            </div>

        </div>

        <div class="col-lg-4">

            <div class="card shadow-sm text-center p-4">

                <div class="mb-3">

                    <div
                        class="rounded-circle bg-primary text-white d-inline-flex
                        align-items-center justify-content-center"
                        style="width:80px;height:80px;font-size:32px;"
                    >
                        <?= htmlspecialchars(strtoupper(substr($admin['name'], 0, 1))) ?>
                    </div>

                </div>

                <h5><?= htmlspecialchars($admin['name']) ?></h5>

                <p class="text-muted mb-1">
                    <?= htmlspecialchars($admin['email']) ?>
                </p>

                <span class="badge bg-primary">Administrator</span>

            </div>

        </div>

    </div>

</div>

<?php require_once "footer.php"; ?>
