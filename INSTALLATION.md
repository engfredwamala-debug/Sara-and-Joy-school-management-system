# Installation Guide - Sara and Joy Schools Management System

## Step 1: Install and Setup XAMPP

1. **Download XAMPP** from https://www.apachefriends.org/
2. **Install XAMPP** on your Windows system
3. **Start XAMPP Control Panel**
4. **Start Apache and MySQL services** (click the "Start" buttons)

## Step 2: Import the Database

### Method 1: Using phpMyAdmin (Recommended)

1. **Open phpMyAdmin**:
   - Open your web browser
   - Go to `http://localhost/phpmyadmin`
   - Login with username: `root` (no password needed by default)

2. **Create the database**:
   - Click on "New" in the left sidebar
   - Enter database name: `sara_joy_schools`
   - Click "Create"

3. **Import the database file**:
   - Click on the `sara_joy_schools` database in the left sidebar
   - Click on the "Import" tab at the top
   - Click "Choose file" and browse to your project folder
   - Select the `database.sql` file
   - Click "Go" at the bottom

### Method 2: Using MySQL Command Line

1. Open Command Prompt
2. Navigate to XAMPP MySQL bin folder:
   ```
   cd C:\xampp\mysql\bin
   ```
3. Run the import command:
   ```
   mysql -u root sara_joy_schools < "C:\path\to\your\project\database.sql"
   ```

## Step 3: Deploy the Application Files

1. **Copy project files** to XAMPP htdocs:
   - Copy the entire `school_management_system` folder
   - Paste it in `C:\xampp\htdocs\`

2. **Verify file structure**:
   ```
   C:\xampp\htdocs\school_management_system\
   ├── database.sql
   ├── config.php
   ├── login.php
   ├── dashboard.php
   ├── branches.php
   ├── users.php
   ├── students.php
   ├── teachers.php
   ├── fees.php
   ├── payments.php
   ├── academic_records.php
   ├── my_students.php
   ├── get_student_records.php
   ├── logout.php
   ├── README.md
   ├── INSTALLATION.md
   └── assets/
       └── css/
           └── style.css
   ```

## Step 4: Access and Login to the System

1. **Open your web browser**
2. **Navigate to the application**:
   ```
   http://localhost/school_management_system/
   ```

3. **Login with default Director account**:
   - **Username**: `director`
   - **Password**: `password123`

4. **You should see the Director dashboard** with:
   - Total students across all branches
   - Total branches
   - Quick action buttons for management

## Step 5: Configure Additional Users

After logging in as Director:

1. **Go to Users Management**:
   - Click "Users" in the navigation menu
   - Click "Add New User"

2. **Create Admin users** for each branch:
   - Role: Admin
   - Assign to specific branch (Paradise, Signature, or Kinder Craze)

3. **Create Bursar users**:
   - Role: Bursar
   - Set as "Global Bursar" for access to all branches
   - Or assign to specific branch

4. **Create Teacher users**:
   - Role: Teacher
   - Assign to specific branch

## Step 6: Test the System

1. **Test each user role**:
   - Logout and login as each user type
   - Verify they can only access their assigned features
   - Check branch isolation is working

2. **Add sample data**:
   - Add students through Admin interface
   - Create fee structures through Bursar interface
   - Add academic records through Teacher interface

## Troubleshooting

### Common Issues:

1. **"Connection Error" or "Database not found"**:
   - Make sure MySQL service is running in XAMPP
   - Verify database name is exactly `sara_joy_schools`
   - Check that database was imported successfully

2. **"Access denied" error**:
   - Verify XAMPP MySQL password settings
   - Update database credentials in `config.php` if needed

3. **"Page not found" (404 error)**:
   - Make sure files are in `C:\xampp\htdocs\school_management_system\`
   - Check URL is correct: `http://localhost/school_management_system/`

4. **"Permission denied" errors**:
   - Ensure XAMPP has proper folder permissions
   - Run XAMPP as Administrator if needed

### Database Verification:

To verify database was imported correctly:

1. Go to `http://localhost/phpmyadmin`
2. Click on `sara_joy_schools` database
3. You should see these tables:
   - `branches` (3 records for the campuses)
   - `users` (1 Director account)
   - `students`
   - `academic_records`
   - `financial_records`
   - `fee_structure`

### Default Database Contents:

The database includes:
- **3 Branches**: Paradise Campus, Signature Campus, Kinder Craze Campus
- **1 Director Account**: username `director`, password `password123`
- **All necessary table structures** for the complete system

## Next Steps

After successful installation:

1. **Change default passwords** for security
2. **Add your actual school data**
3. **Configure backup procedures**
4. **Train staff on using the system**

## Support

If you encounter any issues:
1. Check XAMPP services are running
2. Verify database import was successful
3. Ensure correct file permissions
4. Review error messages in browser console

The system is now ready for full operation!
