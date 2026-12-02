
// Hospital Management System JavaScript

document.addEventListener("DOMContentLoaded", function () {

    // Close mobile navbar after clicking a navigation link

    const navLinks = document.querySelectorAll(".navbar-nav .nav-link");

    const navbarCollapse = document.getElementById("mainNavbar");

    navLinks.forEach(function (link) {

        link.addEventListener("click", function () {

            if (
                navbarCollapse.classList.contains("show") &&
                window.bootstrap
            ) {
                bootstrap.Collapse
                    .getOrCreateInstance(navbarCollapse)
                    .hide();
            }

        });

    });

});
