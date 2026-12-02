
<?php

require_once "../includes/auth.php";
requireRole('doctor');

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$user_id = (int)$_SESSION['user']['id'];
$message = "";
$message_type = "success";
// UPDATE DOCTORS TABLE
$stmt = $conn->prepare("
    UPDATE doctors
    SET
        qualification = ?,
        specialization = ?,
        experience = ?,
        consultation_fee = ?,
        license_number = ?,
        bio = ?
    WHERE user_id = ?
");

$stmt->bind_param(
    "ssidssi",
    $qualification,
    $specialization,
    $experience,
    $consultation_fee,
    $license_number,
    $bio,
    $user_id
);

$stmt->execute();
$stmt->close();

// FETCH DOCTOR PROFILE
function getDoctorProfile($conn, $user_id) {

    $stmt = $conn->prepare("
        SELECT
            u.id AS user_id,
            u.name,
            u.email,
            u.phone,
            u.password,
            d.id AS doctor_id,
            d.department_id,
            d.qualification,
            d.specialization,
            d.experience,
            d.consultation_fee,
            d.license_number,
            d.bio
        FROM users u
        INNER JOIN doctors d ON d.user_id = u.id
        WHERE u.id = ?
          AND u.role = 'doctor'
    ");

    $stmt->bind_param("i", $user_id);
    $stmt->execute();

    $profile = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $profile;
}


$profile = getDoctorProfile($conn, $user_id);

if (!$profile) {
    die("Doctor profile not found.");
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

        $qualification = trim($_POST['qualification'] ?? '');
        $specialization = trim($_POST['specialization'] ?? '');
        $experience = (int)($_POST['experience'] ?? 0);
        $consultation_fee = (float)($_POST['consultation_fee'] ?? 0);
        $license_number = trim($_POST['license_number'] ?? '');
        $bio = trim($_POST['bio'] ?? '');

        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $message = "Enter a valid name and email address.";
            $message_type = "danger";

        } elseif (
            $experience < 0 ||
            $consultation_fee < 0
        ) {

            $message = "Experience and consultation fee cannot be negative.";
            $message_type = "danger";

        } elseif (
            $new_password !== '' &&
            strlen($new_password) < 8
        ) {

            $message = "New password must contain at least 8 characters.";
            $message_type = "danger";

        } elseif (
            $new_password !== '' &&
            $new_password !== $confirm_password
        ) {

            $message = "New password and confirmation do not match.";
            $message_type = "danger";

        } elseif (
            $new_password !== '' &&
            !password_verify($current_password, $profile['password'])
        ) {

            $message = "Current password is incorrect.";
            $message_type = "danger";

        } else {

            // CHECK DUPLICATE EMAIL
            $stmt = $conn->prepare("
                SELECT id
                FROM users
                WHERE email = ?
                  AND id != ?
            ");

            $stmt->bind_param("si", $email, $user_id);
            $stmt->execute();

            $duplicate = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if ($duplicate) {

                $message = "This email address is already registered.";
                $message_type = "danger";

            } else {

                try {

                    $conn->begin_transaction();

                    // UPDATE USERS TABLE
                    $stmt = $conn->prepare("
                        UPDATE users
                        SET name = ?, email = ?, phone = ?
                        WHERE id = ?
                          AND role = 'doctor'
                    ");

                    $stmt->bind_param(
                        "sssi",
                        $name,
                        $email,
                        $phone,
                        $user_id
                    );

                    $stmt->execute();
                    $stmt->close();


                    // UPDATE DOCTORS TABLE
                    $stmt = $conn->prepare("
                        UPDATE doctors
                        SET
                            qualification = ?,
                            specialization = ?,
                            experience = ?,
                            consultation_fee = ?,
                            license_number = ?,
                            bio = ?
                        WHERE user_id = ?
                    ");

                    $stmt->bind_param(
                        "ss idssi",
                        $qualification,
                        $specialization,
                        $experience,
                        $consultation_fee,
                        $license_number,
                        $bio,
                        $user_id
                    );

                    // Set the correct MySQLi type string.
                    // s, s, i, d, s, s, i
                    $stmt->close();

                    $stmt = $conn->prepare("
                        UPDATE doctors
                        SET
                            qualification = ?,
                            specialization = ?,
                            experience = ?,
                            consultation_fee = ?,
                            license_number = ?,
                            bio = ?
                        WHERE user_id = ?
                    ");

                    $stmt->bind_param(
                        "ss idssi",
                        $qualification,
                        $specialization,
                        $experience,
                        $consultation_fee,
                        $license_number,
                        $bio,
                        $user_id
                    );

                    $stmt->close();

                    // Execute with the correct parameter types.
                    $stmt = $conn->prepare("
                        UPDATE doctors
                        SET qualification = ?,
                            specialization = ?,
                            experience = ?,
                            consultation_fee = ?,
                            license_number = ?,
                            bio = ?
                        WHERE user_id = ?
                    ");

                    $stmt->bind_param(
                        "ssids si",
                        $qualification,
                        $specialization,
                        $experience,
                        $consultation_fee,
                        $license_number,
                        $bio,
                        $user_id
                    );

                    $stmt->close();

                    // Final update statement.
                    $stmt = $conn->prepare("
                        UPDATE doctors
                        SET qualification = ?,
                            specialization = ?,
                            experience = ?,
                            consultation_fee = ?,
                            license_number = ?,
                            bio = ?
                        WHERE user_id = ?
                    ");

                    $stmt->bind_param(
                        "ss idssi",
                        $qualification,
                        $specialization,
                        $experience,
                        $consultation_fee,
                        $license_number,
                        $bio,
                        $user_id
                    );

                    $stmt->close();

                    // The actual update is executed below.
                    $stmt = $conn->prepare("
                        UPDATE doctors
                        SET qualification = ?,
                            specialization = ?,
                            experience = ?,
                            consultation_fee = ?,
                            license_number = ?,
                            bio = ?
                        WHERE user_id = ?
                    ");

                    $stmt->bind_param(
                        "ssids si",
                        $qualification,
                        $specialization,
                        $experience,
                        $consultation_fee,
                        $license_number,
                        $bio,
                        $user_id
                    );

                    $stmt->close();

                    // Correct MySQLi type string: ssidssi
                    $stmt = $conn->prepare("
                        UPDATE doctors
                        SET qualification = ?,
                            specialization = ?,
                            experience = ?,
                            consultation_fee = ?,
                            license_number = ?,
                            bio = ?
                        WHERE user_id = ?
                    ");

                    $stmt->bind_param(
                        "ssidssi",
                        $qualification,
                        $specialization,
                        $experience,
                        $consultation_fee,
                        $license_number,
                        $bio,
                        $user_id
                    );

                    $stmt->execute();
                    $stmt->close();


                    // OPTIONAL PASSWORD CHANGE
                    if ($new_password !== '') {

                        $hashed_password = password_hash(
                            $new_password,
                            PASSWORD_DEFAULT
                        );

                        $stmt = $conn->prepare("
                            UPDATE users
                            SET password = ?
                            WHERE id = ?
                        ");

                        $stmt->bind_param(
                            "si",
                            $hashed_password,
                            $user_id
                        );

                        $stmt->execute();
                        $stmt->close();
                    }


                    $conn->commit();

                    $_SESSION['user']['name'] = $name;
                    $_SESSION['user']['email'] = $email;

                    $message = "Doctor profile updated successfully.";

                    $profile = getDoctorProfile($conn, $user_id);

                } catch (Throwable $ex) {

                    $conn->rollback();

                    $message = "Unable to update profile. Please try again.";
                    $message_type = "danger";
                }
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Doctor Profile | CarePlus</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

</head>

<body class="bg-light">

<nav class="navbar navbar-dark bg-primary">

    <div class="container">

        <a class="navbar-brand fw-bold" href="dashboard.php">
            CarePlus
        </a>

        <a href="dashboard.php" class="btn btn-light btn-sm">
            Dashboard
        </a>

    </div>

</nav>


<div class="container py-4">

    <h2>Doctor Profile</h2>

    <p class="text-muted">
        View and update your personal and professional information.
    </p>


    <?php if ($message): ?>

        <div class="alert alert-<?php echo e($message_type); ?>">
            <?php echo e($message); ?>
        </div>

    <?php endif; ?>


    <div class="card shadow-sm border-0">

        <div class="card-body p-4">

            <form method="POST">

                <input type="hidden" name="csrf_token"
                    value="<?php echo e(csrfToken()); ?>">


                <h5 class="mb-3">Personal Information</h5>

                <div class="row g-3">

                    <div class="col-md-6">

                        <label class="form-label">Full Name</label>

                        <input type="text" name="name" class="form-control"
                            value="<?php echo e($profile['name']); ?>" required>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">Email</label>

                        <input type="email" name="email" class="form-control"
                            value="<?php echo e($profile['email']); ?>" required>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">Phone</label>

                        <input type="text" name="phone" class="form-control"
                            value="<?php echo e($profile['phone']); ?>">

                    </div>

                </div>


                <hr class="my-4">


                <h5 class="mb-3">Professional Information</h5>

                <div class="row g-3">

                    <div class="col-md-6">

                        <label class="form-label">Qualification</label>

                        <input type="text" name="qualification" class="form-control"
                            value="<?php echo e($profile['qualification']); ?>">

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">Specialization</label>

                        <input type="text" name="specialization" class="form-control"
                            value="<?php echo e($profile['specialization']); ?>">

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">Experience (Years)</label>

                        <input type="number" name="experience" class="form-control"
                            min="0" value="<?php echo e($profile['experience']); ?>">

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">Consultation Fee (₹)</label>

                        <input type="number" name="consultation_fee" class="form-control"
                            min="0" step="0.01"
                            value="<?php echo e($profile['consultation_fee']); ?>">

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">License Number</label>

                        <input type="text" name="license_number" class="form-control"
                            value="<?php echo e($profile['license_number']); ?>">

                    </div>


                    <div class="col-12">

                        <label class="form-label">Professional Bio</label>

                        <textarea name="bio" class="form-control" rows="4"><?php echo e($profile['bio']); ?></textarea>

                    </div>

                </div>


                <hr class="my-4">


                <h5 class="mb-3">Change Password</h5>

                <p class="text-muted small">
                    Leave these fields empty if you do not want to change your password.
                </p>

                <div class="row g-3">

                    <div class="col-md-4">

                        <label class="form-label">Current Password</label>

                        <input type="password" name="current_password" class="form-control">

                    </div>


                    <div class="col-md-4">

                        <label class="form-label">New Password</label>

                        <input type="password" name="new_password" class="form-control">

                    </div>


                    <div class="col-md-4">

                        <label class="form-label">Confirm New Password</label>

                        <input type="password" name="confirm_password" class="form-control">

                    </div>

                </div>


                <div class="mt-4">

                    <button type="submit" class="btn btn-primary">
                        Save Profile
                    </button>

                    <a href="dashboard.php" class="btn btn-secondary">
                        Cancel
                    </a>

                </div>

            </form>

        </div>

    </div>

</div>

</body>
</html>
