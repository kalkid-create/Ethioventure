<?php

class Document
{
    public function forUser(int $userId): array
    {
        $statement = db()->prepare(
            'SELECT id, user_id, application_id, document_category,
                    title, file_path, file_type, created_at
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
            'SELECT id, user_id, application_id, document_category,
                    title, file_path, file_type, created_at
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
        string $fileType,
        ?int $applicationId = null,
        ?string $documentCategory = null
    ): int {
        $statement = db()->prepare(
            'INSERT INTO documents (
                user_id, application_id, document_category,
                title, file_path, file_type
             ) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $userId,
            $applicationId,
            $documentCategory,
            $title,
            $filePath,
            $fileType,
        ]);
        return (int) db()->lastInsertId();
    }

    public function findAccessible(int $documentId, int $userId): ?array
    {
        $statement = db()->prepare(
            'SELECT id, user_id, application_id, document_category,
                    title, file_path, file_type, created_at
             FROM documents
             WHERE id = ? AND (
                user_id = ?
                OR EXISTS (
                    SELECT 1 FROM users
                    WHERE id = ? AND role = ?
                )
             )
             LIMIT 1'
        );
        $statement->execute([$documentId, $userId, $userId, 'admin']);
        $document = $statement->fetch();
        return $document ?: null;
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
