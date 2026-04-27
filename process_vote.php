<?php
require __DIR__ . '/config.php';

$conn = get_db_connection();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

if (!isset($_SESSION['voter_id']) || empty($_SESSION['otp_verified'])) {
    $_SESSION['flash_error'] = 'Session expired or OTP verification is missing. Please enter your details again.';
    header('Location: index.php');
    exit;
}

$voterId = (int)$_SESSION['voter_id'];
$candidateId = isset($_POST['candidate_id']) ? (int)$_POST['candidate_id'] : 0;

// Check voting time window (server time in APP_TIMEZONE)
$now = voting_now();
$timeStmt = $conn->prepare('SELECT start_time, end_time FROM vote_time WHERE id = 1');
$timeStmt->execute();
$timeRes = $timeStmt->get_result();
$timeRow = $timeRes->fetch_assoc();
$timeStmt->close();

if ($timeRow) {
    $startTime = $timeRow['start_time'];
    $endTime = $timeRow['end_time'];
    if ($startTime !== null && $startTime !== '' && $now < $startTime) {
        $_SESSION['flash_error'] = 'Voting has not started yet.';
        header('Location: index.php');
        exit;
    }
    if ($endTime !== null && $endTime !== '' && $now > $endTime) {
        $_SESSION['flash_error'] = 'Voting has ended.';
        header('Location: index.php');
        exit;
    }
}

// Ensure voter exists and has not voted
$stmt = $conn->prepare('SELECT has_voted FROM voters WHERE id = ?');
$stmt->bind_param('i', $voterId);
$stmt->execute();
$res = $stmt->get_result();
$voter = $res->fetch_assoc();
$stmt->close();

if (!$voter) {
    $_SESSION['flash_error'] = 'Voter not found.';
    header('Location: index.php');
    exit;
}

if ((int)$voter['has_voted'] === 1) {
    $_SESSION['flash_error'] = 'You have already voted.';
    header('Location: index.php');
    exit;
}

// Ensure candidate exists
$stmt = $conn->prepare('SELECT id FROM candidates WHERE id = ?');
$stmt->bind_param('i', $candidateId);
$stmt->execute();
$res = $stmt->get_result();
$candidate = $res->fetch_assoc();
$stmt->close();

if (!$candidate) {
    $_SESSION['flash_error'] = 'Selected candidate not found.';
    header('Location: index.php');
    exit;
}

// Record vote and mark voter as has_voted in a transaction
$conn->begin_transaction();

try {
    $voteStmt = $conn->prepare('INSERT INTO votes (voter_id, candidate_id) VALUES (?, ?)');
    $voteStmt->bind_param('ii', $voterId, $candidateId);
    $voteStmt->execute();
    $voteStmt->close();

    $updateStmt = $conn->prepare('UPDATE voters SET has_voted = 1 WHERE id = ?');
    $updateStmt->bind_param('i', $voterId);
    $updateStmt->execute();
    $updateStmt->close();

    $conn->commit();

    // Clear voter session so they cannot vote again
    clear_verified_voter_session();
    $_SESSION['flash_success'] = 'Your vote has been recorded successfully.';
} catch (Exception $e) {
    $conn->rollback();
    $_SESSION['flash_error'] = 'An error occurred while saving your vote. Please contact the administrator.';
}

header('Location: index.php');
exit;

