<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Category
{
    public static function all(): array
    {
        return Database::pdo()->query('SELECT id, name, slug FROM categories ORDER BY name')->fetchAll();
    }

    public static function allWithCounts(): array
    {
        return Database::pdo()->query(
            'SELECT c.*, (SELECT COUNT(*) FROM quizzes q WHERE q.category_id = c.id) AS quiz_count
             FROM categories c ORDER BY c.name'
        )->fetchAll();
    }

    /** Za javni API: broje se samo objavljeni kvizovi (nacrti se ne otkrivaju ni brojem). */
    public static function allWithPublishedCounts(): array
    {
        return Database::pdo()->query(
            "SELECT c.id, c.name, c.slug, c.description,
                    (SELECT COUNT(*) FROM quizzes q WHERE q.category_id = c.id AND q.status = 'published') AS published_count
             FROM categories c ORDER BY c.name"
        )->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM categories WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public static function nameExists(string $name, ?int $exceptId = null): bool
    {
        $stmt = Database::pdo()->prepare('SELECT 1 FROM categories WHERE name = :n AND id <> :id LIMIT 1');
        $stmt->execute(['n' => $name, 'id' => $exceptId ?? 0]);
        return (bool) $stmt->fetchColumn();
    }

    /** Slug je jedinstven: ako postoji, dodaje se -2, -3, ... */
    public static function uniqueSlug(string $name, ?int $exceptId = null): string
    {
        $base = slugify($name);
        $slug = $base;
        $stmt = Database::pdo()->prepare('SELECT 1 FROM categories WHERE slug = :s AND id <> :id LIMIT 1');
        for ($i = 2; ; $i++) {
            $stmt->execute(['s' => $slug, 'id' => $exceptId ?? 0]);
            if (!$stmt->fetchColumn()) {
                return $slug;
            }
            $slug = $base . '-' . $i;
        }
    }

    public static function create(string $name, ?string $description): int
    {
        $pdo = Database::pdo();
        $pdo->prepare('INSERT INTO categories (name, slug, description) VALUES (:n, :s, :d)')
            ->execute(['n' => $name, 's' => self::uniqueSlug($name), 'd' => $description]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(int $id, string $name, ?string $description): void
    {
        Database::pdo()->prepare('UPDATE categories SET name = :n, slug = :s, description = :d WHERE id = :id')
            ->execute(['n' => $name, 's' => self::uniqueSlug($name, $id), 'd' => $description, 'id' => $id]);
    }

    public static function quizCount(int $id): int
    {
        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM quizzes WHERE category_id = :id');
        $stmt->execute(['id' => $id]);
        return (int) $stmt->fetchColumn();
    }

    public static function delete(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM categories WHERE id = :id')->execute(['id' => $id]);
    }
}
