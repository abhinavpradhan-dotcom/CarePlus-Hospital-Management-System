
<?php

require_once "../includes/auth.php";
requireRole('admin');

$message = "";
$message_type = "success";

$days = [
    1 => "Monday",
    2 => "Tuesday",
    3 => "Wednesday",
    4 => "Thursday",
    5 => "Friday",
    6 => "Saturday",
    7 => "Sunday"
];

$allowed_slots = [15, 30, 60];


// PROCESS FORM SUBMISSIONS

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {

        $message = "Invalid request. Please refresh the page.";
        $message_type = "danger";

    } else {

        $action = $_POST['action'] ?? '';

        try {

            // ADD / UPDATE SCHEDULE

            if ($action === 'add' || $action === 'update') {

                $doctor_id = (int)($_POST['doctor_id'] ?? 0);
                $day_of_week = (int)($_POST['day_of_week'] ?? 0);
                $start_time = trim($_POST['start_time'] ?? '');
                $end_time = trim($_POST['end_time'] ?? '');
                $slot_duration = (int)($_POST['slot_duration'] ?? 30);

                $schedule_id = (int)($_POST['schedule_id'] ?? 0);

                // Validate required values

                if (
                    $doctor_id <= 0 ||
                    !isset($days[$day_of_week]) ||
                    !in_array($slot_duration, $allowed_slots, true)
                ) {
                    throw new Exception("Please select valid schedule information.");
                }

                // Validate time format

                if (
                    !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $start_time) ||
                    !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $end_time)
                ) {
                    throw new Exception("Please enter valid start and end times.");
                }

                // End time must be after start time

                if ($start_time >= $end_time) {
                    throw new Exception("End time must be later than start time.");
                }
                
                $duration_minutes = (
                    strtotime($end_time) - strtotime($start_time)
                ) / 60;

                if ($duration_minutes < $slot_duration) {
                    throw new Exception(
                        "Working hours must be at least as long as the appointment slot duration."
                    );
                }

                // Check doctor exists

                $stmt = $conn->prepare(
                    "SELECT d.id
                     FROM doctors d
                     INNER JOIN users u ON d.user_id = u.id
                     WHERE d.id = ? AND u.role = 'doctor'"
                );

                $stmt->bind_param("i", $doctor_id);
                $stmt->execute();

                if ($stmt->get_result()->num_rows === 0) {
                    throw new Exception("Selected doctor does not exist.");
                }

                if ($action === 'update' && $schedule_id <= 0) {
                    throw new Exception("Invalid schedule ID.");
                }

                // Check overlapping active schedules

                $exclude_id = ($action === 'update') ? $schedule_id : 0;

                $stmt = $conn->prepare(
                    "SELECT id
                     FROM doctor_schedules
                     WHERE doctor_id = ?
                       AND day_of_week = ?
                       AND is_available = 1
                       AND start_time < ?
                       AND end_time > ?
                       AND id <> ?
                     LIMIT 1"
                );

                $stmt->bind_param(
                    "iissi",
                    $doctor_id,
                    $day_of_week,
                    $end_time,
                    $start_time,
                    $exclude_id
                );

                $stmt->execute();

                if ($stmt->get_result()->num_rows > 0) {
                    throw new Exception(
                        "This schedule overlaps with another active schedule for the selected doctor."
                    );
                }

                // ADD SCHEDULE

                if ($action === 'add') {

                    $stmt = $conn->prepare(
                        "INSERT INTO doctor_schedules
                        (
                            doctor_id,
                            day_of_week,
                            start_time,
                            end_time,
                            slot_duration,
                            is_available
                        )
                        VALUES (?, ?, ?, ?, ?, 1)"
                    );

                    $stmt->bind_param(
                        "iissi",
                        $doctor_id,
                        $day_of_week,
                        $start_time,
                        $end_time,
                        $slot_duration
                    );

                    $stmt->execute();

                    $message = "Doctor schedule added successfully!";

                }

                // UPDATE SCHEDULE

                elseif ($action === 'update') {

                    $stmt = $conn->prepare(
                        "UPDATE doctor_schedules
                         SET doctor_id = ?,
                             day_of_week = ?,
                             start_time = ?,
                             end_time = ?,
                             slot_duration = ?
                         WHERE id = ?"
                    );

                    $stmt->bind_param(
                        "iissii",
                        $doctor_id,
                        $day_of_week,
                        $start_time,
                        $end_time,
                        $slot_duration,
                        $schedule_id
                    );

                    $stmt->execute();

                    $message = "Doctor schedule updated successfully!";

                }

            }


            // DELETE SCHEDULE

            elseif ($action === 'delete') {

                $schedule_id = (int)($_POST['schedule_id'] ?? 0);

                if ($schedule_id <= 0) {
                    throw new Exception("Invalid schedule ID.");
                }

                $stmt = $conn->prepare(
                    "DELETE FROM doctor_schedules WHERE id = ?"
                );

                $stmt->bind_param("i", $schedule_id);
                $stmt->execute();

                if ($stmt->affected_rows === 0) {
                    throw new Exception("Schedule not found.");
                }

                $message = "Doctor schedule deleted successfully!";

            }


            // ENABLE / DISABLE SCHEDULE

            elseif ($action === 'toggle_status') {

                $schedule_id = (int)($_POST['schedule_id'] ?? 0);

                if ($schedule_id <= 0) {
                    throw new Exception("Invalid schedule ID.");
                }

                $stmt = $conn->prepare(
                    "SELECT doctor_id, day_of_week, start_time,
                            end_time, is_available
                     FROM doctor_schedules
                     WHERE id = ?"
                );

                $stmt->bind_param("i", $schedule_id);
                $stmt->execute();

                $schedule = $stmt->get_result()->fetch_assoc();

                if (!$schedule) {
                    throw new Exception("Schedule not found.");
                }

                $new_status = ((int)$schedule['is_available'] === 1) ? 0 : 1;

                // Check overlap before enabling

                if ($new_status === 1) {

                    $stmt = $conn->prepare(
                        "SELECT id
                         FROM doctor_schedules
                         WHERE doctor_id = ?
                           AND day_of_week = ?
                           AND is_available = 1
                           AND start_time < ?
                           AND end_time > ?
                           AND id <> ?
                         LIMIT 1"
                    );

                    $stmt->bind_param(
                        "iissi",
                        $schedule['doctor_id'],
                        $schedule['day_of_week'],
                        $schedule['end_time'],
                        $schedule['start_time'],
                        $schedule_id
                    );

                    $stmt->execute();

                    if ($stmt->get_result()->num_rows > 0) {
                        throw new Exception(
                            "Cannot enable this schedule because it overlaps with another active schedule."
                        );
                    }

                }

                $stmt = $conn->prepare(
                    "UPDATE doctor_schedules
                     SET is_available = ?
                     WHERE id = ?"
                );

                $stmt->bind_param("ii", $new_status, $schedule_id);
                $stmt->execute();

                $message = $new_status === 1
                    ? "Schedule enabled successfully."
                    : "Schedule disabled successfully.";

            }


            else {
                throw new Exception("Invalid operation.");
            }

        } catch (Throwable $e) {

            error_log($e->getMessage());

            $message = $e instanceof mysqli_sql_exception
                ? "Database operation failed. Please check the database constraints."
                : $e->getMessage();

            $message_type = "danger";

        }

    }

}


