
<?php

require_once "../includes/auth.php";

requireRole('admin');

$message = "";
$message_type = "success";


// ADD / UPDATE / DELETE DEPARTMENT

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {

        $message = "Invalid request. Please refresh the page.";
        $message_type = "danger";

    } else {

        $action = $_POST['action'] ?? '';

        try {

            // ADD DEPARTMENT

            if ($action === 'add') {

                $name = trim($_POST['department_name'] ?? '');
                $description = trim($_POST['description'] ?? '');

                if ($name === '') {

                    throw new Exception("Department name is required.");

                }

                if (strlen($name) > 100) {

                    throw new Exception("Department name is too long.");

                }

                $check = $conn->prepare(
                    "SELECT id FROM departments
                     WHERE department_name = ?"
                );

                $check->bind_param("s", $name);
                $check->execute();

                if ($check->get_result()->num_rows > 0) {

                    throw new Exception("Department already exists.");

                }

                $stmt = $conn->prepare(
                    "INSERT INTO departments
                     (department_name, description)
                     VALUES (?, ?)"
                );

                $stmt->bind_param("ss", $name, $description);
                $stmt->execute();

                $message = "Department added successfully!";

            }


            // UPDATE DEPARTMENT

            elseif ($action === 'update') {

                $id = (int)($_POST['id'] ?? 0);
                $name = trim($_POST['department_name'] ?? '');
                $description = trim($_POST['description'] ?? '');

                if ($id <= 0 || $name === '') {

                    throw new Exception("Invalid department information.");

                }

                $check = $conn->prepare(
                    "SELECT id FROM departments
                     WHERE department_name = ? AND id != ?"
                );

                $check->bind_param("si", $name, $id);
                $check->execute();

                if ($check->get_result()->num_rows > 0) {

                    throw new Exception("Another department already uses this name.");

                }

                $stmt = $conn->prepare(
                    "UPDATE departments
                     SET department_name = ?, description = ?
                     WHERE id = ?"
                );

                $stmt->bind_param("ssi", $name, $description, $id);
                $stmt->execute();

                $message = "Department updated successfully!";

            }


            // DELETE DEPARTMENT

            elseif ($action === 'delete') {

                $id = (int)($_POST['id'] ?? 0);

                if ($id <= 0) {

                    throw new Exception("Invalid department ID.");

                }

                $stmt = $conn->prepare(
                    "DELETE FROM departments WHERE id = ?"
                );

                $stmt->bind_param("i", $id);
                $stmt->execute();

                $message = "Department deleted successfully!";

            }

        } catch (mysqli_sql_exception $e) {

            error_log($e->getMessage());

            $message = "Unable to complete this operation. This department may be linked to existing doctors.";
            $message_type = "danger";

        } catch (Exception $e) {

            $message = $e->getMessage();
            $message_type = "danger";

        }

    }

}


// FETCH DEPARTMENT FOR EDITING

$edit_department = null;

if (isset($_GET['edit'])) {

    $edit_id = (int)$_GET['edit'];

    $stmt = $conn->prepare(
        "SELECT * FROM departments WHERE id = ?"
    );

    $stmt->bind_param("i", $edit_id);
    $stmt->execute();

    $edit_department = $stmt->get_result()->fetch_assoc();

}


// SEARCH DEPARTMENTS

$search = trim($_GET['search'] ?? '');

if ($search !== '') {

    $stmt = $conn->prepare(
        "SELECT * FROM departments
         WHERE department_name LIKE ?
         ORDER BY id DESC"
    );

    $search_term = "%".$search."%";

    $stmt->bind_param("s", $search_term);
    $stmt->execute();

    $departments = $stmt->get_result();

} else {

    $departments = $conn->query(
        "SELECT * FROM departments ORDER BY id DESC"
    );

}


require_once "header.php";

?>

<div class="mb-4">

    <h2 class="page-title">Department Management</h2>

    <p class="page-subtitle">
        Add, update, search and manage hospital departments.
    </p>

</div>


<?php if ($message): ?>

    <div class="alert alert-<?= $message_type ?>">

        <?= htmlspecialchars($message) ?>

    </div>

<?php endif; ?>


<!-- ADD / EDIT FORM -->

<div class="form-container mb-4">

    <h5 class="panel-title">

        <?= $edit_department ? 'Edit Department' : 'Add New Department' ?>

    </h5>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= htmlspecialchars(csrfToken()) ?>">

        <input type="hidden"
               name="action"
               value="<?= $edit_department ? 'update' : 'add' ?>">

        <?php if ($edit_department): ?>

            <input type="hidden"
                   name="id"
                   value="<?= (int)$edit_department['id'] ?>">

        <?php endif; ?>

        <div class="row">

            <div class="col-md-5 mb-3">

                <label class="form-label">Department Name *</label>

                <input type="text"
                       name="department_name"
                       class="form-control"
                       maxlength="100"
                       placeholder="Enter department name"
                       value="<?= htmlspecialchars($edit_department['department_name'] ?? '') ?>"
                       required>

            </div>

            <div class="col-md-5 mb-3">

                <label class="form-label">Description</label>

                <input type="text"
                       name="description"
                       class="form-control"
                       placeholder="Enter department description"
                       value="<?= htmlspecialchars($edit_department['description'] ?? '') ?>">

            </div>

            <div class="col-md-2 mb-3 d-flex align-items-end">

                <button type="submit" class="btn btn-admin w-100">

                    <?= $edit_department ? 'Update' : 'Add Department' ?>

                </button>

            </div>

        </div>

        <?php if ($edit_department): ?>

            <a href="departments.php"
               class="btn btn-secondary btn-sm">

                Cancel Editing

            </a>

        <?php endif; ?>

    </form>

</div>


<!-- DEPARTMENT LIST -->

<div class="table-container">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">

        <h5 class="panel-title mb-0">
            All Departments
        </h5>

        <form method="GET" class="d-flex gap-2">

            <input type="text"
                   name="search"
                   class="form-control"
                   placeholder="Search department..."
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

                    <th>Department Name</th>

                    <th>Description</th>

                    <th>Action</th>

                </tr>

            </thead>

            <tbody>

            <?php if ($departments && $departments->num_rows > 0): ?>

                <?php while ($department = $departments->fetch_assoc()): ?>

                    <tr>

                        <td><?= (int)$department['id'] ?></td>

                        <td>
                            <strong>
                                <?= htmlspecialchars($department['department_name']) ?>
                            </strong>
                        </td>

                        <td>
                            <?= htmlspecialchars($department['description'] ?? '') ?>
                        </td>

                        <td>

                            <a href="departments.php?edit=<?= (int)$department['id'] ?>"
                               class="btn btn-sm btn-warning">

                                <i class="fa-solid fa-pen"></i>

                            </a>


                            <form method="POST"
                                  class="d-inline"
                                  onsubmit="return confirm('Are you sure you want to delete this department?');">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= htmlspecialchars(csrfToken()) ?>">

                                <input type="hidden"
                                       name="action"
                                       value="delete">

                                <input type="hidden"
                                       name="id"
                                       value="<?= (int)$department['id'] ?>">

                                <button type="submit"
                                        class="btn btn-sm btn-danger">

                                    <i class="fa-solid fa-trash"></i>

                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>

                    <td colspan="4" class="text-center text-muted">

                        No departments found.

                    </td>

                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<?php require_once "footer.php"; ?>
