<?php
/** Front controller for the Ink API. */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
ini_set('display_errors', '0');

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

if ($path === '/ink/api/health') {
    if ($method !== 'GET') {
        header('Allow: GET');
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        exit;
    }
    echo json_encode(['status' => 'ok']);
    exit;
}

$methods = [
    '/ink/api/profile' => 'GET, PUT',
    '/ink/api/profile/lines' => 'PUT',
    '/ink/api/posts' => 'GET, POST',
    '/ink/api/auth/me' => 'GET',
    '/ink/api/auth/register' => 'POST',
    '/ink/api/auth/login' => 'POST',
    '/ink/api/auth/logout' => 'POST',
];
$route = str_starts_with($path, '/ink/api/') ? substr($path, strlen('/ink/api')) : '';
$community = require __DIR__ . '/src/community-routes.php';
if ($community !== null) {
    $methods[$path] = $community[1];
}
$postId = null;
if (preg_match('~^/ink/api/posts/([1-9][0-9]{0,9})$~D', $path, $match)) {
    $postId = (int) $match[1];
    $methods[$path] = 'PUT, DELETE';
}
if (!isset($methods[$path])) {
    http_response_code(404);
    echo json_encode(['error' => 'Not found']);
    exit;
}

require_once __DIR__ . '/src/Session.php';
header('Cache-Control: no-store');

