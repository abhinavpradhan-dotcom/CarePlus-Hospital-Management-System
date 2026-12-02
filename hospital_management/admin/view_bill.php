
<?php
require_once "../includes/auth.php";
requireRole('admin');
require_once "../config/db.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$billId = (int)($_GET['id'] ?? 0);

if ($billId <= 0) {
    die("Invalid bill ID.");
}

// Fetch bill and patient details
$stmt = $conn->prepare("
    SELECT
        b.*,
        u.name AS patient_name
    FROM bills b
    INNER JOIN patients p ON b.patient_id = p.id
    INNER JOIN users u ON p.user_id = u.id
    WHERE b.id = ?
");

$stmt->bind_param("i", $billId);
$stmt->execute();
$bill = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$bill) {
    die("Bill not found.");
}

// Fetch payment history
$stmt = $conn->prepare("
    SELECT *
    FROM payments
    WHERE bill_id = ?
    ORDER BY payment_date DESC, id DESC
");

$stmt->bind_param("i", $billId);
$stmt->execute();
$payments = $stmt->get_result();

// Calculate successful payments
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
$paid = (float)$paidResult['paid_amount'];
$balance = max(0, $total - $paid);

require_once "header.php";
?>

<div class="container mt-4 mb-5">

    <div class="d-flex justify-content-between align-items-center mb-4 no-print">
        <h2>Patient Invoice</h2>

        <button onclick="window.print()" class="btn btn-primary">
            Print Invoice
        </button>
    </div>

    <div class="card">
        <div class="card-body p-4">

            <div class="text-center mb-4">
                <h2>CarePlus Hospital</h2>
                <p class="text-muted mb-1">Hospital Management System</p>
                <h4>PAYMENT INVOICE</h4>
            </div>

            <hr>

            <div class="row mb-4">

                <div class="col-md-6 mb-3">
                    <h6>Patient Information</h6>
                    <strong>Patient Name:</strong>
                    <?= e($bill['patient_name']) ?>
                </div>

                <div class="col-md-6 mb-3">
                    <h6>Invoice Information</h6>
                    <strong>Bill ID:</strong> <?= (int)$bill['id'] ?><br>
                    <strong>Bill Date:</strong> <?= e($bill['bill_date']) ?><br>
                    <strong>Appointment ID:</strong>
                    <?= $bill['appointment_id'] !== null
                        ? (int)$bill['appointment_id']
                        : 'Manual Bill' ?>
                </div>

            </div>

            <h5>Bill Details</h5>

            <div class="table-responsive">
                <table class="table table-bordered">

                    <thead class="table-light">
                        <tr>
                            <th>Description</th>
                            <th class="text-end">Amount (₹)</th>
                        </tr>
                    </thead>

                    <tbody>
                        <tr>
                            <td>Consultation Fee</td>
                            <td class="text-end">
                                <?= number_format((float)$bill['consultation_fee'], 2) ?>
                            </td>
                        </tr>

                        <tr>
                            <td>Other Hospital Charges</td>
                            <td class="text-end">
                                <?= number_format((float)$bill['other_charges'], 2) ?>
                            </td>
                        </tr>

                        <tr class="table-light">
                            <th>Total Amount</th>
                            <th class="text-end">
                                ₹<?= number_format($total, 2) ?>
                            </th>
                        </tr>
                    </tbody>

                </table>
            </div>

            <h5 class="mt-4">Payment History</h5>

            <div class="table-responsive">
                <table class="table table-bordered">

                    <thead class="table-light">
                        <tr>
                            <th>Payment ID</th>
                            <th>Date</th>
                            <th>Method</th>
                            <th>Transaction ID</th>
                            <th>Status</th>
                            <th class="text-end">Amount (₹)</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if ($payments->num_rows > 0): ?>

                            <?php while ($payment = $payments->fetch_assoc()): ?>

                                <tr>
                                    <td><?= (int)$payment['id'] ?></td>
                                    <td><?= e($payment['payment_date']) ?></td>
                                    <td>
                                        <?= e(ucwords(str_replace(
                                            '_', ' ', $payment['payment_method']
                                        ))) ?>
                                    </td>
                                    <td><?= e($payment['transaction_id'] ?: '-') ?></td>
                                    <td><?= e(ucwords($payment['payment_status'])) ?></td>
                                    <td class="text-end">
                                        <?= number_format((float)$payment['amount'], 2) ?>
                                    </td>
                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="6" class="text-center">
                                    No payments recorded yet.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>
            </div>

            <div class="row justify-content-end mt-4">
                <div class="col-md-5">

                    <table class="table">
                        <tr>
                            <th>Total Amount</th>
                            <td class="text-end">
                                ₹<?= number_format($total, 2) ?>
                            </td>
                        </tr>

                        <tr>
                            <th>Amount Paid</th>
                            <td class="text-end text-success">
                                ₹<?= number_format($paid, 2) ?>
                            </td>
                        </tr>

                        <tr class="table-light">
                            <th>Remaining Balance</th>
                            <th class="text-end">
                                ₹<?= number_format($balance, 2) ?>
                            </th>
                        </tr>

                        <tr>
                            <th>Payment Status</th>
                            <td class="text-end">
                                <?= e(ucwords(str_replace(
                                    '_', ' ', $bill['payment_status']
                                ))) ?>
                            </td>
                        </tr>
                    </table>

                </div>
            </div>

            <hr>

            <p class="text-center text-muted mt-4">
                Thank you for choosing CarePlus Hospital.
            </p>

        </div>
    </div>

    <div class="mt-3 no-print">
        <a href="billing.php" class="btn btn-secondary">
            Back to Billing
        </a>
    </div>

</div>

<style>
@media print {
    .no-print,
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

    .container {
        width: 100% !important;
        max-width: 100% !important;
    }
}
</style>

<?php
$stmt->close();
require_once "footer.php";
?>
