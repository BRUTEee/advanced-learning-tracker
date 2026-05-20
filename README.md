# Advanced Personal Learning Tracker

A modern full-stack web application designed to help users organize, manage, and analyze their learning journey through roadmap planning, progress tracking, and real-time analytics.

Built using PHP, MySQL, JavaScript, HTML5, and CSS3.

---

## Features

- User Authentication System
- Add, Edit & Delete Learning Topics
- Real-Time Progress Analytics
- Learning Roadmap Management
- Deadline & Priority Tracking
- Dashboard Statistics
- CSV / Report Export
- Responsive Modern UI

---

## Tech Stack

| Frontend | Backend | Database |
|----------|----------|-----------|
| HTML5 | PHP | MySQL |
| CSS3 | REST-like PHP APIs | phpMyAdmin |
| JavaScript (ES6) | XAMPP | MariaDB |

---

## Screenshots

### Dashboard
![Dashboard](https://github.com/BRUTEee/advanced-learning-tracker/blob/main/screenshots/Dashboard.png?raw=true)

### Learning Roadmap
![Roadmap](https://github.com/BRUTEee/advanced-learning-tracker/blob/main/screenshots/Roadmap.png?raw=true)

### Authentication
![Authentication](https://github.com/BRUTEee/advanced-learning-tracker/blob/main/screenshots/Sign-up.png?raw=true)

---

## Installation & Setup

### 1. Clone Repository

```bash
git clone https://github.com/your-username/advanced-learning-tracker.git
```

---

### 2. Move Project to XAMPP

Copy the folder into:

```text
C:\xampp\htdocs\
```

---

### 3. Start Server

Open XAMPP Control Panel and start:

- Apache
- MySQL

---

### 4. Create Database

Open:

```text
http://localhost/phpmyadmin
```

Create database:

```sql
learning_tracker
```

---

### 5. Run Project

Open browser and visit:

```text
http://localhost/advanced-learning-tracker
```

---

## Project Structure

```text
advanced-learning-tracker/
│
├── add.php
├── auth.php
├── db.php
├── delete.php
├── export.php
├── fetch.php
├── index.php
├── login.php
├── logout.php
├── register.php
├── report.php
├── script.js
├── stats.php
├── style.css
├── update.php
│
├── screenshots/
│
├── README.md
└── .gitignore
```

---

## Core Concepts Used

- CRUD Operations
- Authentication & Sessions
- Database Management
- Fetch API & JSON
- Responsive Design
- Dynamic Dashboard Rendering
- PHP-MySQL Integration

---

## Future Improvements

- AI-based Learning Recommendations
- Mobile App Version
- Cloud Synchronization
- Dark/Light Theme Toggle
- Team Collaboration Features
