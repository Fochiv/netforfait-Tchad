<?php
declare(strict_types=1);

final class BizConnectPayApiException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly string $correlationId,
        public readonly string $providerCode = '',
        public readonly bool $operatorMismatch = false,
    ) {
        parent::__construct('BizConnectPay request failed.');
    }
}

final class UnconfirmedPriorPaymentException extends RuntimeException
{
    public function __construct(public readonly string $clientReference)
    {
        parent::__construct('A previous payment attempt has no confirmed result.');
    }
}

function bizconnectpay_environment(): string
{
    $environment = strtoupper(trim((string) app_config('BIZCONNECTPAY_ENVIRONMENT', 'SANDBOX')));
    if (!in_array($environment, ['SANDBOX', 'LIVE'], true)) {
        throw new RuntimeException('Payment environment must be SANDBOX or LIVE.');
    }
    return $environment;
}

function bizconnectpay_credentials(): ?array
{
    $prefix = bizconnectpay_environment() === 'LIVE' ? 'BIZCONNECTPAY_LIVE_' : 'BIZCONNECTPAY_';
    $clientId = app_config($prefix . 'CLIENT_ID');
    $clientSecret = app_config($prefix . 'CLIENT_SECRET');
    if (!is_string($clientId) || trim($clientId) === ''
        || !is_string($clientSecret) || trim($clientSecret) === '') {
        return null;
    }
    return ['client_id' => $clientId, 'client_secret' => $clientSecret];
}

function bizconnectpay_webhook_secret(): string
{
    $key = bizconnectpay_environment() === 'LIVE'
        ? 'BIZCONNECTPAY_LIVE_WEBHOOK_SECRET'
        : 'BIZCONNECTPAY_WEBHOOK_SECRET';
    return (string) app_config($key, '');
}

function bizconnectpay_configured(): bool
{
    try {
        return bizconnectpay_credentials() !== null && bizconnectpay_webhook_secret() !== '';
    } catch (Throwable) {
        return false;
    }
}

function chad_payment_method_label(string $method): ?string
{
    $normalized = strtolower(trim($method));
    if (str_contains($normalized, 'airtel')) {
        return 'Airtel Money';
    }
    if (str_contains($normalized, 'moov')) {
        return 'Moov Money';
    }
    return null;
}

