<?php

class Document
{
    public function forUser(int $userId): array
    {
        $statement = db()->prepare(
            'SELECT id, user_id, title, file_path, file_type, created_at
             FROM documents
             WHERE user_id = ?
             ORDER BY created_at DESC, id DESC'
        );
        $statement->execute([$userId]);
        return $statement->fetchAll();
    }

    public function findOwned(int $documentId, int $userId): ?array
    {
        $statement = db()->prepare(
            'SELECT id, user_id, title, file_path, file_type, created_at
             FROM documents
             WHERE id = ? AND user_id = ?
             LIMIT 1'
        );
        $statement->execute([$documentId, $userId]);
        $document = $statement->fetch();
        return $document ?: null;
    }

    public function create(
        int $userId,
        string $title,
        string $filePath,
        string $fileType
    ): int {
        $statement = db()->prepare(
            'INSERT INTO documents (user_id, title, file_path, file_type)
             VALUES (?, ?, ?, ?)'
        );
        $statement->execute([$userId, $title, $filePath, $fileType]);
        return (int) db()->lastInsertId();
    }

    public function deleteOwned(int $documentId, int $userId): bool
    {
        $statement = db()->prepare(
            'DELETE FROM documents WHERE id = ? AND user_id = ?'
        );
        $statement->execute([$documentId, $userId]);
        return $statement->rowCount() > 0;
    }
}
