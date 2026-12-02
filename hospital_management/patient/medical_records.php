
<?php

require_once "../includes/auth.php";

requireRole('patient');

// Escape output to prevent XSS
function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$user_id = $_SESSION['user']['id'];

$patient_id = null;
$records = [];
$error = "";

// GET LOGGED-IN PATIENT ID
$stmt = $conn->prepare("
    SELECT id
    FROM patients
    WHERE user_id = ?
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$patient_result = $stmt->get_result();

if ($patient_result->num_rows > 0) {
    $patient = $patient_result->fetch_assoc();
    $patient_id = $patient['id'];
} else {
    $error = "Patient profile not found. Please contact the administrator.";
}

$stmt->close();


// FETCH ONLY LOGGED-IN PATIENT'S MEDICAL RECORDS
if ($patient_id !== null) {

    $stmt = $conn->prepare("
        SELECT
            mr.id,
            mr.diagnosis,
            mr.symptoms,
            mr.treatment,
            mr.notes,
            mr.record_date,
            u.name AS doctor_name,
            d.specialization
        FROM medical_records mr
        INNER JOIN doctors d
            ON mr.doctor_id = d.id
        INNER JOIN users u
            ON d.user_id = u.id
        WHERE mr.patient_id = ?
        ORDER BY mr.record_date DESC, mr.id DESC
    ");

    $stmt->bind_param("i", $patient_id);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $records[] = $row;
    }

    $stmt->close();
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Medical Records | CarePlus</title>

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

        .record-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.07);
            margin-bottom: 22px;
        }

        .record-date {
            color: #0d6efd;
            font-weight: 600;
        }

        .record-label {
            font-weight: 700;
            color: #334155;
            margin-bottom: 5px;
        }

        .record-content {
            color: #475569;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .empty-box {
            background: white;
            padding: 40px 20px;
            border-radius: 12px;
            text-align: center;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.05);
        }
    </style>

</head>

<body>

<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg">
    <div class="container">

        <a class="navbar-brand" href="dashboard.php">
            CarePlus
        </a>

        <div class="ms-auto">
            <a href="dashboard.php" class="btn btn-light btn-sm">
                Back to Dashboard
            </a>
        </div>

    </div>
</nav>


<div class="container py-4">

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">

        <div>
            <h2 class="page-title">My Medical Records</h2>

            <p class="text-muted mb-0">
                View your diagnosis, treatment and medical history.
            </p>
        </div>

        <span class="badge bg-primary fs-6">
            Total Records: <?php echo count($records); ?>
        </span>

    </div>


    <?php if (!empty($error)): ?>

        <div class="alert alert-warning">
            <?php echo e($error); ?>
        </div>

    <?php elseif (count($records) > 0): ?>

        <?php foreach ($records as $record): ?>

            <div class="card record-card">

                <div class="card-body p-4">

                    <!-- RECORD HEADER -->
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">

                        <div>
                            <h5 class="mb-1">
                                Medical Record #<?php echo e($record['id']); ?>
                            </h5>

                            <div class="record-date">
                                <?php
                                    echo $record['record_date']
                                        ? e(date("d M Y, h:i A", strtotime($record['record_date'])))
                                        : "Date not available";
                                ?>
                            </div>
                        </div>

                        <span class="badge bg-success">
                            Medical Record
                        </span>

                    </div>

                    <hr>


                    <!-- DOCTOR DETAILS -->
                    <div class="mb-3">

                        <div class="record-label">
                            Doctor
                        </div>

                        <div class="record-content">
                            <?php echo e($record['doctor_name']); ?>

                            <?php if (!empty($record['specialization'])): ?>
                                (<?php echo e($record['specialization']); ?>)
                            <?php endif; ?>
                        </div>

                    </div>


                    <!-- DIAGNOSIS -->
                    <div class="mb-3">

                        <div class="record-label">
                            Diagnosis
                        </div>

                        <div class="record-content">
                            <?php echo e($record['diagnosis']); ?>
                        </div>

                    </div>


                    <!-- SYMPTOMS -->
                    <?php if (!empty($record['symptoms'])): ?>

                        <div class="mb-3">

                            <div class="record-label">
                                Symptoms
                            </div>

                            <div class="record-content">
                                <?php echo e($record['symptoms']); ?>
                            </div>

                        </div>

                    <?php endif; ?>


                    <!-- TREATMENT -->
                    <?php if (!empty($record['treatment'])): ?>

                        <div class="mb-3">

                            <div class="record-label">
                                Treatment
                            </div>

                            <div class="record-content">
                                <?php echo e($record['treatment']); ?>
                            </div>

                        </div>

                    <?php endif; ?>


                    <!-- NOTES -->
                    <?php if (!empty($record['notes'])): ?>

                        <div class="mb-0">

                            <div class="record-label">
                                Additional Notes
                            </div>

                            <div class="record-content">
                                <?php echo e($record['notes']); ?>
                            </div>

                        </div>

                    <?php endif; ?>

                </div>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="empty-box">

            <h5 class="text-secondary">
                No Medical Records Found
            </h5>

            <p class="text-muted mb-3">
                Your medical records will appear here after the doctor
                or administrator adds them.
            </p>

            <a href="dashboard.php" class="btn btn-primary">
                Back to Dashboard
            </a>

        </div>

    <?php endif; ?>

</div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
