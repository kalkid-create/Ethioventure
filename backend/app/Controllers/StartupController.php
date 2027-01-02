<?php

require_once __DIR__ . '/../Middleware/StartupMiddleware.php';
require_once __DIR__ . '/../Models/Startup.php';
require_once __DIR__ . '/../Models/FundingRequest.php';
require_once __DIR__ . '/../Services/MatchingService.php';

class StartupController
{
    public function index(): void
    {
        AuthMiddleware::requireApproved();
        $filters = $this->startupFilters($_GET);
        $model = new Startup();
        $items = array_map(
            [$this, 'publicProfile'],
            $model->search($filters)
        );

        json_response(['items' => $items]);
    }

    public function show(string $id): void
    {
        AuthMiddleware::requireApproved();

        if (!ctype_digit($id) || (int) $id < 1) {
            json_response(['error' => 'Startup not found'], 404);
        }

        $profile = (new Startup())->findById($id);
        if ($profile === null) {
            json_response(['error' => 'Startup not found'], 404);
        }

        json_response(['item' => $this->publicProfile($profile)]);
    }

    public function profile(): void
    {
        StartupMiddleware::check();
        $userId = AuthMiddleware::userId();
        $profile = (new Startup())->findByUserId((int) $userId);

        if ($profile === null) {
            json_response(['error' => 'Startup profile not found'], 404);
        }

        json_response(['profile' => $this->profileWithCompletion($profile)]);
    }

    public function createProfile(): void
    {
        StartupMiddleware::check();
        $userId = (int) AuthMiddleware::userId();
        $model = new Startup();

        if ($model->findByUserId($userId) !== null) {
            json_response(['error' => 'A startup profile already exists'], 409);
        }

        $profile = $this->validatedProfile($this->requestData());

        try {
            $startupId = $model->createProfile($userId, $profile);
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                json_response(['error' => 'A startup profile already exists'], 409);
            }

            error_log('Startup profile creation failed: ' . $error->getMessage());
            json_response(['error' => 'Unable to save startup profile'], 500);
        }

        $createdProfile = $model->findById((string) $startupId);
        if ($createdProfile === null) {
            json_response(['error' => 'Startup profile was not created'], 500);
        }
        try {
            (new MatchingService())->refreshForStartupUser($userId);
        } catch (PDOException $error) {
            error_log('Startup profile saved but matching refresh failed: ' . $error->getMessage());
            json_response([
                'error' => 'Profile saved, but matches could not be refreshed',
            ], 503);
        }

