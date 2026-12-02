
<?php
require_once "../includes/auth.php";
requireRole('admin');
require_once "../config/db.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$prescriptionId = (int)($_GET['id'] ?? 0);

if ($prescriptionId <= 0) {
    die("Invalid prescription ID.");
}

$stmt = $conn->prepare("
    SELECT
        pr.*,
        pu.name AS patient_name,
        du.name AS doctor_name
    FROM prescriptions pr
    INNER JOIN patients p ON pr.patient_id = p.id
    INNER JOIN users pu ON p.user_id = pu.id
    INNER JOIN doctors d ON pr.doctor_id = d.id
    INNER JOIN users du ON d.user_id = du.id
    WHERE pr.id = ?
");

$stmt->bind_param("i", $prescriptionId);
$stmt->execute();
$prescription = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$prescription) {
    die("Prescription not found.");
}

$itemStmt = $conn->prepare("
    SELECT *
    FROM prescription_items
    WHERE prescription_id = ?
    ORDER BY id ASC
");

$itemStmt->bind_param("i", $prescriptionId);
$itemStmt->execute();
$items = $itemStmt->get_result();

require_once "header.php";
?>

<div class="container mt-4 mb-5">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Prescription Details</h2>

        <button onclick="window.print()" class="btn btn-primary">
            Print Prescription
        </button>
    </div>

    <div class="card">
        <div class="card-body p-4">

            <h3 class="text-center mb-4">CarePlus Hospital</h3>
            <h5 class="text-center mb-4">Medical Prescription</h5>

            <hr>

            <div class="row mb-3">

                <div class="col-md-6 mb-2">
                    <strong>Prescription ID:</strong>
                    <?= (int)$prescription['id'] ?>
                </div>

                <div class="col-md-6 mb-2">
                    <strong>Date:</strong>
                    <?= e($prescription['prescription_date']) ?>
                </div>

                <div class="col-md-6 mb-2">
                    <strong>Patient:</strong>
                    <?= e($prescription['patient_name']) ?>
                </div>

                <div class="col-md-6 mb-2">
                    <strong>Doctor:</strong>
                    <?= e($prescription['doctor_name']) ?>
                </div>

            </div>

            <hr>

            <h5 class="mb-3">Medicine Details</h5>

            <div class="table-responsive">
                <table class="table table-bordered">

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

                        <?php if ($items->num_rows > 0): ?>

                            <?php while ($item = $items->fetch_assoc()): ?>

                                <tr>
                                    <td><?= e($item['medicine_name']) ?></td>
                                    <td><?= e($item['dosage'] ?: '-') ?></td>
                                    <td><?= e($item['frequency'] ?: '-') ?></td>
                                    <td><?= e($item['duration'] ?: '-') ?></td>
                                    <td><?= (int)$item['quantity'] ?></td>
                                    <td><?= e($item['instructions'] ?: '-') ?></td>
                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="6" class="text-center">
                                    No medicine details found.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>
            </div>

            <hr>

            <h5>General Instructions</h5>

            <p>
                <?= nl2br(e($prescription['instructions'] ?: 'No additional instructions.')) ?>
            </p>

            <div class="text-end mt-5">
                <strong>Authorized Doctor</strong>
                <br>
                <?= e($prescription['doctor_name']) ?>
            </div>

        </div>
    </div>

    <div class="mt-3 no-print">
        <a href="prescriptions.php" class="btn btn-secondary">
            Back to Prescriptions
        </a>
    </div>

</div>

<style>
@media print {
    .no-print,
    button,
    nav,
    .sidebar {
        display: none !important;
    }

    body {
        background: white !important;
    }

    .card {
        border: none !important;
        box-shadow: none !important;
    }
}
</style>

<?php
$itemStmt->close();
require_once "footer.php";
?>
