
<?php
require_once "../includes/auth.php";
requireRole('admin');
require_once "../config/db.php";

$message = "";
$error = "";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Update a bill's payment status using successful payments only
function updateBillStatus($conn, $billId) {
    $stmt = $conn->prepare("
        SELECT
            b.total_amount,
            COALESCE(SUM(
                CASE WHEN p.payment_status = 'successful'
                THEN p.amount ELSE 0 END
            ), 0) AS paid_amount
        FROM bills b
        LEFT JOIN payments p ON b.id = p.bill_id
        WHERE b.id = ?
        GROUP BY b.id, b.total_amount
    ");

    $stmt->bind_param("i", $billId);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$result) {
        throw new Exception("Bill not found.");
    }

    $total = (float)$result['total_amount'];
    $paid = (float)$result['paid_amount'];

    if ($paid >= $total) {
        $status = 'paid';
    } elseif ($paid > 0) {
        $status = 'partially_paid';
    } else {
        $status = 'unpaid';
    }

    $update = $conn->prepare("
        UPDATE bills SET payment_status = ? WHERE id = ?
    ");
    $update->bind_param("si", $status, $billId);
    $update->execute();
    $update->close();
}

// Create bill or record payment
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = "Invalid request. Refresh the page and try again.";
    } else {

        $action = $_POST['action'] ?? '';

        // CREATE BILL
        if ($action === 'create_bill') {

            $patientId = (int)($_POST['patient_id'] ?? 0);
            $appointmentId = !empty($_POST['appointment_id'])
                ? (int)$_POST['appointment_id']
                : null;

            $billDate = $_POST['bill_date'] ?? '';
            $otherCharges = $_POST['other_charges'] ?? '';

            if (
                $patientId <= 0 ||
                !preg_match('/^\d{4}-\d{2}-\d{2}$/', $billDate) ||
                !strtotime($billDate) ||
                !is_numeric($otherCharges) ||
                (float)$otherCharges < 0
            ) {
                $error = "Please enter valid bill details.";
            }

            // Verify patient
            if (!$error) {
                $stmt = $conn->prepare("
                    SELECT id FROM patients WHERE id = ?
                ");
                $stmt->bind_param("i", $patientId);
                $stmt->execute();
                $patient = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$patient) {
                    $error = "Selected patient does not exist.";
                }
            }

            $consultationFee = 0.00;

            // Get consultation fee from selected completed appointment
            if (!$error && $appointmentId !== null) {

                $stmt = $conn->prepare("
                    SELECT a.patient_id, d.consultation_fee
                    FROM appointments a
                    INNER JOIN doctors d ON a.doctor_id = d.id
                    WHERE a.id = ? AND LOWER(a.status) = 'completed'
                ");

                $stmt->bind_param("i", $appointmentId);
                $stmt->execute();
                $appointment = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$appointment) {
                    $error = "Please select a valid completed appointment.";
                } elseif ((int)$appointment['patient_id'] !== $patientId) {
                    $error = "The appointment does not belong to the selected patient.";
                } else {
                    $consultationFee = (float)$appointment['consultation_fee'];
                }
            } elseif (!$error) {
                // Manual bill without an appointment
                $consultationInput = $_POST['consultation_fee'] ?? '';

                if (
                    !is_numeric($consultationInput) ||
                    (float)$consultationInput < 0
                ) {
                    $error = "Enter a valid consultation fee.";
                } else {
                    $consultationFee = (float)$consultationInput;
                }
            }

            if (!$error) {
                $otherCharges = (float)$otherCharges;
                $totalAmount = $consultationFee + $otherCharges;

                try {
                    $stmt = $conn->prepare("
                        INSERT INTO bills
                        (patient_id, appointment_id, bill_date,
                         consultation_fee, other_charges, total_amount,
                         payment_status)
                        VALUES (?, ?, ?, ?, ?, ?, 'unpaid')
                    ");

                    $stmt->bind_param(
                        "iisddd",
                        $patientId,
                        $appointmentId,
                        $billDate,
                        $consultationFee,
                        $otherCharges,
                        $totalAmount
                    );

                    $stmt->execute();
                    $newBillId = $conn->insert_id;
                    $stmt->close();

                    $message = "Bill created successfully! Bill ID: " . $newBillId;

                } catch (mysqli_sql_exception $exception) {
                    if ($exception->getCode() == 1062) {
                        $error = "A bill already exists for this appointment.";
                    } else {
                        $error = "Unable to create bill. Please check the details.";
                    }
                }
            }
        }

        // RECORD PAYMENT
        elseif ($action === 'record_payment') {

            $billId = (int)($_POST['bill_id'] ?? 0);
            $amountInput = $_POST['amount'] ?? '';
            $paymentMethod = $_POST['payment_method'] ?? '';
            $transactionId = trim($_POST['transaction_id'] ?? '');

            $allowedMethods = [
                'cash', 'card', 'upi', 'bank_transfer'
            ];

            if (
                $billId <= 0 ||
                !is_numeric($amountInput) ||
                (float)$amountInput <= 0 ||
                !in_array($paymentMethod, $allowedMethods, true)
            ) {
                $error = "Please enter valid payment details.";
            } elseif (strlen($transactionId) > 100) {
                $error = "Transaction ID cannot exceed 100 characters.";
            }

            if (!$error) {
                try {
                    $conn->begin_transaction();

                    // Lock bill while calculating its outstanding balance
                    $stmt = $conn->prepare("
                        SELECT total_amount
                        FROM bills
                        WHERE id = ?
                        FOR UPDATE
                    ");

                    $stmt->bind_param("i", $billId);
                    $stmt->execute();
                    $bill = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if (!$bill) {
                        throw new Exception("Bill not found.");
                    }

                    $stmt = $conn->prepare("
                        SELECT COALESCE(SUM(amount), 0) AS paid_amount
                        FROM payments
                        WHERE bill_id = ? AND payment_status = 'successful'
                    ");

                    $stmt->bind_param("i", $billId);
                    $stmt->execute();
                    $paidResult = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    $total = (float)$bill['total_amount'];
                    $alreadyPaid = (float)$paidResult['paid_amount'];
                    $amount = (float)$amountInput;
                    $remaining = $total - $alreadyPaid;

                    if ($remaining <= 0) {
                        throw new Exception("This bill is already fully paid.");
                    }

                    if ($amount > $remaining + 0.001) {
                        throw new Exception(
                            "Payment exceeds the remaining balance of Rs. " .
                            number_format($remaining, 2)
                        );
                    }

                    $stmt = $conn->prepare("
                        INSERT INTO payments
                        (bill_id, amount, payment_method,
                         transaction_id, payment_status)
                        VALUES (?, ?, ?, ?, 'successful')
                    ");

                    $stmt->bind_param(
                        "idss",
                        $billId,
                        $amount,
                        $paymentMethod,
                        $transactionId
                    );

                    $stmt->execute();
                    $stmt->close();

                    updateBillStatus($conn, $billId);

                    $conn->commit();

                    $message = "Payment recorded successfully!";

                } catch (Throwable $exception) {
                    $conn->rollback();
                    $error = $exception->getMessage();
                }
            }
        }
    }
}

// Fetch patients
$patients = $conn->query("
    SELECT p.id, u.name AS patient_name
    FROM patients p
    INNER JOIN users u ON p.user_id = u.id
    ORDER BY u.name
");

// Fetch completed appointments
$appointments = $conn->query("
    SELECT
        a.id,
        a.patient_id,
        a.appointment_date,
        a.appointment_time,
        d.consultation_fee,
        pu.name AS patient_name,
        du.name AS doctor_name
    FROM appointments a
    INNER JOIN patients p ON a.patient_id = p.id
    INNER JOIN users pu ON p.user_id = pu.id
    INNER JOIN doctors d ON a.doctor_id = d.id
    INNER JOIN users du ON d.user_id = du.id
    WHERE LOWER(a.status) = 'completed'
      AND NOT EXISTS (
          SELECT 1 FROM bills b
          WHERE b.appointment_id = a.id
      )
    ORDER BY a.appointment_date DESC
");

// Fetch bills and successful payment totals
$bills = $conn->query("
    SELECT
        b.id,
        b.patient_id,
        b.appointment_id,
        b.bill_date,
        b.consultation_fee,
        b.other_charges,
        b.total_amount,
        b.payment_status,
        u.name AS patient_name,
        COALESCE(SUM(
            CASE WHEN p.payment_status = 'successful'
            THEN p.amount ELSE 0 END
        ), 0) AS paid_amount
    FROM bills b
    INNER JOIN patients pt ON b.patient_id = pt.id
    INNER JOIN users u ON pt.user_id = u.id
    LEFT JOIN payments p ON b.id = p.bill_id
    GROUP BY
        b.id, b.patient_id, b.appointment_id, b.bill_date,
        b.consultation_fee, b.other_charges, b.total_amount,
        b.payment_status, u.name
    ORDER BY b.id DESC
");

require_once "header.php";
?>

<div class="container-fluid mt-4">

    <h2 class="mb-4">Billing & Payments Management</h2>

    <?php if ($message): ?>
        <div class="alert alert-success"><?= e($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>

    <!-- CREATE BILL -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0">Generate New Bill</h5>
        </div>

        <div class="card-body">

            <form method="POST">

                <input type="hidden" name="csrf_token"
                       value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="create_bill">

                <div class="row">

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Patient *</label>
                        <select name="patient_id" class="form-select" required>
                            <option value="">Select Patient</option>
                            <?php while ($patient = $patients->fetch_assoc()): ?>
                                <option value="<?= (int)$patient['id'] ?>">
                                    <?= e($patient['patient_name']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label">Completed Appointment (Optional)</label>
                        <select name="appointment_id" id="appointment_id"
                                class="form-select"
                                onchange="setConsultationFee(this)">
                            <option value="">Manual Bill / No Appointment</option>

                            <?php while ($appointment = $appointments->fetch_assoc()): ?>
                                <option
                                    value="<?= (int)$appointment['id'] ?>"
                                    data-fee="<?= e($appointment['consultation_fee']) ?>">
                                    <?= e(
                                        $appointment['patient_name'] .
                                        " - Dr. " . $appointment['doctor_name'] .
                                        " - " . $appointment['appointment_date'] .
                                        " " . $appointment['appointment_time']
                                    ) ?>
                                </option>
                            <?php endwhile; ?>

                        </select>
                        <small class="text-muted">
                            Only completed appointments without an existing bill are shown.
                        </small>
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="form-label">Bill Date *</label>
                        <input type="date" name="bill_date"
                               class="form-control"
                               value="<?= date('Y-m-d') ?>" required>
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="form-label">Consultation Fee (₹)</label>
                        <input type="number" name="consultation_fee"
                               id="consultation_fee"
                               class="form-control"
                               min="0" step="0.01" value="0" required>
                        <small class="text-muted">
                            Automatically taken from the doctor for a linked appointment.
                        </small>
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="form-label">Other Charges (₹)</label>
                        <input type="number" name="other_charges"
                               class="form-control"
                               min="0" step="0.01" value="0" required>
                    </div>

                </div>

                <button type="submit" class="btn btn-primary">
                    Generate Bill
                </button>

            </form>

        </div>
    </div>

    <!-- RECORD PAYMENT -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0">Record Patient Payment</h5>
        </div>

        <div class="card-body">

            <form method="POST">

                <input type="hidden" name="csrf_token"
                       value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="record_payment">

                <div class="row">

                    <div class="col-md-3 mb-3">
                        <label class="form-label">Bill ID *</label>
                        <input type="number" name="bill_id"
                               class="form-control" min="1" required>
                    </div>

                    <div class="col-md-3 mb-3">
                        <label class="form-label">Payment Amount (₹) *</label>
                        <input type="number" name="amount"
                               class="form-control"
                               min="0.01" step="0.01" required>
                    </div>

                    <div class="col-md-3 mb-3">
                        <label class="form-label">Payment Method *</label>
                        <select name="payment_method" class="form-select" required>
                            <option value="">Select Method</option>
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="upi">UPI</option>
                            <option value="bank_transfer">Bank Transfer</option>
                        </select>
                    </div>

                    <div class="col-md-3 mb-3">
                        <label class="form-label">Transaction ID</label>
                        <input type="text" name="transaction_id"
                               class="form-control" maxlength="100"
                               placeholder="Optional">
                    </div>

                </div>

                <button type="submit" class="btn btn-success">
                    Record Payment
                </button>

            </form>

            <small class="text-muted d-block mt-2">
                Enter the Bill ID shown in the records below. The system checks the remaining balance.
            </small>

        </div>
    </div>

    <!-- BILL RECORDS -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0">All Bill Records</h5>
        </div>

        <div class="card-body table-responsive">

            <table class="table table-bordered table-striped align-middle">

                <thead class="table-dark">
                    <tr>
                        <th>Bill ID</th>
                        <th>Patient</th>
                        <th>Date</th>
                        <th>Total (₹)</th>
                        <th>Paid (₹)</th>
                        <th>Balance (₹)</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($bills && $bills->num_rows > 0): ?>

                        <?php while ($bill = $bills->fetch_assoc()): ?>

                            <?php
                            $balance = max(
                                0,
                                (float)$bill['total_amount'] -
                                (float)$bill['paid_amount']
                            );

                            $status = $bill['payment_status'];

                            $badgeClass = $status === 'paid'
                                ? 'success'
                                : ($status === 'partially_paid' ? 'warning' : 'danger');
                            ?>

                            <tr>
                                <td><?= (int)$bill['id'] ?></td>
                                <td><?= e($bill['patient_name']) ?></td>
                                <td><?= e($bill['bill_date']) ?></td>
                                <td><?= number_format((float)$bill['total_amount'], 2) ?></td>
                                <td><?= number_format((float)$bill['paid_amount'], 2) ?></td>
                                <td><?= number_format($balance, 2) ?></td>

                                <td>
                                    <span class="badge bg-<?= $badgeClass ?>">
                                        <?= e(ucwords(str_replace('_', ' ', $status))) ?>
                                    </span>
                                </td>

                                <td>
                                    <a href="view_bill.php?id=<?= (int)$bill['id'] ?>"
                                       class="btn btn-sm btn-info">
                                        View Invoice
                                    </a>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" class="text-center">
                                No bills found.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>
    </div>

</div>

<script>
function setConsultationFee(select) {

    const option = select.options[select.selectedIndex];
    const feeField = document.getElementById('consultation_fee');

    if (select.value !== '') {
        feeField.value = option.dataset.fee || 0;
        feeField.readOnly = true;
    } else {
        feeField.readOnly = false;
        feeField.value = 0;
    }
}
</script>

<?php require_once "footer.php"; ?>
