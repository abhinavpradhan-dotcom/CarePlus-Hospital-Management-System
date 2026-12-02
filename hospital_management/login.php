
<?php

require_once "includes/auth.php";

if (isLoggedIn()) {
    redirectByRole($_SESSION['user']['role']);
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {

        $error = "Invalid form submission. Please try again.";

    } else {

        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            $password === ''
        ) {

            $error = "Please enter a valid email and password.";

        } else {

            $stmt = $conn->prepare(
                "SELECT id, name, email, password, role, status
                 FROM users
                 WHERE email = ?
                 LIMIT 1"
            );

            $stmt->bind_param("s", $email);
            $stmt->execute();

            $result = $stmt->get_result();

            if ($user = $result->fetch_assoc()) {

                if (
                    $user['status'] === 'active' &&
                    password_verify($password, $user['password'])
                ) {

                    // Regenerate session ID after login

                    session_regenerate_id(true);

                    // Store user information in session

                    $_SESSION['user'] = [
                        'id' => $user['id'],
                        'name' => $user['name'],
                        'email' => $user['email'],
                        'role' => $user['role']
                    ];

                    // Redirect according to role

                    redirectByRole($user['role']);

                } else {

                    $error = "Invalid email or password.";

                }

            } else {

                $error = "Invalid email or password.";

            }

            $stmt->close();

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

    <title>Login | CarePlus Hospital</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <link rel="stylesheet" href="assets/css/auth.css">

</head>

<body>

<div class="auth-container">

    <div class="auth-card login-card">

        <div class="auth-heading">

            <i class="fa-solid fa-hospital"></i>

            <h2>Welcome Back!</h2>

            <p>Login to your CarePlus Hospital account</p>

        </div>

        <?php if ($error): ?>

            <div class="alert alert-danger">
                <?= htmlspecialchars($error) ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="login.php">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= htmlspecialchars(csrfToken()) ?>">

            <div class="mb-3">

                <label>Email Address</label>

                <div class="input-group">

                    <span class="input-group-text">
                        <i class="fa-solid fa-envelope"></i>
                    </span>

                    <input type="email"
                           name="email"
                           class="form-control"
                           placeholder="Enter your email"
                           required
                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">

                </div>

            </div>

            <div class="mb-4">

                <label>Password</label>

                <div class="input-group">

                    <span class="input-group-text">
                        <i class="fa-solid fa-lock"></i>
                    </span>

                    <input type="password"
                           name="password"
                           class="form-control"
                           placeholder="Enter your password"
                           required>

                </div>

            </div>

            <button type="submit"
                    class="btn btn-auth w-100">

                Login

                <i class="fa-solid fa-arrow-right ms-2"></i>

            </button>

        </form>

        <div class="auth-footer">

            Don't have a patient account?

            <a href="register.php">Register here</a>

            <br>

            <a href="index.php">Back to Home</a>

        </div>

    </div>

</div>

</body>
</html>
