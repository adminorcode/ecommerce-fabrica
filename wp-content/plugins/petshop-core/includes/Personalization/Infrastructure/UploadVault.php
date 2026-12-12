<?php

declare(strict_types=1);

namespace Petshop\Core\Personalization\Infrastructure;

defined('ABSPATH') || exit;

/**
 * Short-lived registry that links an uploaded original to the session that sent
 * it, so the browser never handles server paths.
 */
final class UploadVault
{
    private const PREFIX = 'petshop_pz_upload_';
    private const TTL = 2 * HOUR_IN_SECONDS;

    /**
     * @param array{relative_path: string, mime: string, extension: string, width: int, height: int, hash: string, bytes: int} $file
     */
    public static function store(array $file, int $productId): string
    {
        $token = wp_generate_uuid4();
        $userId = get_current_user_id();
        set_transient(self::PREFIX . $token, [
            'file' => $file,
            'product_id' => $productId,
            'user_id' => $userId > 0 ? $userId : null,
            'session_hash' => SessionIdentity::hash(),
            // Legacy field kept for in-flight tokens created before this shape.
            'owner' => self::legacyOwner(),
        ], self::TTL);

        // A private sidecar survives transient eviction, so expired originals
        // remain discoverable by cron without querying transient internals.
        PrivateStorage::writeBinary('temporary/' . $token . '.json', (string) wp_json_encode([
            'relative_path' => $file['relative_path'], 'expires_at' => time() + self::TTL,
        ]));

        return $token;
    }

    /**
     * @return array{relative_path: string, mime: string, extension: string, width: int, height: int, hash: string, bytes: int}|null
     */
    public static function claim(string $token, int $productId): ?array
    {
        $file = self::peek($token, $productId);
        if ($file !== null) {
            self::discard($token);
        }
        return $file;
    }

    /** Validate without consuming: finalization may fail and must remain retryable. */
    public static function peek(string $token, int $productId): ?array
    {
        if (!PersonalizationRepository::isPublicId($token)) {
            return null;
        }

        $record = get_transient(self::PREFIX . $token);
        if (!is_array($record) || !isset($record['file']) || !is_array($record['file'])) {
            return null;
        }

        if ((int) ($record['product_id'] ?? 0) !== $productId) {
            return null;
        }

        if (!self::ownsRecord($record)) {
            return null;
        }

        /** @var array{relative_path: string, mime: string, extension: string, width: int, height: int, hash: string, bytes: int} $file */
        $file = $record['file'];

        return $file;
    }

    public static function discard(string $token): void
    {
        if (PersonalizationRepository::isPublicId($token)) {
            delete_transient(self::PREFIX . $token);
        }
    }

    /** @return array{candidates: int, deleted: int} */
    public static function cleanupExpired(bool $dryRun = false): array
    {
        $report = ['candidates' => 0, 'deleted' => 0];
        $directory = PrivateStorage::root() . '/temporary';
        if (!is_dir($directory)) {
            return $report;
        }
        foreach (glob($directory . '/*.json') ?: [] as $manifest) {
            $relative = 'temporary/' . basename($manifest);
            $record = json_decode(PrivateStorage::readBinary($relative), true);
            if (!is_array($record) || !is_int($record['expires_at'] ?? null) || $record['expires_at'] > time()) {
                continue;
            }
            $report['candidates']++;
            if (!$dryRun) {
                PrivateStorage::delete((string) $record['relative_path']);
                PrivateStorage::delete($relative);
                self::discard(basename($manifest, '.json'));
                $report['deleted']++;
            }
        }
        return $report;
    }

    /**
     * @param array<string, mixed> $record
     */
    private static function ownsRecord(array $record): bool
    {
        $userId = get_current_user_id();
        $storedUser = isset($record['user_id']) ? (int) $record['user_id'] : 0;

        if ($storedUser > 0) {
            return $userId === $storedUser;
        }

        $session = SessionIdentity::hash();
        $storedSession = isset($record['session_hash']) && is_string($record['session_hash'])
            ? $record['session_hash']
            : null;
        if ($session !== null && $storedSession !== null && hash_equals($storedSession, $session)) {
            return true;
        }

        $legacyOwner = isset($record['owner']) && is_string($record['owner']) ? $record['owner'] : '';
        if ($legacyOwner !== '' && hash_equals($legacyOwner, self::legacyOwner())) {
            return true;
        }

        return false;
    }

    private static function legacyOwner(): string
    {
        $userId = get_current_user_id();
        if ($userId > 0) {
            return 'user:' . $userId;
        }

        $session = SessionIdentity::hash();

        return $session !== null ? 'session:' . $session : '';
    }
}
