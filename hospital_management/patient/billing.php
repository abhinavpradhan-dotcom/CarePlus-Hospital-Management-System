
<?php

require_once "../includes/auth.php";
requireRole('patient');

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$user_id = $_SESSION['user']['id'];

$patient_id = null;
$bills = [];
$error = "";

$total_billed = 0;
$total_paid = 0;
$total_outstanding = 0;


// GET LOGGED-IN PATIENT ID
$stmt = $conn->prepare("
    SELECT id
    FROM patients
    WHERE user_id = ?
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $patient = $result->fetch_assoc();
    $patient_id = $patient['id'];
} else {
    $error = "Patient profile not found. Please contact the administrator.";
}

$stmt->close();


// FETCH ONLY LOGGED-IN PATIENT'S BILLS
if ($patient_id !== null) {

    $stmt = $conn->prepare("
        SELECT
            b.id,
            b.appointment_id,
            b.bill_date,
            b.consultation_fee,
            b.other_charges,
            b.total_amount,
            b.payment_status,
            a.appointment_date,
            a.appointment_time
        FROM bills b
        LEFT JOIN appointments a
            ON b.appointment_id = a.id
        WHERE b.patient_id = ?
        ORDER BY b.bill_date DESC, b.id DESC
    ");

    $stmt->bind_param("i", $patient_id);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($bill = $result->fetch_assoc()) {

        $bill_id = $bill['id'];

        // FETCH PAYMENT HISTORY FOR THIS BILL
        $payment_stmt = $conn->prepare("
            SELECT
                amount,
                payment_method,
                transaction_id,
                payment_date,
                payment_status
            FROM payments
            WHERE bill_id = ?
            ORDER BY payment_date DESC, id DESC
        ");

        $payment_stmt->bind_param("i", $bill_id);
        $payment_stmt->execute();

        $payment_result = $payment_stmt->get_result();

        $bill['payments'] = [];
        $bill['paid_amount'] = 0;

        while ($payment = $payment_result->fetch_assoc()) {

            $bill['payments'][] = $payment;

            if ($payment['payment_status'] === 'successful') {
                $bill['paid_amount'] += (float)$payment['amount'];
            }
        }

        $payment_stmt->close();

        $bill['outstanding_amount'] =
            max(0, (float)$bill['total_amount'] - $bill['paid_amount']);

        $total_billed += (float)$bill['total_amount'];
        $total_paid += $bill['paid_amount'];
        $total_outstanding += $bill['outstanding_amount'];

        $bills[] = $bill;
    }

    $stmt->close();
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Bills and Payments | CarePlus</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <style>
        body {
            background: #f4f7fb;
            font-family: Arial, sans-serif;
        }

        .navbar {
            background: #0d6efd;
        }

        .navbar-brand {
            color: white;
            font-weight: bold;
        }

        .page-title {
            color: #1e293b;
            font-weight: 700;
        }

        .summary-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.06);
            height: 100%;
        }

        .bill-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.07);
            margin-bottom: 25px;
        }

        .amount {
            font-size: 24px;
            font-weight: 700;
        }

        .payment-table th {
            background: #eaf2ff;
        }

        .payment-table td,
        .payment-table th {
            vertical-align: middle;
        }

        .empty-box {
            background: white;
            padding: 40px 20px;
            border-radius: 12px;
            text-align: center;
        }
    </style>

</head>

<body>

<nav class="navbar">

    <div class="container">

        <a class="navbar-brand" href="dashboard.php">
            CarePlus
        </a>

        <a href="dashboard.php" class="btn btn-light btn-sm">
            Back to Dashboard
        </a>

    </div>

</nav>


