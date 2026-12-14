<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Business-scoped payment verification
|--------------------------------------------------------------------------
| Each landlord business owns one random secret. The code a manager types is
| HMAC-SHA256(secret, business + 30-minute window), so two landlords never
| share a code even in the same window, and the code cannot be derived from
| another business's data.
|
| The landlord is the only role that may read the code (dashboard card). A
| manager who enters it receives a verification *session*: at most 3 hours,
| ended by 20 minutes of inactivity, by logging out, or by revocation.
|
| The secret is stored AES-256-GCM encrypted with a key derived from
| APP_KEY (falling back to PAYMENT_VERIFICATION_SECRET).
*/

const PV_WINDOW_SECONDS = 1800;      // code rotates every 30 minutes
const PV_SESSION_MAX_SECONDS = 10800; // 3 hours absolute
const PV_SESSION_IDLE_SECONDS = 1200; // 20 minutes of inactivity
const PV_COOKIE = 'pay_verify_sid';
const PV_MAX_ATTEMPTS = 5;
const PV_ATTEMPT_WINDOW = 600;

if (!function_exists('pv_timezone')) {
    function pv_timezone(): DateTimeZone
    {
        return new DateTimeZone('Africa/Kampala');
    }
}

if (!function_exists('pv_key')) {
    /** Null when no key is configured, which disables the feature safely. */
    function pv_key(): ?string
    {
        $material = function_exists('app_env') ? app_env('APP_KEY') : '';
        if ($material === '') {
            $material = function_exists('app_env') ? app_env('PAYMENT_VERIFICATION_SECRET') : '';
        }

        if (strlen($material) < 16) {
            return null;
        }

        return hash('sha256', 'urbahan-pv-kek|' . $material, true);
    }
}

if (!function_exists('pv_encrypt')) {
    function pv_encrypt(string $plain): ?string
    {
        $key = pv_key();
        if ($key === null) {
            return null;
        }

        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);

        if ($cipher === false) {
            return null;
        }

        return base64_encode($iv . $tag . $cipher);
    }
}

if (!function_exists('pv_decrypt')) {
    function pv_decrypt(string $payload): ?string
    {
        $key = pv_key();
        if ($key === null) {
            return null;
        }

        $raw = base64_decode($payload, true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }

        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);

        return $plain === false ? null : $plain;
    }
}

