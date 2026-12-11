<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use Throwable;

final class CreatorRequest
{
    public static function hasPending(int $userId): bool
    {
        $stmt = Database::pdo()->prepare("SELECT 1 FROM creator_requests WHERE user_id = :u AND status = 'pending' LIMIT 1");
        $stmt->execute(['u' => $userId]);
        return (bool) $stmt->fetchColumn();
    }

    public static function create(int $userId): void
    {
        Database::pdo()->prepare('INSERT INTO creator_requests (user_id) VALUES (:u)')->execute(['u' => $userId]);
    }

    public static function pending(): array
    {
        return Database::pdo()->query(
            "SELECT cr.id, cr.created_at, u.id AS user_id, u.username, u.email
             FROM creator_requests cr JOIN users u ON u.id = cr.user_id
             WHERE cr.status = 'pending' ORDER BY cr.created_at"
        )->fetchAll();
    }

    /**
     * Odluka administratora. Zahtjev i promjena uloge su jedna transakcija:
     * ili se dogodi oboje ili ništa. Vraća ID korisnika ili null ako je zahtjev već obrađen.
     */
    public static function decide(int $id, bool $approve): ?int
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("SELECT user_id FROM creator_requests WHERE id = :id AND status = 'pending' FOR UPDATE");
            $stmt->execute(['id' => $id]);
            $userId = $stmt->fetchColumn();
            if ($userId === false) {
                $pdo->rollBack();
                return null;
            }
            $pdo->prepare('UPDATE creator_requests SET status = :s, decided_at = NOW() WHERE id = :id')
                ->execute(['s' => $approve ? 'approved' : 'rejected', 'id' => $id]);
            if ($approve) {
                $pdo->prepare("UPDATE users SET role_id = (SELECT id FROM roles WHERE name = 'creator')
                               WHERE id = :u AND role_id = (SELECT id FROM roles WHERE name = 'user')")
                    ->execute(['u' => $userId]);
            }
            $pdo->commit();
            return (int) $userId;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
