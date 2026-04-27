<?php
require __DIR__ . '/config.php';

$conn = get_db_connection();

if (!isset($_SESSION['voter_id']) || empty($_SESSION['otp_verified'])) {
    $_SESSION['flash_error'] = 'Please complete OTP verification first.';
    header('Location: index.php');
    exit;
}

// Check voting time window (server time in APP_TIMEZONE)
$now = voting_now();
$timeStmt = $conn->prepare('SELECT start_time, end_time FROM vote_time WHERE id = 1');
$timeStmt->execute();
$timeRes = $timeStmt->get_result();
$timeRow = $timeRes->fetch_assoc();
$timeStmt->close();

$timeError = '';
if ($timeRow) {
    $startTime = $timeRow['start_time'];
    $endTime = $timeRow['end_time'];
    if ($startTime !== null && $startTime !== '' && $now < $startTime) {
        $timeError = 'Voting has not started yet.';
    } elseif ($endTime !== null && $endTime !== '' && $now > $endTime) {
        $timeError = 'Voting has ended.';
    }
}

// Load candidates
$candidates = [];
$candRes = $conn->query('SELECT id, name, position, photo_path FROM candidates ORDER BY position, name');
if ($candRes) {
    while ($row = $candRes->fetch_assoc()) {
        $candidates[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Vote - University E-Voting System</title>
    <link rel="stylesheet" href="assets.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        function confirmVote(candidateId) {
            var form = document.getElementById('vote-form-' + candidateId);
            if (!form) return false;
            Swal.fire({
                title: 'Confirm your vote',
                text: 'Are you sure you want to vote for this candidate?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#2563eb',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Yes, I am sure'
            }).then(function(result) {
                if (result.isConfirmed) form.submit();
            });
            return false;
        }
        document.addEventListener('DOMContentLoaded', function() {
            var errEl = document.getElementById('vote-time-error');
            if (errEl && errEl.getAttribute('data-msg')) {
                Swal.fire({ title: 'Notice', text: errEl.getAttribute('data-msg'), icon: 'warning', confirmButtonColor: '#2563eb' });
            }
        });
    </script>
</head>
<body>
    <div class="navbar">
        <div>
            <a href="index.php">Back to Home</a>
        </div>
        <div>
            <span><?php echo h($_SESSION['voter_name'] ?? ''); ?> (<?php echo h($_SESSION['voter_student_id'] ?? ''); ?>)</span>
        </div>
    </div>

    <div class="container">
        <h1>Vote for Your Candidate</h1>

        <?php if ($timeError): ?>
            <div class="alert alert-error" id="vote-time-error" data-msg="<?php echo h($timeError); ?>"><?php echo h($timeError); ?></div>
        <?php endif; ?>

        <?php if (empty($candidates)): ?>
            <p>No candidates are available at the moment.</p>
        <?php else: ?>
            <div class="candidate-grid">
                <?php foreach ($candidates as $candidate): ?>
                    <div class="candidate-card">
                        <?php if (!empty($candidate['photo_path']) && file_exists(__DIR__ . '/' . $candidate['photo_path'])): ?>
                            <img src="<?php echo h($candidate['photo_path']); ?>" alt="<?php echo h($candidate['name']); ?>">
                        <?php else: ?>
                            <img src="https://via.placeholder.com/300x200?text=No+Photo" alt="No photo">
                        <?php endif; ?>
                        <h3><?php echo h($candidate['name']); ?></h3>
                        <p><?php echo h($candidate['position']); ?></p>
                        <?php if (!$timeError): ?>
                            <form id="vote-form-<?php echo (int)$candidate['id']; ?>" method="post" action="process_vote.php">
                                <input type="hidden" name="candidate_id" value="<?php echo (int)$candidate['id']; ?>">
                                <button type="button" class="btn-primary" onclick="confirmVote(<?php echo (int)$candidate['id']; ?>)">Vote</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>

