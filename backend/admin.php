<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.gc_maxlifetime', '1800');
$cookiePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/backend/admin.php')), '/') . '/';
session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Strict',
    'path' => $cookiePath,
]);
session_start();
fitness_admin_headers();

$message = '';
$isAuthenticated = isset($_SESSION['admin_user']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!fitness_verify_csrf()) {
        http_response_code(400);
        $message = 'Форма устарела. Обновите страницу и попробуйте ещё раз.';
    } elseif (($_POST['action'] ?? '') === 'login') {
        try {
            $admin = fitness_config()['admin'];
            $username = trim(fitness_post_string('username'));
            $password = fitness_post_string('password');
            if (
                hash_equals($admin['username'], $username)
                && password_verify($password, $admin['password_hash'])
            ) {
                session_regenerate_id(true);
                $_SESSION['admin_user'] = $username;
                header('Location: admin.php', true, 303);
                exit;
            }
        } catch (Throwable $error) {
            error_log('FitnessPro admin login failed: ' . $error->getMessage());
            http_response_code(503);
            $message = 'Панель временно недоступна. Проверьте настройки backend на хостинге.';
        }
        if ($message === '') {
            http_response_code(401);
            $message = 'Неверный логин или пароль.';
        }
    } elseif (($_POST['action'] ?? '') === 'logout') {
        $_SESSION = [];
        session_destroy();
        header('Location: admin.php', true, 303);
        exit;
    } elseif ($isAuthenticated) {
        $leadId = filter_var(fitness_post_string('lead_id'), FILTER_VALIDATE_INT);
        $action = fitness_post_string('action');

        if (!$leadId || $leadId < 1) {
            http_response_code(422);
            $message = 'Не удалось определить заявку.';
        } else {
            try {
                if ($action === 'status') {
                    $status = fitness_post_string('status');
                    if (!in_array($status, ['new', 'contacted'], true)) {
                        http_response_code(422);
                        $message = 'Недопустимый статус заявки.';
                    } else {
                        $statement = fitness_database()->prepare('UPDATE leads SET status = :status WHERE id = :id');
                        $statement->execute(['status' => $status, 'id' => $leadId]);
                    }
                } elseif ($action === 'delete') {
                    $statement = fitness_database()->prepare('DELETE FROM leads WHERE id = :id');
                    $statement->execute(['id' => $leadId]);
                } else {
                    http_response_code(400);
                    $message = 'Неизвестное действие.';
                }
            } catch (Throwable $error) {
                error_log('FitnessPro lead administration failed: ' . $error->getMessage());
                http_response_code(503);
                $message = 'Не удалось обновить заявку. Попробуйте позже.';
            }

            if ($message === '') {
                header('Location: admin.php', true, 303);
                exit;
            }
        }
    } else {
        http_response_code(400);
        $message = 'Неизвестное действие.';
    }
}

