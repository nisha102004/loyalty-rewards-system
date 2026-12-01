<?php
declare(strict_types=1);
/**
 * Code generation, validation and one-time redemption.
 * Code = 11 random chars + 1 HMAC check char, e.g. K7QM-2XPA-9WDH.
 * Only HMAC-SHA256(code) is stored in the DB.
 */
final class CodeService
{
    public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // 32 chars, no I/O/0/1

    public static function secret(): string { return (string)cfg('APP_SECRET'); }

    public static function checkChar(string $body): string {
        $h = hash_hmac('sha256', $body, self::secret(), true);
        return self::ALPHABET[ord($h[0]) % 32];
    }

    public static function makeCode(): string {
        $body = '';
        for ($i = 0; $i < 11; $i++) $body .= self::ALPHABET[random_int(0, 31)];
        return $body . self::checkChar($body);
    }

    public static function format(string $code): string { return implode('-', str_split($code, 4)); }

    /** Uppercase, strip spaces/dashes. Returns null if the shape or check char is wrong. */
    public static function normalize(string $input): ?string {
        $c = strtoupper(preg_replace('/[\s\-]/', '', $input));
        if (!preg_match('/^[' . self::ALPHABET . ']{12}$/', $c)) return null;
        if (!hash_equals(self::checkChar(substr($c, 0, 11)), $c[11])) return null;
        return $c;
    }

    public static function hash(string $code): string { return hash_hmac('sha256', $code, self::secret()); }

    /** Creates a batch and its codes. Returns [batchId, array of plaintext formatted codes]. */
    public static function createBatch(PDO $pdo, string $product, int $points, int $qty, ?string $expires, int $adminId): array {
        if ($qty < 1 || $qty > 5000) throw new InvalidArgumentException('Quantity must be 1-5000.');
        if ($points < 1 || $points > 100000) throw new InvalidArgumentException('Points must be 1-100000.');
        if (trim($product) === '') throw new InvalidArgumentException('Product name required.');
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO batches(product_name,points,quantity,expires_at,created_by) VALUES(?,?,?,?,?)')
                ->execute([trim($product), $points, $qty, $expires ?: null, $adminId]);
            $batchId = (int)$pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT IGNORE INTO codes(batch_id,code_hash) VALUES(?,?)');
            $plain = [];
            while (count($plain) < $qty) {
                $code = self::makeCode();
                $ins->execute([$batchId, self::hash($code)]);
                if ($ins->rowCount() === 1) $plain[] = self::format($code); // 0 = collision, retry
            }
            $pdo->commit();
            return [$batchId, $plain];
        } catch (Throwable $t) { $pdo->rollBack(); throw $t; }
    }

    public static function logAttempt(PDO $pdo, ?int $userId, bool $ok, string $reason): void {
        $pdo->prepare('INSERT INTO attempts(user_id,ip,success,reason) VALUES(?,?,?,?)')
            ->execute([$userId, client_ip(), (int)$ok, $reason]);
    }

    /** Minutes remaining on a lockout, or 0. Locks per user AND per IP. */
    public static function lockedMinutes(PDO $pdo, int $userId): int {
        $win = (int)cfg('LOCK_MINUTES');
        $q = $pdo->prepare("SELECT COUNT(*) c, MAX(created_at) last FROM attempts WHERE success=0 AND reason<>'locked' AND user_id=? AND created_at > NOW() - INTERVAL $win MINUTE");
        $q->execute([$userId]); $u = $q->fetch();
        $q = $pdo->prepare("SELECT COUNT(*) c, MAX(created_at) last FROM attempts WHERE success=0 AND reason<>'locked' AND ip=? AND created_at > NOW() - INTERVAL $win MINUTE");
        $q->execute([client_ip()]); $i = $q->fetch();
        $locked = (int)$u['c'] >= (int)cfg('MAX_FAILS_USER') || (int)$i['c'] >= (int)cfg('MAX_FAILS_IP');
        return $locked ? $win : 0;
    }

    /**
     * Redeem a code for a user. Returns ['ok'=>bool,'msg'=>string,'points'=>int].
     * Double-spend safety: a single conditional UPDATE inside a transaction; only one request can flip unused->redeemed.
     */
    public static function redeem(PDO $pdo, int $userId, string $input): array {
        $u = $pdo->prepare('SELECT is_blocked FROM users WHERE id=?'); $u->execute([$userId]); $row = $u->fetch();
        if (!$row || $row['is_blocked']) return ['ok' => false, 'msg' => 'Account blocked. Contact the factory.', 'points' => 0];

        if ($m = self::lockedMinutes($pdo, $userId)) {
            self::logAttempt($pdo, $userId, false, 'locked');
            return ['ok' => false, 'msg' => "Too many failed attempts. Try again in about $m minutes.", 'points' => 0];
        }
        $code = self::normalize($input);
        if ($code === null) {
            self::logAttempt($pdo, $userId, false, 'bad_format');
            return ['ok' => false, 'msg' => 'That code is not valid. Check for typos.', 'points' => 0];
        }
        $pdo->beginTransaction();
        try {
            $q = $pdo->prepare('SELECT c.id, c.status, b.points, b.status bstatus, b.expires_at, b.product_name
                                FROM codes c JOIN batches b ON b.id=c.batch_id WHERE c.code_hash=? FOR UPDATE');
            $q->execute([self::hash($code)]); $c = $q->fetch();
            $fail = null;
            if (!$c) $fail = ['unknown', 'That code was not found.'];
            elseif ($c['bstatus'] === 'revoked') $fail = ['revoked', 'This code has been withdrawn.'];
            elseif ($c['expires_at'] !== null && $c['expires_at'] < date('Y-m-d')) $fail = ['expired', 'This code has expired.'];
            elseif ($c['status'] !== 'unused') $fail = ['reused', 'This code has already been used.'];
            if ($fail) { $pdo->rollBack(); self::logAttempt($pdo, $userId, false, $fail[0]); return ['ok' => false, 'msg' => $fail[1], 'points' => 0]; }

            $upd = $pdo->prepare("UPDATE codes SET status='redeemed', redeemed_by=?, redeemed_at=NOW(), redeemed_ip=? WHERE id=? AND status='unused'");
            $upd->execute([$userId, client_ip(), $c['id']]);
            if ($upd->rowCount() !== 1) { $pdo->rollBack(); self::logAttempt($pdo, $userId, false, 'reused'); return ['ok' => false, 'msg' => 'This code has already been used.', 'points' => 0]; }
            $pdo->prepare('UPDATE users SET points=points+? WHERE id=?')->execute([$c['points'], $userId]);
            $pdo->prepare('INSERT INTO point_ledger(user_id,delta,reason) VALUES(?,?,?)')->execute([$userId, $c['points'], 'Code redeemed: ' . $c['product_name']]);
            $pdo->commit();
            self::logAttempt($pdo, $userId, true, 'ok');
            return ['ok' => true, 'msg' => "Success! You earned {$c['points']} points for {$c['product_name']}.", 'points' => (int)$c['points']];
        } catch (Throwable $t) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $t; }
    }
}
