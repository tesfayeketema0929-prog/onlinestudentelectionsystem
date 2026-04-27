<?php
require __DIR__ . '/config.php';

$conn = get_db_connection();

if (!isset($_SESSION['pending_voter_id'])) {
    $_SESSION['flash_error'] = 'Please enter your details first.';
    header('Location: index.php');
    exit;
}

$error = '';
$success = '';
$pendingVoterId = (int) $_SESSION['pending_voter_id'];
$pendingEmail = $_SESSION['pending_voter_email'] ?? '';
$maskedEmail = $pendingEmail !== '' ? mask_email($pendingEmail) : '';
$expiresAt = $_SESSION['pending_otp_expires_at'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'verify';

    if ($action === 'resend') {
        $stmt = $conn->prepare('SELECT id, full_name, student_id, email, has_voted FROM voters WHERE id = ?');
        $stmt->bind_param('i', $pendingVoterId);
        $stmt->execute();
        $result = $stmt->get_result();
        $voter = $result->fetch_assoc();
        $stmt->close();

        if (!$voter || empty($voter['email'])) {
            clear_pending_voter_session();
            $_SESSION['flash_error'] = 'Invalid user credentials';
            header('Location: index.php');
            exit;
        }

        if ((int) $voter['has_voted'] === 1) {
            clear_pending_voter_session();
            $_SESSION['flash_error'] = 'You have already voted. Duplicate voting is not allowed.';
            header('Location: index.php');
            exit;
        }

        if (issue_voter_otp($conn, $voter)) {
            $success = 'A new OTP has been sent to your email address.';
            $expiresAt = $_SESSION['pending_otp_expires_at'] ?? '';
            $maskedEmail = mask_email($voter['email']);
        } else {
            $error = get_last_mail_error() ?: 'Unable to send a new OTP at the moment. Please try again.';
        }
    } else {
        $enteredOtp = trim($_POST['otp_code'] ?? '');
        if (!preg_match('/^[0-9]{6}$/', $enteredOtp)) {
            $error = 'Please enter a valid 6-digit OTP.';
        } else {
            $record = get_pending_otp_record($conn, $pendingVoterId);

            if (!$record) {
                $error = 'OTP not found. Please request a new OTP.';
            } elseif (strtotime($record['expires_at']) < time()) {
                delete_pending_otp($conn, $pendingVoterId);
                $_SESSION['pending_otp_expires_at'] = '';
                $error = 'OTP expired. Please request a new OTP.';
            } elseif (!hash_equals($record['otp_hash'], hash('sha256', $enteredOtp))) {
                $error = 'Incorrect OTP. Please try again.';
            } else {
                $stmt = $conn->prepare('SELECT id, full_name, student_id, has_voted FROM voters WHERE id = ?');
                $stmt->bind_param('i', $pendingVoterId);
                $stmt->execute();
                $result = $stmt->get_result();
                $voter = $result->fetch_assoc();
                $stmt->close();

                if (!$voter) {
                    clear_pending_voter_session();
                    delete_pending_otp($conn, $pendingVoterId);
                    $_SESSION['flash_error'] = 'Invalid user credentials';
                    header('Location: index.php');
                    exit;
                }

                if ((int) $voter['has_voted'] === 1) {
                    clear_pending_voter_session();
                    delete_pending_otp($conn, $pendingVoterId);
                    $_SESSION['flash_error'] = 'You have already voted. Duplicate voting is not allowed.';
                    header('Location: index.php');
                    exit;
                }

                $_SESSION['voter_id'] = $voter['id'];
                $_SESSION['voter_name'] = $voter['full_name'];
                $_SESSION['voter_student_id'] = $voter['student_id'];
                $_SESSION['otp_verified'] = true;

                delete_pending_otp($conn, $pendingVoterId);
                clear_pending_voter_session();

                header('Location: vote.php');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>OTP Verification - University E-Voting System</title>
    <link rel="stylesheet" href="assets.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
    <div class="navbar">
        <div>
            <a href="index.php">Back to Home</a>
        </div>
        <div>
            <span>OTP Verification</span>
        </div>
    </div>

    <div class="container otp-container">
        <div class="otp-panel">
            <h1>Verify Your Identity</h1>
            <p>An OTP has been sent to <strong><?php echo h($maskedEmail); ?></strong>. Enter the 6-digit code below to continue to the voting page.</p>

            <?php if ($error): ?>
                <div class="alert alert-error" id="otp-error"><?php echo h($error); ?></div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success" id="otp-success"><?php echo h($success); ?></div>
            <?php endif; ?>

            <div class="otp-timer-box">
                <span>OTP expires in:</span>
                <strong id="otp-countdown">00:30</strong>
            </div>

            <form method="post" action="">
                <input type="hidden" name="action" value="verify">
                <div class="form-group">
                    <label for="otp_code">OTP Code</label>
                    <input type="text" name="otp_code" id="otp_code" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" required>
                </div>
                <button type="submit" class="btn-primary">Verify</button>
            </form>

            <form method="post" action="" class="otp-resend-form">
                <input type="hidden" name="action" value="resend">
                <button type="submit" class="btn-secondary" id="resend-btn" disabled>Resend OTP</button>
            </form>
        </div>
    </div>

    <script>
        (function() {
            var errorEl = document.getElementById('otp-error');
            var successEl = document.getElementById('otp-success');
            if (errorEl && errorEl.textContent.trim()) {
                Swal.fire({ title: 'Error', text: errorEl.textContent.trim(), icon: 'error', confirmButtonColor: '#2563eb' });
            } else if (successEl && successEl.textContent.trim()) {
                Swal.fire({ title: 'Success', text: successEl.textContent.trim(), icon: 'success', confirmButtonColor: '#2563eb' });
            }

            var expiry = <?php echo json_encode($expiresAt !== '' ? date('c', strtotime($expiresAt)) : null); ?>;
            var display = document.getElementById('otp-countdown');
            var resendBtn = document.getElementById('resend-btn');
            if (!display || !resendBtn) {
                return;
            }

            function pad(num) {
                return num < 10 ? '0' + num : String(num);
            }

            function tick() {
                if (!expiry) {
                    display.textContent = '00:00';
                    resendBtn.disabled = false;
                    return;
                }

                var diff = Math.max(0, Math.floor((new Date(expiry) - new Date()) / 1000));
                var minutes = Math.floor(diff / 60);
                var seconds = diff % 60;
                display.textContent = pad(minutes) + ':' + pad(seconds);
                resendBtn.disabled = diff > 0;
            }

            tick();
            setInterval(tick, 1000);
        })();
    </script>
</body>
</html>
