<?php
require __DIR__ . '/config.php';

$conn = get_db_connection();

$error = $_SESSION['flash_error'] ?? '';
$success = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_error'], $_SESSION['flash_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = trim($_POST['first_name'] ?? '');
    $secondName = trim($_POST['second_name'] ?? '');
    $studentId = strtoupper(trim($_POST['student_id'] ?? ''));

    if ($firstName === '' || $secondName === '' || $studentId === '') {
        $error = 'Please fill in all fields.';
    } elseif (!preg_match('/^BDU[0-9]{6}$/', $studentId)) {
        // Example format: BDU150XXXX -> enforce BDU + 6 digits
        $error = 'Student ID must follow the format BDU###### (e.g. BDU150123).';
    } else {
        $fullName = $firstName . ' ' . $secondName;

        $stmt = $conn->prepare('SELECT id, full_name, student_id, email, has_voted FROM voters WHERE student_id = ? AND full_name = ?');
        if ($stmt) {
            $stmt->bind_param('ss', $studentId, $fullName);
            $stmt->execute();
            $result = $stmt->get_result();
            $voter = $result->fetch_assoc();
            $stmt->close();

            if (!$voter || empty($voter['email'])) {
                clear_pending_voter_session();
                clear_verified_voter_session();
                $error = 'Invalid user credentials';
            } elseif ((int)$voter['has_voted'] === 1) {
                clear_pending_voter_session();
                clear_verified_voter_session();
                $error = 'You have already voted. Duplicate voting is not allowed.';
            } else {
                clear_pending_voter_session();
                clear_verified_voter_session();

                if (issue_voter_otp($conn, $voter)) {
                    header('Location: otp_verification.php');
                    exit;
                }

                $error = get_last_mail_error() ?: 'Unable to send OTP email right now. Please try again later.';
            }
        } else {
            $error = 'An internal error occurred.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>University E-Voting System - Home</title>
    <link rel="stylesheet" href="assets.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
    <div class="navbar">
        <div>
            <a href="admin/login.php">Admin</a>
        </div>
        <div>
            <a href="results.php">View</a>
        </div>
        <div>
            <a href="ranking.php">Ranking</a>
        </div>
    </div>

    <div class="container">
        <h1>Inustitional E-Voting System</h1>
        <p>Please enter your details to continue to voting.</p>

        <?php if ($error): ?>
            <div class="alert alert-error" id="flash-error"><?php echo h($error); ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success" id="flash-success"><?php echo h($success); ?></div>
        <?php endif; ?>

        <form method="post" action="">
            <div class="form-group">
                <label for="first_name">First Name</label>
                <input type="text" name="first_name" id="first_name" required>
            </div>
            <div class="form-group">
                <label for="second_name">Second Name</label>
                <input type="text" name="second_name" id="second_name" required>
            </div>
            <div class="form-group">
                <label for="student_id">Student ID Number (e.g. BDU150123)</label>
                <input type="text" name="student_id" id="student_id" required>
            </div>
            <button type="submit" class="btn-primary">Continue</button>
        </form>
    </div>
    <script>
        (function() {
            var err = document.getElementById('flash-error');
            var ok = document.getElementById('flash-success');
            if (err && err.textContent.trim()) {
                Swal.fire({ title: 'Error', text: err.textContent.trim(), icon: 'error', confirmButtonColor: '#2563eb' });
            } else if (ok && ok.textContent.trim()) {
                Swal.fire({ title: 'Success', text: ok.textContent.trim(), icon: 'success', confirmButtonColor: '#2563eb' });
            }
        })();
    </script>
</body>
</html>

