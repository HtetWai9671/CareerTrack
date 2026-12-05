<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Ownership-scoped persistence for application notes.
 *
 * Controllers must pass Auth::id() as $userId. Form or URL user ids are never used.
 */
final class Note extends Model
{
    /**
     * @return array<string, mixed>|null
     */
    public function findForUser(int $id, int $userId): ?array
    {
        $statement = $this->db()->prepare(
            'SELECT n.id, n.application_id, n.user_id, n.body, n.created_at, n.updated_at,
                    a.company_name, a.job_title
             FROM notes n
             INNER JOIN applications a
                 ON a.id = n.application_id AND a.user_id = n.user_id
             WHERE n.id = :id AND n.user_id = :user_id
             LIMIT 1'
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forApplication(int $applicationId, int $userId): array
    {
        $statement = $this->db()->prepare(
            'SELECT id, application_id, user_id, body, created_at, updated_at
             FROM notes
             WHERE application_id = :application_id AND user_id = :user_id
             ORDER BY created_at DESC, id DESC'
        );
        $statement->bindValue(':application_id', $applicationId, PDO::PARAM_INT);
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll();

        return $rows;
    }

    /**
     * @param array{body: string} $data
     */
    public function create(int $userId, int $applicationId, array $data): int
    {
        try {
            $statement = $this->db()->prepare(
                'INSERT INTO notes (application_id, user_id, body)
                 VALUES (:application_id, :user_id, :body)'
            );
            $statement->bindValue(':application_id', $applicationId, PDO::PARAM_INT);
            $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $statement->bindValue(':body', $data['body']);
            $statement->execute();

            return (int) $this->db()->lastInsertId();
        } catch (Throwable $exception) {
            throw new RuntimeException('Note could not be created.', 0, $exception);
        }
    }

    /**
     * @param array{body: string} $data
     */
    public function updateForUser(int $id, int $userId, array $data): bool
    {
        if ($this->findForUser($id, $userId) === null) {
            return false;
        }

        try {
            $statement = $this->db()->prepare(
                'UPDATE notes
                 SET body = :body
                 WHERE id = :id AND user_id = :user_id'
            );
            $statement->bindValue(':body', $data['body']);
            $statement->bindValue(':id', $id, PDO::PARAM_INT);
            $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $statement->execute();

            return true;
        } catch (Throwable $exception) {
            throw new RuntimeException('Note could not be updated.', 0, $exception);
        }
    }

    public function deleteForUser(int $id, int $userId): bool
    {
        $statement = $this->db()->prepare(
            'DELETE FROM notes
             WHERE id = :id AND user_id = :user_id'
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount() > 0;
    }
}