<div class="container py-4">

    <div class="mb-4">

        <h2 class="page-title">
            My Bills and Payments
        </h2>

        <p class="text-muted">
            View your hospital bills, payment history and outstanding balance.
        </p>

    </div>


    <?php if (!empty($error)): ?>

        <div class="alert alert-warning">
            <?php echo e($error); ?>
        </div>

    <?php else: ?>


        <!-- BILL SUMMARY -->

        <div class="row g-3 mb-4">

            <div class="col-md-4">

                <div class="card summary-card">

                    <div class="card-body">

                        <h6 class="text-muted">
                            Total Billed
                        </h6>

                        <div class="amount text-primary">
                            ₹<?php echo number_format($total_billed, 2); ?>
                        </div>

                    </div>

                </div>

            </div>


            <div class="col-md-4">

                <div class="card summary-card">

                    <div class="card-body">

                        <h6 class="text-muted">
                            Total Paid
                        </h6>

                        <div class="amount text-success">
                            ₹<?php echo number_format($total_paid, 2); ?>
                        </div>

                    </div>

                </div>

            </div>


            <div class="col-md-4">

                <div class="card summary-card">

                    <div class="card-body">

                        <h6 class="text-muted">
                            Outstanding Balance
                        </h6>

                        <div class="amount text-danger">
                            ₹<?php echo number_format($total_outstanding, 2); ?>
                        </div>

                    </div>

                </div>

            </div>

        </div>


        <!-- BILLS -->

        <div class="d-flex justify-content-between align-items-center mb-3">

            <h4 class="mb-0">
                My Bills
            </h4>

            <span class="badge bg-primary fs-6">
                Total Bills: <?php echo count($bills); ?>
            </span>

        </div>


        <?php if (count($bills) > 0): ?>

            <?php foreach ($bills as $bill): ?>

                <div class="card bill-card">

                    <div class="card-body p-4">

                        <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">

                            <div>

                                <h5 class="mb-1">
                                    Bill #<?php echo e($bill['id']); ?>
                                </h5>

                                <small class="text-muted">
                                    Bill Date:

                                    <?php
                                    echo $bill['bill_date']
                                        ? e(date("d M Y", strtotime($bill['bill_date'])))
                                        : "Not available";
                                    ?>
                                </small>

                            </div>


                            <div>

                                <?php
                                $status = $bill['payment_status'];

                                if ($status === 'paid') {
                                    $badge_class = 'success';
                                } elseif ($status === 'partially_paid') {
                                    $badge_class = 'warning';
                                } else {
                                    $badge_class = 'danger';
                                }
                                ?>

                                <span class="badge bg-<?php echo $badge_class; ?>">
                                    <?php echo e(ucwords(str_replace('_', ' ', $status))); ?>
                                </span>

                            </div>

                        </div>


                        <hr>


                        <!-- BILL DETAILS -->

                        <div class="row g-3 mb-3">

                            <div class="col-md-6">

                                <strong>Appointment:</strong>

                                <p class="text-muted mb-0">

                                    <?php if (!empty($bill['appointment_id'])): ?>

                                        Appointment #<?php echo e($bill['appointment_id']); ?>

                                        <?php if (!empty($bill['appointment_date'])): ?>
                                            <br>
                                            <?php
                                            echo e(date(
                                                "d M Y",
                                                strtotime($bill['appointment_date'])
                                            ));
                                            ?>
                                        <?php endif; ?>

                                        <?php if (!empty($bill['appointment_time'])): ?>
                                            at
                                            <?php
                                            echo e(date(
                                                "h:i A",
                                                strtotime($bill['appointment_time'])
                                            ));
                                            ?>
                                        <?php endif; ?>

                                    <?php else: ?>

                                        Not linked to an appointment

                                    <?php endif; ?>

                                </p>

                            </div>


                            <div class="col-md-6">

                                <strong>Consultation Fee:</strong>

                                <p class="text-muted mb-0">
                                    ₹<?php echo number_format((float)$bill['consultation_fee'], 2); ?>
                                </p>

                            </div>


                            <div class="col-md-6">

                                <strong>Other Charges:</strong>

                                <p class="text-muted mb-0">
                                    ₹<?php echo number_format((float)$bill['other_charges'], 2); ?>
                                </p>

                            </div>


                            <div class="col-md-6">

                                <strong>Total Bill Amount:</strong>

                                <p class="fw-bold mb-0">
                                    ₹<?php echo number_format((float)$bill['total_amount'], 2); ?>
                                </p>

                            </div>

                        </div>


                        <div class="row g-3 mb-4">

                            <div class="col-md-6">

                                <div class="p-3 bg-light rounded">

                                    <small class="text-muted">
                                        Amount Paid
                                    </small>

                                    <h5 class="text-success mb-0">
                                        ₹<?php echo number_format($bill['paid_amount'], 2); ?>
                                    </h5>

                                </div>

                            </div>


                            <div class="col-md-6">

                                <div class="p-3 bg-light rounded">

                                    <small class="text-muted">
                                        Outstanding Amount
                                    </small>

                                    <h5 class="text-danger mb-0">
                                        ₹<?php echo number_format($bill['outstanding_amount'], 2); ?>
                                    </h5>

                                </div>

                            </div>

                        </div>


                        <!-- PAYMENT HISTORY -->

                        <h6 class="fw-bold mb-3">
                            Payment History
                        </h6>


                        <?php if (count($bill['payments']) > 0): ?>

                            <div class="table-responsive">

                                <table class="table table-bordered payment-table">

                                    <thead>

                                        <tr>
                                            <th>Payment Date</th>
                                            <th>Amount</th>
                                            <th>Method</th>
                                            <th>Transaction ID</th>
                                            <th>Status</th>
                                        </tr>

                                    </thead>


                                    <tbody>

                                        <?php foreach ($bill['payments'] as $payment): ?>

                                            <tr>

                                                <td>
                                                    <?php
                                                    echo $payment['payment_date']
                                                        ? e(date(
                                                            "d M Y, h:i A",
                                                            strtotime($payment['payment_date'])
                                                        ))
                                                        : "-";
                                                    ?>
                                                </td>

                                                <td>
                                                    ₹<?php echo number_format((float)$payment['amount'], 2); ?>
                                                </td>

                                                <td>
                                                    <?php
                                                    echo e(ucwords(str_replace(
                                                        '_',
                                                        ' ',
                                                        $payment['payment_method']
                                                    )));
                                                    ?>
                                                </td>

                                                <td>
                                                    <?php echo e($payment['transaction_id'] ?: '-'); ?>
                                                </td>

                                                <td>

                                                    <?php
                                                    $payment_badge = $payment['payment_status'] === 'successful'
                                                        ? 'success'
                                                        : ($payment['payment_status'] === 'pending'
                                                            ? 'warning'
                                                            : 'danger');
                                                    ?>

                                                    <span class="badge bg-<?php echo $payment_badge; ?>">
                                                        <?php echo e(ucfirst($payment['payment_status'])); ?>
                                                    </span>

                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    </tbody>

                                </table>

                            </div>

                        <?php else: ?>

                            <div class="alert alert-light mb-0">
                                No payment transactions found for this bill.
                            </div>

                        <?php endif; ?>

                    </div>

                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="empty-box">

                <h5 class="text-secondary">
                    No Bills Found
                </h5>

                <p class="text-muted">
                    Your bills will appear here when the administrator creates them.
                </p>

                <a href="dashboard.php" class="btn btn-primary">
                    Back to Dashboard
                </a>

            </div>

        <?php endif; ?>

    <?php endif; ?>

</div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
