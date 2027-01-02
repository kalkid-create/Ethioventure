<?php

require_once __DIR__ . '/../Middleware/InvestorMiddleware.php';
require_once __DIR__ . '/../Models/Investor.php';
require_once __DIR__ . '/../Models/Match.php';
require_once __DIR__ . '/../Models/Startup.php';
require_once __DIR__ . '/../Models/FundingRequest.php';
require_once __DIR__ . '/../Models/Investment.php';
require_once __DIR__ . '/../Services/MatchingService.php';

class InvestorController
{
    public function index(): void
    {
        AuthMiddleware::requireApproved();

        json_response(['items' => (new Investor())->all()]);
    }

    public function show(string $id): void
    {
        AuthMiddleware::requireApproved();

        if (!ctype_digit($id) || (int) $id < 1) {
            json_response(['error' => 'Investor not found'], 404);
        }

        $model = new Investor();
        $profile = $model->findById($id);
        if ($profile === null) {
            json_response(['error' => 'Investor not found'], 404);
        }

        json_response(['item' => $model->publicProfile($profile)]);
    }

    public function profile(): void
    {
        InvestorMiddleware::check();
        $model = new Investor();
        $profile = $model->findByUserId((int) AuthMiddleware::userId());

        if ($profile === null) {
            $statement = db()->prepare(
                'SELECT name, email FROM users WHERE id = ? LIMIT 1'
            );
            $statement->execute([AuthMiddleware::userId()]);
            $user = $statement->fetch();
            json_response([
                'error' => 'Investor profile not found',
                'profile' => $user ?: [],
            ], 404);
        }

        json_response(['profile' => $model->withCompletion($profile)]);
    }

    public function createProfile(): void
    {
        InvestorMiddleware::check();
        $userId = (int) AuthMiddleware::userId();
        $model = new Investor();

        if ($model->findByUserId($userId) !== null) {
            json_response(['error' => 'An investor profile already exists'], 409);
        }

        $profile = $this->validatedProfile($this->requestData());
        try {
            $investorId = $model->createProfile($userId, $profile);
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                json_response(['error' => 'An investor profile already exists'], 409);
            }

            error_log('Investor profile creation failed: ' . $error->getMessage());
            json_response(['error' => 'Unable to save investor profile'], 500);
        }

        $createdProfile = $model->findById((string) $investorId);
        if ($createdProfile === null) {
            json_response(['error' => 'Investor profile was not created'], 500);
        }
        try {
            (new MatchingService())->refreshForInvestorUser($userId);
        } catch (PDOException $error) {
            error_log('Investor profile saved but matching refresh failed: ' . $error->getMessage());
            json_response([
                'error' => 'Profile saved, but matches could not be refreshed',
            ], 503);
        }

