
<?php

require_once "../includes/auth.php";
requireRole('admin');

$message = "";
$message_type = "success";


// ==========================================
// CREATE MEDICAL RECORD
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {

        $message = "Invalid request. Refresh the page.";
        $message_type = "danger";

    } else {

        $appointment_id = (int)($_POST['appointment_id'] ?? 0);

        $diagnosis = trim($_POST['diagnosis'] ?? '');
        $symptoms = trim($_POST['symptoms'] ?? '');
        $treatment = trim($_POST['treatment'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        try {

            if (
                $appointment_id <= 0 ||
                $diagnosis === ''
            ) {
                throw new Exception(
                    "Appointment and diagnosis are required."
                );
            }

            if (strlen($diagnosis) > 10000) {
                throw new Exception("Diagnosis is too long.");
            }

            // Find completed appointment

            $stmt = $conn->prepare(
                "SELECT
                    a.patient_id,
                    a.doctor_id

                 FROM appointments a

                 WHERE a.id = ?
                   AND a.status = 'completed'

                   AND NOT EXISTS (
                       SELECT 1
                       FROM medical_records mr
                       WHERE mr.appointment_id = a.id
                   )"
            );

            $stmt->bind_param("i", $appointment_id);
            $stmt->execute();

            $appointment = $stmt->get_result()->fetch_assoc();

            if (!$appointment) {
                throw new Exception(
                    "Appointment not found, not completed, or already has a medical record."
                );
            }

            // Insert medical record

            $stmt = $conn->prepare(
                "INSERT INTO medical_records
                (
                    patient_id,
                    doctor_id,
                    appointment_id,
                    diagnosis,
                    symptoms,
                    treatment,
                    notes
                )

                VALUES (?, ?, ?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "iiissss",
                $appointment['patient_id'],
                $appointment['doctor_id'],
                $appointment_id,
                $diagnosis,
                $symptoms,
                $treatment,
                $notes
            );

            $stmt->execute();

            $message = "Medical record created successfully!";

        } catch (Throwable $e) {

            error_log($e->getMessage());

            $message = $e instanceof mysqli_sql_exception
                ? "Unable to save the medical record. Check the database."
                : $e->getMessage();

            $message_type = "danger";

        }

    }

}


// ==========================================
// FETCH COMPLETED APPOINTMENTS
// WITHOUT MEDICAL RECORDS
// ==========================================

$available_appointments = $conn->query(

    "SELECT
        a.id,
        a.appointment_date,
        a.appointment_time,
        pu.name AS patient_name,
        du.name AS doctor_name

     FROM appointments a

     INNER JOIN patients p
        ON a.patient_id = p.id

     INNER JOIN users pu
        ON p.user_id = pu.id

     INNER JOIN doctors d
        ON a.doctor_id = d.id

     INNER JOIN users du
        ON d.user_id = du.id

     WHERE a.status = 'completed'

     AND NOT EXISTS (
        SELECT 1
        FROM medical_records mr
        WHERE mr.appointment_id = a.id
     )

     ORDER BY a.appointment_date DESC"

);


// ==========================================
// FETCH ALL MEDICAL RECORDS
// ==========================================

$records = $conn->query(

    "SELECT
        mr.id,
        mr.diagnosis,
        mr.symptoms,
        mr.treatment,
        mr.notes,
        mr.record_date,

        pu.name AS patient_name,
        du.name AS doctor_name

     FROM medical_records mr

     INNER JOIN patients p
        ON mr.patient_id = p.id

     INNER JOIN users pu
        ON p.user_id = pu.id

     INNER JOIN doctors d
        ON mr.doctor_id = d.id

     INNER JOIN users du
        ON d.user_id = du.id

     ORDER BY mr.record_date DESC"

);

require_once "header.php";

?>

<!-- PAGE HEADER -->

<div class="mb-4">

    <h2 class="page-title">Medical Records</h2>

    <p class="page-subtitle">
        Create and manage patient medical records.
    </p>

</div>


<?php if ($message): ?>

    <div class="alert alert-<?= $message_type ?>">

        <?= htmlspecialchars($message) ?>

    </div>

<?php endif; ?>


<!-- ADD MEDICAL RECORD -->

<div class="form-container mb-4">

    <h5 class="panel-title">Create Medical Record</h5>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= htmlspecialchars(csrfToken()) ?>">


        <div class="mb-3">

            <label class="form-label">
                Completed Appointment *
            </label>

            <select name="appointment_id"
                    class="form-select"
                    required>

                <option value="">
                    Select Appointment
                </option>

                <?php while (
                    $a = $available_appointments->fetch_assoc()
                ): ?>

                    <option value="<?= (int)$a['id'] ?>">

                        <?= htmlspecialchars(
                            "Appointment #".$a['id'].
                            " | ".$a['patient_name'].
                            " | Dr. ".$a['doctor_name'].
                            " | ".$a['appointment_date']
                        ) ?>

                    </option>

                <?php endwhile; ?>

            </select>

        </div>


        <div class="mb-3">

            <label class="form-label">
                Diagnosis *
            </label>

            <textarea name="diagnosis"
                      class="form-control"
                      rows="3"
                      required></textarea>

        </div>


        <div class="mb-3">

            <label class="form-label">
                Symptoms
            </label>

            <textarea name="symptoms"
                      class="form-control"
                      rows="3"></textarea>

        </div>


        <div class="mb-3">

            <label class="form-label">
                Treatment
            </label>

            <textarea name="treatment"
                      class="form-control"
                      rows="3"></textarea>

        </div>


        <div class="mb-3">

            <label class="form-label">
                Doctor's Notes
            </label>

            <textarea name="notes"
                      class="form-control"
                      rows="3"></textarea>

        </div>


        <button type="submit" class="btn btn-admin">

            <i class="fa-solid fa-save"></i>
            Save Medical Record

        </button>

    </form>

</div>


<!-- ALL MEDICAL RECORDS -->

<div class="table-container">

    <h5 class="panel-title mb-3">
        All Medical Records
    </h5>

    <div class="table-responsive">

        <table class="table table-hover">

            <thead>

                <tr>
                    <th>ID</th>
                    <th>Patient</th>
                    <th>Doctor</th>
                    <th>Diagnosis</th>
                    <th>Treatment</th>
                    <th>Record Date</th>
                </tr>

            </thead>

            <tbody>

            <?php if ($records && $records->num_rows > 0): ?>

                <?php while ($r = $records->fetch_assoc()): ?>

                    <tr>

                        <td><?= (int)$r['id'] ?></td>

                        <td>
                            <?= htmlspecialchars($r['patient_name']) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($r['doctor_name']) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($r['diagnosis']) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($r['treatment'] ?? '') ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($r['record_date']) ?>
                        </td>

                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>

                    <td colspan="6" class="text-center">
                        No medical records available.
                    </td>

                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<?php require_once "footer.php"; ?>
