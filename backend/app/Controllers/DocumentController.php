<?php

require_once __DIR__ . '/../Middleware/AuthMiddleware.php';
require_once __DIR__ . '/../Models/Document.php';

class DocumentController
{
    public function index(): void
    {
        AuthMiddleware::check();
        json_response([
            'items' => (new Document())->forUser(
                (int) AuthMiddleware::userId()
            ),
        ]);
    }

    public function upload(): void
    {
        AuthMiddleware::check();
        $file = $_FILES['document'] ?? $_FILES['file'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            json_response(['error' => 'Choose a document to upload'], 422);
        }

        $temporaryPath = $file['tmp_name'] ?? '';
        if (!is_uploaded_file($temporaryPath)) {
            json_response(['error' => 'Document could not be validated'], 422);
        }

        $size = filesize($temporaryPath);
        if ($size === false || $size < 1 || $size > 20 * 1024 * 1024) {
            json_response(['error' => 'Document must be between 1 byte and 20 MB'], 413);
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
        $allowed = [
            'application/pdf' => 'pdf',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        ];
        if (!isset($allowed[$mime])) {
            json_response(['error' => 'Only PDF, DOCX, PPTX, and XLSX documents are allowed'], 422);
        }

        $titleInput = $_POST['title'] ?? $file['name'] ?? 'Document';
        $title = is_string($titleInput) ? trim($titleInput) : 'Document';
        if ($title === '' || mb_strlen($title) > 180) {
            json_response(['error' => 'Document title must contain 1 to 180 characters'], 422);
        }

        $directory = __DIR__ . '/../../storage/documents';
        if (!is_dir($directory) && !mkdir($directory, 0750, true)) {
            error_log('Unable to create private document storage directory');
            json_response(['error' => 'Document storage is unavailable'], 500);
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
        $destination = $directory . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($temporaryPath, $destination)) {
            error_log('Unable to move uploaded private document');
            json_response(['error' => 'Unable to save document'], 500);
        }

        try {
            $id = (new Document())->create(
                (int) AuthMiddleware::userId(),
                $title,
                'storage/documents/' . $filename,
                $mime
            );
        } catch (Throwable $error) {
            unlink($destination);
            error_log('Private document database save failed: ' . $error->getMessage());
            json_response(['error' => 'Unable to save document'], 500);
        }

        json_response([
            'message' => 'Document uploaded successfully.',
            'item' => [
                'id' => $id,
                'title' => $title,
                'file_type' => $mime,
            ],
        ], 201);
    }

    public function download(string $id): void
    {
        AuthMiddleware::check();
        if (!ctype_digit($id) || (int) $id < 1) {
            json_response(['error' => 'Document not found'], 404);
        }

        $document = (new Document())->findOwned(
            (int) $id,
            (int) AuthMiddleware::userId()
        );
        if ($document === null) {
            json_response(['error' => 'Document not found or access denied'], 404);
        }

        $filePath = __DIR__ . '/../../' . str_replace('/', DIRECTORY_SEPARATOR, $document['file_path']);
        $realBase = realpath(__DIR__ . '/../../storage/documents');
        $realFile = realpath($filePath);
        if ($realBase === false || $realFile === false ||
            !str_starts_with($realFile, rtrim($realBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) ||
            !is_readable($realFile)) {
            json_response(['error' => 'Document file is unavailable'], 404);
        }

        header('Content-Type: ' . (string) $document['file_type']);
        header('Content-Length: ' . (string) filesize($realFile));
        header('Content-Disposition: attachment; filename="' . rawurlencode(basename($realFile)) . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($realFile);
    }

    public function delete(string $id): void
    {
        AuthMiddleware::check();
        if (!ctype_digit($id) || (int) $id < 1) {
            json_response(['error' => 'Document not found'], 404);
        }

        $document = (new Document())->findOwned(
            (int) $id,
            (int) AuthMiddleware::userId()
        );
        if ($document === null) {
            json_response(['error' => 'Document not found or access denied'], 404);
        }

        $filePath = __DIR__ . '/../../' . str_replace('/', DIRECTORY_SEPARATOR, $document['file_path']);
        $realBase = realpath(__DIR__ . '/../../storage/documents');
        $realFile = realpath($filePath);
        if ($realBase !== false && $realFile !== false &&
            str_starts_with($realFile, rtrim($realBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            unlink($realFile);
        }

        if (!(new Document())->deleteOwned((int) $id, (int) AuthMiddleware::userId())) {
            json_response(['error' => 'Document not found'], 404);
        }

        json_response(['message' => 'Document deleted successfully.']);
    }
}
