<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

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

$failed = test_failures();
echo $failed === 0 ? "\nALL PASS\n" : "\n{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
