<?php
// Run: php tests/run_tests.php   (needs DB set up; creates and removes its own test data)
declare(strict_types=1);
$_SERVER['REMOTE_ADDR'] = '203.0.113.' . random_int(1, 250); // unique fake IP so lockouts don't leak between runs
require __DIR__ . '/../src/bootstrap.php';
$pdo = db(); $pass = 0; $fail = 0;
function t(string $name, bool $cond): void { global $pass, $fail; echo ($cond ? '[PASS] ' : '[FAIL] ') . $name . "\n"; $cond ? $pass++ : $fail++; }

$tag = 'test_' . bin2hex(random_bytes(3));
$mk = function (string $n) use ($pdo, $tag) {
    $pdo->prepare("INSERT INTO users(name,email,password_hash) VALUES(?,?,'x')")->execute([$n, "$n.$tag@test.local"]);
    return (int)$pdo->lastInsertId();
};
$adminId = (int)$pdo->query("SELECT id FROM users WHERE role='admin' LIMIT 1")->fetchColumn();
$a = $mk('alice'); $b = $mk('bob');
$pts = fn(int $id) => (int)$pdo->query("SELECT points FROM users WHERE id=$id")->fetchColumn();

// --- code format ---
$c = CodeService::makeCode();
t('generated code has 12 chars from alphabet', (bool)preg_match('/^[' . CodeService::ALPHABET . ']{12}$/', $c));
t('valid code normalizes (with dashes, lowercase)', CodeService::normalize(strtolower(CodeService::format($c))) === $c);
$bad = $c; $bad[0] = $bad[0] === 'A' ? 'B' : 'A';
t('typo is rejected by check character', CodeService::normalize($bad) === null);
t('garbage rejected', CodeService::normalize('HELLO') === null && CodeService::normalize("' OR 1=1 --") === null);
t('hash is not the plaintext', CodeService::hash($c) !== $c && strlen(CodeService::hash($c)) === 64);

// --- batch ---
[$batch, $codes] = CodeService::createBatch($pdo, 'Test Biscuits', 25, 5, null, $adminId);
t('batch creates requested number of unique codes', count($codes) === 5 && count(array_unique($codes)) === 5);
$stored = (int)$pdo->query("SELECT COUNT(*) FROM codes WHERE batch_id=$batch")->fetchColumn();
t('5 hashes stored', $stored === 5);
$plainInDb = (int)$pdo->query("SELECT COUNT(*) FROM codes WHERE code_hash LIKE '" . substr(str_replace('-', '', $codes[0]), 0, 6) . "%'")->fetchColumn();
t('plaintext code is NOT stored in DB', $plainInDb === 0);
try { CodeService::createBatch($pdo, 'x', 5, 0, null, $adminId); t('qty 0 rejected', false); } catch (InvalidArgumentException $e) { t('qty 0 rejected', true); }

// --- redemption ---
$r = CodeService::redeem($pdo, $a, $codes[0]);
t('valid code gives points', $r['ok'] && $pts($a) === 25);
$r = CodeService::redeem($pdo, $a, $codes[0]);
t('same user cannot reuse code', !$r['ok'] && $pts($a) === 25);
$r = CodeService::redeem($pdo, $b, $codes[0]);
t('other user cannot reuse code', !$r['ok'] && $pts($b) === 0);
$r = CodeService::redeem($pdo, $b, CodeService::format(CodeService::makeCode()));
t('unknown (well-formed) code rejected', !$r['ok']);
$ledger = (int)$pdo->query("SELECT COALESCE(SUM(delta),0) FROM point_ledger WHERE user_id=$a")->fetchColumn();
t('ledger matches balance', $ledger === $pts($a));

// revoked batch
$pdo->exec("UPDATE batches SET status='revoked' WHERE id=$batch");
$r = CodeService::redeem($pdo, $b, $codes[1]);
t('revoked batch code rejected', !$r['ok'] && $pts($b) === 0);
$pdo->exec("UPDATE batches SET status='active' WHERE id=$batch");
// expired
$pdo->exec("UPDATE batches SET expires_at='2000-01-01' WHERE id=$batch");
$r = CodeService::redeem($pdo, $b, $codes[1]);
t('expired batch code rejected', !$r['ok']);
$pdo->exec("UPDATE batches SET expires_at=NULL WHERE id=$batch");

// lockout (bob already has 3 failures: bad? unknown, revoked, expired -> add more)
$pdo->exec("DELETE FROM attempts WHERE user_id=$b");
for ($i = 0; $i < 5; $i++) CodeService::redeem($pdo, $b, 'AAAA-AAAA-AAAA');
$r = CodeService::redeem($pdo, $b, $codes[2]);
t('lockout after 5 failures blocks even a valid code', !$r['ok'] && $pts($b) === 0);

// blocked user
$pdo->exec("UPDATE users SET is_blocked=1 WHERE id=$a");
$r = CodeService::redeem($pdo, $a, $codes[3]);
t('blocked user cannot redeem', !$r['ok']);
$pdo->exec("UPDATE users SET is_blocked=0 WHERE id=$a");

// --- rewards ---
$pdo->prepare("INSERT INTO rewards(name,points_cost,stock) VALUES('TestReward',20,1)")->execute(); $rid = (int)$pdo->lastInsertId();
$r = RewardService::claim($pdo, $a, $rid);
t('claim deducts points and stock', $r['ok'] && $pts($a) === 5 && (int)$pdo->query("SELECT stock FROM rewards WHERE id=$rid")->fetchColumn() === 0);
$r = RewardService::claim($pdo, $a, $rid);
t('claim fails when out of stock / not enough points', !$r['ok']);
$cid = (int)$pdo->query("SELECT id FROM reward_claims WHERE user_id=$a")->fetchColumn();
t('cancel refunds points and restores stock', RewardService::updateClaim($pdo, $cid, 'cancelled') && $pts($a) === 25 && (int)$pdo->query("SELECT stock FROM rewards WHERE id=$rid")->fetchColumn() === 1);
t('claim cannot be processed twice', !RewardService::updateClaim($pdo, $cid, 'cancelled') && $pts($a) === 25);

// --- cleanup ---
$pdo->exec("DELETE FROM reward_claims WHERE user_id IN ($a,$b)");
$pdo->exec("DELETE FROM rewards WHERE id=$rid");
$pdo->exec("DELETE FROM point_ledger WHERE user_id IN ($a,$b)");
$pdo->exec("DELETE FROM attempts WHERE user_id IN ($a,$b) OR ip='{$_SERVER['REMOTE_ADDR']}'");
$pdo->exec("DELETE FROM codes WHERE batch_id=$batch"); $pdo->exec("DELETE FROM batches WHERE id=$batch");
$pdo->exec("DELETE FROM users WHERE id IN ($a,$b)");
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
