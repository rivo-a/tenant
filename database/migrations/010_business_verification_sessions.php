<?php
declare(strict_types=1);

/**
 * Business-scoped payment verification, verification sessions, password reset.
 *
 * Run from the project root:
 *   php database/migrations/010_business_verification_sessions.php
 */

$dbFile = dirname(__DIR__) . '/tenant_system.db';
$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');

$changes = [];

try {
    $pdo->beginTransaction();

    // One verification secret per landlord business. Stored encrypted: the
    // secret is an HMAC key, so a database copy must not expose it directly.
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS business_verification_secrets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            admin_id INTEGER NOT NULL UNIQUE,
            secret_cipher TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            rotated_at DATETIME NULL,
            rotated_by INTEGER NULL,
            FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
        )
    ");

    // A manager's temporary authorisation, not a login session.
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payment_verification_sessions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            admin_id INTEGER NOT NULL,
            staff_id INTEGER NOT NULL,
            token_hash TEXT NOT NULL UNIQUE,
            issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            expires_at DATETIME NOT NULL,
            last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            revoked_at DATETIME NULL,
            revoked_reason TEXT NULL,
            ip_address TEXT NULL,
            user_agent TEXT NULL,
            FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE,
            FOREIGN KEY (staff_id) REFERENCES admins(id) ON DELETE CASCADE
        )
    ");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_pv_sessions_staff_active ON payment_verification_sessions(admin_id, staff_id, revoked_at)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_pv_sessions_expiry ON payment_verification_sessions(expires_at)');

    // Who actually approved what, independent of the payment row.
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payment_verification_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            payment_id INTEGER NOT NULL,
            admin_id INTEGER NOT NULL,
            staff_id INTEGER NOT NULL,
            session_id INTEGER NULL,
            action TEXT NOT NULL,
            ip_address TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE CASCADE,
            FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
        )
    ");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_pv_events_payment ON payment_verification_events(payment_id, created_at)');

    // Password reset tokens are stored hashed with SHA-256, never in the clear.
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS password_resets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            admin_id INTEGER NOT NULL,
            token_hash TEXT NOT NULL UNIQUE,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            ip_address TEXT NULL,
            FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
        )
    ");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_password_resets_admin ON password_resets(admin_id, expires_at)');

    $pdo->exec(
        'CREATE INDEX IF NOT EXISTS idx_payments_pending_business
         ON payments(admin_id, verification_status, payment_date)'
    );

    $pdo->commit();
    $changes[] = 'Schema created: business_verification_secrets, payment_verification_sessions, payment_verification_events, password_resets';
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

foreach ($changes as $change) {
    echo $change . PHP_EOL;
}
echo "Business verification migration complete." . PHP_EOL;
