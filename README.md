# CarePlus – Hospital Management System

CarePlus is a web-based Hospital Management System developed using PHP and MySQL. It is designed to simplify hospital operations by providing separate dashboards and functionalities for administrators, doctors, and patients.

The system helps manage hospital departments, doctors, patients, appointments, medical records, prescriptions, doctor schedules, and billing information through a centralized platform.

## Features

### 1. Admin Module
- Admin dashboard
- Manage doctors
- Manage patients
- Manage hospital departments
- Manage doctor schedules
- Manage appointments
- Manage medical records
- Manage prescriptions
- Manage billing and payments
- Admin profile management
- Manage multiple administrator accounts

### 2. Doctor Module
- Doctor dashboard
- View and manage appointments
- Access patient medical records
- Create and manage prescriptions
- Manage doctor profile

### 3. Patient Module
- Patient dashboard
- Manage personal profile
- Book and view appointments
- View medical records
- View prescriptions
- View bills and payment details

### 4. Authentication and Access Control
- User login and registration
- Role-based access for Admin, Doctor, and Patient
- Password hashing
- Session-based authentication
- Logout functionality

## Technologies Used

| Technology | Purpose |
|---|---|
| PHP | Backend development |
| MySQL | Database management |
| HTML5 | Web page structure |
| CSS3 | Styling |
| Bootstrap | Responsive user interface |
| JavaScript | Client-side functionality |
| Font Awesome | Icons |
| XAMPP | Local development environment |
| Visual Studio Code | Code editor |

## Project Requirements

To run this project locally, you need:

- XAMPP (Apache and MySQL)
- PHP 8.x recommended
- MySQL or MariaDB
- Web browser
- Visual Studio Code (optional)

## Installation and Setup

### Step 1: Clone the Repository

Open a terminal and run:

```bash
git clone https://github.com/YOUR-USERNAME/CarePlus-Hospital-Management-System.git
```

### Step 2: Move the Project

Move or copy the project folder into the XAMPP `htdocs` directory:

```text
C:\xampp\htdocs\
```

The project folder should be named:

```text
hospital_management
```

### Step 3: Start XAMPP

1. Open XAMPP Control Panel.
2. Start Apache.
3. Start MySQL.

### Step 4: Create the Database

1. Open your browser.
2. Visit `http://localhost/phpmyadmin`.
3. Create a database named:

```text
hospital_management
```

4. Import the project's database SQL file into this database.

**Note:** The database SQL file should be included in the repository if you want other developers to set up the project easily. Do not include real patient records or personal data.

### Step 5: Configure Database Connection

Open:

```text
config/db.php
```

Configure the database connection using your local MySQL settings.

Example configuration:

```php
<?php

$host = "localhost";
$user = "root";
$password = "";
$database = "hospital_management";

$conn = new mysqli($host, $user, $password, $database);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

?>
```

Use your own local database credentials. Do not commit production passwords or secret credentials to GitHub.

### Step 6: Run the Project

Open your browser and visit:

```text
http://localhost/hospital_management/
```

The CarePlus Hospital Management System should now open.

## Project Structure

```text
hospital_management/
│
├── admin/
│   ├── dashboard.php
│   ├── doctors.php
│   ├── patients.php
│   ├── departments.php
│   ├── appointments.php
│   ├── medical_records.php
│   ├── prescriptions.php
│   ├── billing.php
│   ├── doctor_schedules.php
│   ├── manage_admins.php
│   └── profile.php
│
├── doctor/
│   ├── dashboard.php
│   ├── appointments.php
│   ├── medical_records.php
│   ├── prescriptions.php
│   └── profile.php
│
├── patient/
│   ├── dashboard.php
│   ├── appointments.php
│   ├── medical_records.php
│   ├── prescriptions.php
│   ├── billandpayment.php
│   └── profile.php
│
├── config/
│   └── db.php
│
├── includes/
│   └── auth.php
│
├── assets/
│   ├── css/
│   ├── js/
│   └── images/
│
├── index.php
├── login.php
├── register.php
├── logout.php
├── setup_admin.php
├── database.sql
└── README.md
```

*The structure above is a guide; adjust it to match the actual files in your repository.*

## User Roles

| Role | Access |
|---|---|
| Admin | Manages hospital operations and users |
| Doctor | Manages appointments, medical records and prescriptions |
| Patient | Books appointments and views personal medical information |

## Project Purpose

The main objective of CarePlus is to provide a centralized digital platform for managing essential hospital activities, reducing manual administrative work, and improving coordination between administrators, doctors, and patients.

## Future Enhancements

- Email and SMS appointment notifications
- Online appointment reminders
- Online payment gateway integration
- Advanced reports and analytics
- Improved security and deployment configuration

## Author

**Abhinav Pradhan**  
Master of Computer Applications (MCA) Student

## License

This project is developed for academic and educational purposes.
