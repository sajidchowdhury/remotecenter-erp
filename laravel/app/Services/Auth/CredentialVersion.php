<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Credential Version — Phase 3.
 * Replicates legacy core/CredentialVersion.php behavior.
 *
 * A monotonic counter on the users table. When bumped (on password change,
 * role change, or admin force-logout), all other sessions for that user
 * are invalidated because the session's stored credential_version no longer
 * matches the DB value. Comparison uses hash_equals() for constant-time.
 *
 * PERF: The session already stores credential_version. Instead of querying
 * the DB on every single request, we cache the DB value for 60 seconds.
 * Credential changes are rare (password/role changes), so 60s staleness
 * is acceptable — the bump() method clears the cache immediately.
 */
class CredentialVersion
{
    /**
     * Fetch the current credential_version for a user.
     */
    public static function fetch(int $userId): ?string
    {
        try {
            $version = DB::table('users')
                ->where('id', $userId)
                ->value('credential_version');
            return $version !== null ? (string) $version : null;
        } catch (\Throwable $e) {
            Log::error('CredentialVersion::fetch failed', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Bump the credential_version (invalidates all other sessions).
     * Called on password change, role change, or admin force-logout.
     */
    public static function bump(int $userId): void
    {
        try {
            DB::table('users')
                ->where('id', $userId)
                ->update([
                    'credential_version' => DB::raw('credential_version + 1'),
                    'updated_at' => now(),
                ]);

            // Clear the cached version so the next isValid() call
            // fetches the fresh value from DB.
            Cache::forget("cred_ver:{$userId}");
        } catch (\Throwable $e) {
            Log::error('CredentialVersion::bump failed', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Check if the session's stored version matches the DB version.
     * Uses hash_equals() for constant-time comparison.
     *
     * PERF: Caches the DB value for 60 seconds to avoid a DB query on
     * every authenticated request. The cache is cleared on bump().
     */
    public static function isValid(int $userId, string $sessionVersion): bool
    {
        if ($sessionVersion === '') {
            return false;
        }

        $currentVersion = Cache::remember("cred_ver:{$userId}", 60, function () use ($userId) {
            return self::fetch($userId);
        });

        if ($currentVersion === null) {
            return false;
        }

        return hash_equals($currentVersion, $sessionVersion);
    }
}
