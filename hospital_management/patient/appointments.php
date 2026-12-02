
<?php

require_once "../includes/auth.php";
requireRole('patient');

$patient_user_id = (int)($_SESSION['user']['id'] ?? 0);

$message = "";
$message_type = "success";

// GET PATIENT ID

$stmt = $conn->prepare(
    "SELECT id FROM patients WHERE user_id = ?"
);

$stmt->bind_param("i", $patient_user_id);
$stmt->execute();

$patient = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$patient) {
    die("Patient profile not found. Please contact the administrator.");
}

$patient_id = (int)$patient['id'];


// VALIDATE DATE FORMAT

function validAppointmentDate($date) {

    $date_object = DateTime::createFromFormat('!Y-m-d', $date);

    return $date_object &&
           $date_object->format('Y-m-d') === $date;
}


// BOOK APPOINTMENT

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {

        $message = "Invalid request. Please refresh the page.";
        $message_type = "danger";

    } else {

        $doctor_id = (int)($_POST['doctor_id'] ?? 0);
        $appointment_date = trim($_POST['appointment_date'] ?? '');
        $appointment_time = trim($_POST['appointment_time'] ?? '');
        $reason = trim($_POST['reason'] ?? '');

        if (
            $doctor_id <= 0 ||
            !validAppointmentDate($appointment_date) ||
            !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:00$/', $appointment_time)
        ) {

            $message = "Please select a valid doctor, date and time.";
            $message_type = "danger";

        } elseif ($appointment_date < date('Y-m-d')) {

            $message = "Past appointment dates are not allowed.";
            $message_type = "danger";

        } else {

            try {

                $conn->begin_transaction();

                // CHECK THAT DOCTOR IS ACTIVE

                $doctor_stmt = $conn->prepare(
                    "SELECT d.id
                     FROM doctors d
                     INNER JOIN users u ON d.user_id = u.id
                     WHERE d.id = ?
                       AND u.role = 'doctor'
                       AND u.status = 'active'
                     FOR UPDATE"
                );

                $doctor_stmt->bind_param("i", $doctor_id);
                $doctor_stmt->execute();

                $active_doctor = $doctor_stmt->get_result()->fetch_assoc();
                $doctor_stmt->close();

                if (!$active_doctor) {
                    throw new Exception("Selected doctor is not available.");
                }

                // GET DAY OF WEEK
                // Monday = 1 ... Sunday = 7

                $day_of_week = (int)date(
                    'N',
                    strtotime($appointment_date)
                );

                // LOCK AND CHECK DOCTOR SCHEDULES

                $schedule_stmt = $conn->prepare(
                    "SELECT id, start_time, end_time, slot_duration
                     FROM doctor_schedules
                     WHERE doctor_id = ?
                       AND day_of_week = ?
                       AND is_available = 1
                     ORDER BY start_time
                     FOR UPDATE"
                );

                $schedule_stmt->bind_param(
                    "ii",
                    $doctor_id,
                    $day_of_week
                );

                $schedule_stmt->execute();

                $schedule_result = $schedule_stmt->get_result();

                $valid_slot = false;

                $selected_minutes =
                    ((int)substr($appointment_time, 0, 2) * 60) +
                    (int)substr($appointment_time, 3, 2);

                while ($schedule = $schedule_result->fetch_assoc()) {

                    $start_minutes =
                        ((int)substr($schedule['start_time'], 0, 2) * 60) +
                        (int)substr($schedule['start_time'], 3, 2);

                    $end_minutes =
                        ((int)substr($schedule['end_time'], 0, 2) * 60) +
                        (int)substr($schedule['end_time'], 3, 2);

                    $slot_duration = (int)($schedule['slot_duration'] ?? 30);

                    if ($slot_duration <= 0) {
                        $slot_duration = 30;
                    }

                    if (
                        $selected_minutes >= $start_minutes &&
                        $selected_minutes + $slot_duration <= $end_minutes &&
                        ($selected_minutes - $start_minutes) % $slot_duration === 0
                    ) {
                        $valid_slot = true;
                        break;
                    }
                }

                $schedule_stmt->close();

                if (!$valid_slot) {
                    throw new Exception(
                        "This time is outside the doctor's available schedule."
                    );
                }

                // PREVENT PAST APPOINTMENT TIMES

                $selected_datetime = strtotime(
                    $appointment_date . ' ' . $appointment_time
                );

                if ($selected_datetime <= time()) {
                    throw new Exception(
                        "Please select a future appointment time."
                    );
                }

                // CHECK ALREADY BOOKED SLOT

                $booking_check = $conn->prepare(
                    "SELECT id
                     FROM appointments
                     WHERE doctor_id = ?
                       AND appointment_date = ?
                       AND appointment_time = ?
                       AND status IN ('pending', 'approved')
                     LIMIT 1
                     FOR UPDATE"
                );

                $booking_check->bind_param(
                    "iss",
                    $doctor_id,
                    $appointment_date,
                    $appointment_time
                );

                $booking_check->execute();

                $existing_booking =
                    $booking_check->get_result()->fetch_assoc();

                $booking_check->close();

                if ($existing_booking) {
                    throw new Exception(
                        "This time slot has already been booked. Please choose another slot."
                    );
                }

                // INSERT APPOINTMENT

                $insert_stmt = $conn->prepare(
                    "INSERT INTO appointments
                    (
                        patient_id,
                        doctor_id,
                        appointment_date,
                        appointment_time,
                        reason,
                        status
                    )
                    VALUES (?, ?, ?, ?, ?, 'pending')"
                );

                $insert_stmt->bind_param(
                    "iisss",
                    $patient_id,
                    $doctor_id,
                    $appointment_date,
                    $appointment_time,
                    $reason
                );

                if (!$insert_stmt->execute()) {
                    throw new Exception("Unable to book appointment.");
                }

                $insert_stmt->close();

                $conn->commit();

                $message = "Appointment booked successfully! Your appointment is pending admin approval.";
                $message_type = "success";

            } catch (Throwable $e) {

                $conn->rollback();

                $message = $e instanceof Exception
                    ? $e->getMessage()
                    : "Something went wrong. Please try again.";

                $message_type = "danger";
            }
        }
    }
}


