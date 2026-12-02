
<?php

require_once "../includes/auth.php";
requireRole('doctor');

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$user_id = $_SESSION['user']['id'];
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


// CREATE PRESCRIPTION
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = "Invalid request. Please refresh the page.";
        $message_type = "danger";
    } else {

        $appointment_id = (int)($_POST['appointment_id'] ?? 0);
        $prescription_date = date('Y-m-d');
        $instructions = trim($_POST['instructions'] ?? '');

        $names = $_POST['medicine_name'] ?? [];
        $dosages = $_POST['dosage'] ?? [];
        $frequencies = $_POST['frequency'] ?? [];
        $durations = $_POST['duration'] ?? [];
        $quantities = $_POST['quantity'] ?? [];
        $item_instructions = $_POST['item_instructions'] ?? [];

        $items = [];

        for ($i = 0; $i < 5; $i++) {

            $name = trim($names[$i] ?? '');

            if ($name === '') {
                continue;
            }

            $quantity = (int)($quantities[$i] ?? 1);

            if ($quantity < 1) {
                $quantity = 1;
            }

            $items[] = [
                'name' => $name,
                'dosage' => trim($dosages[$i] ?? ''),
                'frequency' => trim($frequencies[$i] ?? ''),
                'duration' => trim($durations[$i] ?? ''),
                'quantity' => $quantity,
                'instructions' => trim($item_instructions[$i] ?? '')
            ];
        }

        if ($appointment_id <= 0 || count($items) === 0) {

            $message = "Select a completed appointment and enter at least one medicine.";
            $message_type = "danger";

        } else {

            // Verify the appointment belongs to this doctor.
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

                $message = "Invalid appointment. Prescriptions can only be created for your own completed appointments.";
                $message_type = "danger";

            } else {

                $patient_id = (int)$appointment['patient_id'];

                try {

                    $conn->begin_transaction();

                    // INSERT PRESCRIPTION
                    $stmt = $conn->prepare("
                        INSERT INTO prescriptions
                        (
                            patient_id,
                            doctor_id,
                            appointment_id,
                            prescription_date,
                            instructions
                        )
                        VALUES (?, ?, ?, ?, ?)
                    ");

                    $stmt->bind_param(
                        "iiiss",
                        $patient_id,
                        $doctor_id,
                        $appointment_id,
                        $prescription_date,
                        $instructions
                    );

                    $stmt->execute();

                    $prescription_id = $conn->insert_id;
                    $stmt->close();


                    // INSERT MEDICINE ITEMS
                    $item_stmt = $conn->prepare("
                        INSERT INTO prescription_items
                        (
                            prescription_id,
                            medicine_name,
                            dosage,
                            frequency,
                            duration,
                            quantity,
                            instructions
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");

                    foreach ($items as $item) {

                        $item_stmt->bind_param(
                            "issssis",
                            $prescription_id,
                            $item['name'],
                            $item['dosage'],
                            $item['frequency'],
                            $item['duration'],
                            $item['quantity'],
                            $item['instructions']
                        );

                        $item_stmt->execute();
                    }

                    $item_stmt->close();

                    $conn->commit();

                    $message = "Prescription and medicines saved successfully.";

                } catch (Throwable $ex) {

                    $conn->rollback();

                    $message = "Unable to save the prescription. Please check the entered details and try again.";
                    $message_type = "danger";
                }
            }
        }
    }
}


// FETCH COMPLETED APPOINTMENTS
$stmt = $conn->prepare("
    SELECT
        a.id,
        a.appointment_date,
        u.name AS patient_name
    FROM appointments a
    INNER JOIN patients p ON a.patient_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    WHERE a.doctor_id = ?
      AND a.status = 'completed'
    ORDER BY a.appointment_date DESC
");

$stmt->bind_param("i", $doctor_id);
$stmt->execute();
$result = $stmt->get_result();

$appointments = [];

while ($row = $result->fetch_assoc()) {
    $appointments[] = $row;
}

$stmt->close();


// FETCH PRESCRIPTIONS CREATED BY THIS DOCTOR
$stmt = $conn->prepare("
    SELECT
        p.id,
        p.appointment_id,
        p.prescription_date,
        p.instructions,
        u.name AS patient_name
    FROM prescriptions p
    INNER JOIN patients pt ON p.patient_id = pt.id
    INNER JOIN users u ON pt.user_id = u.id
    WHERE p.doctor_id = ?
    ORDER BY p.prescription_date DESC, p.id DESC
");

$stmt->bind_param("i", $doctor_id);
$stmt->execute();
$result = $stmt->get_result();

$prescriptions = [];

while ($row = $result->fetch_assoc()) {

    $prescription_id = (int)$row['id'];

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

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Prescriptions | CarePlus</title>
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

    <h2>Prescriptions</h2>
    <p class="text-muted">Create prescriptions and manage prescribed medicines.</p>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo e($message_type); ?>">
            <?php echo e($message); ?>
        </div>
    <?php endif; ?>


    <!-- CREATE PRESCRIPTION -->

    <div class="card shadow-sm border-0 mb-4">

        <div class="card-body p-4">

            <h5 class="mb-3">Create New Prescription</h5>

            <?php if (count($appointments) > 0): ?>

                <form method="POST">

                    <input type="hidden" name="csrf_token"
                        value="<?php echo e(csrfToken()); ?>">

                    <div class="mb-3">

                        <label class="form-label">
                            Completed Appointment
                        </label>

                        <select name="appointment_id" class="form-select" required>

                            <option value="">Select Appointment</option>

                            <?php foreach ($appointments as $a): ?>

                                <option value="<?php echo e($a['id']); ?>">
                                    #<?php echo e($a['id']); ?> -
                                    <?php echo e($a['patient_name']); ?> -
                                    <?php echo e(date('d M Y', strtotime($a['appointment_date']))); ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <h6 class="mt-4 mb-3">Medicine Details</h6>

                    <p class="text-muted small">
                        Enter medicine details below. Medicine name is required for each row you use.
                    </p>


                    <?php for ($i = 0; $i < 5; $i++): ?>

                        <div class="border rounded p-3 mb-3 bg-white">

                            <h6>Medicine <?php echo $i + 1; ?></h6>

                            <div class="row g-3">

                                <div class="col-md-6">
                                    <label class="form-label">Medicine Name</label>
                                    <input type="text" name="medicine_name[]" class="form-control">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Dosage</label>
                                    <input type="text" name="dosage[]" class="form-control"
                                        placeholder="Example: 500 mg">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Frequency</label>
                                    <input type="text" name="frequency[]" class="form-control"
                                        placeholder="Example: Twice a day">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Duration</label>
                                    <input type="text" name="duration[]" class="form-control"
                                        placeholder="Example: 5 days">
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label">Quantity</label>
                                    <input type="number" name="quantity[]" class="form-control"
                                        min="1" value="1">
                                </div>

                                <div class="col-md-8">
                                    <label class="form-label">Medicine Instructions</label>
                                    <input type="text" name="item_instructions[]" class="form-control"
                                        placeholder="Additional instructions">
                                </div>

                            </div>

                        </div>

                    <?php endfor; ?>


                    <div class="mb-3">

                        <label class="form-label">
                            General Prescription Instructions
                        </label>

                        <textarea name="instructions" class="form-control" rows="3"></textarea>

                    </div>

                    <button type="submit" class="btn btn-primary">
                        Save Prescription
                    </button>

                </form>

            <?php else: ?>

                <div class="alert alert-info mb-0">
                    No completed appointments are available for prescriptions.
                </div>

            <?php endif; ?>

        </div>

    </div>


    <!-- EXISTING PRESCRIPTIONS -->

    <div class="card shadow-sm border-0">

        <div class="card-body p-4">

            <h5 class="mb-3">Prescriptions Created by Me</h5>

            <?php if (count($prescriptions) > 0): ?>

                <?php foreach ($prescriptions as $p): ?>

                    <div class="border rounded p-3 mb-3 bg-white">

                        <h6>
                            Prescription #<?php echo e($p['id']); ?>
                        </h6>

                        <p class="mb-1">
                            <strong>Patient:</strong>
                            <?php echo e($p['patient_name']); ?>
                        </p>

                        <p class="mb-1">
                            <strong>Date:</strong>
                            <?php echo e(date('d M Y', strtotime($p['prescription_date']))); ?>
                        </p>

                        <p class="mb-3">
                            <strong>Appointment:</strong>
                            <?php echo e($p['appointment_id'] ?: 'Not linked'); ?>
                        </p>

                        <div class="table-responsive">

                            <table class="table table-bordered table-sm">

                                <thead class="table-light">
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

                                    <?php foreach ($p['medicines'] as $medicine): ?>

                                        <tr>
                                            <td><?php echo e($medicine['medicine_name']); ?></td>
                                            <td><?php echo e($medicine['dosage'] ?: '-'); ?></td>
                                            <td><?php echo e($medicine['frequency'] ?: '-'); ?></td>
                                            <td><?php echo e($medicine['duration'] ?: '-'); ?></td>
                                            <td><?php echo e($medicine['quantity']); ?></td>
                                            <td><?php echo e($medicine['instructions'] ?: '-'); ?></td>
                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                        <?php if (!empty($p['instructions'])): ?>
                            <p class="mb-0">
                                <strong>General Instructions:</strong>
                                <?php echo nl2br(e($p['instructions'])); ?>
                            </p>
                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <p class="text-muted mb-0">
                    No prescriptions created yet.
                </p>

            <?php endif; ?>

        </div>

    </div>

</div>

</body>
</html>
