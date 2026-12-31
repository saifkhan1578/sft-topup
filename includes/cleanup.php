<?php
declare(strict_types=1);

/**
 * Legacy compatibility stub.
 *
 * Account cleanup is intentionally disabled: registration no longer requires
 * email verification, so an unverified flag must not make an account disposable.
 * Kept as a no-op in case an older include/caller still references this helper.
 */
function cleanup_unverified_users(int $days = 3): void
{
    // Intentionally no-op. Preserve users, wallet balances, tokens, and orders.
}