if (!function_exists('pv_secret')) {
    /**
     * The business's HMAC secret, created on first use.
     *
     * @return array{secret: string, rotated_at: ?string}
     */
    function pv_secret(PDO $pdo, int $businessId, ?int $createdBy = null): array
    {
        if ($businessId <= 0) {
            throw new RuntimeException('A business is required for verification.');
        }

        $stmt = $pdo->prepare('SELECT secret_cipher, rotated_at FROM business_verification_secrets WHERE admin_id = :a LIMIT 1');
        $stmt->execute([':a' => $businessId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $secret = pv_decrypt((string)$row['secret_cipher']);
            if ($secret !== null && $secret !== '') {
                return ['secret' => $secret, 'rotated_at' => $row['rotated_at'] ?? null];
            }
        }

        $secret = bin2hex(random_bytes(32));
        $cipher = pv_encrypt($secret);
        if ($cipher === null) {
            throw new RuntimeException('Payment verification is not configured on this server.');
        }

        $upsert = $pdo->prepare("
            INSERT INTO business_verification_secrets (admin_id, secret_cipher, created_at, rotated_at, rotated_by)
            VALUES (:a, :cipher, CURRENT_TIMESTAMP, NULL, :by)
            ON CONFLICT(admin_id) DO UPDATE SET
                secret_cipher = excluded.secret_cipher,
                rotated_at = excluded.rotated_at
        ");
        $upsert->execute([':a' => $businessId, ':cipher' => $cipher, ':by' => $createdBy]);

        return ['secret' => $secret, 'rotated_at' => null];
    }
}

if (!function_exists('pv_rotate_secret')) {
    /** Rotate the business secret, invalidating every outstanding code. */
    function pv_rotate_secret(PDO $pdo, int $businessId, int $actorId): void
    {
        $secret = bin2hex(random_bytes(32));
        $cipher = pv_encrypt($secret);
        if ($cipher === null) {
            throw new RuntimeException('Payment verification is not configured on this server.');
        }

        $stmt = $pdo->prepare("
            INSERT INTO business_verification_secrets (admin_id, secret_cipher, created_at, rotated_at, rotated_by)
            VALUES (:a, :cipher, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, :by)
            ON CONFLICT(admin_id) DO UPDATE SET
                secret_cipher = excluded.secret_cipher,
                rotated_at = CURRENT_TIMESTAMP,
                rotated_by = excluded.rotated_by
        ");
        $stmt->execute([':a' => $businessId, ':cipher' => $cipher, ':by' => $actorId]);

        pv_end_sessions($pdo, $businessId, null, 'secret_rotated');
    }
}

if (!function_exists('pv_window_start')) {
    function pv_window_start(?DateTimeImmutable $now = null): DateTimeImmutable
    {
        $tz = pv_timezone();
        $moment = ($now ?? new DateTimeImmutable('now', $tz))->setTimezone($tz);
        $seconds = (int)$moment->format('U');

        return (new DateTimeImmutable('@' . ($seconds - ($seconds % PV_WINDOW_SECONDS))))->setTimezone($tz);
    }
}

if (!function_exists('pv_code_for_window')) {
    function pv_code_for_window(string $secret, int $businessId, DateTimeImmutable $windowStart): string
    {
        $material = 'pv1|' . $businessId . '|' . $windowStart->format('U');
        $digest = hash_hmac('sha256', $material, $secret);

        // 6 digits: 900000 possibilities per business per window.
        $number = (int)(hexdec(substr($digest, 0, 8)) % 900000) + 100000;

        return (string)$number;
    }
}

if (!function_exists('pv_code')) {
    /**
     * The code a landlord reads out, with its rotation time.
     *
     * @return array{code: string, window_start: string, expires_at: string, seconds_left: int}
     */
    function pv_code(PDO $pdo, int $businessId, ?DateTimeImmutable $now = null): array
    {
        $now = ($now ?? new DateTimeImmutable('now', pv_timezone()))->setTimezone(pv_timezone());
        $windowStart = pv_window_start($now);
        $expires = $windowStart->modify('+' . PV_WINDOW_SECONDS . ' seconds');
        $secret = pv_secret($pdo, $businessId);

        return [
            'code' => pv_code_for_window($secret['secret'], $businessId, $windowStart),
            'window_start' => $windowStart->format('Y-m-d H:i:s'),
            'expires_at' => $expires->format('Y-m-d H:i:s'),
            'seconds_left' => max(0, $expires->getTimestamp() - $now->getTimestamp()),
        ];
    }
}

if (!function_exists('pv_code_matches')) {
    /**
     * Accept the current window and the one just before it, so a code that
     * rotates while a manager is typing it still works once.
     */
    function pv_code_matches(PDO $pdo, int $businessId, string $submitted, ?DateTimeImmutable $now = null): bool
    {
        $submitted = preg_replace('/\D+/', '', $submitted) ?? '';
        if (strlen($submitted) !== 6) {
            return false;
        }

        $now = ($now ?? new DateTimeImmutable('now', pv_timezone()))->setTimezone(pv_timezone());
        $secret = pv_secret($pdo, $businessId)['secret'];
        $current = pv_window_start($now);
        $previous = $current->modify('-' . PV_WINDOW_SECONDS . ' seconds');

        return hash_equals(pv_code_for_window($secret, $businessId, $current), $submitted)
            || hash_equals(pv_code_for_window($secret, $businessId, $previous), $submitted);
    }
}

if (!function_exists('pv_cookie_options')) {
    function pv_cookie_options(): array
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (function_exists('app_base_url') && str_starts_with(app_base_url(), 'https://'));

        return [
            'expires' => 0,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Strict',
        ];
    }
}

if (!function_exists('pv_attempts_touch')) {
    /** Simple per-browser throttle on code attempts. */
    function pv_attempts_touch(bool $reset = false): bool
    {
        $now = time();
        $state = is_array($_SESSION['pv_attempts'] ?? null) ? $_SESSION['pv_attempts'] : [];

        if ($reset) {
            $_SESSION['pv_attempts'] = ['count' => 0, 'first' => $now];
            return true;
        }

        $first = (int)($state['first'] ?? $now);
        if (($now - $first) > PV_ATTEMPT_WINDOW) {
            $_SESSION['pv_attempts'] = ['count' => 1, 'first' => $now];
            return true;
        }

        $count = (int)($state['count'] ?? 0) + 1;
        $_SESSION['pv_attempts'] = ['count' => $count, 'first' => $first];

        return $count <= PV_MAX_ATTEMPTS;
    }
}

if (!function_exists('pv_session_open')) {
    /**
     * Exchange a valid code for a verification session for this manager.
     *
     * @return array<string, mixed>
     */
    function pv_session_open(PDO $pdo, int $businessId, int $staffId, string $code): array
    {
        if (!pv_attempts_touch()) {
            throw new RuntimeException('Too many incorrect codes. Wait a few minutes and try again.');
        }

        if (!pv_code_matches($pdo, $businessId, $code)) {
            throw new RuntimeException('That code is not valid. Ask the landlord for the current code.');
        }

        pv_attempts_touch(true);

        $token = bin2hex(random_bytes(32));
        // SQLite timestamps are UTC; expiry is written in the same clock.
        $maxExpiry = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify('+' . PV_SESSION_MAX_SECONDS . ' seconds');

        $stmt = $pdo->prepare("
            INSERT INTO payment_verification_sessions
                (admin_id, staff_id, token_hash, issued_at, expires_at, last_seen_at, ip_address, user_agent)
            VALUES
                (:admin_id, :staff_id, :token_hash, CURRENT_TIMESTAMP, :expires_at, CURRENT_TIMESTAMP, :ip, :ua)
        ");
        $stmt->execute([
            ':admin_id' => $businessId,
            ':staff_id' => $staffId,
            ':token_hash' => hash('sha256', $token),
            ':expires_at' => $maxExpiry->format('Y-m-d H:i:s'),
            ':ip' => substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64),
            ':ua' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ]);

        $sessionId = (int)$pdo->lastInsertId();
        setcookie(PV_COOKIE, $token, pv_cookie_options());
        $_COOKIE[PV_COOKIE] = $token;

        return pv_session_by_id($pdo, $sessionId, $businessId, $staffId) ?? [];
    }
}

if (!function_exists('pv_session_by_id')) {
    function pv_session_by_id(PDO $pdo, int $sessionId, int $businessId, int $staffId): ?array
    {
        $stmt = $pdo->prepare("
            SELECT s.*, a.full_name AS staff_name
            FROM payment_verification_sessions s
            JOIN admins a ON a.id = s.staff_id
            WHERE s.id = :id AND s.admin_id = :admin_id AND s.staff_id = :staff_id
            LIMIT 1
        ");
        $stmt->execute([':id' => $sessionId, ':admin_id' => $businessId, ':staff_id' => $staffId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }
}

if (!function_exists('pv_session_current')) {
    /**
     * The live verification session for this browser, or null. Enforces the
     * 3-hour cap and the 20-minute idle timeout, and slides last_seen forward.
     *
     * @return array<string, mixed>|null
     */
    function pv_session_current(PDO $pdo, ?int $businessId = null, ?int $staffId = null): ?array
    {
        $token = (string)($_COOKIE[PV_COOKIE] ?? '');
        if ($token === '' || strlen($token) !== 64) {
            return null;
        }

        $businessId = $businessId ?? (function_exists('current_business_id') ? current_business_id() : 0);
        $staffId = $staffId ?? (function_exists('current_admin_id') ? (int)current_admin_id() : 0);

        if ($businessId <= 0 || $staffId <= 0) {
            return null;
        }

        $stmt = $pdo->prepare("
            SELECT s.*,
                   a.full_name AS staff_name,
                   strftime('%s', s.expires_at) AS expires_epoch,
                   strftime('%s', s.last_seen_at) AS seen_epoch,
                   strftime('%s', 'now') AS now_epoch
            FROM payment_verification_sessions s
            JOIN admins a ON a.id = s.staff_id AND a.is_active = 1
            WHERE s.token_hash = :hash
              AND s.admin_id = :admin_id
              AND s.staff_id = :staff_id
              AND s.revoked_at IS NULL
            LIMIT 1
        ");
        $stmt->execute([
            ':hash' => hash('sha256', $token),
            ':admin_id' => $businessId,
            ':staff_id' => $staffId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        // Epochs come from SQLite so the comparison never mixes UTC storage
        // with PHP's Africa/Kampala clock.
        $nowEpoch = (int)$row['now_epoch'];
        $expiresEpoch = (int)$row['expires_epoch'];
        $seenEpoch = (int)$row['seen_epoch'];

        if ($nowEpoch >= $expiresEpoch) {
            pv_revoke_session_row($pdo, (int)$row['id'], 'expired');
            return null;
        }

        if (($nowEpoch - $seenEpoch) > PV_SESSION_IDLE_SECONDS) {
            pv_revoke_session_row($pdo, (int)$row['id'], 'idle_timeout');
            return null;
        }

        $touch = $pdo->prepare('UPDATE payment_verification_sessions SET last_seen_at = CURRENT_TIMESTAMP WHERE id = :id');
        $touch->execute([':id' => (int)$row['id']]);

        $row['seconds_left'] = max(0, $expiresEpoch - $nowEpoch);
        $row['idle_seconds_left'] = max(0, PV_SESSION_IDLE_SECONDS - ($nowEpoch - $seenEpoch));

        return $row;
    }
}

if (!function_exists('pv_revoke_session_row')) {
    function pv_revoke_session_row(PDO $pdo, int $sessionId, string $reason): void
    {
        $stmt = $pdo->prepare("
            UPDATE payment_verification_sessions
            SET revoked_at = CURRENT_TIMESTAMP, revoked_reason = :reason
            WHERE id = :id AND revoked_at IS NULL
        ");
        $stmt->execute([':id' => $sessionId, ':reason' => $reason]);
    }
}

if (!function_exists('pv_end_session')) {
    /** End the current browser's session and clear the cookie. */
    function pv_end_session(PDO $pdo, string $reason = 'ended_by_user', ?int $businessId = null, ?int $staffId = null): void
    {
        $current = pv_session_current($pdo, $businessId, $staffId);
        if ($current) {
            pv_revoke_session_row($pdo, (int)$current['id'], $reason);
        }

        setcookie(PV_COOKIE, '', ['expires' => time() - 3600] + pv_cookie_options());
        unset($_COOKIE[PV_COOKIE]);
    }
}

if (!function_exists('pv_end_sessions')) {
    /** Revoke every verification session for a business, optionally one staff member. */
    function pv_end_sessions(PDO $pdo, int $businessId, ?int $staffId = null, string $reason = 'revoked'): int
    {
        $sql = "UPDATE payment_verification_sessions
                SET revoked_at = CURRENT_TIMESTAMP, revoked_reason = :reason
                WHERE admin_id = :admin_id AND revoked_at IS NULL";
        $params = [':reason' => $reason, ':admin_id' => $businessId];

        if ($staffId !== null) {
            $sql .= ' AND staff_id = :staff_id';
            $params[':staff_id'] = $staffId;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount();
    }
}

if (!function_exists('pv_require_session')) {
    /**
     * Guard used by the verification action itself: the caller must hold a
     * live session, and the session must belong to this business and manager.
     *
     * @return array<string, mixed>
     */
    function pv_require_session(PDO $pdo, int $businessId, int $staffId): array
    {
        $session = pv_session_current($pdo, $businessId, $staffId);
        if ($session === null) {
            throw new RuntimeException('Your verification session has ended. Enter the current code again.');
        }

        return $session;
    }
}

if (!function_exists('pv_record_event')) {
    function pv_record_event(PDO $pdo, int $paymentId, int $businessId, int $staffId, ?int $sessionId, string $action): void
    {
        $stmt = $pdo->prepare("
            INSERT INTO payment_verification_events (payment_id, admin_id, staff_id, session_id, action, ip_address)
            VALUES (:payment_id, :admin_id, :staff_id, :session_id, :action, :ip)
        ");
        $stmt->execute([
            ':payment_id' => $paymentId,
            ':admin_id' => $businessId,
            ':staff_id' => $staffId,
            ':session_id' => $sessionId,
            ':action' => $action,
            ':ip' => substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64),
        ]);
    }
}

if (!function_exists('pv_notify_landlord')) {
    /** Tell the landlord that a payment was verified, without asking for approval. */
    function pv_notify_landlord(PDO $pdo, int $businessId, int $tenantId, int $paymentId, string $title, string $body): void
    {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO notifications (tenant_id, admin_id, type, title, body, target_type, target_id, dedupe_key)
                VALUES (:tenant_id, :admin_id, 'payment_verification', :title, :body, 'payment', :payment_id, :dedupe)
            ");
            $stmt->execute([
                ':tenant_id' => $tenantId,
                ':admin_id' => $businessId,
                ':title' => $title,
                ':body' => $body,
                ':payment_id' => $paymentId,
                ':dedupe' => 'pv|' . $paymentId . '|' . $businessId,
            ]);
        } catch (Throwable $ignored) {
            // Notification failure must never block a verification.
        }
    }
}