// FETCH DOCTORS

$doctors = $conn->query(
    "SELECT
        d.id,
        u.name,
        u.status
     FROM doctors d
     INNER JOIN users u ON d.user_id = u.id
     WHERE u.role = 'doctor'
     ORDER BY u.name"
);


// FETCH SCHEDULE FOR EDITING

$edit_schedule = null;

if (isset($_GET['edit'])) {

    $edit_id = (int)$_GET['edit'];

    if ($edit_id > 0) {

        $stmt = $conn->prepare(
            "SELECT *
             FROM doctor_schedules
             WHERE id = ?"
        );

        $stmt->bind_param("i", $edit_id);
        $stmt->execute();

        $edit_schedule = $stmt->get_result()->fetch_assoc();

        if (!$edit_schedule) {
            $message = "Schedule not found.";
            $message_type = "danger";
        }

    }

}


// FETCH ALL SCHEDULES

$schedules = $conn->query(
    "SELECT
        s.id,
        s.doctor_id,
        s.day_of_week,
        s.start_time,
        s.end_time,
        s.slot_duration,
        s.is_available,
        u.name AS doctor_name,
        u.status AS doctor_status,
        d.specialization

     FROM doctor_schedules s

     INNER JOIN doctors d
        ON s.doctor_id = d.id

     INNER JOIN users u
        ON d.user_id = u.id

     WHERE u.role = 'doctor'

     ORDER BY
        u.name,
        s.day_of_week,
        s.start_time"
);


