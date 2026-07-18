# OSMI Monitoring System

A Web-Based Applicant and Deployment Document Monitoring System developed for Oriental Service Manpower Inc. (OSMI).

The system digitizes applicant management, document tracking, deployment monitoring, and recruitment workflow processing through a centralized platform.

---

## Project Overview

OSMI Monitoring System was developed to solve common recruitment and deployment management challenges such as:

- Manual applicant tracking
- Scattered document records
- Missing deployment requirements
- Lack of centralized monitoring
- Difficulty generating recruitment reports
- Limited visibility of applicant progress

The platform provides a complete HR workflow from application submission up to deployment.

---

## Key Features

### Admin Portal

- Dashboard Analytics
- Applicant Management
- Status Workflow Management
- Deployment Monitoring
- Document Verification
- Audit Trail Logs
- User Management
- System Settings
- Notifications

### Applicant Portal

- Profile Management
- Application Status Tracking
- Document Uploading
- Document Monitoring
- Notifications
- Password Management

---

## Recruitment Workflow

Applicants move through the following recruitment stages:

1. Applied
2. Selected
3. Initial Screening
4. Interview
5. Skill Assessment
6. For Medical
7. For Contract Signing
8. For OEC
9. For PDOS
10. For Visa
11. For Ticket
12. Ready for Deployment
13. Deployed

HR personnel can also mark applicants as:

- Unselected
- Unfit
- Manpower Pooling

---

## Document Monitoring

The system tracks deployment requirements including:

- Passport
- Medical
- NBI Clearance
- PSA
- Diploma
- CV / Resume
- Contract
- OEC
- PDOS
- Visa
- SSS
- PAGIBIG
- PhilHealth
- Training Certificates
- And other deployment documents

Features include:

- Missing document detection
- Verification tracking
- Expiry monitoring
- Document status management

---

## Dashboard Analytics

The dashboard provides:

- Total Applicants
- Applicants in Processing
- Ready for Deployment
- Deployed Applicants
- Manpower Pooling

Charts:

- Applicant Status Breakdown
- Monthly Recruitment
- Deployment Trend
- Deployment per Country

---

## Technology Stack

### Frontend

- HTML5
- CSS3
- Bootstrap 5
- JavaScript

### Backend

- PHP

### Database

- MySQL

### Development Environment

- XAMPP

### Additional Libraries

- PHPMailer

---

## Screenshots

### Dashboard

![Dashboard](screenshots/dashboard.png)

### Applicant Status Management

![Applicant Status](screenshots/update-status.png)

### Document Monitoring

![Documents](screenshots/applicant-documents.png)

---

## Installation

### Clone Repository

```bash
git clone https://github.com/od4ng/osmi-monitoring-system.git
```

### Move Project

Place the project inside:

```plaintext
xampp/htdocs/
```

### Create Database

Create:

```sql
osmi_system_db
```

Import:

```sql
database.sql
```

### Configure Database

Open:

```plaintext
includes/db.php
```

Update database credentials:

```php
$host = "localhost";
$user = "root";
$password = "";
$database = "osmi_system_db";
```

### Run System

Open:

```plaintext
http://localhost/osmi_system
```

---

## User Roles

### Administrator

- Manage Applicants
- Verify Documents
- Update Recruitment Status
- Generate Reports
- Manage Users

### Applicant

- Submit Application
- Upload Documents
- Track Status
- Receive Notifications

---

## Future Improvements

- SMS Notifications
- Email Automation
- DMW Integration
- QR-Based Applicant Verification
- Mobile Application
- Advanced Analytics Dashboard

---

## Developer

Jordan Pondario

Bachelor of Science in Information Technology

