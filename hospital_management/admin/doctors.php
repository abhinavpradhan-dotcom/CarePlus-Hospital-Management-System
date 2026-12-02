
<?php

require_once "../includes/auth.php";
requireRole('admin');

$message = "";
$message_type = "success";


// PROCESS FORM SUBMISSIONS

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {

        $message = "Invalid request. Please refresh the page.";
        $message_type = "danger";

    } else {

        $action = $_POST['action'] ?? '';

        try {

            // ADD NEW DOCTOR

            if ($action === 'add' || $action === 'update') {

                $name = trim($_POST['name'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                $department_id = (int)($_POST['department_id'] ?? 0);
                $qualification = trim($_POST['qualification'] ?? '');
                $specialization = trim($_POST['specialization'] ?? '');
                $experience = filter_var(
                    $_POST['experience'] ?? '',
                    FILTER_VALIDATE_INT
                );
                $consultation_fee = $_POST['consultation_fee'] ?? '';
                $license_number = trim($_POST['license_number'] ?? '');
                $bio = trim($_POST['bio'] ?? '');

                if (
                    $name === '' ||
                    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                    $department_id <= 0 ||
                    $qualification === '' ||
                    $specialization === '' ||
                    $experience === false ||
                    $experience < 0 ||
                    !is_numeric($consultation_fee) ||
                    (float)$consultation_fee < 0 ||
                    $license_number === ''
                ) {
                    throw new Exception(
                        "Please enter valid information in all required fields."
                    );
                }

                if (strlen($name) > 100 ||
                    strlen($email) > 150 ||
                    strlen($phone) > 20 ||
                    strlen($license_number) > 100) {
                    throw new Exception("One or more fields exceed the allowed length.");
                }

                if (strlen($bio) > 2000) {
                    throw new Exception("Doctor bio must not exceed 2000 characters.");
                }

                // Check department

                $dept_check = $conn->prepare(
                    "SELECT id FROM departments WHERE id = ?"
                );

                $dept_check->bind_param("i", $department_id);
                $dept_check->execute();

                if ($dept_check->get_result()->num_rows === 0) {
                    throw new Exception("Selected department does not exist.");
                }


                // ADD DOCTOR

                if ($action === 'add') {

                    $password = $_POST['password'] ?? '';

                    if (strlen($password) < 8) {
                        throw new Exception(
                            "Password must contain at least 8 characters."
                        );
                    }

                    $hashed_password = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $conn->begin_transaction();

                    // Check duplicate email

                    $check = $conn->prepare(
                        "SELECT id FROM users WHERE email = ?"
                    );

                    $check->bind_param("s", $email);
                    $check->execute();

                    if ($check->get_result()->num_rows > 0) {
                        throw new Exception("Email address already exists.");
                    }

                    // Check duplicate license

                    $check = $conn->prepare(
                        "SELECT id FROM doctors WHERE license_number = ?"
                    );

                    $check->bind_param("s", $license_number);
                    $check->execute();

                    if ($check->get_result()->num_rows > 0) {
                        throw new Exception("License number already exists.");
                    }

                    // Create user account

                    $stmt = $conn->prepare(
                        "INSERT INTO users
                        (name, email, phone, password, role, status)
                        VALUES (?, ?, ?, ?, 'doctor', 'active')"
                    );

                    $stmt->bind_param(
                        "ssss",
                        $name,
                        $email,
                        $phone,
                        $hashed_password
                    );

                    $stmt->execute();

                    $user_id = $conn->insert_id;

                    // Create doctor profile

                    $stmt = $conn->prepare(
                        "INSERT INTO doctors
                        (
                            user_id,
                            department_id,
                            qualification,
                            specialization,
                            experience,
                            consultation_fee,
                            license_number,
                            bio
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                    );

                    $fee = (float)$consultation_fee;

                    $stmt->bind_param(
                        "iissidss",
                        $user_id,
                        $department_id,
                        $qualification,
                        $specialization,
                        $experience,
                        $fee,
                        $license_number,
                        $bio
                    );

                    $stmt->execute();

                    $conn->commit();

                    $message = "Doctor account created successfully!";

                }


                // UPDATE DOCTOR

                elseif ($action === 'update') {

                    $doctor_id = (int)($_POST['doctor_id'] ?? 0);

                    if ($doctor_id <= 0) {
                        throw new Exception("Invalid doctor ID.");
                    }

                    $conn->begin_transaction();

                    // Find linked user

                    $stmt = $conn->prepare(
                        "SELECT user_id FROM doctors WHERE id = ?"
                    );

                    $stmt->bind_param("i", $doctor_id);
                    $stmt->execute();

                    $doctor = $stmt->get_result()->fetch_assoc();

                    if (!$doctor) {
                        throw new Exception("Doctor not found.");
                    }

                    $user_id = (int)$doctor['user_id'];

                    // Check duplicate email

                    $check = $conn->prepare(
                        "SELECT id FROM users
                         WHERE email = ? AND id != ?"
                    );

                    $check->bind_param("si", $email, $user_id);
                    $check->execute();

                    if ($check->get_result()->num_rows > 0) {
                        throw new Exception("Email already belongs to another user.");
                    }

                    // Check duplicate license

                    $check = $conn->prepare(
                        "SELECT id FROM doctors
                         WHERE license_number = ? AND id != ?"
                    );

                    $check->bind_param(
                        "si",
                        $license_number,
                        $doctor_id
                    );

                    $check->execute();

                    if ($check->get_result()->num_rows > 0) {
                        throw new Exception("License number already exists.");
                    }

                    // Update user information

                    $stmt = $conn->prepare(
                        "UPDATE users
                         SET name = ?, email = ?, phone = ?
                         WHERE id = ? AND role = 'doctor'"
                    );

                    $stmt->bind_param(
                        "sssi",
                        $name,
                        $email,
                        $phone,
                        $user_id
                    );

                    $stmt->execute();

                    // Update doctor information

                    $stmt = $conn->prepare(
                        "UPDATE doctors
                         SET department_id = ?,
                             qualification = ?,
                             specialization = ?,
                             experience = ?,
                             consultation_fee = ?,
                             license_number = ?,
                             bio = ?
                         WHERE id = ?"
                    );

                    $fee = (float)$consultation_fee;

                    $stmt->bind_param(
                        "issidssi",
                        $department_id,
                        $qualification,
                        $specialization,
                        $experience,
                        $fee,
                        $license_number,
                        $bio,
                        $doctor_id
                    );

                    $stmt->execute();

                    $conn->commit();

                    $message = "Doctor information updated successfully!";

                }

            }


            // ACTIVATE / DEACTIVATE DOCTOR

            elseif ($action === 'toggle_status') {

                $doctor_id = (int)($_POST['doctor_id'] ?? 0);

                $stmt = $conn->prepare(
                    "SELECT u.id, u.status
                     FROM doctors d
                     INNER JOIN users u ON d.user_id = u.id
                     WHERE d.id = ? AND u.role = 'doctor'"
                );

                $stmt->bind_param("i", $doctor_id);
                $stmt->execute();

                $doctor = $stmt->get_result()->fetch_assoc();

                if (!$doctor) {
                    throw new Exception("Doctor not found.");
                }

                $new_status = (
                    $doctor['status'] === 'active'
                ) ? 'inactive' : 'active';

                $stmt = $conn->prepare(
                    "UPDATE users SET status = ? WHERE id = ?"
                );

                $stmt->bind_param(
                    "si",
                    $new_status,
                    $doctor['id']
                );

                $stmt->execute();

                $message = "Doctor account status changed to " .
                           $new_status . ".";

            }

        } catch (Throwable $e) {

            if ($conn->errno || $conn->in_transaction) {
                $conn->rollback();
            }

            error_log($e->getMessage());

            $message = $e instanceof mysqli_sql_exception
                ? "Database operation failed. Check for duplicate email, license number or database constraints."
                : $e->getMessage();

            $message_type = "danger";

        }

    }

}


// FETCH DEPARTMENTS

$departments = $conn->query(
    "SELECT id, department_name
     FROM departments
     ORDER BY department_name"
);


// FETCH DOCTOR FOR EDITING

$edit_doctor = null;

if (isset($_GET['edit'])) {

    $edit_id = (int)$_GET['edit'];

    $stmt = $conn->prepare(
        "SELECT d.*, u.name, u.email, u.phone
         FROM doctors d
         INNER JOIN users u ON d.user_id = u.id
         WHERE d.id = ? AND u.role = 'doctor'"
    );

    $stmt->bind_param("i", $edit_id);
    $stmt->execute();

    $edit_doctor = $stmt->get_result()->fetch_assoc();

}


// SEARCH DOCTORS

$search = trim($_GET['search'] ?? '');

$sql = "
    SELECT
        d.id,
        d.qualification,
        d.specialization,
        d.experience,
        d.consultation_fee,
        d.license_number,
        u.name,
        u.email,
        u.phone,
        u.status,
        dep.department_name

    FROM doctors d

    INNER JOIN users u
        ON d.user_id = u.id

    LEFT JOIN departments dep
        ON d.department_id = dep.id

    WHERE u.role = 'doctor'
";

if ($search !== '') {

    $sql .= "
        AND (
            u.name LIKE ?
            OR d.specialization LIKE ?
            OR dep.department_name LIKE ?
        )
    ";

    $sql .= " ORDER BY d.id DESC";

    $stmt = $conn->prepare($sql);

    $term = "%".$search."%";

    $stmt->bind_param("sss", $term, $term, $term);
    $stmt->execute();

    $doctors = $stmt->get_result();

} else {

    $sql .= " ORDER BY d.id DESC";

    $doctors = $conn->query($sql);

}


require_once "header.php";

?>

<!-- PAGE HEADER -->

<div class="mb-4">

    <h2 class="page-title">Doctor Management</h2>

    <p class="page-subtitle">
        Add, update and manage hospital doctors.
    </p>

</div>


<?php if ($message): ?>

    <div class="alert alert-<?= $message_type ?>">

        <?= htmlspecialchars($message) ?>

    </div>

<?php endif; ?>


<!-- ADD / EDIT DOCTOR FORM -->

<div class="form-container mb-4">

    <h5 class="panel-title">

        <?= $edit_doctor ? 'Edit Doctor Details' : 'Add New Doctor' ?>

    </h5>


    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= htmlspecialchars(csrfToken()) ?>">

        <input type="hidden"
               name="action"
               value="<?= $edit_doctor ? 'update' : 'add' ?>">

        <?php if ($edit_doctor): ?>

            <input type="hidden"
                   name="doctor_id"
                   value="<?= (int)$edit_doctor['id'] ?>">

        <?php endif; ?>


        <h6 class="text-secondary mb-3">
            Personal Information
        </h6>

        <div class="row">

            <div class="col-md-4 mb-3">

                <label class="form-label">Doctor Name *</label>

                <input type="text"
                       name="name"
                       class="form-control"
                       maxlength="100"
                       value="<?= htmlspecialchars($edit_doctor['name'] ?? '') ?>"
                       required>

            </div>


            <div class="col-md-4 mb-3">

                <label class="form-label">Email Address *</label>

                <input type="email"
                       name="email"
                       class="form-control"
                       maxlength="150"
                       value="<?= htmlspecialchars($edit_doctor['email'] ?? '') ?>"
                       required>

            </div>


            <div class="col-md-4 mb-3">

                <label class="form-label">Phone Number</label>

                <input type="tel"
                       name="phone"
                       class="form-control"
                       maxlength="20"
                       value="<?= htmlspecialchars($edit_doctor['phone'] ?? '') ?>">

            </div>


            <?php if (!$edit_doctor): ?>

                <div class="col-md-4 mb-3">

                    <label class="form-label">Login Password *</label>

                    <input type="password"
                           name="password"
                           class="form-control"
                           minlength="8"
                           autocomplete="new-password"
                           required>

                </div>

            <?php endif; ?>

        </div>


        <hr>

        <h6 class="text-secondary mb-3">
            Professional Information
        </h6>


        <div class="row">

            <div class="col-md-4 mb-3">

                <label class="form-label">Department *</label>

                <select name="department_id"
                        class="form-select"
                        required>

                    <option value="">Select Department</option>

                    <?php while ($dep = $departments->fetch_assoc()): ?>

                        <option value="<?= (int)$dep['id'] ?>"
                            <?= (
                                (int)($edit_doctor['department_id'] ?? 0)
                                === (int)$dep['id']
                            ) ? 'selected' : '' ?>>

                            <?= htmlspecialchars($dep['department_name']) ?>

                        </option>

                    <?php endwhile; ?>

                </select>

            </div>


            <div class="col-md-4 mb-3">

                <label class="form-label">Qualification *</label>

                <input type="text"
                       name="qualification"
                       class="form-control"
                       placeholder="Example: MBBS, MD"
                       value="<?= htmlspecialchars($edit_doctor['qualification'] ?? '') ?>"
                       required>

            </div>


            <div class="col-md-4 mb-3">

                <label class="form-label">Specialization *</label>

                <input type="text"
                       name="specialization"
                       class="form-control"
                       placeholder="Example: Cardiologist"
                       value="<?= htmlspecialchars($edit_doctor['specialization'] ?? '') ?>"
                       required>

            </div>


            <div class="col-md-4 mb-3">

                <label class="form-label">Experience (Years) *</label>

                <input type="number"
                       name="experience"
                       class="form-control"
                       min="0"
                       max="70"
                       value="<?= htmlspecialchars((string)($edit_doctor['experience'] ?? '')) ?>"
                       required>

            </div>


            <div class="col-md-4 mb-3">

                <label class="form-label">Consultation Fee (₹) *</label>

                <input type="number"
                       name="consultation_fee"
                       class="form-control"
                       min="0"
                       step="0.01"
                       value="<?= htmlspecialchars((string)($edit_doctor['consultation_fee'] ?? '')) ?>"
                       required>

            </div>


            <div class="col-md-4 mb-3">

                <label class="form-label">License Number *</label>

                <input type="text"
                       name="license_number"
                       class="form-control"
                       maxlength="100"
                       value="<?= htmlspecialchars($edit_doctor['license_number'] ?? '') ?>"
                       required>

            </div>


            <div class="col-md-12 mb-3">

                <label class="form-label">Doctor Bio</label>

                <textarea name="bio"
                          class="form-control"
                          rows="3"
                          maxlength="2000"
                          placeholder="Write a short professional introduction"><?= htmlspecialchars($edit_doctor['bio'] ?? '') ?></textarea>

            </div>

        </div>


        <button type="submit" class="btn btn-admin">

            <i class="fa-solid fa-save"></i>

            <?= $edit_doctor ? 'Update Doctor' : 'Add Doctor' ?>

        </button>


        <?php if ($edit_doctor): ?>

            <a href="doctors.php" class="btn btn-secondary">

                Cancel

            </a>

        <?php endif; ?>

    </form>

</div>


<!-- DOCTOR LIST -->

<div class="table-container">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">

        <h5 class="panel-title mb-0">
            All Doctors
        </h5>


        <form method="GET" class="d-flex gap-2">

            <input type="text"
                   name="search"
                   class="form-control"
                   placeholder="Search doctor..."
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
                    <th>Doctor Name</th>
                    <th>Department</th>
                    <th>Specialization</th>
                    <th>Experience</th>
                    <th>Fee</th>
                    <th>Status</th>
                    <th>Actions</th>

                </tr>

            </thead>


            <tbody>

            <?php if ($doctors && $doctors->num_rows > 0): ?>

                <?php while ($doctor = $doctors->fetch_assoc()): ?>

                    <tr>

                        <td><?= (int)$doctor['id'] ?></td>

                        <td>

                            <strong>
                                <?= htmlspecialchars($doctor['name']) ?>
                            </strong>

                            <br>

                            <small class="text-muted">
                                <?= htmlspecialchars($doctor['email']) ?>
                            </small>

                        </td>


                        <td>
                            <?= htmlspecialchars($doctor['department_name'] ?? 'Not assigned') ?>
                        </td>


                        <td>
                            <?= htmlspecialchars($doctor['specialization']) ?>
                        </td>


                        <td>
                            <?= (int)$doctor['experience'] ?> Years
                        </td>


                        <td>
                            ₹<?= number_format((float)$doctor['consultation_fee'], 2) ?>
                        </td>


                        <td>

                            <span class="badge <?= $doctor['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?>">

                                <?= htmlspecialchars(ucfirst($doctor['status'])) ?>

                            </span>

                        </td>


                        <td>

                            <a href="doctors.php?edit=<?= (int)$doctor['id'] ?>"
                               class="btn btn-sm btn-warning">

                                <i class="fa-solid fa-pen"></i>

                            </a>


                            <form method="POST"
                                  class="d-inline"
                                  onsubmit="return confirm('Change this doctor account status?');">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= htmlspecialchars(csrfToken()) ?>">

                                <input type="hidden"
                                       name="action"
                                       value="toggle_status">

                                <input type="hidden"
                                       name="doctor_id"
                                       value="<?= (int)$doctor['id'] ?>">

                                <button type="submit"
                                        class="btn btn-sm <?= $doctor['status'] === 'active' ? 'btn-danger' : 'btn-success' ?>">

                                    <i class="fa-solid <?= $doctor['status'] === 'active' ? 'fa-user-slash' : 'fa-user-check' ?>"></i>

                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>

                    <td colspan="8"
                        class="text-center text-muted">

                        No doctors found.

                    </td>

                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<?php require_once "footer.php"; ?>
