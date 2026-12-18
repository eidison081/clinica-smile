<?php
declare(strict_types=1);
namespace App\Models;
use App\Core\Database;
final class User
{
    public static function findByEmail(string $email): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([strtolower(trim($email))]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
    public static function upsertDemo(string $name, string $email, string $password, string $role): void
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $existing = self::findByEmail($email);
        if ($existing) {
            $stmt = Database::pdo()->prepare('UPDATE users SET name=?, password_hash=?, role=?, updated_at=CURRENT_TIMESTAMP WHERE id=?');
            $stmt->execute([$name, $hash, $role, (int)$existing['id']]);
        } else {
            $stmt = Database::pdo()->prepare('INSERT INTO users (name,email,password_hash,role) VALUES (?,?,?,?)');
            $stmt->execute([$name, strtolower(trim($email)), $hash, $role]);
        }
    }
}