        json_response([
            'message' => 'Investor profile created successfully',
            'profile' => $model->withCompletion($createdProfile),
        ], 201);
    }

    public function updateProfile(): void
    {
        InvestorMiddleware::check();
        $userId = (int) AuthMiddleware::userId();
        $model = new Investor();

        if ($model->findByUserId($userId) === null) {
            json_response(['error' => 'Investor profile not found'], 404);
        }

        $profile = $this->validatedProfile($this->requestData());
        try {
            $model->updateProfileForUser($userId, $profile);
        } catch (PDOException $error) {
            error_log('Investor profile update failed: ' . $error->getMessage());
            json_response(['error' => 'Unable to update investor profile'], 500);
        }

        $updatedProfile = $model->findByUserId($userId);
        if ($updatedProfile === null) {
            json_response(['error' => 'Investor profile not found'], 404);
        }
        try {
            (new MatchingService())->refreshForInvestorUser($userId);
        } catch (PDOException $error) {
            error_log('Investor profile updated but matching refresh failed: ' . $error->getMessage());
            json_response([
                'error' => 'Profile updated, but matches could not be refreshed',
            ], 503);
        }

        json_response([
            'message' => 'Investor profile updated successfully',
            'profile' => $model->withCompletion($updatedProfile),
        ]);
    }

    public function uploadImage(): void
    {
        InvestorMiddleware::check();
        $userId = (int) AuthMiddleware::userId();
        $model = new Investor();

        if ($model->findByUserId($userId) === null) {
            json_response(['error' => 'Investor profile not found'], 404);
        }

        $file = $_FILES['profile_image'] ?? null;
        if (!is_array($file)) {
            json_response(['error' => 'Choose a profile image to upload'], 422);
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_INI_SIZE ||
            ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_FORM_SIZE) {
            json_response(['error' => 'Profile image exceeds the upload size limit'], 413);
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            json_response(['error' => 'Profile image could not be uploaded'], 422);
        }

        $uploadConfig = require __DIR__ . '/../../config/upload.php';
        $maximumSize = (int) ($uploadConfig['max_size'] ?? 0);
        $temporaryPath = $file['tmp_name'] ?? '';
        if ($maximumSize < 1 || !is_uploaded_file($temporaryPath)) {
            json_response(['error' => 'Profile image could not be validated'], 422);
        }

        $fileSize = filesize($temporaryPath);
        if ($fileSize === false) {
            json_response(['error' => 'Profile image could not be validated'], 422);
        }
        if ($fileSize > $maximumSize) {
            json_response(['error' => 'Profile image exceeds the upload size limit'], 413);
        }

        $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        $imageInfo = getimagesize($temporaryPath);
        if (!isset($extensions[$mimeType]) ||
            $imageInfo === false ||
            $imageInfo[0] > 6000 ||
            $imageInfo[1] > 6000 ||
            $imageInfo[0] * $imageInfo[1] > 25000000) {
            json_response([
                'error' => 'Image must be a valid PNG, JPEG, or WebP file',
            ], 422);
        }

        $directory = rtrim($uploadConfig['path'], DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . 'investor-logos';
        if (!is_dir($directory) &&
            !mkdir($directory, 0755, true) &&
            !is_dir($directory)) {
            error_log('Unable to create investor image upload directory');
            json_response(['error' => 'Image storage is unavailable'], 500);
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mimeType];
        $destination = $directory . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($temporaryPath, $destination)) {
            error_log('Unable to move uploaded investor image');
            json_response(['error' => 'Unable to save profile image'], 500);
        }

        try {
            $updated = $model->updateImageForUser($userId, $filename);
        } catch (PDOException $error) {
            unlink($destination);
            error_log('Investor profile image update failed: ' . $error->getMessage());
            json_response(['error' => 'Unable to update profile image'], 500);
        }
        if (!$updated) {
            unlink($destination);
            json_response(['error' => 'Investor profile not found'], 404);
        }

        $profile = $model->findByUserId($userId);
        if ($profile === null) {
            json_response(['error' => 'Investor profile not found'], 404);
        }

        json_response([
            'message' => 'Investor profile image updated successfully',
            'profile' => $model->withCompletion($profile),
        ]);
    }

    public function dashboard(): void
    {
        InvestorMiddleware::check();
        AuthMiddleware::requireApproved();

        try {
            (new MatchingService())->refreshForInvestorUser(
                (int) AuthMiddleware::userId()
            );
        } catch (PDOException $error) {
            error_log('Investor dashboard match refresh failed: ' . $error->getMessage());
            json_response(['error' => 'Unable to refresh investor dashboard matches'], 503);
        }

        json_response(
            (new Investor())->dashboard((int) AuthMiddleware::userId())
        );
    }

    public function investments(): void
    {
        InvestorMiddleware::check();
        AuthMiddleware::requireApproved();

        json_response([
            'items' => (new Investor())->investmentsForUser(
                (int) AuthMiddleware::userId()
            ),
        ]);
    }

    public function matches(): void
    {
        InvestorMiddleware::check();
        AuthMiddleware::requireApproved();

        json_response([
            'items' => (new MatchEntity())->forInvestor(
                (int) AuthMiddleware::userId()
            ),
        ]);
    }

    public function fundingRequests(): void
    {
        InvestorMiddleware::check();
        AuthMiddleware::requireApproved();
        json_response([
            'items' => (new FundingRequest())->openRequests(),
        ]);
    }

    public function createInvestment(): void
    {
        InvestorMiddleware::check();
        AuthMiddleware::requireApproved();
        $profile = (new Investor())->findByUserId(
            (int) AuthMiddleware::userId()
        );
        if ($profile === null) {
            json_response(['error' => 'Investor profile not found'], 404);
        }

        $input = $this->requestData();
        $startupId = filter_var(
            $input['startup_id'] ?? null,
            FILTER_VALIDATE_INT
        );
        $amountValue = $input['amount'] ?? null;
        $amount = is_numeric($amountValue) ? (float) $amountValue : 0.0;
        $status = $input['status'] ?? 'pending';

        if ($startupId === false || $startupId < 1) {
            json_response(['error' => 'A valid startup_id is required'], 422);
        }
        if ($amount <= 0 || $amount > 999999999999999) {
            json_response(['error' => 'Enter a positive investment amount'], 422);
        }
        if (!in_array($status, ['pending', 'approved', 'completed', 'cancelled'], true)) {
            json_response(['error' => 'Invalid investment status'], 422);
        }

        $startup = (new Startup())->findById((string) $startupId);
        if ($startup === null) {
            json_response(['error' => 'Startup not found'], 404);
        }

        $id = (new Investment())->createForInvestor(
            (int) $profile['id'],
            $startupId,
            $amount,
            $status
        );
        json_response([
            'message' => 'Investment activity recorded.',
            'item' => [
                'id' => $id,
                'startup_id' => $startupId,
                'amount' => number_format($amount, 2, '.', ''),
                'status' => $status,
            ],
        ], 201);
    }

    private function requestData(): array
    {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            json_response(['error' => 'Request body must be a JSON object'], 400);
        }

        return $input;
    }

    private function validatedProfile(array $input): array
    {
        $result = Investor::validateProfile($input);
        if ($result['errors'] !== []) {
            json_response([
                'error' => 'Please correct the investor profile fields',
                'errors' => $result['errors'],
            ], 422);
        }

        return $result['profile'];
    }
}
