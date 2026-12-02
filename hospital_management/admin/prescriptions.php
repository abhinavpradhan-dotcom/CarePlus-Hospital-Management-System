
<?php
require_once "../includes/auth.php";
requireRole('admin');
require_once "../config/db.php";

$message = "";
$error = "";

// Escape output before displaying it in HTML
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Fetch patients
$patients = [];
$patientQuery = $conn->query("
    SELECT p.id, u.name AS patient_name
    FROM patients p
    INNER JOIN users u ON p.user_id = u.id
    ORDER BY u.name
");

if ($patientQuery) {
    while ($row = $patientQuery->fetch_assoc()) {
        $patients[] = $row;
    }
}

// Fetch doctors
$doctors = [];
$doctorQuery = $conn->query("
    SELECT d.id, u.name AS doctor_name
    FROM doctors d
    INNER JOIN users u ON d.user_id = u.id
    ORDER BY u.name
");

if ($doctorQuery) {
    while ($row = $doctorQuery->fetch_assoc()) {
        $doctors[] = $row;
    }
}

// Fetch completed appointments
$appointments = [];
$appointmentQuery = $conn->query("
    SELECT
        a.id,
        a.patient_id,
        a.doctor_id,
        a.appointment_date,
        a.appointment_time,
        pu.name AS patient_name,
        du.name AS doctor_name
    FROM appointments a
    INNER JOIN patients p ON a.patient_id = p.id
    INNER JOIN users pu ON p.user_id = pu.id
    INNER JOIN doctors d ON a.doctor_id = d.id
    INNER JOIN users du ON d.user_id = du.id
    WHERE LOWER(a.status) = 'completed'
    ORDER BY a.appointment_date DESC
");

if ($appointmentQuery) {
    while ($row = $appointmentQuery->fetch_assoc()) {
        $appointments[] = $row;
    }
}

// Save prescription
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = "Invalid request. Please refresh the page and try again.";
    } else {

        $patientId = (int)($_POST['patient_id'] ?? 0);
        $doctorId = (int)($_POST['doctor_id'] ?? 0);
        $appointmentId = !empty($_POST['appointment_id'])
            ? (int)$_POST['appointment_id']
            : null;

        $prescriptionDate = $_POST['prescription_date'] ?? '';
        $generalInstructions = trim($_POST['instructions'] ?? '');

        $medicineNames = $_POST['medicine_name'] ?? [];
        $dosages = $_POST['dosage'] ?? [];
        $frequencies = $_POST['frequency'] ?? [];
        $durations = $_POST['duration'] ?? [];
        $quantities = $_POST['quantity'] ?? [];
        $medicineInstructions = $_POST['medicine_instructions'] ?? [];

        $items = [];

        // Validate and prepare medicine details
        if (is_array($medicineNames)) {
            foreach ($medicineNames as $index => $name) {
                $name = trim($name);

                // Ignore completely empty medicine rows
                if ($name === '') {
                    continue;
                }

                $quantity = isset($quantities[$index])
                    ? (int)$quantities[$index]
                    : 1;

                if ($quantity < 1) {
                    $error = "Medicine quantity must be at least 1.";
                    break;
                }

                $items[] = [
                    'name' => $name,
                    'dosage' => trim($dosages[$index] ?? ''),
                    'frequency' => trim($frequencies[$index] ?? ''),
                    'duration' => trim($durations[$index] ?? ''),
                    'quantity' => $quantity,
                    'instructions' => trim($medicineInstructions[$index] ?? '')
                ];
            }
        }

        if (!$error && $patientId <= 0) {
            $error = "Please select a patient.";
        } elseif (!$error && $doctorId <= 0) {
            $error = "Please select a doctor.";
        } elseif (!$error && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $prescriptionDate)) {
            $error = "Please enter a valid prescription date.";
        } elseif (!$error && !strtotime($prescriptionDate)) {
            $error = "Please enter a valid prescription date.";
        } elseif (!$error && count($items) === 0) {
            $error = "Please enter at least one medicine.";
        }

        // Check that patient and doctor exist
        if (!$error) {
            $check = $conn->prepare("
                SELECT
                    (SELECT COUNT(*) FROM patients WHERE id = ?) AS patient_count,
                    (SELECT COUNT(*) FROM doctors WHERE id = ?) AS doctor_count
            ");
            $check->bind_param("ii", $patientId, $doctorId);
            $check->execute();
            $counts = $check->get_result()->fetch_assoc();
            $check->close();

            if (!$counts || (int)$counts['patient_count'] === 0) {
                $error = "Selected patient does not exist.";
            } elseif ((int)$counts['doctor_count'] === 0) {
                $error = "Selected doctor does not exist.";
            }
        }

        // If an appointment is selected, verify its patient and doctor
        if (!$error && $appointmentId !== null) {
            $check = $conn->prepare("
                SELECT patient_id, doctor_id
                FROM appointments
                WHERE id = ? AND LOWER(status) = 'completed'
            ");
            $check->bind_param("i", $appointmentId);
            $check->execute();
            $appointment = $check->get_result()->fetch_assoc();
            $check->close();

            if (!$appointment) {
                $error = "Please select a valid completed appointment.";
            } elseif (
                (int)$appointment['patient_id'] !== $patientId ||
                (int)$appointment['doctor_id'] !== $doctorId
            ) {
                $error = "The selected appointment does not match the patient and doctor.";
            }
        }

        // Insert prescription and medicine items together
        if (!$error) {
            try {
                $conn->begin_transaction();

                $stmt = $conn->prepare("
                    INSERT INTO prescriptions
                    (patient_id, doctor_id, appointment_id, prescription_date, instructions)
                    VALUES (?, ?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    "iiiss",
                    $patientId,
                    $doctorId,
                    $appointmentId,
                    $prescriptionDate,
                    $generalInstructions
                );

                $stmt->execute();
                $prescriptionId = $conn->insert_id;
                $stmt->close();

                $itemStmt = $conn->prepare("
                    INSERT INTO prescription_items
                    (prescription_id, medicine_name, dosage, frequency,
                     duration, quantity, instructions)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                foreach ($items as $item) {
                    $itemStmt->bind_param(
                        "issssis",
                        $prescriptionId,
                        $item['name'],
                        $item['dosage'],
                        $item['frequency'],
                        $item['duration'],
                        $item['quantity'],
                        $item['instructions']
                    );

                    $itemStmt->execute();
                }

                $itemStmt->close();
                $conn->commit();

                $message = "Prescription saved successfully!";

            } catch (Throwable $exception) {
                $conn->rollback();
                $error = "Unable to save prescription. Please check your database structure and try again.";
            }
        }
    }
}

// Fetch recent prescriptions
$prescriptionList = $conn->query("
    SELECT
        pr.id,
        pr.prescription_date,
        pr.instructions,
        pu.name AS patient_name,
        du.name AS doctor_name,
        COUNT(pi.id) AS medicine_count
    FROM prescriptions pr
    INNER JOIN patients p ON pr.patient_id = p.id
    INNER JOIN users pu ON p.user_id = pu.id
    INNER JOIN doctors d ON pr.doctor_id = d.id
    INNER JOIN users du ON d.user_id = du.id
    LEFT JOIN prescription_items pi ON pr.id = pi.prescription_id
    GROUP BY
        pr.id, pr.prescription_date, pr.instructions,
        pu.name, du.name
    ORDER BY pr.id DESC
");

require_once "header.php";
?>

<div class="container-fluid mt-4">

    <h2 class="mb-4">Prescription Management</h2>

    <?php if ($message): ?>
        <div class="alert alert-success">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <!-- Add Prescription Form -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0">Create New Prescription</h5>
        </div>

        <div class="card-body">

            <form method="POST" action="">

                <input type="hidden" name="csrf_token"
                       value="<?= e(csrfToken()) ?>">

                <div class="row">

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Patient *</label>
                        <select name="patient_id" class="form-select" required>
                            <option value="">Select Patient</option>

                            <?php foreach ($patients as $patient): ?>
                                <option value="<?= (int)$patient['id'] ?>">
                                    <?= e($patient['patient_name']) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Doctor *</label>
                        <select name="doctor_id" class="form-select" required>
                            <option value="">Select Doctor</option>

                            <?php foreach ($doctors as $doctor): ?>
                                <option value="<?= (int)$doctor['id'] ?>">
                                    <?= e($doctor['doctor_name']) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Completed Appointment (Optional)</label>

                        <select name="appointment_id" class="form-select">
                            <option value="">No appointment linked</option>

                            <?php foreach ($appointments as $appointment): ?>
                                <option value="<?= (int)$appointment['id'] ?>">
                                    <?= e(
                                        $appointment['patient_name'] .
                                        " - Dr. " . $appointment['doctor_name'] .
                                        " - " . $appointment['appointment_date'] .
                                        " " . $appointment['appointment_time']
                                    ) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>

                        <small class="text-muted">
                            If selected, the appointment must match the patient and doctor.
                        </small>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Prescription Date *</label>
                        <input type="date"
                               name="prescription_date"
                               class="form-control"
                               value="<?= date('Y-m-d') ?>"
                               required>
                    </div>

                    <div class="col-12 mb-3">
                        <label class="form-label">General Instructions</label>
                        <textarea name="instructions"
                                  class="form-control"
                                  rows="2"
                                  placeholder="Enter general instructions for the patient"></textarea>
                    </div>

                </div>

                <hr>

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5>Medicine Details</h5>

                    <button type="button"
                            class="btn btn-sm btn-success"
                            onclick="addMedicineRow()">
                        + Add Medicine
                    </button>
                </div>

                <div id="medicineContainer">

                    <div class="medicine-row border rounded p-3 mb-3">

                        <div class="row">

                            <div class="col-md-4 mb-2">
                                <label class="form-label">Medicine Name *</label>
                                <input type="text"
                                       name="medicine_name[]"
                                       class="form-control"
                                       placeholder="Medicine name"
                                       maxlength="150"
                                       required>
                            </div>

                            <div class="col-md-2 mb-2">
                                <label class="form-label">Dosage</label>
                                <input type="text"
                                       name="dosage[]"
                                       class="form-control"
                                       placeholder="e.g. 500 mg"
                                       maxlength="100">
                            </div>

                            <div class="col-md-2 mb-2">
                                <label class="form-label">Frequency</label>
                                <input type="text"
                                       name="frequency[]"
                                       class="form-control"
                                       placeholder="e.g. Twice daily"
                                       maxlength="100">
                            </div>

                            <div class="col-md-2 mb-2">
                                <label class="form-label">Duration</label>
                                <input type="text"
                                       name="duration[]"
                                       class="form-control"
                                       placeholder="e.g. 5 days"
                                       maxlength="100">
                            </div>

                            <div class="col-md-2 mb-2">
                                <label class="form-label">Quantity</label>
                                <input type="number"
                                       name="quantity[]"
                                       class="form-control"
                                       value="1"
                                       min="1"
                                       required>
                            </div>

                            <div class="col-12 mb-2">
                                <label class="form-label">Medicine Instructions</label>
                                <input type="text"
                                       name="medicine_instructions[]"
                                       class="form-control"
                                       placeholder="e.g. Take after meals">
                            </div>

                        </div>

                    </div>

                </div>

                <button type="submit" class="btn btn-primary">
                    Save Prescription
                </button>

            </form>

        </div>
    </div>

    <!-- Prescription List -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0">Prescription Records</h5>
        </div>

        <div class="card-body table-responsive">

            <table class="table table-bordered table-striped align-middle">

                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Patient</th>
                        <th>Doctor</th>
                        <th>Date</th>
                        <th>Medicines</th>
                        <th>Instructions</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($prescriptionList && $prescriptionList->num_rows > 0): ?>

                        <?php while ($prescription = $prescriptionList->fetch_assoc()): ?>

                            <tr>
                                <td><?= (int)$prescription['id'] ?></td>

                                <td><?= e($prescription['patient_name']) ?></td>

                                <td><?= e($prescription['doctor_name']) ?></td>

                                <td><?= e($prescription['prescription_date']) ?></td>

                                <td><?= (int)$prescription['medicine_count'] ?></td>

                                <td><?= e($prescription['instructions'] ?: '-') ?></td>

                                <td>
                                    <a href="view_prescription.php?id=<?= (int)$prescription['id'] ?>"
                                       class="btn btn-sm btn-info">
                                        View
                                    </a>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7" class="text-center">
                                No prescriptions found.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>
    </div>

</div>

<script>
function addMedicineRow() {

    const container = document.getElementById('medicineContainer');

    const row = document.createElement('div');

    row.className = 'medicine-row border rounded p-3 mb-3';

    row.innerHTML = `
        <div class="row">

            <div class="col-md-4 mb-2">
                <label class="form-label">Medicine Name *</label>
                <input type="text" name="medicine_name[]"
                       class="form-control"
                       placeholder="Medicine name"
                       maxlength="150" required>
            </div>

            <div class="col-md-2 mb-2">
                <label class="form-label">Dosage</label>
                <input type="text" name="dosage[]"
                       class="form-control"
                       placeholder="e.g. 500 mg"
                       maxlength="100">
            </div>

            <div class="col-md-2 mb-2">
                <label class="form-label">Frequency</label>
                <input type="text" name="frequency[]"
                       class="form-control"
                       placeholder="e.g. Twice daily"
                       maxlength="100">
            </div>

            <div class="col-md-2 mb-2">
                <label class="form-label">Duration</label>
                <input type="text" name="duration[]"
                       class="form-control"
                       placeholder="e.g. 5 days"
                       maxlength="100">
            </div>

            <div class="col-md-2 mb-2">
                <label class="form-label">Quantity</label>
                <input type="number" name="quantity[]"
                       class="form-control"
                       value="1" min="1" required>
            </div>

            <div class="col-12 mb-2">
                <label class="form-label">Medicine Instructions</label>
                <input type="text" name="medicine_instructions[]"
                       class="form-control"
                       placeholder="e.g. Take after meals">
            </div>

            <div class="col-12 text-end">
                <button type="button"
                        class="btn btn-sm btn-danger"
                        onclick="this.closest('.medicine-row').remove()">
                    Remove Medicine
                </button>
            </div>

        </div>
    `;

    container.appendChild(row);
}
</script>

<?php require_once "footer.php"; ?>