require_once "header.php";

?>

<!-- PAGE HEADER -->

<div class="mb-4">

    <h2 class="page-title">Doctor Schedules</h2>

    <p class="page-subtitle">
        Manage doctors' working days, timings and appointment slots.
    </p>

</div>


<!-- ALERT MESSAGE -->

<?php if ($message): ?>

    <div class="alert alert-<?= htmlspecialchars($message_type) ?>">

        <?= htmlspecialchars($message) ?>

    </div>

<?php endif; ?>


<!-- ADD / EDIT SCHEDULE FORM -->

<div class="form-container mb-4">

    <h5 class="panel-title mb-3">

        <?= $edit_schedule ? 'Edit Doctor Schedule' : 'Add Doctor Schedule' ?>

    </h5>


    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= htmlspecialchars(csrfToken()) ?>">

        <input type="hidden"
               name="action"
               value="<?= $edit_schedule ? 'update' : 'add' ?>">

        <?php if ($edit_schedule): ?>

            <input type="hidden"
                   name="schedule_id"
                   value="<?= (int)$edit_schedule['id'] ?>">

        <?php endif; ?>


        <div class="row">

            <!-- DOCTOR -->

            <div class="col-md-4 mb-3">

                <label class="form-label">Select Doctor *</label>

                <select name="doctor_id"
                        class="form-select"
                        required>

                    <option value="">Select Doctor</option>

                    <?php while ($doctor = $doctors->fetch_assoc()): ?>

                        <option
                            value="<?= (int)$doctor['id'] ?>"
                            <?= (
                                (int)($edit_schedule['doctor_id'] ?? 0)
                                === (int)$doctor['id']
                            ) ? 'selected' : '' ?>>

                            <?= htmlspecialchars($doctor['name']) ?>

                            <?= $doctor['status'] !== 'active'
                                ? ' (Inactive)'
                                : '' ?>

                        </option>

                    <?php endwhile; ?>

                </select>

            </div>


            <!-- DAY -->

            <div class="col-md-4 mb-3">

                <label class="form-label">Working Day *</label>

                <select name="day_of_week"
                        class="form-select"
                        required>

                    <option value="">Select Day</option>

                    <?php foreach ($days as $day_number => $day_name): ?>

                        <option
                            value="<?= $day_number ?>"
                            <?= (
                                (int)($edit_schedule['day_of_week'] ?? 0)
                                === $day_number
                            ) ? 'selected' : '' ?>>

                            <?= htmlspecialchars($day_name) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- SLOT DURATION -->

            <div class="col-md-4 mb-3">

                <label class="form-label">Appointment Slot Duration *</label>

                <select name="slot_duration"
                        class="form-select"
                        required>

                    <?php foreach ($allowed_slots as $slot): ?>

                        <option
                            value="<?= $slot ?>"
                            <?= (
                                (int)($edit_schedule['slot_duration'] ?? 30)
                                === $slot
                            ) ? 'selected' : '' ?>>

                            <?= $slot ?> Minutes

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- START TIME -->

            <div class="col-md-4 mb-3">

                <label class="form-label">Start Time *</label>

                <input type="time"
                       name="start_time"
                       class="form-control"
                       value="<?= htmlspecialchars(
                           isset($edit_schedule['start_time'])
                               ? substr($edit_schedule['start_time'], 0, 5)
                               : '09:00'
                       ) ?>"
                       required>

            </div>


            <!-- END TIME -->

            <div class="col-md-4 mb-3">

                <label class="form-label">End Time *</label>

                <input type="time"
                       name="end_time"
                       class="form-control"
                       value="<?= htmlspecialchars(
                           isset($edit_schedule['end_time'])
                               ? substr($edit_schedule['end_time'], 0, 5)
                               : '17:00'
                       ) ?>"
                       required>

            </div>

        </div>


        <button type="submit" class="btn btn-admin">

            <i class="fa-solid fa-save"></i>

            <?= $edit_schedule ? 'Update Schedule' : 'Add Schedule' ?>

        </button>


        <?php if ($edit_schedule): ?>

            <a href="doctor_schedules.php"
               class="btn btn-secondary">

                Cancel

            </a>

        <?php endif; ?>

    </form>

</div>


<!-- SCHEDULE LIST -->

