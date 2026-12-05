<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Exceptions\DuplicateEmailException;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Persistence for the users table.
 *
 * Controllers must not send password_hash into views, flash data, or logs.
 */
final class User extends Model
{
    /**
     * @return array{id: int|string, name: string, email: string, created_at: string}|null
     */
    public function findByEmail(string $email): ?array
    {
        $statement = $this->db()->prepare(
            'SELECT id, name, email, created_at
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $statement->bindValue(':email', $email, PDO::PARAM_STR);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Login lookup. Includes password_hash for password_verify() only.
     *
     * @return array{id: int|string, name: string, email: string, password_hash: string}|null
     */
    public function findForLogin(string $email): ?array
    {
        $statement = $this->db()->prepare(
            'SELECT id, name, email, password_hash
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $statement->bindValue(':email', $email, PDO::PARAM_STR);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    public function create(string $name, string $email, string $passwordHash): int
    {
        try {
            $statement = $this->db()->prepare(
                'INSERT INTO users (name, email, password_hash)
                 VALUES (:name, :email, :password_hash)'
            );
            $statement->bindValue(':name', $name, PDO::PARAM_STR);
            $statement->bindValue(':email', $email, PDO::PARAM_STR);
            $statement->bindValue(':password_hash', $passwordHash, PDO::PARAM_STR);
            $statement->execute();
        } catch (PDOException $exception) {
            if ($this->isDuplicateEmailError($exception)) {
                throw new DuplicateEmailException('Email already registered.', 0, $exception);
            }

            throw new RuntimeException('User could not be created.', 0, $exception);
        }

        return (int) $this->db()->lastInsertId();
    }

    public function updatePasswordHash(int $userId, string $passwordHash): void
    {
        if ($userId < 1) {
            throw new RuntimeException('User could not be updated.');
        }

        try {
            $statement = $this->db()->prepare(
                'UPDATE users
                 SET password_hash = :password_hash
                 WHERE id = :id'
            );
            $statement->bindValue(':password_hash', $passwordHash, PDO::PARAM_STR);
            $statement->bindValue(':id', $userId, PDO::PARAM_INT);
            $statement->execute();
        } catch (PDOException $exception) {
            throw new RuntimeException('Password hash could not be updated.', 0, $exception);
        }
    }

    private function isDuplicateEmailError(PDOException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;

        return (int) $driverCode === 1062;
    }
}
