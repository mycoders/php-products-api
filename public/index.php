<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function database(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $path = getenv('SQLITE_PATH') ?: dirname(__DIR__) . '/storage/products.sqlite';
    $directory = dirname($path);

    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('Unable to create the SQLite directory.');
    }

    $pdo = new PDO('sqlite:' . $path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS products (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            price REAL NOT NULL CHECK (price >= 0),
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )'
    );

    return $pdo;
}

function readJson(): array
{
    try {
        $data = json_decode(file_get_contents('php://input') ?: '', true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        respond(['error' => 'Request body must be valid JSON.'], 400);
    }

    if (!is_array($data) || array_is_list($data)) {
        respond(['error' => 'Request body must be a JSON object.'], 400);
    }

    return $data;
}

function validateProduct(array $data): array
{
    $name = $data['name'] ?? null;
    $price = $data['price'] ?? null;

    if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 120) {
        respond(['error' => 'Name is required and must be at most 120 characters.'], 422);
    }

    if (!is_numeric($price) || !is_finite((float) $price) || (float) $price < 0) {
        respond(['error' => 'Price must be a non-negative number.'], 422);
    }

    return ['name' => trim($name), 'price' => (float) $price];
}

function productId(string $value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($id === false) {
        respond(['error' => 'Product ID must be a positive integer.'], 400);
    }

    return $id;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

try {
    $pdo = database();

    if ($path === '/api/products' && $method === 'GET') {
        $products = $pdo->query('SELECT id, name, price, created_at FROM products ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
        respond(['data' => $products]);
    }

    if ($path === '/api/products' && $method === 'POST') {
        $product = validateProduct(readJson());
        $statement = $pdo->prepare('INSERT INTO products (name, price) VALUES (:name, :price)');
        $statement->execute($product);
        $id = (int) $pdo->lastInsertId();
        $statement = $pdo->prepare('SELECT id, name, price, created_at FROM products WHERE id = :id');
        $statement->execute(['id' => $id]);
        respond(['data' => $statement->fetch(PDO::FETCH_ASSOC)], 201);
    }

    if (preg_match('#^/api/products/([^/]+)$#', $path, $matches) === 1) {
        $id = productId($matches[1]);

        if ($method === 'GET') {
            $statement = $pdo->prepare('SELECT id, name, price, created_at FROM products WHERE id = :id');
            $statement->execute(['id' => $id]);
            $product = $statement->fetch(PDO::FETCH_ASSOC);
            respond($product ? ['data' => $product] : ['error' => 'Product not found.'], $product ? 200 : 404);
        }

        if ($method === 'PUT') {
            $product = validateProduct(readJson());
            $statement = $pdo->prepare('UPDATE products SET name = :name, price = :price WHERE id = :id');
            $statement->execute($product + ['id' => $id]);
            $statement = $pdo->prepare('SELECT id, name, price, created_at FROM products WHERE id = :id');
            $statement->execute(['id' => $id]);
            $updated = $statement->fetch(PDO::FETCH_ASSOC);
            respond($updated ? ['data' => $updated] : ['error' => 'Product not found.'], $updated ? 200 : 404);
        }

        if ($method === 'DELETE') {
            $statement = $pdo->prepare('DELETE FROM products WHERE id = :id');
            $statement->execute(['id' => $id]);
            respond([], $statement->rowCount() > 0 ? 200 : 404);
        }
    }

    respond(['error' => 'Route not found.'], 404);
} catch (Throwable $exception) {
    error_log($exception->__toString());
    respond(['error' => 'Internal server error.'], 500);
}
