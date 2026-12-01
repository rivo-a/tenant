<?php
declare(strict_types=1);

/**
 * 009 — give every room type an owner.
 *
 * Older code inserted templates without admin_id. Those rows were then treated
 * as "shared", so a brand-new landlord saw seven templates belonging to other
 * businesses. Templates are now strictly per business, so ownerless rows must be
 * claimed:
 *
 *   1. by the business whose rooms already use the template, else
 *   2. by the platform account (super admin), so they stay reachable there but
 *      disappear from every landlord's screens.
 *
 * Run: php database/migrations/009_claim_ownerless_room_types.php
 */

require_once __DIR__ . '/../../config/config.php';

$pdo = getDB();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$claimed = 0;
$toPlatform = 0;

$rows = $pdo->query("
    SELECT rt.id,
           (SELECT r.admin_id
              FROM rooms r
             WHERE r.room_type_id = rt.id
               AND r.admin_id IS NOT NULL
             ORDER BY r.id
             LIMIT 1) AS room_owner
    FROM room_types rt
    WHERE rt.admin_id IS NULL
")->fetchAll();

$claim = $pdo->prepare('UPDATE room_types SET admin_id = :owner, owner_id = :owner2 WHERE id = :id');

$platform = (int)$pdo->query("SELECT id FROM admins WHERE role = 'super_admin' ORDER BY id LIMIT 1")->fetchColumn();
if ($platform === 0) {
    $platform = (int)$pdo->query('SELECT id FROM admins ORDER BY id LIMIT 1')->fetchColumn();
}

foreach ($rows as $row) {
    $owner = (int)($row['room_owner'] ?? 0);

    if ($owner > 0) {
        $claim->execute([':owner' => $owner, ':owner2' => $owner, ':id' => (int)$row['id']]);
        $claimed++;
    } elseif ($platform > 0) {
        $claim->execute([':owner' => $platform, ':owner2' => $platform, ':id' => (int)$row['id']]);
        $toPlatform++;
    }
}

echo "claimed by their using business: {$claimed}\n";
echo "assigned to the platform account: {$toPlatform}\n";

$left = (int)$pdo->query('SELECT COUNT(*) FROM room_types WHERE admin_id IS NULL')->fetchColumn();
echo $left === 0 ? "no ownerless templates remain\n" : "WARNING: {$left} ownerless templates remain\n";