try {
    Session::start();

    if ($path === '/ink/api/auth/me' && $method === 'GET') {
        echo json_encode(['user' => $_SESSION['user'] ?? null, 'csrf_token' => Session::csrfToken()]);
        exit;
    }

    if (!in_array($method, explode(', ', $methods[$path]), true)) {
        header('Allow: ' . $methods[$path]);
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        exit;
    }

    $profile = $path === '/ink/api/profile' || $path === '/ink/api/profile/lines';
    if (($profile || $community !== null) && !isset($_SESSION['user']['id'])) {
        http_response_code(401);
        echo json_encode(['error' => $profile ? 'Sign in to view your profile.' : 'Sign in to continue.']);
        exit;
    }

    if (($path === '/ink/api/posts' || $postId !== null) && !isset($_SESSION['user']['id'])) {
        http_response_code(401);
        echo json_encode(['error' => $method === 'GET' ? 'Sign in to view the timeline.' : 'Sign in to publish a post.']);
        exit;
    }

    if ($method !== 'GET' && !Session::isValidCsrfToken($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        http_response_code(403);
        echo json_encode(['error' => 'Invalid CSRF token']);
        exit;
    }

    if ($path === '/ink/api/auth/logout') {
        Session::logout();
        echo json_encode(['user' => null]);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input) && $path === '/ink/api/auth/register') {
        throw new InvalidArgumentException('Invalid registration details.');
    }

    require_once __DIR__ . '/src/Database.php';
    require_once __DIR__ . '/src/AuthService.php';
    $config = require __DIR__ . '/config/config.php';
    $db = Database::getConnection($config);
    if ($community !== null) {
        $handler = $community[0];
        require_once __DIR__ . '/src/' . $handler . '.php';
        try {
            $result = $handler::handle($db, (int) $_SESSION['user']['id'], $route, $method, is_array($input) ? $input : []);
            echo json_encode($result);
        } catch (OutOfBoundsException | DomainException | InvalidArgumentException $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $status = $error instanceof OutOfBoundsException ? 404 : ($error instanceof DomainException ? 409 : 422);
            http_response_code($status);
            echo json_encode(['error' => $error->getMessage()]);
        }
        exit;
    }
    if ($profile) {
        require_once __DIR__ . '/src/Profile.php';
        $owner = $_SESSION['user']['id'];
        try {
            if ($method === 'PUT') {
                if ($path === '/ink/api/profile/lines') {
                    Profile::saveLines($db, $owner, $input['lines'] ?? null);
                } else {
                    Profile::saveContact($db, $owner, $input['contact'] ?? null);
                }
            }
            echo json_encode(Profile::own($db, $owner));
        } catch (InvalidArgumentException $error) {
            http_response_code(422);
            echo json_encode(['error' => $path === '/ink/api/profile/lines'
                ? 'Enter five Ink Lines of 1 to 120 characters each.'
                : 'Enter contact text of up to 100 characters.']);
        }
        exit;
    }
    if ($path === '/ink/api/posts' && $method === 'GET') {
        $positive = ['options' => ['min_range' => 1]];
        $before = isset($_GET['before_id']) ? filter_var($_GET['before_id'], FILTER_VALIDATE_INT, $positive) : null;
        $limit = filter_var($_GET['limit'] ?? POSTS_PAGE_SIZE, FILTER_VALIDATE_INT, $positive);
        if ($before === false || $limit === false || $limit > POSTS_PAGE_SIZE) {
            http_response_code(422);
            echo json_encode(['error' => 'Invalid timeline pagination.']);
            exit;
        }
        require_once __DIR__ . '/src/Timeline.php';
        echo json_encode(Timeline::page($db, $_SESSION['user']['id'], $before, $limit));
        exit;
    }
    if ($method === 'DELETE' && $postId !== null) {
        $delete = $db->prepare('DELETE FROM posts WHERE id = ? AND user_id = ?');
        $delete->execute([$postId, $_SESSION['user']['id']]);
        if (!$delete->rowCount()) {
            http_response_code(404);
            echo json_encode(['error' => 'Post not found.']);
            exit;
        }
        echo json_encode(['deleted' => $postId]);
        exit;
    }
    if ($path === '/ink/api/posts' || $postId !== null) {
        $body = $input['body'] ?? null;
        $body = is_string($body) ? preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u', '', $body) : null;
        if ($body === null || !preg_match('/\A.{1,' . POST_MAX_LENGTH . '}\z/us', $body)) {
            http_response_code(422);
            echo json_encode(['error' => 'Write a post of 1 to 280 characters.']);
            exit;
        }
        if ($postId !== null) {
            $owner = $_SESSION['user']['id'];
            $db->beginTransaction();
            $find = $db->prepare('SELECT id FROM posts WHERE id = ? AND user_id = ? FOR UPDATE');
            $find->execute([$postId, $owner]);
            if (!$find->fetchColumn()) {
                $db->rollBack();
                http_response_code(404);
                echo json_encode(['error' => 'Post not found.']);
                exit;
            }
            $update = $db->prepare('UPDATE posts SET body = ?, updated_at = NOW() WHERE id = ? AND user_id = ?');
            $update->execute([$body, $postId, $owner]);
            $db->commit();
            echo json_encode(['post' => ['id' => $postId, 'body' => $body]]);
            exit;
        }
        $statement = $db->prepare('INSERT INTO posts (user_id, body) VALUES (?, ?)');
        $statement->execute([$_SESSION['user']['id'], $body]);
        http_response_code(201);
        echo json_encode(['post' => ['id' => (int) $db->lastInsertId(), 'body' => $body]]);
        exit;
    }
    $auth = new AuthService($db);
    if ($path === '/ink/api/auth/login') {
        // The host exposes a shared proxy address, so use one bucket per username.
        $user = $auth->login($input['username'] ?? null, $input['password'] ?? null, 'account');
        if ($user === null) {
            http_response_code(401);
            echo json_encode(['error' => 'Invalid credentials.']);
            exit;
        }
        Session::login($user);
        echo json_encode(['user' => $user, 'csrf_token' => Session::csrfToken()]);
        exit;
    }

    $user = $auth->register($input);
    http_response_code(201);
    echo json_encode(['user' => $user]);
} catch (InvalidArgumentException $error) {
    http_response_code(422);
    echo json_encode(['error' => 'Invalid registration details.']);
} catch (OverflowException $error) {
    http_response_code(429);
    echo json_encode(['error' => 'Too many login attempts.']);
} catch (DomainException $error) {
    http_response_code(409);
    echo json_encode(['error' => 'Username is already in use.']);
} catch (Throwable $error) {
    // Do not expose configuration or database errors in HTTP responses or logs.
    error_log('Ink API request failed.');
    http_response_code(500);
    echo json_encode(['error' => 'An unexpected error occurred.']);
}
