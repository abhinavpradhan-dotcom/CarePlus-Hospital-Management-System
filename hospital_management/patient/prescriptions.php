
<?php

require_once "../includes/auth.php";
requireRole('patient');

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$user_id = $_SESSION['user']['id'];

$patient_id = null;
$prescriptions = [];
$error = "";

// GET LOGGED-IN PATIENT ID
$stmt = $conn->prepare("
    SELECT id
    FROM patients
    WHERE user_id = ?
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $patient = $result->fetch_assoc();
    $patient_id = $patient['id'];
} else {
    $error = "Patient profile not found. Please contact the administrator.";
}

$stmt->close();


// FETCH PATIENT PRESCRIPTIONS
if ($patient_id !== null) {

    $stmt = $conn->prepare("
        SELECT
            p.id,
            p.prescription_date,
            p.instructions AS prescription_instructions,
            u.name AS doctor_name,
            d.specialization
        FROM prescriptions p
        INNER JOIN doctors d
            ON p.doctor_id = d.id
        INNER JOIN users u
            ON d.user_id = u.id
        WHERE p.patient_id = ?
        ORDER BY p.prescription_date DESC, p.id DESC
    ");

    $stmt->bind_param("i", $patient_id);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {

        $prescription_id = $row['id'];

        // FETCH MEDICINES FOR THIS PRESCRIPTION
        $item_stmt = $conn->prepare("
            SELECT
                medicine_name,
                dosage,
                frequency,
                duration,
                quantity,
                instructions
            FROM prescription_items
            WHERE prescription_id = ?
            ORDER BY id ASC
        ");

        $item_stmt->bind_param("i", $prescription_id);
        $item_stmt->execute();

        $item_result = $item_stmt->get_result();

        $row['medicines'] = [];

        while ($item = $item_result->fetch_assoc()) {
            $row['medicines'][] = $item;
        }

        $item_stmt->close();

        $prescriptions[] = $row;
    }

    $stmt->close();
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Prescriptions | CarePlus</title>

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

        .prescription-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.07);
            margin-bottom: 25px;
        }

        .medicine-table th {
            background: #eaf2ff;
            color: #334155;
        }

        .medicine-table td,
        .medicine-table th {
            vertical-align: middle;
        }

        .record-date {
            color: #0d6efd;
            font-weight: 600;
        }

        .empty-box {
            background: white;
            padding: 40px 20px;
            border-radius: 12px;
            text-align: center;
        }

        .instruction-text {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }
    </style>
</head>

<body>

<nav class="navbar">
    <div class="container">

        <a class="navbar-brand" href="dashboard.php">
            CarePlus
        </a>

        <a href="dashboard.php" class="btn btn-light btn-sm">
            Back to Dashboard
        </a>

    </div>
</nav>


<div class="container py-4">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">

        <div>
            <h2 class="page-title">My Prescriptions</h2>

            <p class="text-muted mb-0">
                View your prescribed medicines and instructions.
            </p>
        </div>

        <span class="badge bg-primary fs-6">
            Total: <?php echo count($prescriptions); ?>
        </span>

    </div>


    <?php if (!empty($error)): ?>

        <div class="alert alert-warning">
            <?php echo e($error); ?>
        </div>

    <?php elseif (count($prescriptions) > 0): ?>

        <?php foreach ($prescriptions as $prescription): ?>

            <div class="card prescription-card">

                <div class="card-body p-4">

                    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">

                        <div>
                            <h5 class="mb-1">
                                Prescription #<?php echo e($prescription['id']); ?>
                            </h5>

                            <div class="record-date">
                                <?php
                                echo $prescription['prescription_date']
                                    ? e(date(
                                        "d M Y",
                                        strtotime($prescription['prescription_date'])
                                    ))
                                    : "Date not available";
                                ?>
                            </div>
                        </div>

                        <span class="badge bg-success align-self-start">
                            Prescription
                        </span>

                    </div>

                    <hr>

                    <div class="mb-3">

                        <strong>Doctor:</strong>

                        <?php echo e($prescription['doctor_name']); ?>

                        <?php if (!empty($prescription['specialization'])): ?>
                            (<?php echo e($prescription['specialization']); ?>)
                        <?php endif; ?>

                    </div>


                    <h6 class="fw-bold mb-3">
                        Prescribed Medicines
                    </h6>


                    <?php if (count($prescription['medicines']) > 0): ?>

                        <div class="table-responsive">

                            <table class="table table-bordered medicine-table">

                                <thead>
                                    <tr>
                                        <th>Medicine</th>
                                        <th>Dosage</th>
                                        <th>Frequency</th>
                                        <th>Duration</th>
                                        <th>Quantity</th>
                                        <th>Instructions</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php foreach ($prescription['medicines'] as $medicine): ?>

                                        <tr>
                                            <td><?php echo e($medicine['medicine_name']); ?></td>
                                            <td><?php echo e($medicine['dosage'] ?: '-'); ?></td>
                                            <td><?php echo e($medicine['frequency'] ?: '-'); ?></td>
                                            <td><?php echo e($medicine['duration'] ?: '-'); ?></td>
                                            <td><?php echo e($medicine['quantity'] ?? '-'); ?></td>
                                            <td><?php echo e($medicine['instructions'] ?: '-'); ?></td>
                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php else: ?>

                        <div class="alert alert-light">
                            No medicine details have been added to this prescription.
                        </div>

                    <?php endif; ?>


                    <?php if (!empty($prescription['prescription_instructions'])): ?>

                        <div class="mt-3">

                            <strong>Doctor's Instructions:</strong>

                            <p class="instruction-text text-muted mt-2 mb-0">
                                <?php echo e($prescription['prescription_instructions']); ?>
                            </p>

                        </div>

                    <?php endif; ?>

                </div>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="empty-box">

            <h5 class="text-secondary">
                No Prescriptions Found
            </h5>

            <p class="text-muted">
                Your prescriptions will appear here after the doctor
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
