<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Csrf;
use App\Core\Session;

if (session_status() !== PHP_SESSION_ACTIVE) {
    Session::start();
}

echo "===== Csrf =====\n";

$token = Csrf::token();
assert_true(is_string($token) && strlen($token) === 64, 'token_length_64_hex');
assert_true(Csrf::token() === $token, 'token_stable_until_rotate');
assert_true(Csrf::validate($token), 'valid_token_accepted');
assert_true(!Csrf::validate(''), 'empty_token_rejected');
assert_true(!Csrf::validate('deadbeef'), 'wrong_token_rejected');

Csrf::rotate();
$rotated = Csrf::token();
assert_true($rotated !== $token, 'rotate_changes_token');
assert_true(!Csrf::validate($token), 'old_token_invalid_after_rotate');
assert_true(Csrf::validate($rotated), 'new_token_valid');

$failed = test_failures();
echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