// FETCH ACTIVE DOCTORS

$doctors = $conn->query(
    "SELECT
        d.id,
        u.name,
        d.specialization,
        d.consultation_fee,
        dep.department_name
     FROM doctors d
     INNER JOIN users u ON d.user_id = u.id
     LEFT JOIN departments dep ON d.department_id = dep.id
     WHERE u.role = 'doctor'
       AND u.status = 'active'
     ORDER BY u.name"
);


// SELECTED DOCTOR AND DATE

$selected_doctor = (int)(
    $_POST['doctor_id'] ?? $_GET['doctor_id'] ?? 0
);

$selected_date = trim(
    $_POST['appointment_date'] ?? $_GET['appointment_date'] ?? ''
);

if (!validAppointmentDate($selected_date)) {
    $selected_date = '';
}


// GENERATE AVAILABLE TIME SLOTS

$available_slots = [];
$booked_slots = [];

if (
    $selected_doctor > 0 &&
    $selected_date !== '' &&
    $selected_date >= date('Y-m-d')
) {

    $day_of_week = (int)date(
        'N',
        strtotime($selected_date)
    );

    $schedule_stmt = $conn->prepare(
        "SELECT start_time, end_time, slot_duration
         FROM doctor_schedules
         WHERE doctor_id = ?
           AND day_of_week = ?
           AND is_available = 1
         ORDER BY start_time"
    );

    $schedule_stmt->bind_param(
        "ii",
        $selected_doctor,
        $day_of_week
    );

    $schedule_stmt->execute();

    $schedule_result = $schedule_stmt->get_result();

    while ($schedule = $schedule_result->fetch_assoc()) {

        $start_minutes =
            ((int)substr($schedule['start_time'], 0, 2) * 60) +
            (int)substr($schedule['start_time'], 3, 2);

        $end_minutes =
            ((int)substr($schedule['end_time'], 0, 2) * 60) +
            (int)substr($schedule['end_time'], 3, 2);

        $slot_duration = (int)($schedule['slot_duration'] ?? 30);

        if ($slot_duration <= 0) {
            $slot_duration = 30;
        }

        for (
            $minute = $start_minutes;
            $minute + $slot_duration <= $end_minutes;
            $minute += $slot_duration
        ) {

            $hour = intdiv($minute, 60);
            $minutes = $minute % 60;

            $slot = sprintf(
                '%02d:%02d:00',
                $hour,
                $minutes
            );

            // Do not display past time slots

            if (
                $selected_date === date('Y-m-d') &&
                strtotime($selected_date . ' ' . $slot) <= time()
            ) {
                continue;
            }

            $available_slots[$slot] = date(
                'h:i A',
                strtotime($slot)
            );
        }
    }

    $schedule_stmt->close();

    // FETCH EXISTING BOOKINGS

    $booked_stmt = $conn->prepare(
        "SELECT appointment_time
         FROM appointments
         WHERE doctor_id = ?
           AND appointment_date = ?
           AND status IN ('pending', 'approved')"
    );

    $booked_stmt->bind_param(
        "is",
        $selected_doctor,
        $selected_date
    );

    $booked_stmt->execute();

    $booked_result = $booked_stmt->get_result();

    while ($booking = $booked_result->fetch_assoc()) {

        $booked_slots[] = $booking['appointment_time'];
    }

    $booked_stmt->close();
}


