
<?php

require_once "../includes/auth.php";
requireRole('doctor');

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$user_id = $_SESSION['user']['id'];

$doctor_id = null;
$error = "";
$stats = [
    'total' => 0,
    'pending' => 0,
    'approved' => 0,
    'completed' => 0
];
$appointments = [];


// GET LOGGED-IN DOCTOR ID
$stmt = $conn->prepare("
    SELECT id
    FROM doctors
    WHERE user_id = ?
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $doctor = $result->fetch_assoc();
    $doctor_id = $doctor['id'];
} else {
    $error = "Doctor profile not found. Please contact the administrator.";
}

$stmt->close();


// GET APPOINTMENT STATISTICS
if ($doctor_id !== null) {

    $stmt = $conn->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(status = 'pending') AS pending,
            SUM(status = 'approved') AS approved,
            SUM(status = 'completed') AS completed
        FROM appointments
        WHERE doctor_id = ?
    ");

    $stmt->bind_param("i", $doctor_id);
    $stmt->execute();

    $stats = $stmt->get_result()->fetch_assoc();

    $stmt->close();


    // GET UPCOMING APPOINTMENTS
    $stmt = $conn->prepare("
        SELECT
            a.id,
            a.appointment_date,
            a.appointment_time,
            a.reason,
            a.status,
            u.name AS patient_name
        FROM appointments a
        INNER JOIN patients p
            ON a.patient_id = p.id
        INNER JOIN users u
            ON p.user_id = u.id
        WHERE a.doctor_id = ?
          AND a.appointment_date >= CURDATE()
          AND a.status IN ('pending', 'approved')
        ORDER BY a.appointment_date ASC,
                 a.appointment_time ASC
        LIMIT 10
    ");

    $stmt->bind_param("i", $doctor_id);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $appointments[] = $row;
    }

    $stmt->close();
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Doctor Dashboard | CarePlus</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <style>

        body {
            background: #f4f7fb;
            font-family: Arial, sans-serif;
        }

        .navbar {
            background: #0d6efd;
        }

        .navbar-brand {
            color: white;
            font-weight: bold;
        }

        .page-title {
            color: #1e293b;
            font-weight: 700;
        }

        .stat-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.06);
            height: 100%;
        }

        .stat-number {
            font-size: 28px;
            font-weight: bold;
        }

        .content-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.06);
        }

    </style>

</head>

<body>

<nav class="navbar">

    <div class="container">

        <a class="navbar-brand" href="dashboard.php">
            CarePlus
        </a>

        <div class="d-flex align-items-center gap-3">

            <span class="text-white">
                Dr. <?php echo e($_SESSION['user']['name']); ?>
            </span>

            <a href="../logout.php" class="btn btn-danger btn-sm">
                Logout
            </a>

        </div>

    </div>

</nav>


<div class="container py-4">

    <div class="mb-4">

        <h2 class="page-title">
            Doctor Dashboard
        </h2>

        <p class="text-muted">
            Welcome, Dr. <?php echo e($_SESSION['user']['name']); ?>!
            Manage your appointments and patient information.
        </p>

    </div>


    <?php if (!empty($error)): ?>

        <div class="alert alert-warning">
            <?php echo e($error); ?>
        </div>

    <?php else: ?>


        <!-- APPOINTMENT STATISTICS -->

        <div class="row g-3 mb-4">

            <div class="col-md-3 col-6">

                <div class="card stat-card">

                    <div class="card-body">

                        <h6 class="text-muted">
                            Total Appointments
                        </h6>

                        <div class="stat-number text-primary">
                            <?php echo (int)$stats['total']; ?>
                        </div>

                    </div>

                </div>

            </div>


            <div class="col-md-3 col-6">

                <div class="card stat-card">

                    <div class="card-body">

                        <h6 class="text-muted">
                            Pending
                        </h6>

                        <div class="stat-number text-warning">
                            <?php echo (int)$stats['pending']; ?>
                        </div>

                    </div>

                </div>

            </div>


            <div class="col-md-3 col-6">

                <div class="card stat-card">

                    <div class="card-body">

                        <h6 class="text-muted">
                            Approved
                        </h6>

                        <div class="stat-number text-success">
                            <?php echo (int)$stats['approved']; ?>
                        </div>

                    </div>

                </div>

            </div>


            <div class="col-md-3 col-6">

                <div class="card stat-card">

                    <div class="card-body">

                        <h6 class="text-muted">
                            Completed
                        </h6>

                        <div class="stat-number text-info">
                            <?php echo (int)$stats['completed']; ?>
                        </div>

                    </div>

                </div>

            </div>

        </div>


        <!-- DOCTOR MODULE NAVIGATION -->

<div class="row g-3 mb-4">

    <div class="col-md-3 col-6">
        <a href="appointments.php" class="btn btn-primary w-100 py-3">
            My Appointments
        </a>
    </div>

    <div class="col-md-3 col-6">
        <a href="medical_records.php" class="btn btn-success w-100 py-3">
            Medical Records
        </a>
    </div>

    <div class="col-md-3 col-6">
        <a href="prescriptions.php" class="btn btn-info w-100 py-3">
            Prescriptions
        </a>
    </div>

    <div class="col-md-3 col-6">
        <a href="profile.php" class="btn btn-secondary w-100 py-3">
            My Profile
        </a>
    </div>

</div>


        <!-- UPCOMING APPOINTMENTS -->

        <div class="card content-card">

            <div class="card-body p-4">

                <h5 class="mb-3">
                    Upcoming Appointments
                </h5>

                <?php if (count($appointments) > 0): ?>

                    <div class="table-responsive">

                        <table class="table table-bordered table-hover">

                            <thead class="table-light">

                                <tr>
                                    <th>Appointment ID</th>
                                    <th>Patient Name</th>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Reason</th>
                                    <th>Status</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($appointments as $appointment): ?>

                                    <tr>

                                        <td>
                                            <?php echo e($appointment['id']); ?>
                                        </td>

                                        <td>
                                            <?php echo e($appointment['patient_name']); ?>
                                        </td>

                                        <td>
                                            <?php echo e(date(
                                                "d M Y",
                                                strtotime($appointment['appointment_date'])
                                            )); ?>
                                        </td>

                                        <td>
                                            <?php echo e(date(
                                                "h:i A",
                                                strtotime($appointment['appointment_time'])
                                            )); ?>
                                        </td>

                                        <td>
                                            <?php echo e($appointment['reason'] ?: '-'); ?>
                                        </td>

                                        <td>

                                            <?php
                                            $status_class = 'secondary';

                                            if ($appointment['status'] === 'pending') {
                                                $status_class = 'warning';
                                            } elseif ($appointment['status'] === 'approved') {
                                                $status_class = 'success';
                                            }
                                            ?>

                                            <span class="badge bg-<?php echo $status_class; ?>">
                                                <?php echo e(ucfirst($appointment['status'])); ?>
                                            </span>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php else: ?>

                    <div class="alert alert-light mb-0">
                        No upcoming appointments found.
                    </div>

                <?php endif; ?>

            </div>

        </div>

    <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
