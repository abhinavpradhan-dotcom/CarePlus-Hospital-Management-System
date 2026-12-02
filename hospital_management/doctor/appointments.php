
<?php

require_once "../includes/auth.php";
requireRole('doctor');

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$user_id = $_SESSION['user']['id'];
$message = "";
$message_type = "success";
$doctor_id = null;

$stmt = $conn->prepare("SELECT id FROM doctors WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $doctor_id = (int)$row['id'];
}
$stmt->close();

if ($doctor_id === null) {
    die("Doctor profile not found.");
}


// UPDATE APPOINTMENT STATUS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = "Invalid request. Please refresh the page.";
        $message_type = "danger";
    } else {

        $appointment_id = (int)($_POST['appointment_id'] ?? 0);
        $new_status = $_POST['status'] ?? '';

        $allowed_statuses = [
            'approved',
            'rejected',
            'completed'
        ];

        if ($appointment_id <= 0 || !in_array($new_status, $allowed_statuses, true)) {
            $message = "Invalid appointment or status.";
            $message_type = "danger";
        } else {

            $stmt = $conn->prepare("
                SELECT status
                FROM appointments
                WHERE id = ? AND doctor_id = ?
            ");

            $stmt->bind_param("ii", $appointment_id, $doctor_id);
            $stmt->execute();
            $appointment = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $valid_transition = false;

            if ($appointment) {
                $current_status = $appointment['status'];

                if (
                    $current_status === 'pending' &&
                    in_array($new_status, ['approved', 'rejected'], true)
                ) {
                    $valid_transition = true;
                }

                if (
                    $current_status === 'approved' &&
                    $new_status === 'completed'
                ) {
                    $valid_transition = true;
                }
            }

            if (!$valid_transition) {
                $message = "This appointment status cannot be changed to the selected status.";
                $message_type = "warning";
            } else {

                $stmt = $conn->prepare("
                    UPDATE appointments
                    SET status = ?
                    WHERE id = ? AND doctor_id = ?
                ");

                $stmt->bind_param(
                    "sii",
                    $new_status,
                    $appointment_id,
                    $doctor_id
                );

                if ($stmt->execute() && $stmt->affected_rows >= 0) {
                    $message = "Appointment status updated successfully.";
                } else {
                    $message = "Unable to update appointment.";
                    $message_type = "danger";
                }

                $stmt->close();
            }
        }
    }
}


// FETCH DOCTOR'S APPOINTMENTS
$stmt = $conn->prepare("
    SELECT
        a.id,
        a.appointment_date,
        a.appointment_time,
        a.reason,
        a.status,
        u.name AS patient_name,
        u.phone AS patient_phone
    FROM appointments a
    INNER JOIN patients p ON a.patient_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    WHERE a.doctor_id = ?
    ORDER BY a.appointment_date DESC, a.appointment_time DESC
");

$stmt->bind_param("i", $doctor_id);
$stmt->execute();
$result = $stmt->get_result();

$appointments = [];

while ($row = $result->fetch_assoc()) {
    $appointments[] = $row;
}

$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Appointments | CarePlus</title>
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

    <h2 class="mb-3">My Appointments</h2>

    <p class="text-muted">
        View and manage appointments assigned to you.
    </p>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo e($message_type); ?>">
            <?php echo e($message); ?>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm border-0">
        <div class="card-body">

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>Patient</th>
                            <th>Phone</th>
                            <th>Date</th>
                            <th>Time</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($appointments) > 0): ?>

                        <?php foreach ($appointments as $a): ?>

                            <tr>
                                <td><?php echo e($a['id']); ?></td>
                                <td><?php echo e($a['patient_name']); ?></td>
                                <td><?php echo e($a['patient_phone'] ?: '-'); ?></td>
                                <td><?php echo e(date('d M Y', strtotime($a['appointment_date']))); ?></td>
                                <td><?php echo e(date('h:i A', strtotime($a['appointment_time']))); ?></td>
                                <td><?php echo e($a['reason'] ?: '-'); ?></td>
                                <td>
                                    <?php
                                    $badge = 'secondary';

                                    if ($a['status'] === 'pending') $badge = 'warning';
                                    if ($a['status'] === 'approved') $badge = 'success';
                                    if ($a['status'] === 'completed') $badge = 'primary';
                                    if ($a['status'] === 'rejected') $badge = 'danger';
                                    if ($a['status'] === 'cancelled') $badge = 'dark';
                                    ?>
                                    <span class="badge bg-<?php echo $badge; ?>">
                                        <?php echo e(ucfirst($a['status'])); ?>
                                    </span>
                                </td>

                                <td>
                                    <?php if ($a['status'] === 'pending' || $a['status'] === 'approved'): ?>

                                        <form method="POST" class="d-flex gap-1 flex-wrap">

                                            <input type="hidden" name="csrf_token"
                                                value="<?php echo e(csrfToken()); ?>">

                                            <input type="hidden" name="appointment_id"
                                                value="<?php echo e($a['id']); ?>">

                                            <?php if ($a['status'] === 'pending'): ?>

                                                <button name="status" value="approved"
                                                    class="btn btn-success btn-sm">
                                                    Approve
                                                </button>

                                                <button name="status" value="rejected"
                                                    class="btn btn-danger btn-sm"
                                                    onclick="return confirm('Reject this appointment?')">
                                                    Reject
                                                </button>

                                            <?php else: ?>

                                                <button name="status" value="completed"
                                                    class="btn btn-primary btn-sm"
                                                    onclick="return confirm('Mark this appointment as completed?')">
                                                    Complete
                                                </button>

                                            <?php endif; ?>

                                        </form>

                                    <?php else: ?>
                                        <span class="text-muted">No action</span>
                                    <?php endif; ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" class="text-center text-muted">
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

</body>
</html>
