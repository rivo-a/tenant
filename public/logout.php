<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

$adminId = current_admin_id();
$businessId = current_business_id();

/*
 * Logging out ends the payment-verification authorisation immediately, for
 * this browser and for any other browser still holding a token for this
 * manager. A verification session must never outlive its login.
 */
if ($adminId > 0) {
    try {
        pv_end_sessions(getDB(), $businessId > 0 ? $businessId : $adminId, $adminId, 'logout');
        pv_end_session(getDB(), 'logout', $businessId > 0 ? $businessId : 0, $adminId);
    } catch (Throwable $ignored) {
        // Logout must always proceed.
    }
}

if ($adminId > 0 && function_exists('logAudit')) {
    try {
        logAudit($adminId, 'LOGOUT', 'Admin logged out.');
    } catch (Throwable $ignored) {}
}

logout();
