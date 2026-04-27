UNIVERSITY E-VOTING SYSTEM (PHP / MySQL)
========================================

REQUIREMENTS
------------
- XAMPP installed (Apache + MySQL)
- PHP 7.4+ recommended

INSTALLATION
------------
1. Copy the `E-Vote` folder into your XAMPP `htdocs` directory.

2. Create the database:
   - Open phpMyAdmin at `http://localhost/phpmyadmin`
   - Create a new database named `evote_db` (or adjust the name in `config.php`)
   - Import the SQL file:
     - Click the `evote_db` database
     - Go to the `Import` tab
     - Choose `database.sql` from this folder
     - Click `Go`

3. Check DB configuration:
   - Open `config.php` and verify:
       DB_HOST, DB_USER, DB_PASS, DB_NAME
   - For default XAMPP: host `localhost`, user `root`, password empty.

4. Ensure `uploads` directory is writable for candidate photos.

5. (Optional) Excel voter upload:
   - To support .xlsx voter list uploads, install Composer and run in this folder:
       composer install
   - This installs PhpSpreadsheet. Without it, use CSV or TXT for voter uploads.

6. Timezone: In `config.php`, set APP_TIMEZONE to your server/timezone (e.g. 'UTC' or 'Africa/Dar_es_Salaam').
   Voting start/end times are compared using this timezone.

USING THE SYSTEM
----------------
1. Public Home Page:
   - URL: `http://localhost/E-Vote/index.php`
   - Students enter First Name, Second Name, Student ID (BDU######)
   - System validates against the `voters` table, checks the linked email address, and ensures they have not voted.

2. OTP Verification:
   - After successful validation, the system generates a 6-digit OTP.
   - The OTP is sent from `mulukenh724@gmail.com` to the student's email stored in the `voters` table.
   - The student is redirected to `otp_verification.php`.
   - OTP expires after 30 seconds.
   - If the OTP is wrong, the system shows an error.
   - If the OTP expires, the student can use the `Resend OTP` button to receive a new code.
   - Students cannot continue to the vote page until OTP verification is successful.

3. Voting:
   - After successful OTP verification, students are redirected to `vote.php`.
   - All candidates are listed with photo, name, position, and a Vote button.
   - JavaScript confirmation appears before vote submission.
   - After voting, the session is cleared and user is redirected back to Home.

4. View Results:
   - From Home, click "View" to open `results.php`.
   - Shows live vote counts, ranking, and percentage bars (read-only).

5. Ranking Page:
   - From Home, click `Ranking` to open `ranking.php`.
   - The ranking page becomes available after voting has ended.
   - It displays ranked candidates by highest votes first.
   - Default display is Top 3 candidates.
   - Admin can change the number of top candidates shown from the dashboard.

6. Admin Login:
   - From Home, click "Admin" or go directly to `http://localhost/E-Vote/admin/login.php`.
   - Default credentials (from `database.sql`):
       Username: admin
       Password: admin123
   - On first login, admin is forced to change the password, then log in again.

7. Admin Dashboard:
   - Set/Update Voting Time (start and end). Voting is active from start time until end time (server timezone).
   - Set Ranking Display Limit (for example Top 3, Top 5, Top 10).
   - Add Candidates (name, position, optional photo).
   - Manage Candidates: list of current candidates with Delete per row and "Delete All Candidates" (with confirmation).
   - Reset Votes (clears `votes` and resets `has_voted` for all voters).
   - Add Voters manually (full name + student ID + email).
   - Manage Voters: list of current voters with Delete per row and "Delete All Voters" (with confirmation).
   - Upload Voter List:
       - CSV, TXT, or Excel (.xlsx). Excel requires Composer + PhpSpreadsheet (see step 5 above).
       - Format: Full Name in first column, Student ID in second, Email in third
         (e.g. John Doe, BDU150123, john@example.com).

SECURITY NOTES
--------------
- All database operations use prepared statements where user input is involved.
- Admin passwords are stored as bcrypt hashes.
- Voters cannot vote more than once, enforced by `has_voted` flag and server checks.
- Sessions are used for both voters and admin authentication.
- OTP verification is required before a student can access the voting page.

OTP EMAIL SETUP
---------------
- OTP delivery uses PHPMailer with Gmail SMTP.
- Main sender account: `mulukenh724@gmail.com`
- All OTP emails are sent from this one Gmail account.
- Students do not need their own SMTP settings.

SMTP SETTINGS USED
------------------
- Host: `smtp.gmail.com`
- Port: `587`
- Encryption: `TLS`
- Authentication: Gmail App Password

HOW TO CONFIGURE THE GMAIL APP PASSWORD
--------------------------------------
1. Generate a Gmail App Password from the Google account `mulukenh724@gmail.com`.
2. Open PowerShell before starting Apache/PHP.
3. Run:
   `$env:EVOTE_GMAIL_APP_PASSWORD="your-16-character-app-password"`
4. Start Apache from XAMPP and test the OTP flow.

HOW OTP EMAIL WORKS
-------------------
1. Student enters First Name, Second Name, and Student ID.
2. System looks up the matching voter record in the database.
3. System reads the student's email from the `voters` table.
4. System generates a random 6-digit OTP.
5. System sends the OTP email from `mulukenh724@gmail.com`.
6. Student enters the OTP on the verification page.
7. If OTP is correct and still valid, student is allowed to vote.
8. If OTP is invalid or expired, voting is blocked until a valid OTP is entered.

TROUBLESHOOTING OTP EMAIL
-------------------------
- If OTP email fails, the system now shows the actual PHPMailer SMTP error.
- If you see a password/authentication error, check the Gmail App Password.
- If you see a connection error, confirm internet access and that Gmail SMTP is not blocked.
- Make sure the sender email in `config.php` matches the Gmail account used for the App Password.
