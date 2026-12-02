
<?php

require_once "includes/auth.php";

if (isLoggedIn()) {
    redirectByRole($_SESSION['user']['role']);
}

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {

        $error = "Invalid form submission. Please try again.";

    } else {

        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $dob = $_POST['date_of_birth'] ?? '';
        $gender = $_POST['gender'] ?? '';
        $blood_group = $_POST['blood_group'] ?? '';
        $address = trim($_POST['address'] ?? '');
        $emergency_contact = trim($_POST['emergency_contact'] ?? '');

        if (
            $name === '' ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            $phone === '' ||
            $password === ''
        ) {

            $error = "Please provide all required information.";

        } elseif (!preg_match('/^[0-9+\-\s]{7,15}$/', $phone)) {

            $error = "Please enter a valid phone number.";

        } elseif (strlen($password) < 8) {

            $error = "Password must contain at least 8 characters.";

        } elseif ($password !== $confirm_password) {

            $error = "Passwords do not match.";

        } elseif (
            !in_array($gender, ['male', 'female', 'other'], true)
        ) {

            $error = "Please select a valid gender.";

        } elseif (
            $dob !== '' &&
            (
                !DateTime::createFromFormat('Y-m-d', $dob) ||
                DateTime::createFromFormat('Y-m-d', $dob)->format('Y-m-d') !== $dob ||
                $dob > date('Y-m-d')
            )
        ) {

            $error = "Please enter a valid date of birth.";

        } else {

            try {

                // Check whether email already exists

                $check = $conn->prepare(
                    "SELECT id FROM users WHERE email = ?"
                );

                $check->bind_param("s", $email);
                $check->execute();
                $check->store_result();

                if ($check->num_rows > 0) {

                    $error = "This email is already registered.";

                } else {

                    // Secure password hashing

                    $hashed_password = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    // Start database transaction

                    $conn->begin_transaction();

                    // Insert user account

                    $user_stmt = $conn->prepare(
                        "INSERT INTO users
                        (name, email, phone, password, role)
                        VALUES (?, ?, ?, ?, 'patient')"
                    );

                    $user_stmt->bind_param(
                        "ssss",
                        $name,
                        $email,
                        $phone,
                        $hashed_password
                    );

                    $user_stmt->execute();

                    $user_id = $conn->insert_id;

                    // Insert patient profile

                    $patient_stmt = $conn->prepare(
                        "INSERT INTO patients
                        (user_id, date_of_birth, gender,
                         blood_group, address, emergency_contact)
                        VALUES (?, NULLIF(?, ''), ?, NULLIF(?, ''),
                                NULLIF(?, ''), NULLIF(?, ''))"
                    );

                    $patient_stmt->bind_param(
                        "isssss",
                        $user_id,
                        $dob,
                        $gender,
                        $blood_group,
                        $address,
                        $emergency_contact
                    );

                    $patient_stmt->execute();

                    // Save both records together

                    $conn->commit();

                    $success = "Registration successful! You can now login.";

                }

                $check->close();

            } catch (Throwable $e) {

                $conn->rollback();

                error_log($e->getMessage());

                $error = "Registration failed. Please try again.";

            }

        }

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Patient Registration | CarePlus Hospital</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <link rel="stylesheet" href="assets/css/auth.css">

</head>

<body>

<div class="auth-container">

    <div class="auth-card registration-card">

        <div class="auth-heading">

            <i class="fa-solid fa-hospital"></i>

            <h2>CarePlus Hospital</h2>

            <p>Create your patient account</p>

        </div>

        <?php if ($error): ?>

            <div class="alert alert-danger">
                <?= htmlspecialchars($error) ?>
            </div>

        <?php endif; ?>

        <?php if ($success): ?>

            <div class="alert alert-success">
                <?= htmlspecialchars($success) ?>
                <a href="login.php">Login here</a>
            </div>

        <?php endif; ?>

        <form method="POST" action="register.php">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= htmlspecialchars(csrfToken()) ?>">

            <div class="row">

                <div class="col-md-6 mb-3">

                    <label>Full Name *</label>

                    <input type="text"
                           name="name"
                           class="form-control"
                           maxlength="100"
                           required
                           value="<?= htmlspecialchars($_POST['name'] ?? '') ?>">

                </div>

                <div class="col-md-6 mb-3">

                    <label>Email Address *</label>

                    <input type="email"
                           name="email"
                           class="form-control"
                           maxlength="100"
                           required
                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">

                </div>

                <div class="col-md-6 mb-3">

                    <label>Phone Number *</label>

                    <input type="tel"
                           name="phone"
                           class="form-control"
                           maxlength="15"
                           required
                           value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">

                </div>

                <div class="col-md-6 mb-3">

                    <label>Date of Birth</label>

                    <input type="date"
                           name="date_of_birth"
                           class="form-control"
                           value="<?= htmlspecialchars($_POST['date_of_birth'] ?? '') ?>">

                </div>

                <div class="col-md-6 mb-3">

                    <label>Gender *</label>

                    <select name="gender" class="form-select" required>

                        <option value="">Select Gender</option>

                        <option value="male">Male</option>

                        <option value="female">Female</option>

                        <option value="other">Other</option>

                    </select>

                </div>

                <div class="col-md-6 mb-3">

                    <label>Blood Group</label>

                    <select name="blood_group" class="form-select">

                        <option value="">Select Blood Group</option>

                        <?php foreach (
                            ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']
                            as $group
                        ): ?>

                            <option value="<?= $group ?>"
                                <?= (($_POST['blood_group'] ?? '') === $group) ? 'selected' : '' ?>>
                                <?= $group ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-12 mb-3">

                    <label>Address</label>

                    <textarea name="address"
                              class="form-control"
                              rows="2"><?= htmlspecialchars($_POST['address'] ?? '') ?></textarea>

                </div>

                <div class="col-12 mb-3">

                    <label>Emergency Contact</label>

                    <input type="tel"
                           name="emergency_contact"
                           class="form-control"
                           maxlength="15"
                           value="<?= htmlspecialchars($_POST['emergency_contact'] ?? '') ?>">

                </div>

                <div class="col-md-6 mb-3">

                    <label>Password *</label>

                    <input type="password"
                           name="password"
                           class="form-control"
                           minlength="8"
                           required>

                </div>

                <div class="col-md-6 mb-3">

                    <label>Confirm Password *</label>

                    <input type="password"
                           name="confirm_password"
                           class="form-control"
                           minlength="8"
                           required>

                </div>

            </div>

            <button type="submit"
                    class="btn btn-auth w-100">

                Create Account

            </button>

        </form>

        <div class="auth-footer">

            Already have an account?

            <a href="login.php">Login here</a>

            <br>

            <a href="index.php">Back to Home</a>

        </div>

    </div>

</div>

</body>
</html>
