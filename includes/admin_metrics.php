<?php
declare(strict_types=1);

function admin_revenue_window_summary(PDO $pdo, int $windowSeconds, ?int $asOf = null): array
{
    if ($windowSeconds <= 0) {
        throw new InvalidArgumentException('The revenue window must be positive.');
    }

    $endTime = $asOf ?? time();
    $windowStart = gmdate('Y-m-d H:i:s', $endTime - $windowSeconds);
    $windowEnd = gmdate('Y-m-d H:i:s', $endTime);
    $statement = $pdo->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(amount), 0) AS revenue
        FROM orders
        WHERE status IN ('paid', 'delivered')
          AND paid_at >= ?
          AND paid_at <= ?");
    $statement->execute([$windowStart, $windowEnd]);
    $summary = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'total' => (int) ($summary['total'] ?? 0),
        'revenue' => (int) ($summary['revenue'] ?? 0),
    ];
}
