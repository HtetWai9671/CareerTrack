<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\LoginPassword;
use App\Core\Validator;

echo "===== Validator =====\n";

$v = new Validator(['email' => '', 'password' => '']);
$v->required('email', 'Email')->email('email', 'Email')->required('password', 'Password');
assert_true($v->fails(), 'empty_login_fails');
assert_true(isset($v->errors()['email']), 'email_error_present');

$v2 = new Validator(['email' => 'not-an-email', 'password' => 'x']);
$v2->required('email', 'Email')->email('email', 'Email');
assert_true($v2->fails(), 'invalid_email_fails');

$v3 = new Validator(['email' => 'user@example.com', 'password' => 'secret']);
$v3->required('email', 'Email')->email('email', 'Email')->required('password', 'Password');
assert_true(!$v3->fails(), 'valid_login_passes');

$v4 = new Validator(['password' => 'short', 'password_confirmation' => 'short']);
$v4->min('password', 'Password', 8);
assert_true($v4->fails(), 'min_password_fails');

$v5 = new Validator(['password' => 'longenough', 'password_confirmation' => 'mismatch']);
$v5->confirmed('password', 'password_confirmation', 'Password');
assert_true($v5->fails(), 'confirmed_mismatch_fails');

$v6 = new Validator(['password' => 'longenough', 'password_confirmation' => 'longenough']);
$v6->confirmed('password', 'password_confirmation', 'Password');
assert_true(!$v6->fails(), 'confirmed_match_passes');

$atMaxChars = str_repeat('a', LoginPassword::MAX_LENGTH);
$v7 = new Validator(['password' => $atMaxChars]);
$v7->max('password', 'Password', LoginPassword::MAX_LENGTH);
assert_true(!$v7->fails(), 'max_chars_72_passes');

$overMaxChars = str_repeat('a', LoginPassword::MAX_LENGTH + 1);
$v8 = new Validator(['password' => $overMaxChars]);
$v8->max('password', 'Password', LoginPassword::MAX_LENGTH);
assert_true($v8->fails(), 'max_chars_73_fails');
assert_true(isset($v8->errors()['password']), 'max_chars_error_on_password');

$atMaxBytes = str_repeat('a', LoginPassword::MAX_BYTES);
$v9 = new Validator(['password' => $atMaxBytes]);
$v9->maxBytes('password', 'Password', LoginPassword::MAX_BYTES);
assert_true(!$v9->fails(), 'max_bytes_72_passes');

$overMaxBytes = str_repeat('a', LoginPassword::MAX_BYTES + 1);
$v10 = new Validator(['password' => $overMaxBytes]);
$v10->maxBytes('password', 'Password', LoginPassword::MAX_BYTES);
assert_true($v10->fails(), 'max_bytes_73_fails');
assert_true(isset($v10->errors()['password']), 'max_bytes_error_on_password');

$v11 = new Validator(['password' => '']);
$v11->maxBytes('password', 'Password', LoginPassword::MAX_BYTES);
assert_true(!$v11->fails(), 'max_bytes_empty_skipped');

// 36 × U+00E9 (é) => 36 characters, 72 bytes — under both limits.
$exactMultibyte = str_repeat("\u{00E9}", 36);
assert_true(mb_strlen($exactMultibyte) === 36, 'multibyte_36_chars');
assert_true(strlen($exactMultibyte) === 72, 'multibyte_72_bytes');
$v12 = new Validator(['password' => $exactMultibyte]);
$v12
    ->max('password', 'Password', LoginPassword::MAX_LENGTH)
    ->maxBytes('password', 'Password', LoginPassword::MAX_BYTES);
assert_true(!$v12->fails(), 'multibyte_36_chars_72_bytes_passes');

// 37 × é => 37 characters, 74 bytes — fails byte limit only.
$overByteMultibyte = str_repeat("\u{00E9}", 37);
assert_true(mb_strlen($overByteMultibyte) === 37, 'over_byte_multibyte_37_chars');
assert_true(strlen($overByteMultibyte) === 74, 'over_byte_multibyte_74_bytes');
$v13 = new Validator(['password' => $overByteMultibyte]);
$v13->max('password', 'Password', LoginPassword::MAX_LENGTH);
assert_true(!$v13->fails(), 'over_byte_multibyte_under_char_max');
$v13b = new Validator(['password' => $overByteMultibyte]);
$v13b->maxBytes('password', 'Password', LoginPassword::MAX_BYTES);
assert_true($v13b->fails(), 'over_byte_multibyte_fails_max_bytes');

// Controller-style chain: ASCII 72 passes both; 73 fails.
$v14 = new Validator(['password' => $atMaxChars]);
$v14
    ->min('password', 'Password', LoginPassword::MIN_LENGTH)
    ->max('password', 'Password', LoginPassword::MAX_LENGTH)
    ->maxBytes('password', 'Password', LoginPassword::MAX_BYTES);
assert_true(!$v14->fails(), 'policy_chain_72_ascii_passes');

$v15 = new Validator(['password' => $overMaxChars]);
$v15
    ->min('password', 'Password', LoginPassword::MIN_LENGTH)
    ->max('password', 'Password', LoginPassword::MAX_LENGTH)
    ->maxBytes('password', 'Password', LoginPassword::MAX_BYTES);
assert_true($v15->fails(), 'policy_chain_73_ascii_fails');

$failed = test_failures();
echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
