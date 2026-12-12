<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Rent & payment helpers (single source of truth)
|--------------------------------------------------------------------------
| Every page must derive rent and payment state from these helpers instead
| of re-declaring the COALESCE chain. Precedence stays:
|   tenant override -> room override -> room type default -> 0
| A room rent change clears the inherited tenant snapshots so the room rent
| is what reports, dashboard and payments read next.
*/

if (!function_exists('rent_expression')) {
    function rent_expression(string $tenant = 't', string $room = 'r', string $roomType = 'rt'): string
    {
        return "COALESCE(
            NULLIF({$tenant}.monthly_rent, 0),
            NULLIF({$room}.monthly_rent, 0),
            NULLIF({$roomType}.default_monthly_rent, 0),
            0
        )";
    }
}

if (!function_exists('payment_verified_sql')) {
    /** Money that counts as collected: confirmed or done. */
    function payment_verified_sql(string $payment = 'p'): string
    {
        return "LOWER(COALESCE({$payment}.verification_status, 'done')) IN ('confirmed', 'done')";
    }
}

if (!function_exists('payment_pending_sql')) {
    /** Money recorded but not yet verified. Never counts as collected. */
    function payment_pending_sql(string $payment = 'p'): string
    {
        return "LOWER(COALESCE({$payment}.verification_status, 'done')) = 'pending'";
    }
}

if (!function_exists('payment_reversed_sql')) {
    /** A reversed payment keeps its row but never counts as money. */
    function payment_reversed_sql(string $payment = 'p'): string
    {
        return "LOWER(COALESCE({$payment}.verification_status, 'done')) = 'reversed'";
    }
}

if (!function_exists('payment_month_sql')) {
    /** Billing month a payment is allocated to, not the day it was handed over. */
    function payment_month_sql(string $payment = 'p'): string
    {
        return "COALESCE(NULLIF({$payment}.payment_month, ''), strftime('%Y-%m', {$payment}.payment_date))";
    }
}

if (!function_exists('phone_normalize')) {
    /**
     * One spelling for a Ugandan mobile number so the same tenant is found
     * whether they type "0772 123456", "0772123456" or "+256772123456".
     * Returns '+256XXXXXXXXX' for recognised numbers, '' for blanks, and the
     * digits unchanged when the shape is unfamiliar (international tenants).
     */
    function phone_normalize(?string $phone): string
    {
        $raw = trim((string)$phone);
        if ($raw === '') {
            return '';
        }

        $plus = str_starts_with($raw, '+');
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digits === '') {
            return '';
        }

        // +256 7XX XXX XXX / 256 7XX XXX XXX
        if (str_starts_with($digits, '256') && strlen($digits) === 12) {
            return '+' . $digits;
        }

        // 07XX XXX XXX -> +2567XX XXX XXX
        if (!$plus && strlen($digits) === 10 && str_starts_with($digits, '0')) {
            return '+256' . substr($digits, 1);
        }

        // 7XX XXX XXX, and legacy 0XXXXXXXX entries missing a digit -> +2567XX
        if (!$plus && strlen($digits) === 9) {
            return '+256' . ltrim($digits, '0');
        }

        return $plus ? '+' . $digits : $digits;
    }
}

if (!function_exists('room_types_platform_owner')) {
    /** Platform owner sees every template; everyone else sees only their own. */
    function room_types_platform_owner(): bool
    {
        return function_exists('auth_role') && auth_role() === 'super_admin';
    }
}