        json_response([
            'message' => 'Startup profile created successfully',
            'profile' => $this->profileWithCompletion($createdProfile),
        ], 201);
    }

    public function updateProfile(): void
    {
        StartupMiddleware::check();
        $userId = (int) AuthMiddleware::userId();
        $model = new Startup();

        if ($model->findByUserId($userId) === null) {
            json_response(['error' => 'Startup profile not found'], 404);
        }

        $profile = $this->validatedProfile($this->requestData());

        try {
            $model->updateProfileForUser($userId, $profile);
        } catch (PDOException $error) {
            error_log('Startup profile update failed: ' . $error->getMessage());
            json_response(['error' => 'Unable to update startup profile'], 500);
        }

        $updatedProfile = $model->findByUserId($userId);
        if ($updatedProfile === null) {
            json_response(['error' => 'Startup profile not found'], 404);
        }
        try {
            (new MatchingService())->refreshForStartupUser($userId);
        } catch (PDOException $error) {
            error_log('Startup profile updated but matching refresh failed: ' . $error->getMessage());
            json_response([
                'error' => 'Profile updated, but matches could not be refreshed',
            ], 503);
        }

        json_response([
            'message' => 'Startup profile updated successfully',
            'profile' => $this->profileWithCompletion($updatedProfile),
        ]);
    }

    public function uploadLogo(): void
    {
        StartupMiddleware::check();
        $userId = (int) AuthMiddleware::userId();
        $model = new Startup();

        if ($model->findByUserId($userId) === null) {
            json_response(['error' => 'Startup profile not found'], 404);
        }

        $file = $_FILES['logo'] ?? null;
        if (!is_array($file)) {
            json_response(['error' => 'Choose a logo image to upload'], 422);
        }

        if ($file['error'] === UPLOAD_ERR_INI_SIZE ||
            $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            json_response(['error' => 'Logo image exceeds the upload size limit'], 413);
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            json_response(['error' => 'Logo image could not be uploaded'], 422);
        }

        $uploadConfig = require __DIR__ . '/../../config/upload.php';
        $maximumSize = (int) ($uploadConfig['max_size'] ?? 0);
        $temporaryPath = $file['tmp_name'] ?? '';
        $fileSize = is_uploaded_file($temporaryPath)
            ? filesize($temporaryPath)
            : false;

        if ($maximumSize < 1 || $fileSize === false) {
            json_response(['error' => 'Logo image could not be validated'], 422);
        }

        if ($fileSize > $maximumSize) {
            json_response(['error' => 'Logo image exceeds the upload size limit'], 413);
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
                'error' => 'Logo must be a valid PNG, JPEG, or WebP image',
            ], 422);
        }

        $directory = rtrim($uploadConfig['path'], DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . 'startup-logos';
        if (!is_dir($directory) &&
            !mkdir($directory, 0755, true) &&
            !is_dir($directory)) {
            error_log('Unable to create startup logo upload directory');
            json_response(['error' => 'Logo storage is unavailable'], 500);
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mimeType];
        $destination = $directory . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($temporaryPath, $destination)) {
            error_log('Unable to move uploaded startup logo');
            json_response(['error' => 'Unable to save logo image'], 500);
        }

        try {
            $updated = $model->updateLogoForUser($userId, $filename);
        } catch (PDOException $error) {
            unlink($destination);
            error_log('Startup logo update failed: ' . $error->getMessage());
            json_response(['error' => 'Unable to update startup logo'], 500);
        }

        if (!$updated) {
            unlink($destination);
            json_response(['error' => 'Startup profile not found'], 404);
        }

        $profile = $model->findByUserId($userId);
        if ($profile === null) {
            json_response(['error' => 'Startup profile not found'], 404);
        }

        json_response([
            'message' => 'Startup logo updated successfully',
            'profile' => $this->profileWithCompletion($profile),
        ]);
    }

    public function dashboard(): void
    {
        StartupMiddleware::check();
        AuthMiddleware::requireApproved();
        $userId = (int) AuthMiddleware::userId();
        $profile = (new Startup())->findByUserId($userId);
        if ($profile === null) {
            json_response([
                'profile' => null,
                'stats' => [
                    'profile_completion' => 0,
                    'match_count' => 0,
                    'funding_request_count' => 0,
                    'accepted_connection_count' => 0,
                    'unread_message_count' => 0,
                    'unread_notification_count' => 0,
                ],
            ]);
        }

        $startupId = (int) $profile['id'];
        $matchStatement = db()->prepare(
            'SELECT COUNT(*) FROM matches WHERE startup_id = ?'
        );
        $matchStatement->execute([$startupId]);
        $matchCount = (int) $matchStatement->fetchColumn();

        $acceptedStatement = db()->prepare(
            "SELECT COUNT(*) FROM matches
             WHERE startup_id = ? AND status IN ('accepted', 'connected')"
        );
        $acceptedStatement->execute([$startupId]);
        $acceptedCount = (int) $acceptedStatement->fetchColumn();

        $fundingStatement = db()->prepare(
            'SELECT COUNT(*) FROM funding_requests WHERE startup_id = ?'
        );
        $fundingStatement->execute([$startupId]);
        $fundingCount = (int) $fundingStatement->fetchColumn();

        $messageStatement = db()->prepare(
            'SELECT COUNT(*) FROM messages WHERE recipient_id = ? AND read_at IS NULL'
        );
        $messageStatement->execute([$userId]);
        $unreadMessages = (int) $messageStatement->fetchColumn();

        $notificationStatement = db()->prepare(
            'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0'
        );
        $notificationStatement->execute([$userId]);
        $unreadNotifications = (int) $notificationStatement->fetchColumn();

        $fields = [
            'name',
            'industry',
            'description',
            'location',
            'stage',
            'website',
            'funding_goal',
            'contact_email',
        ];
        $completed = 0;
        foreach ($fields as $field) {
            if (isset($profile[$field]) && trim((string) $profile[$field]) !== '') {
                $completed++;
            }
        }

        json_response([
            'profile' => $this->profileWithCompletion($profile),
            'stats' => [
                'profile_completion' => (int) round(($completed / count($fields)) * 100),
                'match_count' => $matchCount,
                'funding_request_count' => $fundingCount,
                'accepted_connection_count' => $acceptedCount,
                'unread_message_count' => $unreadMessages,
                'unread_notification_count' => $unreadNotifications,
            ],
        ]);
    }

    public function fundingRequests(): void
    {
        StartupMiddleware::check();
        AuthMiddleware::requireApproved();
        $profile = (new Startup())->findByUserId(
            (int) AuthMiddleware::userId()
        );

        if ($profile === null) {
            json_response(['error' => 'Startup profile not found'], 404);
        }

        $items = (new Startup())->fundingRequests((int) $profile['id']);
        json_response(['items' => $items]);
    }

    public function createFundingRequest(): void
    {
        StartupMiddleware::check();
        AuthMiddleware::requireApproved();
        $profile = (new Startup())->findByUserId(
            (int) AuthMiddleware::userId()
        );
        if ($profile === null) {
            json_response(['error' => 'Startup profile not found'], 404);
        }

        $input = $this->requestData();
        [$amount, $title, $description, $status, $errors] =
            $this->validateFundingRequest($input);
        if ($errors !== []) {
            json_response(['error' => 'Invalid funding request', 'errors' => $errors], 422);
        }

        $id = (new FundingRequest())->createForStartup(
            (int) $profile['id'],
            $amount,
            $title,
            $description,
            $status
        );
        json_response([
            'message' => 'Funding request created.',
            'item' => [
                'id' => $id,
                'amount' => number_format($amount, 2, '.', ''),
                'title' => $title,
                'description' => $description,
                'status' => $status,
            ],
        ], 201);
    }

    public function updateFundingRequest(string $id): void
    {
        StartupMiddleware::check();
        AuthMiddleware::requireApproved();
        if (!ctype_digit($id) || (int) $id < 1) {
            json_response(['error' => 'Funding request not found'], 404);
        }

        $profile = (new Startup())->findByUserId(
            (int) AuthMiddleware::userId()
        );
        if ($profile === null) {
            json_response(['error' => 'Startup profile not found'], 404);
        }

        $input = $this->requestData();
        [$amount, $title, $description, $status, $errors] =
            $this->validateFundingRequest($input);
        if ($errors !== []) {
            json_response(['error' => 'Invalid funding request', 'errors' => $errors], 422);
        }

        $updated = (new FundingRequest())->updateForStartup(
            (int) $id,
            (int) $profile['id'],
            $amount,
            $title,
            $description,
            $status
        );
        if (!$updated) {
            json_response([
                'error' => 'Funding request not found or cannot be edited.',
            ], 404);
        }

        json_response(['message' => 'Funding request updated.']);
    }

    private function validateFundingRequest(array $input): array
    {
        $errors = [];
        $amountValue = $input['amount'] ?? null;
        $title = $input['title'] ?? null;
        $description = $input['description'] ?? $input['purpose'] ?? null;
        $status = $input['status'] ?? 'draft';

        $amount = is_numeric($amountValue) ? (float) $amountValue : 0.0;
        if ($amount <= 0 || $amount > 999999999999999) {
            $errors['amount'] = 'Enter a positive funding amount.';
        }
        if (!is_string($title) || mb_strlen(trim($title)) < 3 ||
            mb_strlen(trim($title)) > 180) {
            $errors['title'] = 'Title must contain between 3 and 180 characters.';
        }
        if (!is_string($description) || mb_strlen(trim($description)) < 20 ||
            mb_strlen(trim($description)) > 2000) {
            $errors['description'] = 'Description must contain between 20 and 2000 characters.';
        }
        if (!is_string($status) || !in_array($status, ['draft', 'open'], true)) {
            $errors['status'] = 'Status must be draft or open.';
        }

        return [
            $amount,
            is_string($title) ? trim($title) : '',
            is_string($description) ? trim($description) : '',
            is_string($status) ? $status : 'draft',
            $errors,
        ];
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
        $errors = [];
        $fields = [
            'name' => 180,
            'industry' => 120,
            'location' => 120,
            'website' => 255,
            'description' => 2000,
            'funding_stage' => 80,
            'contact_email' => 190,
            'contact_phone' => 40,
        ];
        $values = [];

        foreach ($fields as $field => $maximumLength) {
            $value = $input[$field] ?? '';
            if (!is_string($value)) {
                $errors[$field] = 'This field must be text.';
                continue;
            }

            $values[$field] = trim($value);
            if (strlen($values[$field]) > $maximumLength) {
                $errors[$field] = 'This field exceeds the maximum length.';
            }
        }

        if (strlen($values['name'] ?? '') < 2) {
            $errors['name'] = 'Startup name must contain at least 2 characters.';
        }
        if (($values['industry'] ?? '') === '' ||
            !in_array($values['industry'], Startup::ALLOWED_INDUSTRIES, true)) {
            $errors['industry'] = 'Choose a supported industry.';
        }
        if (($values['location'] ?? '') === '') {
            $errors['location'] = 'Location is required.';
        }
        if (strlen($values['description'] ?? '') < 20) {
            $errors['description'] = 'Description must contain at least 20 characters.';
        }
        if (!in_array(
            $values['funding_stage'] ?? '',
            Startup::ALLOWED_STAGES,
            true
        )) {
            $errors['funding_stage'] = 'Choose a supported funding stage.';
        }
        if (!filter_var($values['contact_email'] ?? '', FILTER_VALIDATE_EMAIL)) {
            $errors['contact_email'] = 'Enter a valid contact email address.';
        }

        $website = $values['website'] ?? '';
        if ($website !== '') {
            $scheme = strtolower((string) parse_url($website, PHP_URL_SCHEME));
            if (!filter_var($website, FILTER_VALIDATE_URL) ||
                !in_array($scheme, ['http', 'https'], true)) {
                $errors['website'] = 'Enter a valid HTTP or HTTPS website URL.';
            }
        }

        $phone = $values['contact_phone'] ?? '';
        if ($phone !== '' &&
            (!preg_match('/^[+0-9().\-\s]{7,40}$/', $phone) ||
                strlen(preg_replace('/\D/', '', $phone)) < 7)) {
            $errors['contact_phone'] = 'Enter a valid contact phone number.';
        }

        $fundingGoal = $input['funding_goal'] ?? '';
        if (!is_string($fundingGoal) && !is_int($fundingGoal) &&
            !is_float($fundingGoal)) {
            $errors['funding_goal'] = 'Funding goal must be a number.';
        } else {
            $fundingGoal = trim((string) $fundingGoal);
            if ($fundingGoal !== '' &&
                (!preg_match('/^\d{1,13}(?:\.\d{1,2})?$/', $fundingGoal) ||
                    (float) $fundingGoal <= 0)) {
                $errors['funding_goal'] = 'Enter a positive amount with up to two decimals.';
            }
        }

        $foundedYear = $input['founded_year'] ?? '';
        if (!is_string($foundedYear) && !is_int($foundedYear)) {
            $errors['founded_year'] = 'Founded year must be a whole year.';
        } else {
            $foundedYear = trim((string) $foundedYear);
            if ($foundedYear !== '' &&
                (!ctype_digit($foundedYear) ||
                    (int) $foundedYear < 1800 ||
                    (int) $foundedYear > (int) date('Y'))) {
                $errors['founded_year'] = 'Enter a valid year that is not in the future.';
            }
        }

        $teamSize = $input['team_size'] ?? '';
        if (!is_string($teamSize) && !is_int($teamSize)) {
            $errors['team_size'] = 'Team size must be a whole number.';
        } else {
            $teamSize = trim((string) $teamSize);
            if ($teamSize !== '' &&
                (!ctype_digit($teamSize) ||
                    (int) $teamSize < 1 ||
                    (int) $teamSize > 100000)) {
                $errors['team_size'] = 'Enter a team size between 1 and 100000.';
            }
        }

        if ($errors !== []) {
            json_response([
                'error' => 'Please correct the startup profile fields',
                'errors' => $errors,
            ], 422);
        }

        return [
            'name' => $values['name'],
            'industry' => $values['industry'],
            'location' => $values['location'],
            'website' => $website,
            'description' => $values['description'],
            'stage' => $values['funding_stage'],
            'funding_needed' => $fundingGoal === '' ? '0.00' : $fundingGoal,
            'contact_email' => $values['contact_email'],
            'contact_phone' => $phone,
            'founded_year' => $foundedYear === '' ? null : (int) $foundedYear,
            'team_size' => $teamSize === '' ? null : (int) $teamSize,
        ];
    }

    private function profileWithCompletion(array $profile): array
    {
        $fields = [
            'name',
            'industry',
            'description',
            'location',
            'website',
            'funding_stage',
            'contact_email',
            'contact_phone',
            'founded_year',
            'team_size',
            'logo_path',
        ];
        $completed = 0;
        foreach ($fields as $field) {
            if (isset($profile[$field]) && trim((string) $profile[$field]) !== '') {
                $completed++;
            }
        }
        if ((float) ($profile['funding_needed'] ?? 0) > 0) {
            $completed++;
        }

        $profile['profile_completion'] = (int) round(
            ($completed / (count($fields) + 1)) * 100
        );

        return $profile;
    }

    private function publicProfile(array $profile): array
    {
        unset($profile['user_id'], $profile['contact_email'], $profile['contact_phone']);

        return $profile;
    }

    private function startupFilters(array $query): array
    {
        $errors = [];
        $values = [];
        foreach ([
            'search' => 120,
            'industry' => 40,
            'location' => 120,
            'stage' => 40,
        ] as $field => $maximumLength) {
            $value = $query[$field] ?? '';
            if (!is_string($value)) {
                $errors[$field] = 'Filter must be text.';
                continue;
            }
            $values[$field] = trim($value);
            if (strlen($values[$field]) > $maximumLength) {
                $errors[$field] = 'Filter is too long.';
            }
        }

        if (($values['industry'] ?? '') !== '' &&
            !in_array($values['industry'], Startup::ALLOWED_INDUSTRIES, true)) {
            $errors['industry'] = 'Choose a supported industry filter.';
        }
        if (($values['stage'] ?? '') !== '' &&
            !in_array($values['stage'], Startup::ALLOWED_STAGES, true)) {
            $errors['stage'] = 'Choose a supported funding stage filter.';
        }

        if ($errors !== []) {
            json_response([
                'error' => 'One or more startup filters are invalid',
                'errors' => $errors,
            ], 422);
        }

        return $values;
    }
}
