<?php

require_once __DIR__ . '/../Models/Document.php';

class DocumentService
{
    public function create(
        int $userId,
        string $title,
        string $filePath,
        string $fileType
    ): int {
        return (new Document())->create(
            $userId,
            $title,
            $filePath,
            $fileType
        );
    }
}
