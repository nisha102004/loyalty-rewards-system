<?php
declare(strict_types=1);
final class RewardService
{
    /** Spend points on a reward. Atomic: balance and stock are checked in the same transaction. */
    public static function claim(PDO $pdo, int $userId, int $rewardId): array {
        $pdo->beginTransaction();
        try {
            $u = $pdo->prepare('SELECT points,is_blocked FROM users WHERE id=? FOR UPDATE'); $u->execute([$userId]); $user = $u->fetch();
            $r = $pdo->prepare('SELECT * FROM rewards WHERE id=? FOR UPDATE'); $r->execute([$rewardId]); $rw = $r->fetch();
            if (!$user || $user['is_blocked']) { $pdo->rollBack(); return ['ok' => false, 'msg' => 'Account blocked.']; }
            if (!$rw || !$rw['is_active']) { $pdo->rollBack(); return ['ok' => false, 'msg' => 'Reward not available.']; }
            if ($rw['stock'] < 1) { $pdo->rollBack(); return ['ok' => false, 'msg' => 'Out of stock.']; }
            if ($user['points'] < $rw['points_cost']) { $pdo->rollBack(); return ['ok' => false, 'msg' => 'Not enough points.']; }
            $pdo->prepare('UPDATE users SET points=points-? WHERE id=?')->execute([$rw['points_cost'], $userId]);
            $pdo->prepare('UPDATE rewards SET stock=stock-1 WHERE id=?')->execute([$rewardId]);
            $pdo->prepare('INSERT INTO reward_claims(user_id,reward_id,points_spent) VALUES(?,?,?)')->execute([$userId, $rewardId, $rw['points_cost']]);
            $pdo->prepare('INSERT INTO point_ledger(user_id,delta,reason) VALUES(?,?,?)')->execute([$userId, -$rw['points_cost'], 'Claimed: ' . $rw['name']]);
            $pdo->commit();
            return ['ok' => true, 'msg' => 'Reward claimed! The factory will contact you to deliver it.'];
        } catch (Throwable $t) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $t; }
    }

    /** Admin sets claim to fulfilled or cancelled. Cancelling refunds points and restores stock. */
    public static function updateClaim(PDO $pdo, int $claimId, string $status): bool {
        if (!in_array($status, ['fulfilled', 'cancelled'], true)) return false;
        $pdo->beginTransaction();
        try {
            $q = $pdo->prepare('SELECT * FROM reward_claims WHERE id=? FOR UPDATE'); $q->execute([$claimId]); $c = $q->fetch();
            if (!$c || $c['status'] !== 'pending') { $pdo->rollBack(); return false; }
            $pdo->prepare('UPDATE reward_claims SET status=?, updated_at=NOW() WHERE id=?')->execute([$status, $claimId]);
            if ($status === 'cancelled') {
                $pdo->prepare('UPDATE users SET points=points+? WHERE id=?')->execute([$c['points_spent'], $c['user_id']]);
                $pdo->prepare('UPDATE rewards SET stock=stock+1 WHERE id=?')->execute([$c['reward_id']]);
                $pdo->prepare('INSERT INTO point_ledger(user_id,delta,reason) VALUES(?,?,?)')->execute([$c['user_id'], $c['points_spent'], 'Refund: claim #' . $claimId . ' cancelled']);
            }
            $pdo->commit(); return true;
        } catch (Throwable $t) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $t; }
    }
}
