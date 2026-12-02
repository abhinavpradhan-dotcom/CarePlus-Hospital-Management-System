
<?php

require_once "config/db.php";

$message = "";
$created = false;

// Check whether an admin already exists

$result = $conn->query(
    "SELECT id FROM users WHERE role = 'admin' LIMIT 1"
);

if ($result->num_rows > 0) {

    $message = "An admin account already exists. Setup is disabled.";

} elseif ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (
        $name === '' ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($password) < 8
    ) {

        $message = "Enter a valid name, email and password of at least 8 characters.";

    } else {

        $hash = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $conn->prepare(
            "INSERT INTO users (name, email, password, role)
             VALUES (?, ?, ?, 'admin')"
        );

        $stmt->bind_param("sss", $name, $email, $hash);

        try {

            $stmt->execute();

            $message = "Admin account created successfully!";
            $created = true;

        } catch (mysqli_sql_exception $e) {

            $message = "Unable to create admin. Check whether the email is already used.";

        }

        $stmt->close();

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Initial Admin Setup</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

</head>

<body class="bg-light">

<div class="container py-5">

    <div class="card shadow-sm mx-auto p-4" style="max-width:500px">

        <h3 class="mb-3">Create First Admin</h3>

        <p class="text-muted">
            This page is only for initial administrator setup.
        </p>

        <div class="alert alert-info">
            <?= htmlspecialchars($message) ?>
        </div>

        <?php if (!$created && $result->num_rows === 0): ?>

        <form method="POST">

            <div class="mb-3">

                <label class="form-label">Admin Name</label>

                <input type="text"
                       name="name"
                       class="form-control"
                       required>

            </div>

            <div class="mb-3">

                <label class="form-label">Admin Email</label>

                <input type="email"
                       name="email"
                       class="form-control"
                       required>

            </div>

            <div class="mb-3">

                <label class="form-label">Password</label>

                <input type="password"
                       name="password"
                       class="form-control"
                       minlength="8"
                       required>

            </div>

            <button class="btn btn-primary w-100">
                Create Admin Account
            </button>

        </form>

        <?php endif; ?>

        <?php if ($created): ?>

            <a href="login.php" class="btn btn-success w-100">
                Go to Login
            </a>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
