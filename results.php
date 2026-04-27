<?php
require __DIR__ . '/config.php';

$conn = get_db_connection();

// Fetch vote counts per candidate
$sql = "
    SELECT c.id,
           c.name,
           c.position,
           COALESCE(COUNT(v.id), 0) AS votes
    FROM candidates c
    LEFT JOIN votes v ON v.candidate_id = c.id
    GROUP BY c.id, c.name, c.position
    ORDER BY votes DESC, c.name ASC
";

$result = $conn->query($sql);
$rows = [];
$totalVotes = 0;

if ($result) {
    while ($r = $result->fetch_assoc()) {
        $rows[] = $r;
        $totalVotes += (int)$r['votes'];
    }
}

// Voting end time for countdown (ISO 8601 for JS)
$voteEndTime = null;
$voteEndTs = null;
$vtRes = $conn->query('SELECT end_time FROM vote_time WHERE id = 1');
if ($vtRes && ($row = $vtRes->fetch_assoc()) && !empty($row['end_time'])) {
    $voteEndTime = $row['end_time'];
    $voteEndTs = strtotime($voteEndTime);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Live Results - University E-Voting System</title>
    <link rel="stylesheet" href="assets.css">
    <?php if ($voteEndTime): ?>
    <script>
        window.VOTE_END_ISO = <?php echo json_encode(date('c', $voteEndTs)); ?>;
    </script>
    <?php endif; ?>
</head>
<body>
    <div class="navbar">
        <div>
            <a href="admin/login.php">Admin</a>
        </div>
        <div>
            <a href="index.php">View</a>
        </div>
        <div>
            <a href="ranking.php">Ranking</a>
        </div>
    </div>

    <div class="container">
        <h1>Live Voting Results</h1>
        <p>This page is read-only. Refresh the page to see updated results.</p>

        <?php if ($voteEndTime): ?>
        <div class="countdown-box" id="countdown-box">
            <strong>Voting Ends In:</strong> <span id="countdown-display">--:--:--</span>
        </div>
        <?php else: ?>
        <div class="countdown-box" id="countdown-box" style="display:none;">
            <strong>Voting Ends In:</strong> <span id="countdown-display">--:--:--</span>
        </div>
        <?php endif; ?>

        <?php if (empty($rows)): ?>
            <p>No candidates or votes yet.</p>
        <?php else: ?>
            <table class="results-table">
                <thead>
                    <tr>
                        <th>Rank</th>
                        <th>Candidate</th>
                        <th>Position</th>
                        <th>Votes</th>
                        <th>Share</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $index => $row): ?>
                        <?php
                            $votes = (int)$row['votes'];
                            $percent = $totalVotes > 0 ? round(($votes / $totalVotes) * 100) : 0;
                        ?>
                        <tr>
                            <td><?php echo h(ranking_label($index + 1)); ?></td>
                            <td><?php echo h($row['name']); ?></td>
                            <td><?php echo h($row['position']); ?></td>
                            <td><?php echo $votes; ?></td>
                            <td>
                                <?php echo $percent; ?>%
                                <div class="progress-bar-container">
                                    <div class="progress-bar" style="width: <?php echo $percent; ?>%;"></div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <script>
        (function() {
            if (typeof window.VOTE_END_ISO === 'undefined') return;
            var endDate = new Date(window.VOTE_END_ISO);
            var box = document.getElementById('countdown-box');
            var display = document.getElementById('countdown-display');
            if (!box || !display) return;
            box.style.display = 'block';

            function pad(n) { return n < 10 ? '0' + n : n; }

            function tick() {
                var now = new Date();
                if (now >= endDate) {
                    display.textContent = 'Voting has ended.';
                    display.parentElement.innerHTML = '<strong>Voting has ended.</strong>';
                    return;
                }
                var diff = Math.floor((endDate - now) / 1000);
                var h = Math.floor(diff / 3600);
                var m = Math.floor((diff % 3600) / 60);
                var s = diff % 60;
                display.textContent = pad(h) + ':' + pad(m) + ':' + pad(s);
            }

            tick();
            setInterval(tick, 1000);
        })();
    </script>
</body>
</html>

