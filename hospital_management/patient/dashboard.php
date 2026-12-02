
<?php

require_once "../includes/auth.php";
requireRole('patient');

// LOGGED-IN USER
$user_id = (int)($_SESSION['user']['id'] ?? 0);

if ($user_id <= 0) {
    die("Invalid patient session. Please login again.");
}

// FETCH PATIENT DETAILS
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
        u.phone
    FROM patients p
    INNER JOIN users u ON p.user_id = u.id
    WHERE p.user_id = ?
    LIMIT 1
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$patient = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$patient) {
    die("Patient record not found. Please contact the administrator.");
}

$patient_id = (int)$patient['patient_id'];

// APPOINTMENT STATISTICS
$stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total_appointments,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_appointments,
        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approved_appointments,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_appointments
    FROM appointments
    WHERE patient_id = ?
");

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$stats = $stmt->get_result()->fetch_assoc();
$stmt->close();

// UPCOMING APPOINTMENT
$stmt = $conn->prepare("
    SELECT
        a.id,
        a.appointment_date,
        a.appointment_time,
        a.status,
        u.name AS doctor_name,
        dep.department_name
    FROM appointments a
    INNER JOIN doctors d ON a.doctor_id = d.id
    INNER JOIN users u ON d.user_id = u.id
    LEFT JOIN departments dep ON d.department_id = dep.id
    WHERE a.patient_id = ?
      AND a.appointment_date >= CURDATE()
      AND a.status IN ('pending', 'approved')
    ORDER BY a.appointment_date ASC, a.appointment_time ASC
    LIMIT 1
");

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$upcoming = $stmt->get_result()->fetch_assoc();
$stmt->close();

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Patient Dashboard | CarePlus</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>

        body {
            background: #f4f7fb;
        }

        .navbar {
            background: #ffffff;
        }

        .welcome-card {
            background: linear-gradient(135deg, #0d6efd, #084298);
            color: white;
            border-radius: 15px;
        }

        .stat-card {
            border: none;
            border-radius: 12px;
            transition: 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-4px);
        }

        .service-card {
            border: none;
            border-radius: 12px;
            transition: 0.2s;
            height: 100%;
        }

        .service-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.08);
        }

        .service-icon {
            font-size: 28px;
            color: #0d6efd;
        }

        .section-title {
            font-weight: 600;
        }

    </style>

</head>

<body>

<!-- NAVBAR -->

<nav class="navbar shadow-sm px-3 py-3">

    <div class="container-fluid">

        <a class="navbar-brand fw-bold text-primary" href="dashboard.php">
            <i class="fa-solid fa-hospital"></i>
            CarePlus
        </a>

        <div>
            <span class="me-3">
                Welcome, <?= e($patient['name']) ?>
            </span>

            <a href="../logout.php" class="btn btn-danger btn-sm">
                <i class="fa-solid fa-right-from-bracket"></i>
                Logout
            </a>
        </div>

    </div>

</nav>


