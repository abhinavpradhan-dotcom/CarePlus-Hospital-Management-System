
<?php
require_once "config/db.php";
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>CarePlus Hospital | Healthcare Management</title>

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <!-- Font Awesome -->
    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <!-- Custom CSS -->
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg navbar-light bg-white sticky-top shadow-sm">
    <div class="container">

        <a class="navbar-brand fw-bold" href="index.php">
            <i class="fa-solid fa-hospital text-info"></i>
            CarePlus<span> Hospital</span>
        </a>

        <button class="navbar-toggler" type="button"
                data-bs-toggle="collapse"
                data-bs-target="#mainNavbar">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNavbar">

            <ul class="navbar-nav ms-auto align-items-lg-center">

                <li class="nav-item">
                    <a class="nav-link active" href="#home">Home</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="#about">About</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="#services">Services</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="#departments">Departments</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="#contact">Contact</a>
                </li>

                <li class="nav-item ms-lg-3">
                    <a href="login.php" class="btn btn-outline-info">
                        Login
                    </a>
                </li>

                <li class="nav-item ms-lg-2 mt-2 mt-lg-0">
                    <a href="register.php" class="btn btn-primary-custom">
                        Register
                    </a>
                </li>

            </ul>
        </div>
    </div>
</nav>


<!-- HERO SECTION -->
<section class="hero-section" id="home">

    <div class="container">

        <div class="row align-items-center">

            <div class="col-lg-7">

                <span class="hero-tag">
                    <i class="fa-solid fa-heart-pulse"></i>
                    Your Health, Our Priority
                </span>

                <h1>
                    Quality Healthcare
                    <span>For A Better Life</span>
                </h1>

                <p class="hero-description">
                    Experience modern healthcare with expert doctors,
                    advanced medical facilities and patient-focused care.
                    Your health and well-being are our priority.
                </p>

                <div class="hero-buttons">

                    <a href="login.php" class="btn btn-primary-custom btn-lg">
                        Book Appointment
                        <i class="fa-solid fa-arrow-right ms-2"></i>
                    </a>

                    <a href="#about" class="btn btn-outline-secondary btn-lg">
                        Learn More
                    </a>

                </div>

                <div class="hero-features mt-4">
                    <span>
                        <i class="fa-solid fa-circle-check"></i>
                        Expert Doctors
                    </span>

                    <span>
                        <i class="fa-solid fa-circle-check"></i>
                        Modern Facilities
                    </span>

                    <span>
                        <i class="fa-solid fa-circle-check"></i>
                        Patient Care
                    </span>
                </div>

            </div>

            <div class="col-lg-5 mt-5 mt-lg-0">

                <div class="hero-image">
                    <img
                    src="https://images.unsplash.com/photo-1551601651-2a8555f1a136?w=900"
                    alt="Healthcare professional">

                    <div class="image-info">
                        <i class="fa-solid fa-user-doctor"></i>
                        <div>
                            <strong>Professional Healthcare</strong>
                            <p>Care you can trust</p>
                        </div>
                    </div>
                </div>

            </div>

        </div>
    </div>
</section>


<!-- STATS SECTION -->
<section class="stats-section">
    <div class="container">
        <div class="row text-center">

            <div class="col-6 col-lg-3">
                <h2>24/7</h2>
                <p>Patient Support</p>
            </div>

            <div class="col-6 col-lg-3">
                <h2>10+</h2>
                <p>Medical Departments</p>
            </div>

            <div class="col-6 col-lg-3">
                <h2>Expert</h2>
                <p>Medical Professionals</p>
            </div>

            <div class="col-6 col-lg-3">
                <h2>100%</h2>
                <p>Patient Focused Care</p>
            </div>

        </div>
    </div>
</section>


<!-- ABOUT SECTION -->
<section class="section-padding" id="about">

    <div class="container">

        <div class="row align-items-center">

            <div class="col-lg-6 mb-4">

                <img
                src="https://images.unsplash.com/photo-1576091160399-112ba8d25d1d?w=900"
                class="about-image"
                alt="Medical professionals">

            </div>

            <div class="col-lg-6">

                <span class="section-label">ABOUT OUR HOSPITAL</span>

                <h2 class="section-title">
                    Dedicated To Providing
                    The Best Healthcare
                </h2>

                <p class="text-muted">
                    CarePlus Hospital is a modern healthcare management
                    platform designed to make hospital services easier
                    and more accessible.
                </p>

                <p class="text-muted">
                    Our system connects patients, doctors and
                    administrators through a single digital platform.
                    It helps manage appointments, medical records,
                    prescriptions and billing efficiently.
                </p>

                <a href="#services" class="btn btn-primary-custom">
                    Explore Our Services
                </a>

            </div>

        </div>
    </div>
