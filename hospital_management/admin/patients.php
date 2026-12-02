
<?php

require_once "../includes/auth.php";
requireRole('admin');

$message = "";
$message_type = "success";


// ==========================================
// UPDATE PATIENT INFORMATION
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {

        $message = "Invalid request. Please refresh the page.";
        $message_type = "danger";

    } else {

        $action = $_POST['action'] ?? '';

        try {

            // EDIT PATIENT

            if ($action === 'update') {

                $patient_id = (int)($_POST['patient_id'] ?? 0);

                $name = trim($_POST['name'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $phone = trim($_POST['phone'] ?? '');

                $dob = $_POST['date_of_birth'] ?? '';
                $gender = trim($_POST['gender'] ?? '');
                $blood_group = trim($_POST['blood_group'] ?? '');
                $address = trim($_POST['address'] ?? '');
                $emergency_contact = trim(
                    $_POST['emergency_contact'] ?? ''
                );

                if (
                    $patient_id <= 0 ||
                    $name === '' ||
                    !filter_var($email, FILTER_VALIDATE_EMAIL)
                ) {
                    throw new Exception(
                        "Please enter valid patient information."
                    );
                }

                if (
                    strlen($name) > 100 ||
                    strlen($email) > 150 ||
                    strlen($phone) > 20 ||
                    strlen($emergency_contact) > 20
                ) {
                    throw new Exception("One or more fields are too long.");
                }

                // Validate date

                $date = DateTime::createFromFormat('Y-m-d', $dob);

                if (
                    !$date ||
                    $date->format('Y-m-d') !== $dob ||
                    $dob > date('Y-m-d')
                ) {
                    throw new Exception("Please enter a valid date of birth.");
                }

                $allowed_genders = [
                    'Male',
                    'Female',
                    'Other'
                ];

                $allowed_blood_groups = [
                    'A+', 'A-', 'B+', 'B-',
                    'AB+', 'AB-', 'O+', 'O-'
                ];

                if (!in_array($gender, $allowed_genders, true)) {
                    throw new Exception("Please select a valid gender.");
                }

                if (
                    $blood_group !== '' &&
                    !in_array($blood_group, $allowed_blood_groups, true)
                ) {
                    throw new Exception("Please select a valid blood group.");
                }

                $conn->begin_transaction();

                // Find patient

                $stmt = $conn->prepare(
                    "SELECT user_id FROM patients WHERE id = ?"
                );

                $stmt->bind_param("i", $patient_id);
                $stmt->execute();

                $patient = $stmt->get_result()->fetch_assoc();

                if (!$patient) {
                    throw new Exception("Patient not found.");
                }

                $user_id = (int)$patient['user_id'];

                // Check duplicate email

                $stmt = $conn->prepare(
                    "SELECT id FROM users
                     WHERE email = ? AND id != ?"
                );

                $stmt->bind_param("si", $email, $user_id);
                $stmt->execute();

                if ($stmt->get_result()->num_rows > 0) {
                    throw new Exception("Email address already exists.");
                }

                // Update user details

                $stmt = $conn->prepare(
                    "UPDATE users
                     SET name = ?, email = ?, phone = ?
                     WHERE id = ? AND role = 'patient'"
                );

                $stmt->bind_param(
                    "sssi",
                    $name,
                    $email,
                    $phone,
                    $user_id
                );

                $stmt->execute();

                // Update patient details

                $stmt = $conn->prepare(
                    "UPDATE patients
                     SET date_of_birth = ?,
                         gender = ?,
                         blood_group = ?,
                         address = ?,
                         emergency_contact = ?
                     WHERE id = ?"
                );

                $stmt->bind_param(
                    "sssssi",
                    $dob,
                    $gender,
                    $blood_group,
                    $address,
                    $emergency_contact,
                    $patient_id
                );

                $stmt->execute();

                $conn->commit();

                $message = "Patient information updated successfully!";

            }


            // ACTIVATE / DEACTIVATE PATIENT

            elseif ($action === 'toggle_status') {

                $patient_id = (int)($_POST['patient_id'] ?? 0);

                $stmt = $conn->prepare(
                    "SELECT u.id, u.status
                     FROM patients p
                     INNER JOIN users u ON p.user_id = u.id
                     WHERE p.id = ? AND u.role = 'patient'"
                );

                $stmt->bind_param("i", $patient_id);
                $stmt->execute();

                $patient = $stmt->get_result()->fetch_assoc();

                if (!$patient) {
                    throw new Exception("Patient not found.");
                }

                $new_status = (
                    $patient['status'] === 'active'
                ) ? 'inactive' : 'active';

                $stmt = $conn->prepare(
                    "UPDATE users SET status = ? WHERE id = ?"
                );

                $stmt->bind_param(
                    "si",
                    $new_status,
                    $patient['id']
                );

                $stmt->execute();

                $message = "Patient account changed to " .
                           $new_status . ".";

            }

        } catch (Throwable $e) {

            if ($conn->in_transaction) {
                $conn->rollback();
            }

            error_log($e->getMessage());

            $message = $e instanceof mysqli_sql_exception
                ? "Database operation failed. Check the database constraints."
                : $e->getMessage();

            $message_type = "danger";

        }

    }

}


// ==========================================
// FETCH PATIENT PROFILE FOR EDITING
// ==========================================

$edit_patient = null;

if (isset($_GET['edit'])) {

    $edit_id = (int)$_GET['edit'];

    $stmt = $conn->prepare(
        "SELECT
            p.*,
            u.name,
            u.email,
            u.phone,
            u.status

         FROM patients p

         INNER JOIN users u
            ON p.user_id = u.id

         WHERE p.id = ?
           AND u.role = 'patient'"
    );

    $stmt->bind_param("i", $edit_id);
    $stmt->execute();

    $edit_patient = $stmt->get_result()->fetch_assoc();

}


// ==========================================
// VIEW COMPLETE PATIENT PROFILE
// ==========================================

$view_patient = null;
$patient_appointments = null;
$medical_records = null;

if (isset($_GET['view'])) {

    $view_id = (int)$_GET['view'];

    $stmt = $conn->prepare(
        "SELECT
            p.*,
            u.name,
            u.email,
            u.phone,
            u.status

         FROM patients p

         INNER JOIN users u
            ON p.user_id = u.id

         WHERE p.id = ?
           AND u.role = 'patient'"
    );

    $stmt->bind_param("i", $view_id);
    $stmt->execute();

    $view_patient = $stmt->get_result()->fetch_assoc();

    if ($view_patient) {

        // Appointment history

        $stmt = $conn->prepare(
            "SELECT
                a.appointment_date,
                a.appointment_time,
                a.status,
                du.name AS doctor_name,
                dep.department_name

             FROM appointments a

             INNER JOIN doctors d
                ON a.doctor_id = d.id

             INNER JOIN users du
                ON d.user_id = du.id

             LEFT JOIN departments dep
                ON d.department_id = dep.id

             WHERE a.patient_id = ?

             ORDER BY a.appointment_date DESC"
        );

        $stmt->bind_param("i", $view_id);
        $stmt->execute();

        $patient_appointments = $stmt->get_result();


        // Medical history

        $stmt = $conn->prepare(
            "SELECT
                mr.diagnosis,
                mr.symptoms,
                mr.treatment,
                mr.notes,
                mr.record_date,
                du.name AS doctor_name

             FROM medical_records mr

             INNER JOIN doctors d
                ON mr.doctor_id = d.id

             INNER JOIN users du
                ON d.user_id = du.id

             WHERE mr.patient_id = ?

             ORDER BY mr.record_date DESC"
        );

        $stmt->bind_param("i", $view_id);
        $stmt->execute();

        $medical_records = $stmt->get_result();

    }

}


// ==========================================
// SEARCH AND FETCH ALL PATIENTS
// ==========================================

$search = trim($_GET['search'] ?? '');

$sql = "
    SELECT
        p.id,
        p.date_of_birth,
        p.gender,
        p.blood_group,
        p.address,
        u.name,
        u.email,
        u.phone,
        u.status

    FROM patients p

    INNER JOIN users u
        ON p.user_id = u.id

    WHERE u.role = 'patient'
";

if ($search !== '') {

    $sql .= "
        AND (
            u.name LIKE ?
            OR u.email LIKE ?
            OR u.phone LIKE ?
        )
    ";

    $sql .= " ORDER BY p.id DESC";

    $stmt = $conn->prepare($sql);

    $term = "%".$search."%";

    $stmt->bind_param(
        "sss",
        $term,
        $term,
        $term
    );

    $stmt->execute();

    $patients = $stmt->get_result();

} else {

    $sql .= " ORDER BY p.id DESC";

    $patients = $conn->query($sql);

}


require_once "header.php";

?>

<!-- PAGE HEADER -->

<div class="mb-4">

    <h2 class="page-title">Patient Management</h2>

    <p class="page-subtitle">
        View, search and manage registered hospital patients.
    </p>

</div>


<?php if ($message): ?>

    <div class="alert alert-<?= $message_type ?>">

        <?= htmlspecialchars($message) ?>

    </div>

<?php endif; ?>


<?php if ($edit_patient): ?>

<!-- =====================================
     EDIT PATIENT FORM
====================================== -->

<div class="form-container mb-4">

    <h5 class="panel-title">Edit Patient Information</h5>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= htmlspecialchars(csrfToken()) ?>">

        <input type="hidden"
               name="action"
               value="update">

        <input type="hidden"
               name="patient_id"
               value="<?= (int)$edit_patient['id'] ?>">

        <div class="row">

            <div class="col-md-4 mb-3">

                <label class="form-label">Patient Name *</label>

                <input type="text"
                       name="name"
                       class="form-control"
                       maxlength="100"
                       value="<?= htmlspecialchars($edit_patient['name']) ?>"
                       required>

            </div>


            <div class="col-md-4 mb-3">

                <label class="form-label">Email *</label>

                <input type="email"
                       name="email"
                       class="form-control"
                       maxlength="150"
                       value="<?= htmlspecialchars($edit_patient['email']) ?>"
                       required>

            </div>


            <div class="col-md-4 mb-3">

                <label class="form-label">Phone</label>

                <input type="tel"
                       name="phone"
                       class="form-control"
                       maxlength="20"
                       value="<?= htmlspecialchars($edit_patient['phone'] ?? '') ?>">

            </div>


            <div class="col-md-4 mb-3">

                <label class="form-label">Date of Birth *</label>

                <input type="date"
                       name="date_of_birth"
                       class="form-control"
                       max="<?= date('Y-m-d') ?>"
                       value="<?= htmlspecialchars($edit_patient['date_of_birth'] ?? '') ?>"
                       required>

            </div>


            <div class="col-md-4 mb-3">

                <label class="form-label">Gender *</label>

                <select name="gender" class="form-select" required>

                    <option value="">Select Gender</option>

                    <?php foreach (['Male','Female','Other'] as $g): ?>

                        <option value="<?= $g ?>"
                            <?= ($edit_patient['gender'] === $g) ? 'selected' : '' ?>>

                            <?= $g ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <div class="col-md-4 mb-3">

                <label class="form-label">Blood Group</label>

                <select name="blood_group" class="form-select">

                    <option value="">Select Blood Group</option>

                    <?php foreach (
                        ['A+','A-','B+','B-','AB+','AB-','O+','O-']
                        as $blood
                    ): ?>

                        <option value="<?= $blood ?>"
                            <?= ($edit_patient['blood_group'] === $blood) ? 'selected' : '' ?>>

                            <?= $blood ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <div class="col-md-6 mb-3">

                <label class="form-label">Emergency Contact</label>

                <input type="text"
                       name="emergency_contact"
                       class="form-control"
                       maxlength="20"
                       value="<?= htmlspecialchars($edit_patient['emergency_contact'] ?? '') ?>">

            </div>


            <div class="col-md-12 mb-3">

                <label class="form-label">Address</label>

                <textarea name="address"
                          class="form-control"
                          rows="3"><?= htmlspecialchars($edit_patient['address'] ?? '') ?></textarea>

            </div>

        </div>


        <button type="submit" class="btn btn-admin">

            <i class="fa-solid fa-save"></i>
            Update Patient

        </button>


        <a href="patients.php" class="btn btn-secondary">

            Cancel

        </a>

    </form>

</div>


<?php elseif ($view_patient): ?>

<!-- =====================================
     PATIENT PROFILE
====================================== -->

<div class="form-container mb-4">

    <div class="d-flex justify-content-between align-items-center mb-4">

        <h5 class="panel-title mb-0">Patient Profile</h5>

        <div>

            <a href="patients.php?edit=<?= (int)$view_patient['id'] ?>"
               class="btn btn-warning btn-sm">

                <i class="fa-solid fa-pen"></i>
                Edit Profile

            </a>

            <a href="patients.php"
               class="btn btn-secondary btn-sm">

                Back

            </a>

        </div>

    </div>


    <div class="row g-4">

        <div class="col-md-6">

            <p><strong>Patient ID:</strong>
                <?= (int)$view_patient['id'] ?></p>

            <p><strong>Name:</strong>
                <?= htmlspecialchars($view_patient['name']) ?></p>

            <p><strong>Email:</strong>
                <?= htmlspecialchars($view_patient['email']) ?></p>

            <p><strong>Phone:</strong>
                <?= htmlspecialchars($view_patient['phone'] ?? '') ?></p>

            <p><strong>Date of Birth:</strong>
                <?= htmlspecialchars($view_patient['date_of_birth'] ?? '') ?></p>

        </div>


        <div class="col-md-6">

            <p><strong>Gender:</strong>
                <?= htmlspecialchars($view_patient['gender'] ?? '') ?></p>

            <p><strong>Blood Group:</strong>
                <?= htmlspecialchars($view_patient['blood_group'] ?? 'Not provided') ?></p>

            <p><strong>Emergency Contact:</strong>
                <?= htmlspecialchars($view_patient['emergency_contact'] ?? '') ?></p>

            <p><strong>Account Status:</strong>

                <span class="badge <?= $view_patient['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?>">

                    <?= htmlspecialchars(ucfirst($view_patient['status'])) ?>

                </span>

            </p>

        </div>


        <div class="col-12">

            <strong>Address:</strong>

            <p>
                <?= nl2br(htmlspecialchars($view_patient['address'] ?? 'Not provided')) ?>
            </p>

        </div>

    </div>

</div>


<!-- APPOINTMENT HISTORY -->

<div class="table-container mb-4">

    <h5 class="panel-title">Appointment History</h5>

    <div class="table-responsive">

        <table class="table table-hover">

            <thead>

                <tr>
                    <th>Date</th>
                    <th>Time</th>
                    <th>Doctor</th>
                    <th>Department</th>
                    <th>Status</th>
                </tr>

            </thead>

            <tbody>

            <?php if ($patient_appointments->num_rows > 0): ?>

                <?php while ($a = $patient_appointments->fetch_assoc()): ?>

                    <tr>

                        <td><?= htmlspecialchars($a['appointment_date']) ?></td>

                        <td><?= htmlspecialchars($a['appointment_time']) ?></td>

                        <td><?= htmlspecialchars($a['doctor_name']) ?></td>

                        <td><?= htmlspecialchars($a['department_name'] ?? '') ?></td>

                        <td><?= htmlspecialchars(ucfirst($a['status'])) ?></td>

                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="5" class="text-center">
                        No appointment history found.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<!-- MEDICAL HISTORY -->

<div class="table-container mb-4">

    <h5 class="panel-title">Medical History</h5>

    <div class="table-responsive">

        <table class="table table-hover">

            <thead>

                <tr>
                    <th>Date</th>
                    <th>Doctor</th>
                    <th>Diagnosis</th>
                    <th>Treatment</th>
                </tr>

            </thead>

            <tbody>

            <?php if ($medical_records->num_rows > 0): ?>

                <?php while ($record = $medical_records->fetch_assoc()): ?>

                    <tr>

                        <td><?= htmlspecialchars($record['record_date']) ?></td>

                        <td><?= htmlspecialchars($record['doctor_name']) ?></td>

                        <td><?= htmlspecialchars($record['diagnosis']) ?></td>

                        <td><?= htmlspecialchars($record['treatment']) ?></td>

                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="4" class="text-center">
                        No medical records found.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<?php else: ?>

<!-- =====================================
     ALL PATIENTS
====================================== -->

<div class="table-container">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">

        <h5 class="panel-title mb-0">
            All Registered Patients
        </h5>


        <form method="GET" class="d-flex gap-2">

            <input type="text"
                   name="search"
                   class="form-control"
                   placeholder="Search patient..."
                   value="<?= htmlspecialchars($search) ?>">

            <button class="btn btn-admin">

                <i class="fa-solid fa-search"></i>

            </button>

        </form>

    </div>


    <div class="table-responsive">

        <table class="table table-hover">

            <thead>

                <tr>

                    <th>ID</th>
                    <th>Patient Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Gender</th>
                    <th>Blood Group</th>
                    <th>Status</th>
                    <th>Actions</th>

                </tr>

            </thead>


            <tbody>

            <?php if ($patients && $patients->num_rows > 0): ?>

                <?php while ($patient = $patients->fetch_assoc()): ?>

                    <tr>

                        <td><?= (int)$patient['id'] ?></td>

                        <td>
                            <strong>
                                <?= htmlspecialchars($patient['name']) ?>
                            </strong>
                        </td>

                        <td><?= htmlspecialchars($patient['email']) ?></td>

                        <td><?= htmlspecialchars($patient['phone'] ?? '') ?></td>

                        <td><?= htmlspecialchars($patient['gender'] ?? '') ?></td>

                        <td><?= htmlspecialchars($patient['blood_group'] ?? '') ?></td>

                        <td>

                            <span class="badge <?= $patient['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?>">

                                <?= htmlspecialchars(ucfirst($patient['status'])) ?>

                            </span>

                        </td>


                        <td>

                            <a href="patients.php?view=<?= (int)$patient['id'] ?>"
                               class="btn btn-sm btn-info text-white"
                               title="View Profile">

                                <i class="fa-solid fa-eye"></i>

                            </a>


                            <a href="patients.php?edit=<?= (int)$patient['id'] ?>"
                               class="btn btn-sm btn-warning"
                               title="Edit Patient">

                                <i class="fa-solid fa-pen"></i>

                            </a>


                            <form method="POST"
                                  class="d-inline"
                                  onsubmit="return confirm('Change this patient account status?');">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= htmlspecialchars(csrfToken()) ?>">

                                <input type="hidden"
                                       name="action"
                                       value="toggle_status">

                                <input type="hidden"
                                       name="patient_id"
                                       value="<?= (int)$patient['id'] ?>">

                                <button type="submit"
                                        class="btn btn-sm <?= $patient['status'] === 'active' ? 'btn-danger' : 'btn-success' ?>"
                                        title="Change Account Status">

                                    <i class="fa-solid <?= $patient['status'] === 'active' ? 'fa-user-slash' : 'fa-user-check' ?>"></i>

                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>

                    <td colspan="8" class="text-center text-muted">

                        No patients found.

                    </td>

                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php endif; ?>


<?php require_once "footer.php"; ?>
