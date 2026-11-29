<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function fitness_json_response(int $status, array $payload): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

function fitness_reject_origin(): bool
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin === '') {
        return false;
    }

    $originHost = parse_url($origin, PHP_URL_HOST);
    $requestHost = parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
    $originScheme = parse_url($origin, PHP_URL_SCHEME);
    $requestScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $originPort = parse_url($origin, PHP_URL_PORT) ?? ($originScheme === 'https' ? 443 : 80);
    $requestPort = parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_PORT) ?? ($requestScheme === 'https' ? 443 : 80);

    return !is_string($originHost)
        || !is_string($requestHost)
        || !hash_equals(strtolower($requestHost), strtolower($originHost))
        || $originScheme !== $requestScheme
        || $originPort !== $requestPort;
}

function fitness_submit_lead(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        fitness_json_response(405, ['ok' => false, 'message' => 'Используйте форму на сайте, чтобы отправить заявку.']);
    }

    $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($contentLength > 16_384) {
        fitness_json_response(413, ['ok' => false, 'message' => 'Форма слишком большая. Обновите страницу и попробуйте снова.']);
    }

    if (fitness_reject_origin()) {
        fitness_json_response(403, ['ok' => false, 'message' => 'Не удалось проверить источник запроса. Обновите страницу и попробуйте снова.']);
    }

    $cookiePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/backend/leads.php')), '/') . '/';
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => $cookiePath,
    ]);
    session_start();

    $now = time();
    $recentSubmissions = $_SESSION['lead_submissions'] ?? [];
    if (!is_array($recentSubmissions)) {
        $recentSubmissions = [];
    }
    $recentSubmissions = array_values(array_filter(
        $recentSubmissions,
        static fn ($submittedAt): bool => is_int($submittedAt) && $submittedAt > $now - 900,
    ));
    if (count($recentSubmissions) >= 5) {
        fitness_json_response(429, ['ok' => false, 'message' => 'Превышено число заявок за короткое время. Позвоните нам по телефону +7 (965) 200-44-99.']);
    }

    $name = trim(fitness_post_string('name'));
    $phoneCountry = fitness_post_string('phone-country');
    $localPhone = preg_replace('/\D+/', '', fitness_post_string('phone-local')) ?? '';
    $trainer = trim(fitness_post_string('preferred-trainer'));
    $sourcePath = trim(fitness_post_string('source-path'));
    $consent = fitness_post_string('personal-data-consent') === '1';
    $phoneLengths = [
        '+7' => [10, 10],
        '+1' => [10, 10],
        '+44' => [10, 10],
        '+33' => [9, 9],
        '+49' => [7, 12],
        '+90' => [10, 10],
        '+971' => [9, 9],
        '+375' => [9, 9],
        '+374' => [8, 8],
        '+995' => [9, 9],
        '+998' => [9, 9],
        '+91' => [10, 10],
        '+34' => [9, 9],
        '+48' => [9, 9],
        '+55' => [10, 11],
        '+61' => [9, 9],
        '+81' => [10, 10],
    ];
    $phoneRange = $phoneLengths[$phoneCountry] ?? null;
    $validPhone = $phoneRange !== null
        && strlen($localPhone) >= $phoneRange[0]
        && strlen($localPhone) <= $phoneRange[1];
    $phone = $validPhone ? $phoneCountry . $localPhone : '';

    if (trim(fitness_post_string('website')) !== '') {
        fitness_json_response(422, ['ok' => false, 'message' => 'Проверьте заполнение формы.']);
    }

    if (
        $name === ''
        || mb_strlen($name) > 100
        || !preg_match('/^\+[1-9]\d{6,14}$/', $phone)
        || mb_strlen($trainer) > 100
        || !preg_match('/^\/[a-zA-Z0-9._~!$&\'()*+,;=:@%\/-]{0,253}(?:#[a-zA-Z0-9._~!$&\'()*+,;=:@%\/-]{0,253})?$/', $sourcePath)
        || !$consent
    ) {
        fitness_json_response(422, ['ok' => false, 'message' => 'Проверьте имя, номер телефона и согласие на обработку данных.']);
    }

    try {
        $pdo = fitness_database();
        $statement = $pdo->prepare(
            'INSERT INTO leads (name, phone, preferred_trainer, source_path, consent_at)
             VALUES (:name, :phone, :preferred_trainer, :source_path, UTC_TIMESTAMP())',
        );
        $statement->execute([
            'name' => $name,
            'phone' => $phone,
            'preferred_trainer' => $trainer !== '' ? $trainer : null,
            'source_path' => $sourcePath,
        ]);
        $recentSubmissions[] = $now;
        $_SESSION['lead_submissions'] = $recentSubmissions;
    } catch (Throwable $error) {
        error_log('FitnessPro lead submission failed: ' . $error->getMessage());
        fitness_json_response(503, ['ok' => false, 'message' => 'Сейчас не удалось сохранить заявку. Позвоните нам по телефону +7 (965) 200-44-99.']);
    }

    $acceptsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
    if (!$acceptsJson) {
        header('Location: ../membership.html?submitted=1#contact', true, 303);
        exit;
    }

    fitness_json_response(201, ['ok' => true, 'message' => 'Заявка отправлена. Мы свяжемся с вами.']);
}

fitness_submit_lead();
