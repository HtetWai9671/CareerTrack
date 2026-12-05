<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\LoginPassword;

echo "===== LoginPassword =====\n";

assert_true(LoginPassword::MIN_LENGTH === 8, 'min_length_constant');
assert_true(LoginPassword::MAX_LENGTH === 72, 'max_length_constant');
assert_true(LoginPassword::MAX_BYTES === 72, 'max_bytes_constant');

assert_true(
    !LoginPassword::isValid(['id' => 1, 'password_hash' => ''], 'password'),
    'empty_hash_denied_even_when_dummy_matches'
);
assert_true(
    !LoginPassword::isValid(['id' => 1, 'password_hash' => null], 'password'),
    'null_hash_denied_even_when_dummy_matches'
);
assert_true(
    !LoginPassword::isValid(null, 'password'),
    'missing_user_denied_when_dummy_matches'
);

$realHash = password_hash('SecretPass1!', PASSWORD_DEFAULT);
assert_true(
    LoginPassword::isValid(['id' => 1, 'password_hash' => $realHash], 'SecretPass1!'),
    'valid_hash_accepted'
);
assert_true(
    !LoginPassword::isValid(['id' => 1, 'password_hash' => $realHash], 'wrong'),
    'wrong_password_denied'
);

$failed = test_failures();
echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
