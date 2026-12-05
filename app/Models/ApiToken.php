<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use DateInterval;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Opaque API tokens stored as SHA-256 hashes only.
 */
final class ApiToken extends Model
{
    public const DEFAULT_TTL_DAYS = 30;

    /**
     * @return array{plain_token: string, expires_at: string}
     */
    public function createForUser(int $userId, ?string $name = null, int $ttlDays = self::DEFAULT_TTL_DAYS): array
    {
        $plain = bin2hex(random_bytes(32));
        $hash = hash('sha256', $plain);
        $expiresAt = (new DateTimeImmutable('now'))
            ->add(new DateInterval('P' . max(1, $ttlDays) . 'D'))
            ->format('Y-m-d H:i:s');

        try {
            $statement = $this->db()->prepare(
                'INSERT INTO api_tokens (user_id, token_hash, name, expires_at)
                 VALUES (:user_id, :token_hash, :name, :expires_at)'
            );
            $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $statement->bindValue(':token_hash', $hash);
            if ($name === null || $name === '') {
                $statement->bindValue(':name', null, PDO::PARAM_NULL);
            } else {
                $statement->bindValue(':name', $name);
            }
            $statement->bindValue(':expires_at', $expiresAt);
            $statement->execute();
        } catch (Throwable $exception) {
            throw new RuntimeException('API token could not be created.', 0, $exception);
        }

        return [
            'plain_token' => $plain,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * @return array{id: int, user_id: int, expires_at: ?string}|null
     */
    public function findValidByPlainToken(string $plainToken): ?array
    {
        if ($plainToken === '' || strlen($plainToken) > 128) {
            return null;
        }

        $hash = hash('sha256', $plainToken);

        $statement = $this->db()->prepare(
            'SELECT id, user_id, expires_at
             FROM api_tokens
             WHERE token_hash = :token_hash
               AND revoked_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())
             LIMIT 1'
        );
        $statement->bindValue(':token_hash', $hash);
        $statement->execute();

        $row = $statement->fetch();

        if ($row === false) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'expires_at' => $row['expires_at'] !== null ? (string) $row['expires_at'] : null,
        ];
    }

    public function touchLastUsed(int $tokenId): void
    {
        $statement = $this->db()->prepare(
            'UPDATE api_tokens
             SET last_used_at = NOW()
             WHERE id = :id'
        );
        $statement->bindValue(':id', $tokenId, PDO::PARAM_INT);
        $statement->execute();
    }

    public function revokeByPlainToken(string $plainToken): bool
    {
        if ($plainToken === '') {
            return false;
        }

        $hash = hash('sha256', $plainToken);

        $statement = $this->db()->prepare(
            'UPDATE api_tokens
             SET revoked_at = NOW()
             WHERE token_hash = :token_hash
               AND revoked_at IS NULL'
        );
        $statement->bindValue(':token_hash', $hash);
        $statement->execute();

        return $statement->rowCount() > 0;
    }
}
