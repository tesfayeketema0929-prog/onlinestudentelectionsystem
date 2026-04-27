<?php
require __DIR__ . '/config.php';

$conn = get_db_connection();

$settingsStmt = $conn->prepare('SELECT end_time, ranking_limit FROM vote_time WHERE id = 1');
$settingsStmt->execute();
$settingsResult = $settingsStmt->get_result();
$settings = $settingsResult->fetch_assoc() ?: ['end_time' => null, 'ranking_limit' => 3];
$settingsStmt->close();

$rankingLimit = max(1, (int) ($settings['ranking_limit'] ?? 3));
$votingEnded = !empty($settings['end_time']) && strtotime($settings['end_time']) <= time();

$rows = [];
if ($votingEnded) {
    $stmt = $conn->prepare(
        'SELECT c.name, COALESCE(COUNT(v.id), 0) AS total_votes
         FROM candidates c
         LEFT JOIN votes v ON v.candidate_id = c.id
         GROUP BY c.id, c.name
         ORDER BY total_votes DESC, c.name ASC
         LIMIT ?'
    );
    $stmt->bind_param('i', $rankingLimit);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Final Ranking - University E-Voting System</title>
    <link rel="stylesheet" href="assets.css">
</head>
<body>
    <div class="navbar">
        <div>
            <a href="index.php">Home</a>
        </div>
        <div>
            <a href="results.php">Live Results</a>
        </div>
    </div>

    <div class="container">
        <div class="ranking-hero">
            <h1>Final Candidate Ranking</h1>
            <p>Displaying the top <?php echo (int) $rankingLimit; ?> ranked candidates after the voting period closes.</p>
        </div>

        <?php if (!$votingEnded): ?>
            <div class="alert alert-error">Ranking will be available after voting ends.</div>
        <?php elseif (empty($rows)): ?>
            <p>No ranking data is available yet.</p>
        <?php else: ?>
            <div class="ranking-list">
                <?php foreach ($rows as $index => $row): ?>
                    <div class="ranking-card">
                        <div class="ranking-badge"><?php echo h(ranking_label($index + 1)); ?></div>
                        <div class="ranking-details">
                            <h2><?php echo h($row['name']); ?></h2>
                            <p>Total Votes: <strong><?php echo (int) $row['total_votes']; ?></strong></p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <table class="results-table">
                <thead>
                    <tr>
                        <th>Rank</th>
                        <th>Candidate Name</th>
                        <th>Total Votes</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $index => $row): ?>
                        <tr>
                            <td><?php echo h(ranking_label($index + 1)); ?></td>
                            <td><?php echo h($row['name']); ?></td>
                            <td><?php echo (int) $row['total_votes']; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</body>
</html>
