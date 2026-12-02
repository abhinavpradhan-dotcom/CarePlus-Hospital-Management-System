
<?php

require_once "../includes/auth.php";
requireRole('patient');

$user_id = (int)($_SESSION['user']['id'] ?? 0);

$message = "";
$message_type = "success";

if ($user_id <= 0) {
    die("Invalid session. Please login again.");
}

// FETCH PROFILE DETAILS

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function fetchPatientProfile($conn, $user_id) {

    $stmt = $conn->prepare("
        SELECT
            p.id AS patient_id,
            p.date_of_birth,
            p.gender,
            p.blood_group,
            p.address,
            p.emergency_contact,
            u.name,
            u.email,
            u.phone,
            u.password
        FROM patients p
        INNER JOIN users u ON p.user_id = u.id
        WHERE p.user_id = ?
        LIMIT 1
    ");

    $stmt->bind_param("i", $user_id);
    $stmt->execute();

    $profile = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $profile;
}

$patient = fetchPatientProfile($conn, $user_id);

if (!$patient) {
    die("Patient record not found. Please contact the administrator.");
}

// PROCESS PROFILE UPDATE

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {

        $message = "Invalid request. Please refresh the page.";
        $message_type = "danger";

    } else {

        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        $dob = $_POST['date_of_birth'] ?? '';
        $gender = $_POST['gender'] ?? '';
        $blood_group = trim($_POST['blood_group'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $emergency_contact = trim($_POST['emergency_contact'] ?? '');

        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        $valid_genders = ['male', 'female', 'other'];

        $valid_blood_groups = [
            '',
            'A+', 'A-', 'B+', 'B-',
            'AB+', 'AB-', 'O+', 'O-'
        ];

        // BASIC VALIDATION

        if ($name === '' || $email === '') {

            $message = "Name and email are required.";
            $message_type = "danger";

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $message = "Please enter a valid email address.";
            $message_type = "danger";

        } elseif (strlen($name) > 150 || strlen($email) > 255) {

            $message = "Name or email is too long.";
            $message_type = "danger";

        } elseif ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {

            $message = "Please enter a valid phone number.";
            $message_type = "danger";

        } elseif (
            $gender !== '' &&
            !in_array($gender, $valid_genders, true)
        ) {

            $message = "Invalid gender selection.";
            $message_type = "danger";

        } elseif (
            !in_array($blood_group, $valid_blood_groups, true)
        ) {

            $message = "Invalid blood group selection.";
            $message_type = "danger";

        } elseif (
            $emergency_contact !== '' &&
            !preg_match('/^[0-9+\-\s()]{7,15}$/', $emergency_contact)
        ) {

            $message = "Please enter a valid emergency contact number.";
            $message_type = "danger";

        } elseif (
            $dob !== '' &&
            (
                !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob) ||
                !DateTime::createFromFormat('!Y-m-d', $dob) ||
                DateTime::createFromFormat('!Y-m-d', $dob)->format('Y-m-d') !== $dob ||
                $dob > date('Y-m-d')
            )
        ) {

            $message = "Please enter a valid date of birth.";
            $message_type = "danger";

        } elseif (
            $new_password !== '' &&
            (
                $current_password === '' ||
                $confirm_password === ''
            )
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

            // CHECK DUPLICATE EMAIL

            $check = $conn->prepare("
                SELECT id
                FROM users
                WHERE email = ? AND id != ?
                LIMIT 1
            ");

            $check->bind_param("si", $email, $user_id);
            $check->execute();

            $duplicate = $check->get_result()->num_rows > 0;

            $check->close();

            if ($duplicate) {

                $message = "This email address is already registered.";
                $message_type = "danger";

            } else {

                // VERIFY CURRENT PASSWORD IF CHANGING PASSWORD

                $password_valid = true;

                if ($new_password !== '') {

                    if (!password_verify(
                        $current_password,
                        $patient['password']
                    )) {

                        $password_valid = false;
                        $message = "Your current password is incorrect.";
                        $message_type = "danger";

                    }
                }

                if ($password_valid) {

                    // UPDATE DATABASE

                    try {

                        $conn->begin_transaction();

                        if ($new_password !== '') {

                            $hashed_password = password_hash(
                                $new_password,
                                PASSWORD_DEFAULT
                            );

                            $stmt = $conn->prepare("
                                UPDATE users
                                SET name = ?,
                                    email = ?,
                                    phone = ?,
                                    password = ?
                                WHERE id = ? AND role = 'patient'
                            ");

                            $stmt->bind_param(
                                "ssssi",
                                $name,
                                $email,
                                $phone,
                                $hashed_password,
                                $user_id
                            );

                        } else {

                            $stmt = $conn->prepare("
                                UPDATE users
                                SET name = ?,
                                    email = ?,
                                    phone = ?
                                WHERE id = ? AND role = 'patient'
                            ");

                            $stmt->bind_param(
                                "sssi",
                                $name,
                                $email,
                                $phone,
                                $user_id
                            );
                        }

                        if (!$stmt->execute()) {
                            throw new Exception("Unable to update user information.");
                        }

                        if ($stmt->affected_rows < 0) {
                            throw new Exception("User information update failed.");
                        }

                        $stmt->close();

                        $patient_id = (int)$patient['patient_id'];

                        $stmt = $conn->prepare("
                            UPDATE patients
                            SET date_of_birth = NULLIF(?, ''),
                                gender = NULLIF(?, ''),
                                blood_group = NULLIF(?, ''),
                                address = NULLIF(?, ''),
                                emergency_contact = NULLIF(?, '')
                            WHERE id = ?
                        ");

                        $stmt->bind_param(
                            "sssssi",
                            $dob,
                            $gender,
                            $blood_group,
                            $address,
                            $emergency_contact,
                            $patient_id
                        );

                        if (!$stmt->execute()) {
                            throw new Exception("Unable to update patient information.");
                        }

                        $stmt->close();

                        $conn->commit();

                        // UPDATE SESSION

                        $_SESSION['user']['name'] = $name;
                        $_SESSION['user']['email'] = $email;

                        $message = "Your profile has been updated successfully.";
                        $message_type = "success";

                    } catch (Throwable $e) {

                        $conn->rollback();

                        error_log("Patient profile update error: " . $e->getMessage());

                        $message = "Unable to update profile. Please try again.";
                        $message_type = "danger";
                    }
                }
            }
        }
    }

    // REFRESH PROFILE DATA

    $patient = fetchPatientProfile($conn, $user_id);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Profile | CarePlus</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>

        body {
            background: #f4f7fb;
        }

        .profile-header {
            background: linear-gradient(135deg, #0d6efd, #084298);
            color: white;
            border-radius: 12px;
        }

        .profile-card {
            border: none;
            border-radius: 12px;
        }

        .profile-avatar {
            width: 85px;
            height: 85px;
            border-radius: 50%;
            background: #ffffff;
            color: #0d6efd;
            font-size: 35px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: auto;
            font-weight: bold;
        }

    </style>

</head>

<body>

<nav class="navbar bg-white shadow-sm px-3 py-3">

    <div class="container-fluid">

        <a href="dashboard.php"
           class="navbar-brand fw-bold text-primary">

            <i class="fa-solid fa-hospital"></i>
            CarePlus

        </a>

        <a href="dashboard.php" class="btn btn-outline-primary btn-sm">
            <i class="fa-solid fa-arrow-left"></i>
            Dashboard
        </a>

    </div>

</nav>


<div class="container py-4">

    <div class="profile-header p-4 mb-4 shadow-sm">

        <h2>My Profile</h2>

        <p class="mb-0">
            Manage your personal information and account security.
        </p>

    </div>


    <?php if ($message !== ''): ?>

        <div class="alert alert-<?= e($message_type) ?>">
            <?= e($message) ?>
        </div>

    <?php endif; ?>


    <div class="row g-4">

        <!-- PROFILE INFORMATION -->

        <div class="col-lg-4">

            <div class="card profile-card shadow-sm p-4 text-center">

                <div class="profile-avatar mb-3">

                    <?= e(strtoupper(substr($patient['name'], 0, 1))) ?>

                </div>

                <h4><?= e($patient['name']) ?></h4>

                <p class="text-muted mb-2">
                    <?= e($patient['email']) ?>
                </p>

                <span class="badge bg-primary">
                    Patient Account
                </span>

                <hr>

                <p class="mb-1">
                    <strong>Phone:</strong>
                    <?= e($patient['phone'] ?: 'Not provided') ?>
                </p>

                <p class="mb-0">
                    <strong>Blood Group:</strong>
                    <?= e($patient['blood_group'] ?: 'Not provided') ?>
                </p>

            </div>

        </div>


        <!-- EDIT PROFILE FORM -->

        <div class="col-lg-8">

            <div class="card profile-card shadow-sm">

                <div class="card-header bg-white p-3">

                    <h5 class="mb-0">
                        <i class="fa-solid fa-user-pen text-primary"></i>
                        Personal Information
                    </h5>

                </div>

                <div class="card-body p-4">

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e(csrfToken()) ?>"
                        >

                        <div class="row g-3">

                            <div class="col-md-6">

                                <label class="form-label">Full Name *</label>

                                <input
                                    type="text"
                                    name="name"
                                    class="form-control"
                                    value="<?= e($patient['name']) ?>"
                                    maxlength="150"
                                    required
                                >

                            </div>


                            <div class="col-md-6">

                                <label class="form-label">Email Address *</label>

                                <input
                                    type="email"
                                    name="email"
                                    class="form-control"
                                    value="<?= e($patient['email']) ?>"
                                    maxlength="255"
                                    required
                                >

                            </div>


                            <div class="col-md-6">

                                <label class="form-label">Phone Number</label>

                                <input
                                    type="text"
                                    name="phone"
                                    class="form-control"
                                    value="<?= e($patient['phone']) ?>"
                                >

                            </div>


                            <div class="col-md-6">

                                <label class="form-label">Date of Birth</label>

                                <input
                                    type="date"
                                    name="date_of_birth"
                                    class="form-control"
                                    value="<?= e($patient['date_of_birth']) ?>"
                                    max="<?= date('Y-m-d') ?>"
                                >

                            </div>


                            <div class="col-md-6">

                                <label class="form-label">Gender</label>

                                <select name="gender" class="form-select">

                                    <option value="">Select Gender</option>

                                    <option value="male"
                                        <?= $patient['gender'] === 'male' ? 'selected' : '' ?>>
                                        Male
                                    </option>

                                    <option value="female"
                                        <?= $patient['gender'] === 'female' ? 'selected' : '' ?>>
                                        Female
                                    </option>

                                    <option value="other"
                                        <?= $patient['gender'] === 'other' ? 'selected' : '' ?>>
                                        Other
                                    </option>

                                </select>

                            </div>


                            <div class="col-md-6">

                                <label class="form-label">Blood Group</label>

                                <select name="blood_group" class="form-select">

                                    <option value="">Select Blood Group</option>

                                    <?php
                                    $blood_groups = [
                                        'A+', 'A-', 'B+', 'B-',
                                        'AB+', 'AB-', 'O+', 'O-'
                                    ];
                                    ?>

                                    <?php foreach ($blood_groups as $group): ?>

                                        <option value="<?= e($group) ?>"
                                            <?= $patient['blood_group'] === $group ? 'selected' : '' ?>>

                                            <?= e($group) ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>


                            <div class="col-md-12">

                                <label class="form-label">Address</label>

                                <textarea
                                    name="address"
                                    class="form-control"
                                    rows="3"
                                ><?= e($patient['address']) ?></textarea>

                            </div>


                            <div class="col-md-12">

                                <label class="form-label">Emergency Contact</label>

                                <input
                                    type="text"
                                    name="emergency_contact"
                                    class="form-control"
                                    value="<?= e($patient['emergency_contact']) ?>"
                                >

                            </div>

                        </div>


                        <hr class="my-4">


                        <!-- PASSWORD CHANGE -->

                        <h5 class="mb-3">
                            <i class="fa-solid fa-lock text-primary"></i>
                            Change Password
                        </h5>

                        <p class="text-muted small">
                            Leave these fields empty if you do not want
                            to change your password.
                        </p>


                        <div class="mb-3">

                            <label class="form-label">
                                Current Password
                            </label>

                            <input
                                type="password"
                                name="current_password"
                                class="form-control"
                                autocomplete="current-password"
                            >

                        </div>


                        <div class="mb-3">

                            <label class="form-label">
                                New Password
                            </label>

                            <input
                                type="password"
                                name="new_password"
                                class="form-control"
                                minlength="8"
                                autocomplete="new-password"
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
                                autocomplete="new-password"
                            >

                        </div>


                        <button type="submit" class="btn btn-primary">

                            <i class="fa-solid fa-floppy-disk"></i>
                            Save Changes

                        </button>


                        <a href="dashboard.php"
                           class="btn btn-outline-secondary ms-2">

                            Cancel

                        </a>

                    </form>

                </div>

            </div>

        </div>

    </div>

</div>

</body>
</html>
