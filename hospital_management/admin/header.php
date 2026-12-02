
<?php

require_once __DIR__ . "/../includes/auth.php";

requireRole('admin');

$current_page = basename($_SERVER['PHP_SELF']);

$admin_name = $_SESSION['user']['name'];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Admin Panel | CarePlus Hospital</title>

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <!-- Font Awesome -->
    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <!-- Admin CSS -->
    <link rel="stylesheet" href="../assets/css/admin.css">

</head>

<body>

<div class="admin-wrapper">

    <!-- SIDEBAR -->

    <aside class="sidebar" id="sidebar">

        <div class="sidebar-brand">

            <i class="fa-solid fa-hospital"></i>

            <span>CarePlus</span>

        </div>

        <div class="sidebar-heading">
            MAIN MENU
        </div>

        <ul class="sidebar-menu">

            <li>
                <a href="dashboard.php"
                   class="<?= $current_page === 'dashboard.php' ? 'active' : '' ?>">

                    <i class="fa-solid fa-gauge"></i>
                    Dashboard

                </a>
            </li>

            <li>
                <a href="doctors.php"
                   class="<?= $current_page === 'doctors.php' ? 'active' : '' ?>">

                    <i class="fa-solid fa-user-doctor"></i>
                    Doctors

                </a>
            </li>

            <li>
                <a href="doctor_schedules.php">
                    <i class="fa-solid fa-calendar-days"></i>
                    <span>Doctor Schedules</span>
                </a>
            </li>

            <li>
                <a href="patients.php"
                   class="<?= $current_page === 'patients.php' ? 'active' : '' ?>">

                    <i class="fa-solid fa-hospital-user"></i>
                    Patients

                </a>
            </li>

            <li>
                <a href="departments.php"
                   class="<?= $current_page === 'departments.php' ? 'active' : '' ?>">

                    <i class="fa-solid fa-building"></i>
                    Departments

                </a>
            </li>

            <li>
                <a href="appointments.php"
                   class="<?= $current_page === 'appointments.php' ? 'active' : '' ?>">

                    <i class="fa-solid fa-calendar-check"></i>
                    Appointments

                </a>
            </li>

            <li>
                <a href="medical_records.php"
                   class="<?= $current_page === 'medical_records.php' ? 'active' : '' ?>">

                    <i class="fa-solid fa-file-medical"></i>
                    Medical Records

                </a>
            </li>

            <li>
                <a href="billing.php"
                   class="<?= $current_page === 'billing.php' ? 'active' : '' ?>">

                    <i class="fa-solid fa-file-invoice-dollar"></i>
                    Billing

                </a>
            </li>

           <!-- <li>
                <a href="manage_admins.php"
                class="<?= $current_page === 'manage_admins.php' ? 'active' : '' ?>">

                    <i class="fa-solid fa-user-shield"></i>
                    Manage Admins

                </a>
            </li> -->

        </ul>

        <div class="sidebar-heading">
            ACCOUNT
        </div>

        <ul class="sidebar-menu">

            <li>
                <a href="profile.php"
                   class="<?= $current_page === 'profile.php' ? 'active' : '' ?>">

                    <i class="fa-solid fa-user"></i>
                    My Profile

                </a>
            </li>

            <li>
                <a href="../logout.php">

                    <i class="fa-solid fa-right-from-bracket"></i>
                    Logout

                </a>
            </li>

        </ul>

    </aside>


    <!-- MAIN CONTENT -->

    <main class="main-content">

        <nav class="top-navbar">

            <button class="menu-toggle" id="menuToggle">
                <i class="fa-solid fa-bars"></i>
            </button>

            <div class="top-navbar-right">

                <span class="admin-welcome">
                    Welcome, <?= htmlspecialchars($admin_name) ?>
                </span>

                <div class="admin-avatar">

                    <?= strtoupper(substr($admin_name, 0, 1)) ?>

                </div>

            </div>

        </nav>

        <div class="page-content">