function bcp_request(string $method, string $path, ?array $payload = null, ?string $idempotencyKey = null, ?string $token = null): array
{
    $base = 'https://api.bizconnectpay.com/api/v1';
    if ($path === '/auth/application/token') {
        $base = 'https://account.bizconnectpay.com/api/v1';
    }
    $requestLabel = match (true) {
        $path === '/auth/application/token' => 'auth_token',
        $path === '/services' => 'services',
        $path === '/payments' => 'create_payment',
        str_starts_with($path, '/payments/') => 'payment_status',
        default => 'other',
    };
    $handle = curl_init($base . $path);
    if ($handle === false) {
        error_log('[BizConnectPay] ' . $requestLabel . ' could not initialize cURL.');
        throw new RuntimeException('Payment service unavailable.');
    }

    $correlationBytes = random_bytes(16);
    $correlationBytes[6] = chr((ord($correlationBytes[6]) & 0x0f) | 0x40);
    $correlationBytes[8] = chr((ord($correlationBytes[8]) & 0x3f) | 0x80);
    $correlationHex = bin2hex($correlationBytes);
    $correlationId = sprintf(
        '%s-%s-%s-%s-%s',
        substr($correlationHex, 0, 8),
        substr($correlationHex, 8, 4),
        substr($correlationHex, 12, 4),
        substr($correlationHex, 16, 4),
        substr($correlationHex, 20, 12)
    );
    $headers = ['Accept: application/json', 'Content-Type: application/json'];
    $headers[] = 'X-Correlation-ID: ' . $correlationId;
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($idempotencyKey !== null) {
        $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
    }
    curl_setopt_array($handle, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_POSTFIELDS => $payload !== null ? json_encode($payload, JSON_THROW_ON_ERROR) : null,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $body = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $curlErrno = curl_errno($handle);
    curl_close($handle);
    $data = is_string($body) ? json_decode($body, true) : null;
    $errorDetails = is_array($data['data']['error'] ?? null)
        ? $data['data']['error']
        : (is_array($data['error'] ?? null) ? $data['error'] : []);
    $responseCorrelationId = $data['meta']['correlation_id'] ?? null;
    if (!is_string($responseCorrelationId) || $responseCorrelationId === '') {
        $responseCorrelationId = $correlationId;
    }
    $providerCode = preg_replace('/[^A-Za-z0-9_.-]/', '', (string) ($errorDetails['code'] ?? '')) ?? '';
    $providerMessage = is_string($errorDetails['message'] ?? null) ? $errorDetails['message'] : '';
    $operatorMismatch = stripos($providerMessage, 'operator mismatch') !== false;
    if (!is_string($body) || $status < 200 || $status >= 300) {
        error_log(sprintf(
            '[BizConnectPay] %s request failed: HTTP %d, cURL errno %d, correlation_id=%s, provider_code=%s.',
            $requestLabel,
            $status,
            $curlErrno,
            $responseCorrelationId,
            $providerCode !== '' ? $providerCode : 'none'
        ));
        if ($operatorMismatch) {
            throw new BizConnectPayApiException($status, $responseCorrelationId, $providerCode, true);
        }
        throw new BizConnectPayApiException($status, $responseCorrelationId, $providerCode);
    }
    if (!is_array($data)) {
        error_log(sprintf(
            '[BizConnectPay] %s returned invalid JSON (HTTP %d, correlation_id=%s).',
            $requestLabel,
            $status,
            $responseCorrelationId
        ));
        throw new RuntimeException('Payment service unavailable.');
    }
    if (($data['success'] ?? false) !== true) {
        error_log(sprintf(
            '[BizConnectPay] %s returned success=false (HTTP %d, correlation_id=%s, provider_code=%s).',
            $requestLabel,
            $status,
            $responseCorrelationId,
            $providerCode !== '' ? $providerCode : 'none'
        ));
        throw new BizConnectPayApiException($status, $responseCorrelationId, $providerCode, $operatorMismatch);
    }
    return $data;
}

function bcp_access_token(): string
{
    $environment = bizconnectpay_environment();
    $credentials = bizconnectpay_credentials();
    if ($credentials === null || bizconnectpay_webhook_secret() === '') {
        throw new RuntimeException('Payment service is not configured.');
    }
    $cacheKey = 'bcp_access_token_' . strtolower($environment);
    $pdo = db();
    $statement = $pdo->prepare('SELECT cache_value, expires_at FROM app_cache WHERE cache_key = ?');
    $statement->execute([$cacheKey]);
    $cached = $statement->fetch();
    if (is_array($cached) && (int) $cached['expires_at'] > time() + 60) {
        return (string) $cached['cache_value'];
    }

    $response = bcp_request('POST', '/auth/application/token', $credentials);
    $accessToken = $response['data']['access_token'] ?? null;
    $expiresIn = (int) ($response['data']['expires_in'] ?? 3600);
    if (!is_string($accessToken) || $accessToken === '' || ($response['data']['environment'] ?? '') !== $environment) {
        throw new RuntimeException('Payment service unavailable.');
    }
    $expiresAt = time() + max(120, $expiresIn - 120);
    $save = $pdo->prepare('DELETE FROM app_cache WHERE cache_key = ?');
    $save->execute([$cacheKey]);
    $save = $pdo->prepare('INSERT INTO app_cache (cache_key, cache_value, expires_at) VALUES (?, ?, ?)');
    $save->execute([$cacheKey, $accessToken, $expiresAt]);
    return $accessToken;
}

function bcp_services(): array
{
    if (!bizconnectpay_configured()) {
        return [];
    }
    $cacheKey = 'bcp_services_td_v1_' . strtolower(bizconnectpay_environment());
    $pdo = db();
    $statement = $pdo->prepare('SELECT cache_value, expires_at FROM app_cache WHERE cache_key = ?');
    $statement->execute([$cacheKey]);
    $cached = $statement->fetch();
    if (is_array($cached) && (int) $cached['expires_at'] > time()) {
        $services = json_decode((string) $cached['cache_value'], true);
        if (is_array($services)) {
            return $services;
        }
    }
    $response = bcp_request('GET', '/services', null, null, bcp_access_token());
    $all = $response['data']['services'] ?? [];
    $services = [];
    foreach (is_array($all) ? $all : [] as $service) {
        if (($service['country']['code'] ?? '') === 'TD'
            && ($service['currency']['code'] ?? '') === 'XAF'
            && ($service['operation'] ?? '') === 'COLLECTION'
            && ($service['method_type'] ?? '') === 'MOBILE_MONEY'
            && ($service['available'] ?? false) === true) {
            $method = (string) ($service['payment_method'] ?? '');
            $label = chad_payment_method_label($method);
            if ($label !== null) {
                $services[$method] = $label;
            }
        }
    }
    $statement = $pdo->prepare('DELETE FROM app_cache WHERE cache_key = ?');
    $statement->execute([$cacheKey]);
    $statement = $pdo->prepare('INSERT INTO app_cache (cache_key, cache_value, expires_at) VALUES (?, ?, ?)');
    $statement->execute([$cacheKey, json_encode($services, JSON_THROW_ON_ERROR), time() + 300]);
    return $services;
}

function normalize_chad_phone(string $phone): ?string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (str_starts_with($digits, '00235')) {
        $national = substr($digits, 5);
    } elseif (str_starts_with($digits, '235')) {
        $national = substr($digits, 3);
    } else {
        $national = $digits;
    }
    if (!preg_match('/^[679][0-9]{7}$/', $national)) {
        return null;
    }
    return '+235' . $national;
}

