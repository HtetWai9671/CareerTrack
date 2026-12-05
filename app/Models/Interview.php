<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Ownership-scoped persistence for interviews.
 *
 * Controllers must pass Auth::id() as $userId. Form or URL user ids are never used.
 */
final class Interview extends Model
{
    public const TYPES = [
        'phone',
        'video',
        'onsite',
        'technical',
    ];

    public const OUTCOMES = [
        'scheduled',
        'completed',
        'passed',
        'failed',
        'cancelled',
    ];

    /**
     * @return array<string, mixed>|null
     */
    public function findForUser(int $id, int $userId): ?array
    {
        $statement = $this->db()->prepare(
            'SELECT i.id, i.application_id, i.user_id, i.interview_type, i.scheduled_at,
                    i.location_or_link, i.interviewer_name, i.outcome, i.notes,
                    i.created_at, i.updated_at,
                    a.company_name, a.job_title
             FROM interviews i
             INNER JOIN applications a
                 ON a.id = i.application_id AND a.user_id = i.user_id
             WHERE i.id = :id AND i.user_id = :user_id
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
            'SELECT id, application_id, user_id, interview_type, scheduled_at,
                    location_or_link, interviewer_name, outcome, notes,
                    created_at, updated_at
             FROM interviews
             WHERE application_id = :application_id AND user_id = :user_id
             ORDER BY scheduled_at ASC, id ASC'
        );
        $statement->bindValue(':application_id', $applicationId, PDO::PARAM_INT);
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll();

        return $rows;
    }

    /**
     * Upcoming: scheduled_at >= now and outcome is still scheduled.
     *
     * @return list<array<string, mixed>>
     */
    public function upcomingForUser(int $userId, int $limit = 5): array
    {
        $limit = max(1, min($limit, 100));

        $statement = $this->db()->prepare(
            'SELECT i.id, i.application_id, i.interview_type, i.scheduled_at,
                    i.location_or_link, i.interviewer_name, i.outcome,
                    a.company_name, a.job_title
             FROM interviews i
             INNER JOIN applications a
                 ON a.id = i.application_id AND a.user_id = i.user_id
             WHERE i.user_id = :user_id
               AND i.scheduled_at >= :now
               AND i.outcome = \'scheduled\'
             ORDER BY i.scheduled_at ASC, i.id ASC
             LIMIT :limit'
        );
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':now', $this->now());
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll();

        return $rows;
    }

    /**
     * Past or otherwise non-upcoming interviews.
     *
     * @return list<array<string, mixed>>
     */
    public function pastForUser(int $userId, int $limit = 50): array
    {
        $limit = max(1, min($limit, 200));

        $statement = $this->db()->prepare(
            'SELECT i.id, i.application_id, i.interview_type, i.scheduled_at,
                    i.location_or_link, i.interviewer_name, i.outcome,
                    a.company_name, a.job_title
             FROM interviews i
             INNER JOIN applications a
                 ON a.id = i.application_id AND a.user_id = i.user_id
             WHERE i.user_id = :user_id
               AND (i.scheduled_at < :now OR i.outcome <> \'scheduled\')
             ORDER BY i.scheduled_at DESC, i.id DESC
             LIMIT :limit'
        );
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':now', $this->now());
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll();

        return $rows;
    }

    /**
     * @param array{
     *   interview_type: string,
     *   scheduled_at: string,
     *   location_or_link: ?string,
     *   interviewer_name: ?string,
     *   outcome: string,
     *   notes: ?string
     * } $data
     */
    public function create(int $userId, int $applicationId, array $data): int
    {
        try {
            $statement = $this->db()->prepare(
                'INSERT INTO interviews (
                    application_id, user_id, interview_type, scheduled_at,
                    location_or_link, interviewer_name, outcome, notes
                 ) VALUES (
                    :application_id, :user_id, :interview_type, :scheduled_at,
                    :location_or_link, :interviewer_name, :outcome, :notes
                 )'
            );
            $this->bindInterviewValues($statement, $data);
            $statement->bindValue(':application_id', $applicationId, PDO::PARAM_INT);
            $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $statement->execute();

            return (int) $this->db()->lastInsertId();
        } catch (Throwable $exception) {
            throw new RuntimeException('Interview could not be created.', 0, $exception);
        }
    }

    /**
     * @param array{
     *   interview_type: string,
     *   scheduled_at: string,
     *   location_or_link: ?string,
     *   interviewer_name: ?string,
     *   outcome: string,
     *   notes: ?string
     * } $data
     */
    public function updateForUser(int $id, int $userId, array $data): bool
    {
        if ($this->findForUser($id, $userId) === null) {
            return false;
        }

        try {
            $statement = $this->db()->prepare(
                'UPDATE interviews
                 SET interview_type = :interview_type,
                     scheduled_at = :scheduled_at,
                     location_or_link = :location_or_link,
                     interviewer_name = :interviewer_name,
                     outcome = :outcome,
                     notes = :notes
                 WHERE id = :id AND user_id = :user_id'
            );
            $this->bindInterviewValues($statement, $data);
            $statement->bindValue(':id', $id, PDO::PARAM_INT);
            $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $statement->execute();

            return true;
        } catch (Throwable $exception) {
            throw new RuntimeException('Interview could not be updated.', 0, $exception);
        }
    }

    public function deleteForUser(int $id, int $userId): bool
    {
        $statement = $this->db()->prepare(
            'DELETE FROM interviews
             WHERE id = :id AND user_id = :user_id'
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount() > 0;
    }

    /**
     * @param array{
     *   interview_type: string,
     *   scheduled_at: string,
     *   location_or_link: ?string,
     *   interviewer_name: ?string,
     *   outcome: string,
     *   notes: ?string
     * } $data
     */
    private function bindInterviewValues(\PDOStatement $statement, array $data): void
    {
        $statement->bindValue(':interview_type', $data['interview_type']);
        $statement->bindValue(':scheduled_at', $data['scheduled_at']);

        if ($data['location_or_link'] === null) {
            $statement->bindValue(':location_or_link', null, PDO::PARAM_NULL);
        } else {
            $statement->bindValue(':location_or_link', $data['location_or_link']);
        }

        if ($data['interviewer_name'] === null) {
            $statement->bindValue(':interviewer_name', null, PDO::PARAM_NULL);
        } else {
            $statement->bindValue(':interviewer_name', $data['interviewer_name']);
        }

        $statement->bindValue(':outcome', $data['outcome']);

        if ($data['notes'] === null) {
            $statement->bindValue(':notes', null, PDO::PARAM_NULL);
        } else {
            $statement->bindValue(':notes', $data['notes']);
        }
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