</section>


<!-- SERVICES SECTION -->
<section class="section-padding services-section" id="services">

    <div class="container">

        <div class="text-center mb-5">
            <span class="section-label">WHAT WE OFFER</span>
            <h2 class="section-title">Our Healthcare Services</h2>
            <p class="text-muted">
                Providing essential healthcare services through
                a convenient digital platform.
            </p>
        </div>

        <div class="row g-4">

            <div class="col-md-6 col-lg-4">
                <div class="service-card">
                    <i class="fa-solid fa-user-doctor"></i>
                    <h5>Expert Doctors</h5>
                    <p>Access doctor profiles and their specializations.</p>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="service-card">
                    <i class="fa-solid fa-calendar-check"></i>
                    <h5>Online Appointments</h5>
                    <p>Book and manage your hospital appointments easily.</p>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="service-card">
                    <i class="fa-solid fa-file-medical"></i>
                    <h5>Medical Records</h5>
                    <p>Maintain digital medical history and diagnosis records.</p>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="service-card">
                    <i class="fa-solid fa-prescription"></i>
                    <h5>Digital Prescriptions</h5>
                    <p>View and manage prescriptions digitally.</p>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="service-card">
                    <i class="fa-solid fa-file-invoice-dollar"></i>
                    <h5>Billing Management</h5>
                    <p>Manage hospital bills and payment records.</p>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="service-card">
                    <i class="fa-solid fa-hospital-user"></i>
                    <h5>Patient Management</h5>
                    <p>Maintain patient information in one secure system.</p>
                </div>
            </div>

        </div>
    </div>
</section>


<!-- DEPARTMENTS SECTION -->
<section class="section-padding" id="departments">

    <div class="container">

        <div class="text-center mb-5">
            <span class="section-label">OUR SPECIALITIES</span>
            <h2 class="section-title">Medical Departments</h2>
        </div>

        <div class="row g-3">

            <?php
            $departments = $conn->query(
                "SELECT department_name, description
                 FROM departments
                 ORDER BY department_name"
            );

            if ($departments && $departments->num_rows > 0):

                while ($department = $departments->fetch_assoc()):
            ?>

                <div class="col-md-6 col-lg-4">

                    <div class="department-card">

                        <i class="fa-solid fa-stethoscope"></i>

                        <div>
                            <h5>
                                <?= htmlspecialchars($department['department_name']) ?>
                            </h5>

                            <p>
                                <?= htmlspecialchars($department['description'] ?? '') ?>
                            </p>
                        </div>

                    </div>

                </div>

            <?php
                endwhile;

            else:
            ?>

                <div class="col-12 text-center">
                    <p class="text-muted">
                        Departments will be available soon.
                    </p>
                </div>

            <?php endif; ?>

        </div>
    </div>
</section>


<!-- CONTACT SECTION -->
<section class="contact-section section-padding" id="contact">

    <div class="container text-center">

        <span class="section-label">GET IN TOUCH</span>

        <h2 class="section-title">
            Your Health Matters To Us
        </h2>

        <p class="text-muted">
            Have questions? Get in touch with our hospital team.
        </p>

        <div class="mt-4">

            <p>
                <i class="fa-solid fa-envelope text-info"></i>
                support@careplus.com
            </p>

            <p>
                <i class="fa-solid fa-phone text-info"></i>
                +91 98765 43210
            </p>

        </div>

    </div>
</section>


<!-- FOOTER -->
<footer class="footer">

    <div class="container text-center">

        <h4>
            <i class="fa-solid fa-hospital"></i>
            CarePlus Hospital
        </h4>

        <p>
            Making healthcare accessible through technology.
        </p>

        <p class="copyright">
            &copy; <?= date('Y') ?> CarePlus Hospital.
            All Rights Reserved.
        </p>

    </div>

</footer>


<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- Custom JavaScript -->
<script src="assets/js/script.js"></script>

</body>
</html>