function bcp_local_order_status(string $providerStatus): string
{
    return match (strtoupper(trim($providerStatus))) {
        'CREATED', 'PENDING', 'PROCESSING', 'REQUIRES_ACTION' => 'pending_payment',
        'COMPLETED' => 'paid',
        'FAILED', 'CANCELLED', 'EXPIRED' => 'failed',
        'UNKNOWN' => 'payment_unknown',
        default => 'payment_unknown',
    };
}

function create_mobile_money_order(
    int $packageId,
    string $customerPhone,
    string $paymentPhone,
    string $method,
    string $requestToken,
    bool $confirmUncertainPrevious = false
): array
{
    $pdo = db();
    if (!preg_match('/^[a-f0-9]{32}$/', $requestToken)) {
        throw new InvalidArgumentException('Rechargez la page puis réessayez.');
    }
    $statement = $pdo->prepare('SELECT id, `operator`, price, data_volume, validity, description FROM packages WHERE id = ? AND active = 1');
    $statement->execute([$packageId]);
    $package = $statement->fetch();
    if (!is_array($package)) {
        throw new InvalidArgumentException('Ce forfait n’est plus disponible.');
    }
    if (chad_payment_method_label($method) === null) {
        throw new InvalidArgumentException('Choisissez un moyen de paiement.');
    }
    $normalizedCustomer = normalize_chad_phone($customerPhone);
    $normalizedPayer = normalize_chad_phone($paymentPhone);
    if ($normalizedCustomer === null || $normalizedPayer === null) {
        throw new InvalidArgumentException('Vérifiez le numéro tchadien saisi.');
    }

    $clientReference = 'GD' . strtoupper($requestToken);
    $existingQuery = $pdo->prepare('SELECT id, package_id, amount, customer_phone, payment_phone, payment_method, status, payment_intent_id, redirect_url FROM orders WHERE client_reference = ?');
    $existingQuery->execute([$clientReference]);
    $existing = $existingQuery->fetch();
    if (is_array($existing)) {
        if ((int) $existing['package_id'] !== (int) $package['id']
            || (int) $existing['amount'] !== (int) $package['price']
            || (string) $existing['customer_phone'] !== $normalizedCustomer
            || (string) $existing['payment_phone'] !== $normalizedPayer
            || (string) $existing['payment_method'] !== $method) {
            if ($existing['status'] === 'payment_unknown'
                && (!is_string($existing['payment_intent_id']) || $existing['payment_intent_id'] === '')) {
                throw new UnconfirmedPriorPaymentException($clientReference);
            }
            throw new InvalidArgumentException('Rechargez la page pour démarrer une autre commande.');
        }
        if (in_array($existing['status'], ['paid', 'delivered', 'failed'], true)
            || is_string($existing['payment_intent_id']) && $existing['payment_intent_id'] !== '') {
            return [
                'client_reference' => $clientReference,
                'redirect_url' => is_string($existing['redirect_url']) ? $existing['redirect_url'] : null,
            ];
        }
    }

    if (!$confirmUncertainPrevious) {
        $unresolvedQuery = $pdo->prepare("SELECT client_reference FROM orders
            WHERE payment_phone = ?
              AND payment_method = ?
              AND status = 'payment_unknown'
              AND payment_intent_id IS NULL
              AND client_reference <> ?
            ORDER BY id DESC
            LIMIT 1");
        $unresolvedQuery->execute([$normalizedPayer, $method, $clientReference]);
        $unresolvedReference = $unresolvedQuery->fetchColumn();
        if (is_string($unresolvedReference) && $unresolvedReference !== '') {
            throw new UnconfirmedPriorPaymentException($unresolvedReference);
        }
    }

    $services = bcp_services();
    if (!isset($services[$method])) {
        throw new RuntimeException('Ce moyen de paiement n’est pas disponible pour le moment.');
    }

    $createdAt = gmdate('Y-m-d H:i:s');
    $packageName = $package['data_volume'] . ' · ' . $package['validity'];
    if (!is_array($existing)) {
        $statement = $pdo->prepare("INSERT INTO orders
            (client_reference, package_id, `operator`, package_name, amount, customer_phone, payment_phone, payment_method, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending_payment', ?)");
        $statement->execute([
            $clientReference,
            (int) $package['id'],
            (string) $package['operator'],
            $packageName,
            (int) $package['price'],
            $normalizedCustomer,
            $normalizedPayer,
            $method,
            $createdAt,
        ]);
        $orderId = (int) $pdo->lastInsertId();
    } else {
        $orderId = (int) $existing['id'];
    }

    try {
        $result = bcp_request('POST', '/payments', [
            'amount' => (string) (int) $package['price'],
            'currency' => 'XAF',
            'country' => 'TD',
            'operation' => 'COLLECTION',
            'payment_method' => $method,
            'payer' => ['phone_number' => $normalizedPayer, 'lang' => lang()],
            'description' => 'Forfait ' . operator_label((string) $package['operator']) . ' ' . $packageName,
            'metadata' => ['client_reference' => $clientReference],
        ], $clientReference, bcp_access_token());
        $data = $result['data'] ?? [];
        $intentId = $data['id'] ?? null;
        $reference = $data['reference'] ?? null;
        $apiAmount = (float) ($data['amount'] ?? -1);
        $apiStatus = (string) ($data['status'] ?? '');
        $invalidResponseFields = [];
        if (!is_string($intentId) || $intentId === '') $invalidResponseFields[] = 'id';
        if (!is_string($reference) || $reference === '') $invalidResponseFields[] = 'reference';
        if ($apiAmount !== (float) (int) $package['price']) $invalidResponseFields[] = 'amount';
        if (($data['country'] ?? '') !== 'TD') $invalidResponseFields[] = 'country';
        if (($data['currency'] ?? '') !== 'XAF') $invalidResponseFields[] = 'currency';
        if (($data['operation'] ?? '') !== 'COLLECTION') $invalidResponseFields[] = 'operation';
        if (($data['payment_method'] ?? '') !== $method) $invalidResponseFields[] = 'payment_method';
        if (($data['environment'] ?? '') !== bizconnectpay_environment()) $invalidResponseFields[] = 'environment';
        if ($apiStatus === '') $invalidResponseFields[] = 'status';
        if ($invalidResponseFields) {
            error_log('[BizConnectPay] create_payment response rejected; invalid fields: ' . implode(',', $invalidResponseFields) . '.');
            throw new RuntimeException('Payment service unavailable.');
        }
        $redirect = $data['redirect_url'] ?? null;
        if (is_string($redirect) && !str_starts_with($redirect, 'https://')) {
            $redirect = null;
        }
        $savedStatus = bcp_local_order_status($apiStatus);
        $save = $pdo->prepare('UPDATE orders SET status = ?, paid_at = ?, payment_intent_id = ?, payment_reference = ?, provider_reference = ?, redirect_url = ? WHERE id = ?');
        $save->execute([
            $savedStatus,
            $savedStatus === 'paid' ? gmdate('Y-m-d H:i:s') : null,
            $intentId,
            $reference,
            is_string($data['provider_reference'] ?? null) ? $data['provider_reference'] : null,
            $redirect,
            $orderId,
        ]);
        return ['client_reference' => $clientReference, 'redirect_url' => $redirect];
    } catch (Throwable $error) {
        // Definitive 4xx responses mean the provider rejected the request; 5xx
        // and connection failures remain uncertain and must not be retried blindly.
        $rejected = $error instanceof BizConnectPayApiException
            && $error->httpStatus >= 400
            && $error->httpStatus < 500;
        $pending = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ? AND payment_intent_id IS NULL');
        $pending->execute([$rejected ? 'failed' : 'payment_unknown', $orderId]);
        throw $error;
    }
}

function refresh_mobile_money_order_status(array $order): void
{
    $currentStatus = (string) ($order['status'] ?? '');
    if (!in_array($currentStatus, ['pending_payment', 'payment_unknown'], true)) {
        return;
    }

    $intentId = (string) ($order['payment_intent_id'] ?? '');
    $clientReference = (string) ($order['client_reference'] ?? '');
    if ($intentId === '' || $clientReference === '') {
        return;
    }

    $response = bcp_request('GET', '/payments/' . rawurlencode($intentId), null, null, bcp_access_token());
    $data = $response['data'] ?? null;
    if (!is_array($data)
        || ($data['id'] ?? '') !== $intentId
        || ($data['environment'] ?? '') !== bizconnectpay_environment()
        || ($data['country'] ?? '') !== 'TD'
        || ($data['currency'] ?? '') !== 'XAF'
        || ($data['operation'] ?? '') !== 'COLLECTION'
        || ($data['payment_method'] ?? '') !== (string) ($order['payment_method'] ?? '')
        || (float) ($data['amount'] ?? -1) !== (float) (int) ($order['amount'] ?? 0)) {
        throw new RuntimeException('Payment status could not be verified.');
    }

    $metadata = $data['metadata'] ?? null;
    $apiReference = is_array($metadata) ? ($metadata['client_reference'] ?? null) : null;
    if (is_string($apiReference) && $apiReference !== '' && !hash_equals($clientReference, $apiReference)) {
        throw new RuntimeException('Payment status could not be verified.');
    }

    $providerStatus = (string) ($data['status'] ?? '');
    if ($providerStatus === '') {
        throw new RuntimeException('Payment status could not be verified.');
    }
    $newStatus = bcp_local_order_status($providerStatus);
    $update = db()->prepare("UPDATE orders
        SET status = ?, paid_at = ?
        WHERE id = ? AND status IN ('pending_payment', 'payment_unknown')");
    $update->execute([
        $newStatus,
        $newStatus === 'paid' ? gmdate('Y-m-d H:i:s') : null,
        (int) ($order['id'] ?? 0),
    ]);
}

