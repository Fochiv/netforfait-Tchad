<?php
declare(strict_types=1);

function admin_refresh_pending_payment_batch(PDO $pdo, int $afterId, int $maxId, callable $refresh): array
{
    if ($afterId < 0 || $maxId < 0) {
        throw new InvalidArgumentException('The order cursor cannot be negative.');
    }

    // Process one payment per HTTP request to stay within shared-hosting timeouts.
    // The upper ID bound prevents newly created orders from extending the run.
    $statement = $pdo->prepare("SELECT id, client_reference, amount, payment_method, payment_intent_id, status
        FROM orders
        WHERE id > ?
          AND id <= ?
          AND status IN ('pending_payment', 'payment_unknown')
          AND payment_intent_id IS NOT NULL
          AND payment_intent_id <> ''
        ORDER BY id ASC
        LIMIT 1");
    $statement->execute([$afterId, $maxId]);
    $order = $statement->fetch(PDO::FETCH_ASSOC);

    if (!is_array($order)) {
        return ['processed' => 0, 'errors' => 0, 'cursor' => $afterId, 'has_more' => false];
    }

    $cursor = (int) $order['id'];
    $errors = 0;
    try {
        $refresh($order);
    } catch (Throwable) {
        $errors = 1;
    }

    $remaining = $pdo->prepare("SELECT COUNT(*)
        FROM orders
        WHERE id > ?
          AND id <= ?
          AND status IN ('pending_payment', 'payment_unknown')
          AND payment_intent_id IS NOT NULL
          AND payment_intent_id <> ''");
    $remaining->execute([$cursor, $maxId]);

    return [
        'processed' => 1,
        'errors' => $errors,
        'cursor' => $cursor,
        'has_more' => (int) $remaining->fetchColumn() > 0,
    ];
}