// FETCH PATIENT APPOINTMENT HISTORY

$history_stmt = $conn->prepare(
    "SELECT
        a.id,
        a.appointment_date,
        a.appointment_time,
        a.reason,
        a.status,
        u.name AS doctor_name,
        d.specialization,
        dep.department_name

     FROM appointments a

     INNER JOIN doctors d
        ON a.doctor_id = d.id

     INNER JOIN users u
        ON d.user_id = u.id

     LEFT JOIN departments dep
        ON d.department_id = dep.id

     WHERE a.patient_id = ?

     ORDER BY a.appointment_date DESC,
              a.appointment_time DESC"
);

$history_stmt->bind_param("i", $patient_id);
$history_stmt->execute();

$appointments = $history_stmt->get_result();


// PAGE HTML

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Appointments | CarePlus</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <style>
        body {
            background: #f4f7fb;
        }

        .page-title {
            color: #174a75;
            font-weight: 700;
        }

        .card {
            border: none;
            border-radius: 12px;
        }
    </style>

</head>

<body>

<div class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-4">

        <div>
            <h2 class="page-title">My Appointments</h2>
            <p class="text-muted mb-0">
                Book and manage your hospital appointments.
            </p>
        </div>

        <a href="dashboard.php" class="btn btn-outline-primary">
            Back to Dashboard
        </a>

    </div>


    <?php if ($message !== ""): ?>

        <div class="alert alert-<?= htmlspecialchars($message_type) ?>">
            <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>


    <!-- BOOK APPOINTMENT -->

    <div class="card shadow-sm mb-5">

        <div class="card-header bg-white py-3">

            <h5 class="mb-0">Book a New Appointment</h5>

        </div>

        <div class="card-body p-4">

            <!-- SELECT DOCTOR AND DATE -->

            <form method="GET" class="row g-3 mb-4">

                <div class="col-md-6">

                    <label class="form-label">Select Doctor</label>

                    <select
                        name="doctor_id"
                        class="form-select"
                        required
                    >

                        <option value="">Choose Doctor</option>

                        <?php if ($doctors): ?>

                            <?php while ($doctor = $doctors->fetch_assoc()): ?>

                                <option
                                    value="<?= (int)$doctor['id'] ?>"
                                    <?= $selected_doctor === (int)$doctor['id'] ? 'selected' : '' ?>
                                >

                                    <?= htmlspecialchars($doctor['name']) ?>
                                    -
                                    <?= htmlspecialchars($doctor['specialization']) ?>
                                    (<?= htmlspecialchars($doctor['department_name'] ?? 'General') ?>)

                                </option>

                            <?php endwhile; ?>

                        <?php endif; ?>

                    </select>

                </div>


                <div class="col-md-4">

                    <label class="form-label">Appointment Date</label>

                    <input
                        type="date"
                        name="appointment_date"
                        class="form-control"
                        min="<?= date('Y-m-d') ?>"
                        value="<?= htmlspecialchars($selected_date) ?>"
                        required
                    >

                </div>


                <div class="col-md-2 d-flex align-items-end">

                    <button type="submit" class="btn btn-primary w-100">
                        Check Slots
                    </button>

                </div>

            </form>


            <?php if ($selected_doctor > 0 && $selected_date !== ''): ?>

                <hr>

                <h6 class="mb-3">Available Time Slots</h6>

                <?php if (count($available_slots) > 0): ?>

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= htmlspecialchars(csrfToken()) ?>"
                        >

                        <input
                            type="hidden"
                            name="doctor_id"
                            value="<?= $selected_doctor ?>"
                        >

                        <input
                            type="hidden"
                            name="appointment_date"
                            value="<?= htmlspecialchars($selected_date) ?>"
                        >

                        <div class="row g-3">

                            <?php foreach ($available_slots as $slot => $display_time): ?>

                                <?php
                                $is_booked = in_array(
                                    $slot,
                                    $booked_slots,
                                    true
                                );
                                ?>

                                <div class="col-6 col-md-3">

                                    <label class="w-100">

                                        <input
                                            type="radio"
                                            name="appointment_time"
                                            value="<?= htmlspecialchars($slot) ?>"
                                            class="btn-check"
                                            <?= $is_booked ? 'disabled' : '' ?>
                                            required
                                        >

                                        <span class="btn btn-outline-primary w-100
                                            <?= $is_booked ? 'disabled' : '' ?>">

                                            <?= htmlspecialchars($display_time) ?>

                                            <?php if ($is_booked): ?>
                                                <small class="d-block">Booked</small>
                                            <?php endif; ?>

                                        </span>

                                    </label>

                                </div>

                            <?php endforeach; ?>

                        </div>


                        <div class="mt-4">

                            <label class="form-label">
                                Reason for Appointment
                            </label>

                            <textarea
                                name="reason"
                                class="form-control"
                                rows="3"
                                maxlength="2000"
                                placeholder="Briefly describe the reason for your visit..."
                            ></textarea>

                        </div>


                        <button
                            type="submit"
                            class="btn btn-success mt-3"
                        >
                            <i class="fa-solid fa-calendar-check"></i>
                            Book Appointment
                        </button>

                    </form>

                <?php else: ?>

                    <div class="alert alert-warning mb-0">

                        No available slots found for this doctor on the selected date.

                        Please select another date or doctor.

                    </div>

                <?php endif; ?>

            <?php endif; ?>

        </div>

    </div>


    <!-- APPOINTMENT HISTORY -->

    <div class="card shadow-sm">

        <div class="card-header bg-white py-3">

            <h5 class="mb-0">My Appointment History</h5>

        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-light">

                        <tr>
                            <th>ID</th>
                            <th>Doctor</th>
                            <th>Department</th>
                            <th>Date</th>
                            <th>Time</th>
                            <th>Reason</th>
                            <th>Status</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if ($appointments->num_rows > 0): ?>

                        <?php while ($appointment = $appointments->fetch_assoc()): ?>

                            <?php

                            $status_colors = [
                                'pending' => 'warning',
                                'approved' => 'success',
                                'completed' => 'primary',
                                'cancelled' => 'secondary',
                                'rejected' => 'danger'
                            ];

                            $status = $appointment['status'] ?? 'pending';

                            $badge = $status_colors[$status] ?? 'secondary';

                            ?>

                            <tr>

                                <td><?= (int)$appointment['id'] ?></td>

                                <td>
                                    <?= htmlspecialchars($appointment['doctor_name']) ?>
                                    <br>
                                    <small class="text-muted">
                                        <?= htmlspecialchars($appointment['specialization']) ?>
                                    </small>
                                </td>

                                <td>
                                    <?= htmlspecialchars($appointment['department_name'] ?? 'N/A') ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($appointment['appointment_date']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars(date(
                                        'h:i A',
                                        strtotime($appointment['appointment_time'])
                                    )) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($appointment['reason'] ?? 'Not provided') ?>
                                </td>

                                <td>
                                    <span class="badge bg-<?= $badge ?>">
                                        <?= htmlspecialchars(ucfirst($status)) ?>
                                    </span>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                You have not booked any appointments yet.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>


    <div class="mt-4">

        <a href="../logout.php" class="btn btn-danger">
            Logout
        </a>

    </div>

</div>

</body>
</html>

<?php
$history_stmt->close();
?>

