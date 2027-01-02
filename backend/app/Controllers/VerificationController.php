<?php

require_once __DIR__ . '/../Middleware/AuthMiddleware.php';
require_once __DIR__ . '/../Services/NotificationService.php';

class VerificationController
{
    private function input(): array
    {
        $input = json_decode(file_get_contents('php://input'), true);
        return is_array($input) ? $input : [];
    }

    public function mine(): void
    {
        AuthMiddleware::check();
        $userId = (int) AuthMiddleware::userId();

        $statement = db()->prepare(
            'SELECT id, role, status, application_data, rejection_reason,
                    submitted_at, reviewed_at, updated_at
             FROM verification_applications
             WHERE user_id = ?
             LIMIT 1'
        );
        $statement->execute([$userId]);
        $application = $statement->fetch();

        if ($application === false || $application === null) {
            json_response([
                'item' => [
                    'status' => 'INCOMPLETE',
                    'application_data' => [],
                ],
            ]);
        }

        $application['application_data'] = json_decode(
            (string) $application['application_data'],
            true
        ) ?: [];
        json_response(['item' => $application]);
    }

    public function save(): void
    {
        AuthMiddleware::check();
        $role = AuthMiddleware::role();
        if (!in_array($role, ['startup', 'investor'], true)) {
            json_response(['error' => 'Forbidden'], 403);
        }

        $data = $this->input();
        $applicationId = $this->saveApplication($role, $data, false);
        json_response([
            'message' => 'Verification progress saved.',
            'status' => 'INCOMPLETE',
            'application_id' => $applicationId,
        ]);
    }

    public function submit(): void
    {
        AuthMiddleware::check();
        $role = AuthMiddleware::role();
        if (!in_array($role, ['startup', 'investor'], true)) {
            json_response(['error' => 'Forbidden'], 403);
        }

        $data = $this->input();
        $errors = $this->validateApplication($role, $data);
        if ($errors !== []) {
            json_response([
                'error' => 'Please correct the verification fields',
                'errors' => $errors,
            ], 422);
        }

        $userId = (int) AuthMiddleware::userId();
        $category = $role === 'startup' ? 'pitch_deck' : 'supporting';
        $requiredApplicationId = db()->prepare(
            'SELECT id FROM verification_applications
             WHERE user_id = ? LIMIT 1'
        );
        $requiredApplicationId->execute([$userId]);
        $applicationId = $requiredApplicationId->fetchColumn();
        if ($applicationId === false) {
            json_response([
                'error' => 'Save verification progress before submitting',
            ], 422);
        }
        $documentCount = db()->prepare(
            'SELECT COUNT(*) FROM documents
             WHERE user_id = ? AND application_id = ?
               AND document_category = ?'
        );
        $documentCount->execute([$userId, (int) $applicationId, $category]);
        if ((int) $documentCount->fetchColumn() < 1) {
            json_response([
                'error' => 'At least one required supporting document is required',
            ], 422);
        }

        $applicationId = $this->saveApplication($role, $data, true);

        (new NotificationService())->notify(
            $userId,
            'Verification application submitted',
            'Your verification application is waiting for administrator review.',
            'verification_submitted',
            'verification_application',
            null,
            '/pages/' . $role . '/verification.html'
        );

        json_response([
            'message' => 'Verification application submitted successfully.',
            'status' => 'PENDING',
            'application_id' => $applicationId,
        ]);
    }

    private function saveApplication(
        string $role,
        array $data,
        bool $submit
    ): int {
        $userId = (int) AuthMiddleware::userId();
        $status = $submit ? 'PENDING' : 'INCOMPLETE';
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $pdo = db();

        $statement = $pdo->prepare(
            'INSERT INTO verification_applications (
                user_id, role, status, application_data, submitted_at
             ) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                role = VALUES(role),
                status = VALUES(status),
                application_data = VALUES(application_data),
                rejection_reason = NULL,
                submitted_at = VALUES(submitted_at),
                reviewed_at = NULL,
                reviewed_by = NULL'
        );
        $statement->execute([
            $userId,
            $role,
            $status,
            $json,
            $submit ? gmdate('Y-m-d H:i:s') : null,
        ]);

        $application = $pdo->prepare(
            'SELECT id FROM verification_applications
             WHERE user_id = ? LIMIT 1'
        );
        $application->execute([$userId]);
        $applicationId = (int) $application->fetchColumn();

        $userUpdate = $pdo->prepare(
            'UPDATE users
             SET verification_status = ?,
                 verification_submitted_at = ?,
                 verification_reviewed_at = NULL,
                 verification_rejection_reason = NULL
             WHERE id = ?'
        );
        $userUpdate->execute([
            $status,
            $submit ? gmdate('Y-m-d H:i:s') : null,
            $userId,
        ]);

        return $applicationId;
    }

    private function validateApplication(string $role, array $data): array
    {
        $errors = [];
        $required = $role === 'startup'
            ? [
                'business_name',
                'business_description',
                'industry',
                'business_location',
                'founding_date',
                'funding_stage',
                'funding_needed',
                'business_history',
                'founder_name',
                'founder_experience',
                'business_model',
            ]
            : [
                'full_name',
                'organization_name',
                'investor_type',
                'organization_description',
                'investment_experience',
                'portfolio',
                'industries_of_interest',
                'preferred_funding_stages',
                'investment_budget',
                'preferred_locations',
                'contact_information',
            ];

        foreach ($required as $field) {
            $value = $data[$field] ?? null;
            if (!is_string($value) || trim($value) === '') {
                $errors[$field] = 'This field is required.';
            }
        }

        return $errors;
    }
}