if (!function_exists('room_types_visible')) {
    /**
     * Room types a business may use: strictly its own rows. Ownerless rows exist
     * only because older code inserted them without an owner; they belong to the
     * platform account, not to every landlord.
     *
     * @return list<array<string, mixed>>
     */
    function room_types_visible(PDO $pdo, int $adminId): array
    {
        if (room_types_platform_owner()) {
            $stmt = $pdo->prepare("
                SELECT id, name, default_monthly_rent, admin_id
                FROM room_types
                WHERE is_active = 1
                ORDER BY name
            ");
            $stmt->execute();

            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        $stmt = $pdo->prepare("
            SELECT id, name, default_monthly_rent, admin_id
            FROM room_types
            WHERE is_active = 1
              AND admin_id = :admin_id
            ORDER BY name
        ");
        $stmt->execute([':admin_id' => $adminId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('room_type_for_business')) {
    /**
     * Resolve a room type for this business or refuse.
     *
     * $editable = true also requires ownership, so a landlord can never rewrite
     * a shared template or another landlord's pricing.
     *
     * @return array<string, mixed>
     */
    function room_type_for_business(PDO $pdo, int $roomTypeId, int $adminId, bool $editable = false): array
    {
        // Strictly the caller's own template; the platform owner may reach any.
        $isPlatformOwner = room_types_platform_owner();
        $ownership = $isPlatformOwner ? '1 = 1' : 'admin_id = :admin_id';

        $stmt = $pdo->prepare("
            SELECT id, name, default_monthly_rent, admin_id
            FROM room_types
            WHERE id = :id
              AND is_active = 1
              AND {$ownership}
            LIMIT 1
        ");

        /*
         * Bind only the placeholders the final SQL actually contains. SQLite
         * rejects a parameter that has no matching placeholder with
         * "SQLSTATE[HY000]: 25 column index out of range", so passing
         * :admin_id when the platform-owner branch dropped it breaks room
         * creation and bulk rent updates for the platform owner.
         */
        $params = [':id' => $roomTypeId];
        if (!$isPlatformOwner) {
            $params[':admin_id'] = $adminId;
        }

        $stmt->execute($params);
        $type = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$type) {
            throw new RuntimeException($editable
                ? 'That room type is not yours to change.'
                : 'That room type is not available to your business.');
        }

        return $type;
    }
}

if (!function_exists('room_rent_month')) {
    /** Normalise a date to the first day of its month at midnight. */
    function room_rent_month(DateTimeImmutable $date): DateTimeImmutable
    {
        return $date
            ->setDate((int)$date->format('Y'), (int)$date->format('n'), 1)
            ->setTime(0, 0);
    }
}

if (!function_exists('rent_months_due')) {
    /**
     * Number of billing months a tenant owes for, from move-in to $asOf inclusive.
     * Returns 0 when the tenancy starts after $asOf.
     */
    function rent_months_due(?string $moveInDate, DateTimeImmutable $asOf): int
    {
        $raw = trim((string)$moveInDate);
        if ($raw === '') {
            return 1;
        }

        /*
         * Both ends are normalised to the application timezone before the
         * diff. Without this, a CLI script or a caller in another zone can
         * land on a different month boundary and bill one month too few.
         */
        $appTimezone = new DateTimeZone('Africa/Kampala');

        try {
            $start = room_rent_month((new DateTimeImmutable($raw))->setTimezone($appTimezone));
        } catch (Throwable $ignored) {
            return 1;
        }

        $end = room_rent_month($asOf->setTimezone($appTimezone));
        if ($start > $end) {
            return 0;
        }

        $diff = $start->diff($end);

        return max(1, ((int)$diff->y * 12) + (int)$diff->m + 1);
    }
}

if (!function_exists('rent_add_months')) {
    function rent_add_months(DateTimeImmutable $from, int $months): DateTimeImmutable
    {
        return room_rent_month($from)->modify('+' . max(0, $months) . ' months');
    }
}

if (!function_exists('clear_room_tenant_rent_snapshots')) {
    /**
     * Active tenants in a room inherit the new room rent.
     * Snapshot is cleared rather than overwritten so the room stays authoritative.
     *
     * @return int number of tenants updated
     */
    function clear_room_tenant_rent_snapshots(PDO $pdo, int $roomId, int $adminId): int
    {
        if ($roomId <= 0 || $adminId <= 0) {
            return 0;
        }

        $stmt = $pdo->prepare("
            UPDATE tenants
            SET monthly_rent = NULL,
                updated_at = CURRENT_TIMESTAMP
            WHERE room_id = :room_id
              AND admin_id = :admin_id
              AND LOWER(COALESCE(status, 'active')) = 'active'
              AND exit_date IS NULL
              AND monthly_rent IS NOT NULL
              AND COALESCE(rent_is_override, 0) = 0
        ");
        $stmt->execute([':room_id' => $roomId, ':admin_id' => $adminId]);

        return (int)$stmt->rowCount();
    }
}

if (!function_exists('clear_room_type_tenant_rent_snapshots')) {
    /**
     * After a room type template rent changes, active tenants in rooms of that
     * type fall back to the template rent (unless the room carries its own).
     *
     * @return int number of tenants updated
     */
    function clear_room_type_tenant_rent_snapshots(PDO $pdo, int $roomTypeId, int $adminId): int
    {
        if ($roomTypeId <= 0 || $adminId <= 0) {
            return 0;
        }

        $stmt = $pdo->prepare("
            UPDATE tenants
            SET monthly_rent = NULL,
                updated_at = CURRENT_TIMESTAMP
            WHERE admin_id = :admin_id
              AND LOWER(COALESCE(status, 'active')) = 'active'
              AND exit_date IS NULL
              AND monthly_rent IS NOT NULL
              AND COALESCE(rent_is_override, 0) = 0
              AND room_id IN (
                  SELECT r.id
                  FROM rooms r
                  WHERE r.room_type_id = :room_type_id
                    AND r.admin_id = :room_admin_id
                    AND r.monthly_rent IS NULL
              )
        ");
        $stmt->execute([
            ':admin_id' => $adminId,
            ':room_type_id' => $roomTypeId,
            ':room_admin_id' => $adminId,
        ]);

        return (int)$stmt->rowCount();
    }
}