<div class="table-container">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

        <h5 class="panel-title mb-0">
            All Doctor Schedules
        </h5>

        <span class="text-muted small">
            <?= $schedules ? $schedules->num_rows : 0 ?> schedules
        </span>

    </div>


    <div class="table-responsive">

        <table class="table table-hover align-middle">

            <thead>

                <tr>

                    <th>ID</th>
                    <th>Doctor</th>
                    <th>Department Specialization</th>
                    <th>Working Day</th>
                    <th>Start Time</th>
                    <th>End Time</th>
                    <th>Slot Duration</th>
                    <th>Status</th>
                    <th>Actions</th>

                </tr>

            </thead>


            <tbody>

            <?php if ($schedules && $schedules->num_rows > 0): ?>

                <?php while ($schedule = $schedules->fetch_assoc()): ?>

                    <tr>

                        <td><?= (int)$schedule['id'] ?></td>

                        <td>

                            <strong>
                                <?= htmlspecialchars($schedule['doctor_name']) ?>
                            </strong>

                            <?php if ($schedule['doctor_status'] !== 'active'): ?>

                                <br>
                                <small class="text-danger">
                                    Doctor account inactive
                                </small>

                            <?php endif; ?>

                        </td>


                        <td>
                            <?= htmlspecialchars($schedule['specialization'] ?? 'Not specified') ?>
                        </td>


                        <td>
                            <?= htmlspecialchars(
                                $days[(int)$schedule['day_of_week']] ?? 'Unknown'
                            ) ?>
                        </td>


                        <td>
                            <?= htmlspecialchars(date(
                                'h:i A',
                                strtotime($schedule['start_time'])
                            )) ?>
                        </td>


                        <td>
                            <?= htmlspecialchars(date(
                                'h:i A',
                                strtotime($schedule['end_time'])
                            )) ?>
                        </td>


                        <td>
                            <?= (int)$schedule['slot_duration'] ?> Minutes
                        </td>


                        <td>

                            <?php if ((int)$schedule['is_available'] === 1): ?>

                                <span class="badge text-bg-success">
                                    Available
                                </span>

                            <?php else: ?>

                                <span class="badge text-bg-secondary">
                                    Disabled
                                </span>

                            <?php endif; ?>

                        </td>


                        <td>

                            <div class="d-flex gap-1 flex-wrap">

                                <!-- EDIT -->

                                <a href="doctor_schedules.php?edit=<?= (int)$schedule['id'] ?>"
                                   class="btn btn-sm btn-warning"
                                   title="Edit Schedule">

                                    <i class="fa-solid fa-pen"></i>

                                </a>


                                <!-- ENABLE / DISABLE -->

                                <form method="POST"
                                      class="d-inline"
                                      onsubmit="return confirm('Change this schedule status?');">

                                    <input type="hidden"
                                           name="csrf_token"
                                           value="<?= htmlspecialchars(csrfToken()) ?>">

                                    <input type="hidden"
                                           name="action"
                                           value="toggle_status">

                                    <input type="hidden"
                                           name="schedule_id"
                                           value="<?= (int)$schedule['id'] ?>">

                                    <button type="submit"
                                            class="btn btn-sm <?= (int)$schedule['is_available'] === 1 ? 'btn-secondary' : 'btn-success' ?>"
                                            title="Change Status">

                                        <i class="fa-solid <?= (int)$schedule['is_available'] === 1 ? 'fa-toggle-off' : 'fa-toggle-on' ?>"></i>

                                    </button>

                                </form>


                                <!-- DELETE -->

                                <form method="POST"
                                      class="d-inline"
                                      onsubmit="return confirm('Are you sure you want to delete this schedule?');">

                                    <input type="hidden"
                                           name="csrf_token"
                                           value="<?= htmlspecialchars(csrfToken()) ?>">

                                    <input type="hidden"
                                           name="action"
                                           value="delete">

                                    <input type="hidden"
                                           name="schedule_id"
                                           value="<?= (int)$schedule['id'] ?>">

                                    <button type="submit"
                                            class="btn btn-sm btn-danger"
                                            title="Delete Schedule">

                                        <i class="fa-solid fa-trash"></i>

                                    </button>

                                </form>

                            </div>

                        </td>

                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>

                    <td colspan="9"
                        class="text-center text-muted py-4">

                        No doctor schedules found. Add a schedule to get started.

                    </td>

                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<?php require_once "footer.php"; ?>
