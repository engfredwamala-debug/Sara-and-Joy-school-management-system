# Sara and Joy Schools Management System

A comprehensive PHP-based school management system built for Sara and Joy Schools with three campuses: Paradise Campus, Signature Campus, and Kinder Craze Campus.

## Features

### Multi-Role System
- **Director**: Global access, manages all branches and registers admins
- **Admin**: Branch-specific access and management
- **Bursar**: Global or branch-specific financial management
- **Teacher**: Branch-specific academic management

### Key Modules
- User authentication and authorization
- Branch management
- Student management
- Academic records management
- Financial management
- Role-based access control

## Requirements

- PHP 7.4 or higher
- MySQL/MariaDB
- XAMPP (for local development)
- Modern web browser

## Installation

### 1. Setup XAMPP
1. Download and install XAMPP from [https://www.apachefriends.org/](https://www.apachefriends.org/)
2. Start Apache and MySQL services from XAMPP Control Panel

### 2. Database Setup
1. Open phpMyAdmin (http://localhost/phpmyadmin)
2. Create a new database named `sara_joy_schools`
3. Import the `database.sql` file located in the project root

### 3. Project Setup
1. Copy the project files to `C:\xampp\htdocs\school_management_system\`
2. Ensure the following folders exist and have proper permissions:
   - `assets/css/`
   - `assets/js/`
   - `includes/`

### 4. Access the Application
- Open your web browser
- Navigate to `http://localhost/school_management_system/`
- Default login credentials:
  - Username: `director`
  - Password: `password123`

## Default Users

After database import, the following default user is created:
- **Director**: 
  - Username: `director`
  - Email: `director@sarajoyschools.edu`
  - Password: `password123`
  - Role: Director (Global access)

## Project Structure

```
school_management_system/
├── assets/
│   ├── css/
│   │   └── style.css          # Custom styles
│   └── js/
├── includes/                  # Include files (to be created)
├── database.sql               # Database schema and initial data
├── config.php                 # Configuration and helper functions
├── login.php                  # Login page
├── dashboard.php              # Main dashboard
├── logout.php                 # Logout handler
├── README.md                  # This file
└── [Additional PHP files]     # To be created based on requirements
```

## Security Features

- Password hashing using PHP's built-in password functions
- Session-based authentication
- Role-based access control
- Input sanitization
- SQL injection prevention using prepared statements

## Browser Compatibility

- Chrome (Recommended)
- Firefox
- Safari
- Edge
- Opera

## Development Notes

- The system uses Bootstrap 5 for responsive design
- Font Awesome for icons
- PHP PDO for database operations
- Session management for user authentication

## Future Enhancements

- Student attendance system
- Exam scheduling
- Report card generation
- Parent portal
- Mobile app integration
- Email notifications
- Data backup and restore

## Support

For technical support or questions about the system, please contact the development team.

## License

This project is proprietary to Sara and Joy Schools.

---

**Note**: This is a basic implementation. Additional modules and features can be added based on specific requirements.
