<?php

declare(strict_types=1);

/**
 * Ownership and API token lifecycle against careertrack_test only.
 *
 * Requires: CLI, RUN_DB_TESTS=1, config/config.test.php with name=careertrack_test.
 * Does not create or drop databases.
 *
 * Run: RUN_DB_TESTS=1 php tests/db/ownership_and_tokens.php
 */

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Database;
use App\Models\ApiToken;
use App\Models\Application;
use App\Models\Interview;
use App\Models\Note;
use App\Models\User;

require_db_test_config();

echo "===== DB ownership and tokens =====\n";

$pdo = Database::connection();
$suffix = bin2hex(random_bytes(4));
$emailA = "test16_a_{$suffix}@example.com";
$emailB = "test16_b_{$suffix}@example.com";
$userIds = [];
$applicationIds = [];
$tokenPlain = null;

try {
    $userModel = new User();
    $hash = password_hash('TestPass16!', PASSWORD_DEFAULT);
    assert_true(is_string($hash) && $hash !== '', 'password_hash_ok');

    $idA = $userModel->create('Test16 A', $emailA, (string) $hash);
    $idB = $userModel->create('Test16 B', $emailB, (string) $hash);
    $userIds = [$idA, $idB];
    assert_true($idA > 0 && $idB > 0, 'users_created');

    $apps = new Application();
    $appA = $apps->create($idA, [
        'company_name' => 'Acme',
        'job_title' => 'Dev',
        'location' => null,
        'job_url' => null,
        'salary_min' => null,
        'salary_max' => null,
        'salary_currency' => null,
        'status' => 'saved',
        'applied_on' => null,
        'deadline_on' => null,
        'description' => null,
    ]);
    $applicationIds[] = $appA;
    assert_true($appA > 0, 'application_created_for_a');

    $history = $apps->statusHistoryForUser($appA, $idA);
    assert_true(is_array($history) && count($history) >= 1, 'status_history_on_create');

    assert_true($apps->findForUser($appA, $idB) === null, 'idor_application_hidden_from_b');
    assert_true($apps->findForUser($appA, $idA) !== null, 'owner_can_read_application');

    $apps->updateForUser($appA, $idA, [
        'company_name' => 'Acme',
        'job_title' => 'Dev',
        'location' => null,
        'job_url' => null,
        'salary_min' => null,
        'salary_max' => null,
        'salary_currency' => null,
        'status' => 'applied',
        'applied_on' => null,
        'deadline_on' => null,
        'description' => null,
    ]);
    $history2 = $apps->statusHistoryForUser($appA, $idA);
    assert_true(count($history2) >= 2, 'status_history_on_change');

    $interviews = new Interview();
    $interviewId = $interviews->create($idA, $appA, [
        'interview_type' => 'phone',
        'scheduled_at' => date('Y-m-d H:i:s', time() + 86400),
        'location_or_link' => null,
        'interviewer_name' => null,
        'outcome' => 'scheduled',
        'notes' => null,
    ]);
    assert_true($interviewId > 0, 'interview_created');
    assert_true($interviews->findForUser($interviewId, $idB) === null, 'idor_interview_hidden');
    assert_true($interviews->findForUser($interviewId, $idA) !== null, 'owner_reads_interview');

    $notes = new Note();
    $noteId = $notes->create($idA, $appA, ['body' => 'Step16 note']);
    assert_true($noteId > 0, 'note_created');
    assert_true($notes->findForUser($noteId, $idB) === null, 'idor_note_hidden');
    assert_true($notes->findForUser($noteId, $idA) !== null, 'owner_reads_note');

    $tokens = new ApiToken();
    $created = $tokens->createForUser($idA, 'step16', 1);
    $tokenPlain = $created['plain_token'];
    $found = $tokens->findValidByPlainToken($tokenPlain);
    assert_true(is_array($found) && (int) $found['user_id'] === $idA, 'token_valid_after_issue');

    assert_true($tokens->revokeByPlainToken($tokenPlain), 'token_revoked');
    assert_true($tokens->findValidByPlainToken($tokenPlain) === null, 'revoked_token_invalid');

    // Expired token: insert directly with past expires_at.
    $plainExp = bin2hex(random_bytes(32));
    $hashExp = hash('sha256', $plainExp);
    $stmt = $pdo->prepare(
        'INSERT INTO api_tokens (user_id, token_hash, name, expires_at)
         VALUES (:user_id, :token_hash, :name, :expires_at)'
    );
    $stmt->execute([
        ':user_id' => $idA,
        ':token_hash' => $hashExp,
        ':name' => 'expired',
        ':expires_at' => date('Y-m-d H:i:s', time() - 60),
    ]);
    assert_true($tokens->findValidByPlainToken($plainExp) === null, 'expired_token_invalid');
} catch (Throwable $e) {
    echo 'FAIL db_suite_exception: ' . $e->getMessage() . "\n";
    $GLOBALS['careertrack_test_failed']++;
} finally {
    // Cleanup only inside careertrack_test (already gated).
    try {
        if (Database::configuredName() === 'careertrack_test') {
            $pdo = Database::connection();
            foreach ($userIds as $uid) {
                $del = $pdo->prepare('DELETE FROM users WHERE id = :id');
                $del->execute([':id' => $uid]);
            }
            // Cascade removes applications/interviews/notes/tokens.
            $pdo->prepare(
                "DELETE FROM users WHERE email LIKE 'test16\\_%@example.com'"
            )->execute();
        }
    } catch (Throwable $cleanupError) {
        echo 'FAIL cleanup: ' . $cleanupError->getMessage() . "\n";
        $GLOBALS['careertrack_test_failed']++;
    }
    Database::useConfigPath(null);
}

$failed = test_failures();
echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