<div class="container py-4">

    <!-- WELCOME SECTION -->

    <div class="welcome-card p-4 shadow-sm mb-4">

        <h2>
            Hello, <?= e($patient['name']) ?>!
        </h2>

        <p class="mb-0">
            Welcome to your CarePlus Patient Dashboard.
            Manage your appointments, medical records and bills here.
        </p>

    </div>


    <!-- APPOINTMENT STATISTICS -->

    <h4 class="section-title mb-3">
        Appointment Overview
    </h4>

    <div class="row g-3 mb-4">

        <div class="col-md-3 col-6">

            <div class="card stat-card shadow-sm p-3">

                <h6 class="text-muted">Total Appointments</h6>

                <h2 class="text-primary">
                    <?= (int)($stats['total_appointments'] ?? 0) ?>
                </h2>

            </div>

        </div>

        <div class="col-md-3 col-6">

            <div class="card stat-card shadow-sm p-3">

                <h6 class="text-muted">Pending</h6>

                <h2 class="text-warning">
                    <?= (int)($stats['pending_appointments'] ?? 0) ?>
                </h2>

            </div>

        </div>

        <div class="col-md-3 col-6">

            <div class="card stat-card shadow-sm p-3">

                <h6 class="text-muted">Approved</h6>

                <h2 class="text-success">
                    <?= (int)($stats['approved_appointments'] ?? 0) ?>
                </h2>

            </div>

        </div>

        <div class="col-md-3 col-6">

            <div class="card stat-card shadow-sm p-3">

                <h6 class="text-muted">Completed</h6>

                <h2 class="text-info">
                    <?= (int)($stats['completed_appointments'] ?? 0) ?>
                </h2>

            </div>

        </div>

    </div>


    <!-- UPCOMING APPOINTMENT -->

    <h4 class="section-title mb-3">
        Upcoming Appointment
    </h4>

    <div class="card shadow-sm border-0 mb-4">

        <div class="card-body">

            <?php if ($upcoming): ?>

                <div class="row align-items-center">

                    <div class="col-md-8">

                        <h5 class="text-primary">
                            <?= e($upcoming['doctor_name']) ?>
                        </h5>

                        <p class="mb-1">
                            <strong>Department:</strong>
                            <?= e($upcoming['department_name'] ?? 'N/A') ?>
                        </p>

                        <p class="mb-1">
                            <strong>Date:</strong>
                            <?= e(date('d M Y', strtotime($upcoming['appointment_date']))) ?>
                        </p>

                        <p class="mb-1">
                            <strong>Time:</strong>
                            <?= e(date('h:i A', strtotime($upcoming['appointment_time']))) ?>
                        </p>

                        <p class="mb-0">
                            <strong>Status:</strong>
                            <?= e(ucfirst($upcoming['status'])) ?>
                        </p>

                    </div>

                    <div class="col-md-4 text-md-end mt-3 mt-md-0">

                        <a href="appointments.php"
                           class="btn btn-primary">
                            View Appointments
                        </a>

                    </div>

                </div>

            <?php else: ?>

                <p class="text-muted mb-0">
                    You currently have no upcoming appointments.
                </p>

                <a href="appointments.php"
                   class="btn btn-primary mt-3">
                    <i class="fa-solid fa-calendar-plus"></i>
                    Book Appointment
                </a>

            <?php endif; ?>

        </div>

    </div>


    <!-- PATIENT SERVICES -->

    <h4 class="section-title mb-3">
        Patient Services
    </h4>

    <div class="row g-3 mb-4">

        <div class="col-md-4 col-sm-6">

            <a href="appointments.php" class="text-decoration-none text-dark">

                <div class="card service-card shadow-sm p-4">

                    <i class="fa-solid fa-calendar-plus service-icon mb-3"></i>

                    <h5>Book Appointment</h5>

                    <p class="text-muted mb-0">
                        Find a doctor and book your appointment.
                    </p>

                </div>

            </a>

        </div>


        <div class="col-md-4 col-sm-6">

            <a href="appointments.php" class="text-decoration-none text-dark">

                <div class="card service-card shadow-sm p-4">

                    <i class="fa-solid fa-calendar-check service-icon mb-3"></i>

                    <h5>My Appointments</h5>

                    <p class="text-muted mb-0">
                        Check your appointment history and status.
                    </p>

                </div>

            </a>

        </div>


        <div class="col-md-4 col-sm-6">

            <a href="medical_records.php" class="text-decoration-none text-dark">

                <div class="card service-card shadow-sm p-4">

                    <i class="fa-solid fa-file-medical service-icon mb-3"></i>

                    <h5>Medical Records</h5>

                    <p class="text-muted mb-0">
                        View your medical history and records.
                    </p>

                </div>

            </a>

        </div>


        <div class="col-md-4 col-sm-6">

            <a href="prescriptions.php" class="text-decoration-none text-dark">

                <div class="card service-card shadow-sm p-4">

                    <i class="fa-solid fa-prescription-bottle-medical service-icon mb-3"></i>

                    <h5>My Prescriptions</h5>

                    <p class="text-muted mb-0">
                        View prescribed medicines and instructions.
                    </p>

                </div>

            </a>

        </div>


        <div class="col-md-4 col-sm-6">

            <a href="billing.php" class="text-decoration-none text-dark">

                <div class="card service-card shadow-sm p-4">

                    <i class="fa-solid fa-file-invoice-dollar service-icon mb-3"></i>

                    <h5>My Bills & Payments</h5>

                    <p class="text-muted mb-0">
                        View bills, payments and outstanding balances.
                    </p>

                </div>

            </a>

        </div>


        <div class="col-md-4 col-sm-6">

            <a href="profile.php" class="text-decoration-none text-dark">

                <div class="card service-card shadow-sm p-4">

                    <i class="fa-solid fa-user-pen service-icon mb-3"></i>

                    <h5>My Profile</h5>

                    <p class="text-muted mb-0">
                        View and update your personal information.
                    </p>

                </div>

            </a>

        </div>

    </div>


    <!-- ACCOUNT INFORMATION -->

    <h4 class="section-title mb-3">
        My Account Information
    </h4>

    <div class="card shadow-sm border-0 mb-4">

        <div class="card-body">

            <div class="row g-3">

                <div class="col-md-6">
                    <strong>Full Name</strong>
                    <p><?= e($patient['name']) ?></p>
                </div>

                <div class="col-md-6">
                    <strong>Email Address</strong>
                    <p><?= e($patient['email']) ?></p>
                </div>

                <div class="col-md-6">
                    <strong>Phone Number</strong>
                    <p><?= e($patient['phone']) ?></p>
                </div>

                <div class="col-md-6">
                    <strong>Gender</strong>
                    <p><?= e(ucfirst($patient['gender'] ?? 'Not provided')) ?></p>
                </div>

                <div class="col-md-6">
                    <strong>Date of Birth</strong>
                    <p>
                        <?= !empty($patient['date_of_birth'])
                            ? e(date('d M Y', strtotime($patient['date_of_birth'])))
                            : 'Not provided' ?>
                    </p>
                </div>

                <div class="col-md-6">
                    <strong>Blood Group</strong>
                    <p><?= e($patient['blood_group'] ?? 'Not provided') ?></p>
                </div>

                <div class="col-md-6">
                    <strong>Address</strong>
                    <p><?= e($patient['address'] ?? 'Not provided') ?></p>
                </div>

                <div class="col-md-6">
                    <strong>Emergency Contact</strong>
                    <p><?= e($patient['emergency_contact'] ?? 'Not provided') ?></p>
                </div>

            </div>

            <a href="profile.php" class="btn btn-outline-primary">
                Edit Profile
            </a>

        </div>

    </div>


    <footer class="text-center text-muted py-3">
        &copy; <?= date('Y') ?> CarePlus Hospital Management System.
        All Rights Reserved.
    </footer>

</div>

</body>
</html>
