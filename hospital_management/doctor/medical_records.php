
<?php

require_once "../includes/auth.php";
requireRole('doctor');

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$user_id = $_SESSION['user']['id'];
$doctor_id = null;
$message = "";
$message_type = "success";

$stmt = $conn->prepare("SELECT id FROM doctors WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$doctor = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$doctor) {
    die("Doctor profile not found.");
}

$doctor_id = (int)$doctor['id'];


// CREATE MEDICAL RECORD
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = "Invalid request. Please refresh the page.";
        $message_type = "danger";
    } else {

        $appointment_id = (int)($_POST['appointment_id'] ?? 0);
        $diagnosis = trim($_POST['diagnosis'] ?? '');
        $symptoms = trim($_POST['symptoms'] ?? '');
        $treatment = trim($_POST['treatment'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        if ($appointment_id <= 0 || $diagnosis === '') {
            $message = "Please select an appointment and enter the diagnosis.";
            $message_type = "danger";
        } else {

            // Confirm appointment belongs to this doctor and is completed.
            $stmt = $conn->prepare("
                SELECT patient_id
                FROM appointments
                WHERE id = ?
                  AND doctor_id = ?
                  AND status = 'completed'
            ");

            $stmt->bind_param("ii", $appointment_id, $doctor_id);
            $stmt->execute();
            $appointment = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$appointment) {
                $message = "Only your own completed appointments can have medical records.";
                $message_type = "danger";
            } else {

                // Check whether a record already exists for this appointment.
                $stmt = $conn->prepare("
                    SELECT id
                    FROM medical_records
                    WHERE appointment_id = ?
                ");

                $stmt->bind_param("i", $appointment_id);
                $stmt->execute();
                $existing = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($existing) {
                    $message = "A medical record already exists for this appointment.";
                    $message_type = "warning";
                } else {

                    $patient_id = (int)$appointment['patient_id'];

                    $stmt = $conn->prepare("
                        INSERT INTO medical_records
                        (
                            patient_id,
                            doctor_id,
                            appointment_id,
                            diagnosis,
                            symptoms,
                            treatment,
                            notes
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");

                    $stmt->bind_param(
                        "iiissss",
                        $patient_id,
                        $doctor_id,
                        $appointment_id,
                        $diagnosis,
                        $symptoms,
                        $treatment,
                        $notes
                    );

                    if ($stmt->execute()) {
                        $message = "Medical record created successfully.";
                    } else {
                        $message = "Unable to create record. Please check whether a record already exists for this appointment.";
                        $message_type = "danger";
                    }

                    $stmt->close();
                }
            }
        }
    }
}


// FETCH COMPLETED APPOINTMENTS WITHOUT RECORDS
$stmt = $conn->prepare("
    SELECT
        a.id,
        a.appointment_date,
        u.name AS patient_name
    FROM appointments a
    INNER JOIN patients p ON a.patient_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    LEFT JOIN medical_records mr ON mr.appointment_id = a.id
    WHERE a.doctor_id = ?
      AND a.status = 'completed'
      AND mr.id IS NULL
    ORDER BY a.appointment_date DESC
");

$stmt->bind_param("i", $doctor_id);
$stmt->execute();
$result = $stmt->get_result();

$available_appointments = [];

while ($row = $result->fetch_assoc()) {
    $available_appointments[] = $row;
}

$stmt->close();


// FETCH MEDICAL RECORDS CREATED BY THIS DOCTOR
$stmt = $conn->prepare("
    SELECT
        mr.id,
        mr.appointment_id,
        mr.diagnosis,
        mr.symptoms,
        mr.treatment,
        mr.notes,
        mr.record_date,
        u.name AS patient_name
    FROM medical_records mr
    INNER JOIN patients p ON mr.patient_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    WHERE mr.doctor_id = ?
    ORDER BY mr.record_date DESC
");

$stmt->bind_param("i", $doctor_id);
$stmt->execute();
$result = $stmt->get_result();

$records = [];

while ($row = $result->fetch_assoc()) {
    $records[] = $row;
}

$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Medical Records | CarePlus</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<nav class="navbar navbar-dark bg-primary">
    <div class="container">
        <a class="navbar-brand fw-bold" href="dashboard.php">CarePlus</a>
        <a href="dashboard.php" class="btn btn-light btn-sm">Dashboard</a>
    </div>
</nav>

<div class="container py-4">

    <h2>Patient Medical Records</h2>
    <p class="text-muted">Create and view medical records for your patients.</p>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo e($message_type); ?>">
            <?php echo e($message); ?>
        </div>
    <?php endif; ?>


    <!-- CREATE RECORD FORM -->

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body p-4">

            <h5 class="mb-3">Create Medical Record</h5>

            <?php if (count($available_appointments) > 0): ?>

                <form method="POST">

                    <input type="hidden" name="csrf_token"
                        value="<?php echo e(csrfToken()); ?>">

                    <div class="mb-3">
                        <label class="form-label">Completed Appointment</label>

                        <select name="appointment_id" class="form-select" required>
                            <option value="">Select Appointment</option>

                            <?php foreach ($available_appointments as $a): ?>
                                <option value="<?php echo e($a['id']); ?>">
                                    #<?php echo e($a['id']); ?> -
                                    <?php echo e($a['patient_name']); ?> -
                                    <?php echo e(date('d M Y', strtotime($a['appointment_date']))); ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Diagnosis *</label>
                        <textarea name="diagnosis" class="form-control" rows="3" required></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Symptoms</label>
                        <textarea name="symptoms" class="form-control" rows="2"></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Treatment</label>
                        <textarea name="treatment" class="form-control" rows="3"></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Additional Notes</label>
                        <textarea name="notes" class="form-control" rows="2"></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        Save Medical Record
                    </button>

                </form>

            <?php else: ?>

                <div class="alert alert-info mb-0">
                    No completed appointments are currently available for creating new records.
                </div>

            <?php endif; ?>

        </div>
    </div>


    <!-- EXISTING RECORDS -->

    <div class="card shadow-sm border-0">
        <div class="card-body p-4">

            <h5 class="mb-3">Medical Records Created by Me</h5>

            <?php if (count($records) > 0): ?>

                <?php foreach ($records as $record): ?>

                    <div class="border rounded p-3 mb-3 bg-white">

                        <div class="d-flex justify-content-between flex-wrap gap-2">
                            <h6>
                                Patient: <?php echo e($record['patient_name']); ?>
                            </h6>

                            <small class="text-muted">
                                <?php echo e(date('d M Y, h:i A', strtotime($record['record_date']))); ?>
                            </small>
                        </div>

                        <p class="mb-1">
                            <strong>Appointment:</strong>
                            #<?php echo e($record['appointment_id']); ?>
                        </p>

                        <p class="mb-1">
                            <strong>Diagnosis:</strong>
                            <?php echo nl2br(e($record['diagnosis'])); ?>
                        </p>

                        <p class="mb-1">
                            <strong>Symptoms:</strong>
                            <?php echo nl2br(e($record['symptoms'] ?: '-')); ?>
                        </p>

                        <p class="mb-1">
                            <strong>Treatment:</strong>
                            <?php echo nl2br(e($record['treatment'] ?: '-')); ?>
                        </p>

                        <p class="mb-0">
                            <strong>Notes:</strong>
                            <?php echo nl2br(e($record['notes'] ?: '-')); ?>
                        </p>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <p class="text-muted mb-0">No medical records created yet.</p>

            <?php endif; ?>

        </div>
    </div>

</div>

</body>
</html>
