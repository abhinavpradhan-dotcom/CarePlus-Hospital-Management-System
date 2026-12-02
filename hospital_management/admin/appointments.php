
<?php

require_once "../includes/auth.php";
requireRole('admin');

$message = "";
$message_type = "success";

// UPDATE APPOINTMENT STATUS

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {

        $message = "Invalid request. Please refresh the page.";
        $message_type = "danger";

    } else {

        $appointment_id = (int)($_POST['appointment_id'] ?? 0);
        $new_status = $_POST['status'] ?? '';

        $allowed_statuses = [
            'pending',
            'approved',
            'completed',
            'cancelled',
            'rejected'
        ];

        if (
            $appointment_id <= 0 ||
            !in_array($new_status, $allowed_statuses, true)
        ) {

            $message = "Invalid appointment or status.";
            $message_type = "danger";

        } else {

            $stmt = $conn->prepare(
                "UPDATE appointments
                 SET status = ?
                 WHERE id = ?"
            );

            if ($stmt) {

                $stmt->bind_param("si", $new_status, $appointment_id);

                if ($stmt->execute() && $stmt->affected_rows >= 0) {
                    $message = "Appointment status updated successfully.";
                } else {
                    $message = "Unable to update appointment.";
                    $message_type = "danger";
                }

                $stmt->close();

            } else {

                $message = "Database error while preparing update.";
                $message_type = "danger";

            }
        }
    }
}

// FETCH ALL APPOINTMENTS

$sql = "
    SELECT
        a.id,
        a.appointment_date,
        a.appointment_time,
        a.reason,
        a.status,
        p.id AS patient_id,
        pu.name AS patient_name,
        pu.phone AS patient_phone,
        d.id AS doctor_id,
        du.name AS doctor_name,
        dep.department_name

    FROM appointments a

    INNER JOIN patients p
        ON a.patient_id = p.id

    INNER JOIN users pu
        ON p.user_id = pu.id

    INNER JOIN doctors d
        ON a.doctor_id = d.id

    INNER JOIN users du
        ON d.user_id = du.id

    LEFT JOIN departments dep
        ON d.department_id = dep.id

    ORDER BY a.appointment_date DESC, a.appointment_time DESC
";

$result = $conn->query($sql);

require_once "header.php";

?>

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2>Appointments Management</h2>
            <p class="text-muted">
                View and manage patient appointments.
            </p>
        </div>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert alert-<?= htmlspecialchars($message_type) ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm">

        <div class="card-header bg-white">
            <h5 class="mb-0">All Appointments</h5>
        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>Patient</th>
                            <th>Doctor</th>
                            <th>Department</th>
                            <th>Date</th>
                            <th>Time</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th>Update Status</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($result && $result->num_rows > 0): ?>

                        <?php while ($row = $result->fetch_assoc()): ?>

                            <?php
                            $status = $row['status'] ?? 'pending';

                            $status_colors = [
                                'pending' => 'warning',
                                'approved' => 'success',
                                'completed' => 'primary',
                                'cancelled' => 'secondary',
                                'rejected' => 'danger'
                            ];

                            $badge_color = $status_colors[$status] ?? 'secondary';
                            ?>

                            <tr>

                                <td><?= (int)$row['id'] ?></td>

                                <td>
                                    <strong>
                                        <?= htmlspecialchars($row['patient_name']) ?>
                                    </strong>
                                    <br>
                                    <small class="text-muted">
                                        <?= htmlspecialchars($row['patient_phone'] ?? '') ?>
                                    </small>
                                </td>

                                <td>
                                    <?= htmlspecialchars($row['doctor_name']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($row['department_name'] ?? 'N/A') ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($row['appointment_date']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($row['appointment_time']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($row['reason'] ?? 'Not provided') ?>
                                </td>

                                <td>
                                    <span class="badge bg-<?= $badge_color ?>">
                                        <?= htmlspecialchars(ucfirst($status)) ?>
                                    </span>
                                </td>

                                <td>

                                    <form method="POST" class="d-flex gap-2">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= htmlspecialchars(csrfToken()) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="appointment_id"
                                            value="<?= (int)$row['id'] ?>"
                                        >

                                        <select
                                            name="status"
                                            class="form-select form-select-sm"
                                            required
                                        >

                                            <option value="pending"
                                                <?= $status === 'pending' ? 'selected' : '' ?>>
                                                Pending
                                            </option>

                                            <option value="approved"
                                                <?= $status === 'approved' ? 'selected' : '' ?>>
                                                Approved
                                            </option>

                                            <option value="completed"
                                                <?= $status === 'completed' ? 'selected' : '' ?>>
                                                Completed
                                            </option>

                                            <option value="cancelled"
                                                <?= $status === 'cancelled' ? 'selected' : '' ?>>
                                                Cancelled
                                            </option>

                                            <option value="rejected"
                                                <?= $status === 'rejected' ? 'selected' : '' ?>>
                                                Rejected
                                            </option>

                                        </select>

                                        <button
                                            type="submit"
                                            class="btn btn-sm btn-primary"
                                        >
                                            Save
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">
                                No appointments found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>

<?php require_once "footer.php"; ?>
