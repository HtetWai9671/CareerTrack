<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Ownership-scoped persistence for job applications.
 *
 * Controllers must pass Auth::id() as $userId. Form or URL user ids are never used.
 */
final class Application extends Model
{
    public const STATUSES = [
        'saved',
        'applied',
        'screening',
        'interview',
        'offer',
        'accepted',
        'rejected',
        'withdrawn',
    ];

    /**
     * Allowlisted ORDER BY fragments. Never built from raw user input.
     */
    public const SORT_ORDERS = [
        'newest' => 'created_at DESC, id DESC',
        'oldest' => 'created_at ASC, id ASC',
        'company_asc' => 'company_name ASC, id ASC',
        'company_desc' => 'company_name DESC, id DESC',
        'deadline_asc' => 'deadline_on IS NULL ASC, deadline_on ASC, id ASC',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function allForUser(int $userId): array
    {
        return $this->searchForUser($userId, $this->defaultFilters(), 1000, 0);
    }

    /**
     * @param array{
     *   q: string,
     *   status: string,
     *   applied_from: ?string,
     *   applied_to: ?string,
     *   sort: string
     * } $filters
     */
    public function countForUserFiltered(int $userId, array $filters): int
    {
        [$whereSql, $bindings] = $this->buildFilterQuery($userId, $filters);

        $statement = $this->db()->prepare(
            'SELECT COUNT(*) AS total
             FROM applications
             WHERE ' . $whereSql
        );
        $this->bindFilterValues($statement, $bindings);
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    /**
     * @param array{
     *   q: string,
     *   status: string,
     *   applied_from: ?string,
     *   applied_to: ?string,
     *   sort: string
     * } $filters
     * @return list<array<string, mixed>>
     */
    public function searchForUser(int $userId, array $filters, int $limit, int $offset): array
    {
        $limit = max(1, $limit);
        $offset = max(0, $offset);

        [$whereSql, $bindings] = $this->buildFilterQuery($userId, $filters);
        $orderBy = self::SORT_ORDERS[$filters['sort']] ?? self::SORT_ORDERS['newest'];

        $statement = $this->db()->prepare(
            'SELECT id, company_name, job_title, location, status, applied_on, deadline_on,
                    salary_min, salary_max, salary_currency, updated_at, created_at
             FROM applications
             WHERE ' . $whereSql . '
             ORDER BY ' . $orderBy . '
             LIMIT :limit OFFSET :offset'
        );
        $this->bindFilterValues($statement, $bindings);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll();

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForUser(int $id, int $userId): ?array
    {
        $statement = $this->db()->prepare(
            'SELECT id, user_id, company_name, job_title, location, job_url,
                    salary_min, salary_max, salary_currency, status, applied_on,
                    deadline_on, description, created_at, updated_at
             FROM applications
             WHERE id = :id AND user_id = :user_id
             LIMIT 1'
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->execute();

        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    public function countForUser(int $userId): int
    {
        $statement = $this->db()->prepare(
            'SELECT COUNT(*) AS total
             FROM applications
             WHERE user_id = :user_id'
        );
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    /**
     * Dashboard counts for one user in a single query.
     *
     * @return array{
     *   total: int,
     *   saved: int,
     *   applied: int,
     *   interview: int,
     *   offer: int,
     *   rejected: int
     * }
     */
    public function statsForUser(int $userId): array
    {
        $statement = $this->db()->prepare(
            'SELECT
                COUNT(*) AS total,
                COALESCE(SUM(status = \'saved\'), 0) AS saved,
                COALESCE(SUM(status = \'applied\'), 0) AS applied,
                COALESCE(SUM(status = \'interview\'), 0) AS interview,
                COALESCE(SUM(status = \'offer\'), 0) AS offer,
                COALESCE(SUM(status = \'rejected\'), 0) AS rejected
             FROM applications
             WHERE user_id = :user_id'
        );
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->execute();

        $row = $statement->fetch();

        return [
            'total' => (int) ($row['total'] ?? 0),
            'saved' => (int) ($row['saved'] ?? 0),
            'applied' => (int) ($row['applied'] ?? 0),
            'interview' => (int) ($row['interview'] ?? 0),
            'offer' => (int) ($row['offer'] ?? 0),
            'rejected' => (int) ($row['rejected'] ?? 0),
        ];
    }

    /**
     * Latest applications for the dashboard. No search/filter overhead.
     *
     * @return list<array<string, mixed>>
     */
    public function recentForUser(int $userId, int $limit = 5): array
    {
        $limit = max(1, min($limit, 50));

        $statement = $this->db()->prepare(
            'SELECT id, company_name, job_title, status, applied_on, created_at
             FROM applications
             WHERE user_id = :user_id
             ORDER BY created_at DESC, id DESC
             LIMIT :limit'
        );
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll();

        return $rows;
    }

    /**
     * @param array{
     *   company_name: string,
     *   job_title: string,
     *   location: ?string,
     *   job_url: ?string,
     *   salary_min: ?int,
     *   salary_max: ?int,
     *   salary_currency: ?string,
     *   status: string,
     *   applied_on: ?string,
     *   deadline_on: ?string,
     *   description: ?string
     * } $data
     */
    public function create(int $userId, array $data): int
    {
        $pdo = $this->db();

        try {
            $pdo->beginTransaction();

            $statement = $pdo->prepare(
                'INSERT INTO applications (
                    user_id, company_name, job_title, location, job_url,
                    salary_min, salary_max, salary_currency, status,
                    applied_on, deadline_on, description
                 ) VALUES (
                    :user_id, :company_name, :job_title, :location, :job_url,
                    :salary_min, :salary_max, :salary_currency, :status,
                    :applied_on, :deadline_on, :description
                 )'
            );
            $this->bindApplicationValues($statement, $data, $userId);
            $statement->execute();

            $applicationId = (int) $pdo->lastInsertId();

            $this->insertStatusHistory(
                $applicationId,
                $userId,
                null,
                $data['status'],
                'Application created.'
            );

            $pdo->commit();

            return $applicationId;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw new RuntimeException('Application could not be created.', 0, $exception);
        }
    }

    /**
     * @param array{
     *   company_name: string,
     *   job_title: string,
     *   location: ?string,
     *   job_url: ?string,
     *   salary_min: ?int,
     *   salary_max: ?int,
     *   salary_currency: ?string,
     *   status: string,
     *   applied_on: ?string,
     *   deadline_on: ?string,
     *   description: ?string
     * } $data
     */
    public function updateForUser(int $id, int $userId, array $data): bool
    {
        $existing = $this->findForUser($id, $userId);

        if ($existing === null) {
            return false;
        }

        $pdo = $this->db();
        $oldStatus = (string) $existing['status'];
        $newStatus = $data['status'];

        try {
            $pdo->beginTransaction();

            $statement = $pdo->prepare(
                'UPDATE applications
                 SET company_name = :company_name,
                     job_title = :job_title,
                     location = :location,
                     job_url = :job_url,
                     salary_min = :salary_min,
                     salary_max = :salary_max,
                     salary_currency = :salary_currency,
                     status = :status,
                     applied_on = :applied_on,
                     deadline_on = :deadline_on,
                     description = :description
                 WHERE id = :id AND user_id = :user_id'
            );
            $this->bindApplicationValues($statement, $data, $userId);
            $statement->bindValue(':id', $id, PDO::PARAM_INT);
            $statement->execute();

            if ($statement->rowCount() === 0 && $oldStatus === $newStatus) {
                // Row existed but values may be unchanged; still success if ownership matched.
            }

            if ($oldStatus !== $newStatus) {
                $this->insertStatusHistory(
                    $id,
                    $userId,
                    $oldStatus,
                    $newStatus,
                    'Status updated.'
                );
            }

            $pdo->commit();

            return true;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw new RuntimeException('Application could not be updated.', 0, $exception);
        }
    }

    public function deleteForUser(int $id, int $userId): bool
    {
        $statement = $this->db()->prepare(
            'DELETE FROM applications
             WHERE id = :id AND user_id = :user_id'
        );
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount() > 0;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function statusHistoryForUser(int $applicationId, int $userId): array
    {
        $statement = $this->db()->prepare(
            'SELECT id, old_status, new_status, note, changed_at
             FROM application_status_history
             WHERE application_id = :application_id AND user_id = :user_id
             ORDER BY changed_at DESC, id DESC'
        );
        $statement->bindValue(':application_id', $applicationId, PDO::PARAM_INT);
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll();

        return $rows;
    }

    /**
     * @return array{q: string, status: string, applied_from: ?string, applied_to: ?string, sort: string}
     */
    private function defaultFilters(): array
    {
        return [
            'q' => '',
            'status' => '',
            'applied_from' => null,
            'applied_to' => null,
            'sort' => 'newest',
        ];
    }

    /**
     * Shared WHERE clause and bindings for filtered COUNT and SELECT queries.
     *
     * @param array{
     *   q: string,
     *   status: string,
     *   applied_from: ?string,
     *   applied_to: ?string,
     *   sort: string
     * } $filters
     * @return array{0: string, 1: array<string, array{value: mixed, type: int}>}
     */
    private function buildFilterQuery(int $userId, array $filters): array
    {
        $where = ['user_id = :user_id'];
        $bindings = [
            ':user_id' => ['value' => $userId, 'type' => PDO::PARAM_INT],
        ];

        $q = trim((string) ($filters['q'] ?? ''));

        if ($q !== '') {
            $like = '%' . $this->escapeLike($q) . '%';
            $where[] = '(company_name LIKE :q_like_company ESCAPE \'\\\\\' OR job_title LIKE :q_like_title ESCAPE \'\\\\\')';
            $bindings[':q_like_company'] = ['value' => $like, 'type' => PDO::PARAM_STR];
            $bindings[':q_like_title'] = ['value' => $like, 'type' => PDO::PARAM_STR];
        }

        $status = (string) ($filters['status'] ?? '');

        if ($status !== '' && in_array($status, self::STATUSES, true)) {
            $where[] = 'status = :status';
            $bindings[':status'] = ['value' => $status, 'type' => PDO::PARAM_STR];
        }

        $appliedFrom = $filters['applied_from'] ?? null;
        $appliedTo = $filters['applied_to'] ?? null;

        if (is_string($appliedFrom) && $appliedFrom !== '') {
            $where[] = 'applied_on >= :applied_from';
            $bindings[':applied_from'] = ['value' => $appliedFrom, 'type' => PDO::PARAM_STR];
        }

        if (is_string($appliedTo) && $appliedTo !== '') {
            $where[] = 'applied_on <= :applied_to';
            $bindings[':applied_to'] = ['value' => $appliedTo, 'type' => PDO::PARAM_STR];
        }

        return [implode(' AND ', $where), $bindings];
    }

    /**
     * @param array<string, array{value: mixed, type: int}> $bindings
     */
    private function bindFilterValues(\PDOStatement $statement, array $bindings): void
    {
        foreach ($bindings as $name => $binding) {
            $statement->bindValue($name, $binding['value'], $binding['type']);
        }
    }

    private function escapeLike(string $value): string
    {
        return str_replace(
            ['\\', '%', '_'],
            ['\\\\', '\\%', '\\_'],
            $value
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function bindApplicationValues(\PDOStatement $statement, array $data, int $userId): void
    {
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':company_name', $data['company_name'], PDO::PARAM_STR);
        $statement->bindValue(':job_title', $data['job_title'], PDO::PARAM_STR);
        $this->bindNullableString($statement, ':location', $data['location']);
        $this->bindNullableString($statement, ':job_url', $data['job_url']);
        $this->bindNullableInt($statement, ':salary_min', $data['salary_min']);
        $this->bindNullableInt($statement, ':salary_max', $data['salary_max']);
        $this->bindNullableString($statement, ':salary_currency', $data['salary_currency']);
        $statement->bindValue(':status', $data['status'], PDO::PARAM_STR);
        $this->bindNullableString($statement, ':applied_on', $data['applied_on']);
        $this->bindNullableString($statement, ':deadline_on', $data['deadline_on']);
        $this->bindNullableString($statement, ':description', $data['description']);
    }

    private function bindNullableString(\PDOStatement $statement, string $param, mixed $value): void
    {
        if ($value === null || $value === '') {
            $statement->bindValue($param, null, PDO::PARAM_NULL);

            return;
        }

        $statement->bindValue($param, (string) $value, PDO::PARAM_STR);
    }

    private function bindNullableInt(\PDOStatement $statement, string $param, mixed $value): void
    {
        if ($value === null || $value === '') {
            $statement->bindValue($param, null, PDO::PARAM_NULL);

            return;
        }

        $statement->bindValue($param, (int) $value, PDO::PARAM_INT);
    }

    private function insertStatusHistory(
        int $applicationId,
        int $userId,
        ?string $oldStatus,
        string $newStatus,
        string $note,
    ): void {
        $statement = $this->db()->prepare(
            'INSERT INTO application_status_history (
                application_id, user_id, old_status, new_status, note
             ) VALUES (
                :application_id, :user_id, :old_status, :new_status, :note
             )'
        );
        $statement->bindValue(':application_id', $applicationId, PDO::PARAM_INT);
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);

        if ($oldStatus === null) {
            $statement->bindValue(':old_status', null, PDO::PARAM_NULL);
        } else {
            $statement->bindValue(':old_status', $oldStatus, PDO::PARAM_STR);
        }

        $statement->bindValue(':new_status', $newStatus, PDO::PARAM_STR);
        $statement->bindValue(':note', $note, PDO::PARAM_STR);
        $statement->execute();
    }
}
