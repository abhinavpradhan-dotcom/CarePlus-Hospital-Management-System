
<?php

require_once "../includes/auth.php";

requireRole('admin');

// Dashboard statistics

$total_patients = $conn->query(
    "SELECT COUNT(*) AS total FROM patients"
)->fetch_assoc()['total'];

$total_doctors = $conn->query(
    "SELECT COUNT(*) AS total FROM doctors"
)->fetch_assoc()['total'];

$total_departments = $conn->query(
    "SELECT COUNT(*) AS total FROM departments"
)->fetch_assoc()['total'];

$total_appointments = $conn->query(
    "SELECT COUNT(*) AS total FROM appointments"
)->fetch_assoc()['total'];

$pending_appointments = $conn->query(
    "SELECT COUNT(*) AS total
     FROM appointments
     WHERE status = 'pending'"
)->fetch_assoc()['total'];


// Appointment status chart data

$status_result = $conn->query(
    "SELECT status, COUNT(*) AS total
     FROM appointments
     GROUP BY status"
);

$chart_labels = [];
$chart_values = [];

while ($row = $status_result->fetch_assoc()) {

    $chart_labels[] = ucfirst($row['status']);
    $chart_values[] = (int)$row['total'];

}


// Recent appointments

$recent_appointments = $conn->query(

    "SELECT
        a.id,
        a.appointment_date,
        a.appointment_time,
        a.status,
        pu.name AS patient_name,
        du.name AS doctor_name

     FROM appointments a

     INNER JOIN patients p
        ON a.patient_id = p.id

     INNER JOIN users pu
        ON p.user_id = pu.id

     INNER JOIN doctors d
        ON a.doctor_id = d.id

     INNER JOIN users du
        ON d.user_id = du.id

     ORDER BY a.created_at DESC

     LIMIT 5"

);

require_once "header.php";

?>

<!-- PAGE HEADER -->

<div class="mb-4">

    <h2 class="page-title">Admin Dashboard</h2>

    <p class="page-subtitle">
        Overview of your hospital management system.
    </p>

</div>


<!-- STATISTICS -->

<div class="row g-4 mb-4">

    <div class="col-xl-3 col-md-6">

        <div class="stat-card">

            <div class="stat-card-content">

                <div>

                    <p>Total Patients</p>

                    <h3><?= $total_patients ?></h3>

                </div>

                <div class="stat-icon icon-blue">

                    <i class="fa-solid fa-hospital-user"></i>

                </div>

            </div>

        </div>

    </div>


    <div class="col-xl-3 col-md-6">

        <div class="stat-card">

            <div class="stat-card-content">

                <div>

                    <p>Total Doctors</p>

                    <h3><?= $total_doctors ?></h3>

                </div>

                <div class="stat-icon icon-green">

                    <i class="fa-solid fa-user-doctor"></i>

                </div>

            </div>

        </div>

    </div>


    <div class="col-xl-3 col-md-6">

        <div class="stat-card">

            <div class="stat-card-content">

                <div>

                    <p>Departments</p>

                    <h3><?= $total_departments ?></h3>

                </div>

                <div class="stat-icon icon-orange">

                    <i class="fa-solid fa-building"></i>

                </div>

            </div>

        </div>

    </div>


    <div class="col-xl-3 col-md-6">

        <div class="stat-card">

            <div class="stat-card-content">

                <div>

                    <p>Total Appointments</p>

                    <h3><?= $total_appointments ?></h3>

                </div>

                <div class="stat-icon icon-purple">

                    <i class="fa-solid fa-calendar-check"></i>

                </div>

            </div>

        </div>

    </div>

</div>


<!-- SECOND ROW -->

<div class="row g-4 mb-4">

    <div class="col-lg-4">

        <div class="stat-card">

            <div class="stat-card-content">

                <div>

                    <p>Pending Appointments</p>

                    <h3><?= $pending_appointments ?></h3>

                </div>

                <div class="stat-icon icon-orange">

                    <i class="fa-solid fa-clock"></i>

                </div>

            </div>

        </div>

    </div>


    <div class="col-lg-8">

        <div class="stat-card d-flex align-items-center justify-content-between">

            <div>

                <h5>Manage Your Hospital</h5>

                <p>Manage doctors, patients and appointments.</p>

            </div>

            <a href="doctors.php" class="btn btn-admin">

                Manage Doctors

            </a>

        </div>

    </div>

</div>


<!-- CHART AND RECENT APPOINTMENTS -->

<div class="row g-4">

    <div class="col-lg-5">

        <div class="dashboard-panel">

            <h5 class="panel-title">
                Appointment Overview
            </h5>

            <canvas id="appointmentChart"></canvas>

            <div id="chartEmpty" class="text-muted text-center"
                 style="display:none">

                No appointment data available.

            </div>

        </div>

    </div>


    <div class="col-lg-7">

        <div class="dashboard-panel">

            <h5 class="panel-title">
                Recent Appointments
            </h5>

            <div class="table-responsive">

                <table class="table table-hover">

                    <thead>

                        <tr>

                            <th>Patient</th>

                            <th>Doctor</th>

                            <th>Date</th>

                            <th>Status</th>

                        </tr>

                    </thead>

                    <tbody>

                    <?php if (
                        $recent_appointments &&
                        $recent_appointments->num_rows > 0
                    ): ?>

                        <?php while (
                            $appointment = $recent_appointments->fetch_assoc()
                        ): ?>

                            <tr>

                                <td>
                                    <?= htmlspecialchars($appointment['patient_name']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($appointment['doctor_name']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($appointment['appointment_date']) ?>
                                </td>

                                <td>

                                    <span class="badge text-bg-info">

                                        <?= htmlspecialchars(ucfirst($appointment['status'])) ?>

                                    </span>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="4" class="text-center text-muted">

                                No appointments available.

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <a href="appointments.php"
               class="btn btn-sm btn-admin">

                View All Appointments

            </a>

        </div>

    </div>

</div>


<script>

const chartLabels = <?= json_encode($chart_labels) ?>;

const chartValues = <?= json_encode($chart_values) ?>;

if (chartValues.length > 0) {

    new Chart(document.getElementById('appointmentChart'), {

        type: 'doughnut',

        data: {

            labels: chartLabels,

            datasets: [{

                data: chartValues,

                backgroundColor: [
                    '#087f8c',
                    '#3478d4',
                    '#ed9630',
                    '#19a66a',
                    '#8860d0'
                ],

                borderWidth: 0

            }]

        },

        options: {

            responsive: true,

            plugins: {

                legend: {

                    position: 'bottom'

                }

            }

        }

    });

} else {

    document.getElementById('appointmentChart').style.display = 'none';

    document.getElementById('chartEmpty').style.display = 'block';

}

</script>


<?php require_once "footer.php"; ?>