$csrfToken = fitness_csrf_token();
$leads = [];
$loadError = '';
if (isset($_SESSION['admin_user'])) {
    try {
        $leads = fitness_database()
            ->query('SELECT id, name, phone, preferred_trainer, source_path, status, created_at
                     FROM leads ORDER BY created_at DESC, id DESC LIMIT 100')
            ->fetchAll();
    } catch (Throwable $error) {
        error_log('FitnessPro admin inbox failed: ' . $error->getMessage());
        http_response_code(503);
        $loadError = 'Не удалось загрузить заявки. Проверьте подключение к базе данных.';
    }
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Заявки клуба — FitnessPro</title>
  <style>
    :root { color-scheme: dark; font-family: Arial, sans-serif; background: #0c1423; color: #f2f6fd; }
    body { margin: 0; padding: 32px 16px; }
    main { width: min(1060px, 100%); margin: 0 auto; }
    h1 { margin: 0 0 8px; font-size: clamp(26px, 5vw, 40px); }
    p { color: #a0aec2; line-height: 1.6; }
    .panel, .login { padding: 24px; border: 1px solid #29374c; border-radius: 14px; background: #121e30; }
    .login { width: min(420px, 100%); margin: 8vh auto; }
    label { display: block; margin: 16px 0 7px; color: #c5d3e6; }
    input, button { min-height: 42px; padding: 9px 12px; border: 1px solid #354763; border-radius: 8px; background: #0c1423; color: #f2f6fd; font: inherit; }
    input { width: 100%; }
    button { cursor: pointer; background: #287fe0; border-color: #287fe0; }
    button.secondary { background: transparent; border-color: #52647e; }
    button.danger { background: transparent; border-color: #864b55; color: #ffb5ad; }
    form.inline { display: inline-flex; gap: 7px; align-items: center; margin: 4px 4px 4px 0; }
    select { min-height: 38px; padding: 7px; border: 1px solid #354763; border-radius: 8px; background: #0c1423; color: #f2f6fd; }
    .notice { padding: 12px 14px; border-radius: 8px; background: #182b44; color: #c8dfff; }
    .error { background: #3a2028; color: #ffc2b8; }
    .table-wrap { overflow-x: auto; margin-top: 20px; }
    table { width: 100%; border-collapse: collapse; min-width: 720px; }
    th, td { padding: 13px 10px; border-bottom: 1px solid #29374c; text-align: left; vertical-align: top; }
    th { color: #a0aec2; font-size: 13px; font-weight: 500; }
    td { line-height: 1.5; }
    a { color: #86bdff; }
    .muted { color: #a0aec2; font-size: 13px; }
    .topline { display: flex; justify-content: space-between; align-items: start; gap: 16px; }
    @media (max-width: 600px) { body { padding: 18px 12px; } .panel, .login { padding: 17px; } .topline { flex-direction: column; } }
  </style>
</head>
<body>
<main>
<?php if (!isset($_SESSION['admin_user'])): ?>
  <section class="login">
    <h1>Заявки клуба</h1>
    <p>Войдите, чтобы просмотреть обращения посетителей.</p>
    <?php if ($message !== ''): ?><p class="notice error"><?= fitness_escape($message) ?></p><?php endif; ?>
    <form method="post" action="admin.php">
      <input type="hidden" name="action" value="login">
      <input type="hidden" name="csrf_token" value="<?= fitness_escape($csrfToken) ?>">
      <label for="username">Логин</label>
      <input id="username" name="username" autocomplete="username" required>
      <label for="password">Пароль</label>
      <input id="password" type="password" name="password" autocomplete="current-password" required>
      <p><button type="submit">Войти</button></p>
    </form>
  </section>
<?php else: ?>
  <div class="topline">
    <div>
      <h1>Заявки клуба</h1>
      <p>Последние 100 обращений с формы сайта. Новые заявки помечены статусом «Новая», время указано по UTC.</p>
    </div>
    <form method="post" action="admin.php">
      <input type="hidden" name="action" value="logout">
      <input type="hidden" name="csrf_token" value="<?= fitness_escape($csrfToken) ?>">
      <button class="secondary" type="submit">Выйти</button>
    </form>
  </div>
  <section class="panel">
    <?php if ($message !== ''): ?><p class="notice error"><?= fitness_escape($message) ?></p><?php endif; ?>
    <?php if ($loadError !== ''): ?>
      <p class="notice error"><?= fitness_escape($loadError) ?></p>
    <?php elseif ($leads === []): ?>
      <p>Пока заявок нет.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Дата и статус</th><th>Контакт</th><th>Запрос</th><th>Действия</th></tr></thead>
          <tbody>
          <?php foreach ($leads as $lead): ?>
            <tr>
              <td>
                <?= fitness_escape((string) $lead['created_at']) ?><br>
                <span class="muted"><?= $lead['status'] === 'new' ? 'Новая' : 'Связались' ?></span>
              </td>
              <td>
                <strong><?= fitness_escape($lead['name']) ?></strong><br>
                <a href="tel:<?= fitness_escape($lead['phone']) ?>"><?= fitness_escape($lead['phone']) ?></a>
              </td>
              <td>
                <?= $lead['preferred_trainer'] !== null && $lead['preferred_trainer'] !== ''
                    ? 'Тренер: ' . fitness_escape($lead['preferred_trainer'])
                    : 'Знакомство с клубом' ?><br>
                <span class="muted">Страница: <?= fitness_escape($lead['source_path']) ?></span>
              </td>
              <td>
                <form class="inline" method="post" action="admin.php">
                  <input type="hidden" name="csrf_token" value="<?= fitness_escape($csrfToken) ?>">
                  <input type="hidden" name="lead_id" value="<?= (int) $lead['id'] ?>">
                  <input type="hidden" name="action" value="status">
                  <select name="status" aria-label="Статус заявки">
                    <option value="new" <?= $lead['status'] === 'new' ? 'selected' : '' ?>>Новая</option>
                    <option value="contacted" <?= $lead['status'] === 'contacted' ? 'selected' : '' ?>>Связались</option>
                  </select>
                  <button class="secondary" type="submit">Сохранить</button>
                </form>
                <details>
                  <summary>Удалить</summary>
                  <form class="inline" method="post" action="admin.php">
                    <input type="hidden" name="csrf_token" value="<?= fitness_escape($csrfToken) ?>">
                    <input type="hidden" name="lead_id" value="<?= (int) $lead['id'] ?>">
                    <input type="hidden" name="action" value="delete">
                    <button class="danger" type="submit">Подтвердить удаление</button>
                  </form>
                </details>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>
</main>
</body>
</html>
