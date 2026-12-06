<?php
declare(strict_types=1);

/**
 * ITCS333 A5 - products CRUD API
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../src/db.php';

function respond(int $code, $data): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function format_row(array $r): array {
    return [
        'id'    => (int)$r['id'],
        'name'  => $r['name'],
        'price' => (float)$r['price'],
        'stock' => (int)$r['stock'],
    ];
}

function find_product(PDO $pdo, int $id): ?array {
    $st = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = :id');
    $st->execute([':id' => $id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ? format_row($row) : null;
}

// Returns [cleanData, errors]
function validate(array $in, array $defaults = []): array {
    $errors = [];
    $data = [];
    $in = array_merge($defaults, $in);

    // name: required, 1-100 chars
    if (!isset($in['name']) || !is_string($in['name'])) {
        $errors['name'] = 'required string';
    } else {
        $name = trim($in['name']);
        $len = mb_strlen($name);
        if ($len < 1 || $len > 100) {
            $errors['name'] = 'must be 1-100 characters';
        } else {
            $data['name'] = $name;
        }
    }

    // price: required, number >= 0
    if (!array_key_exists('price', $in) || is_bool($in['price'])
        || !(is_int($in['price']) || is_float($in['price'])
             || (is_string($in['price']) && is_numeric($in['price'])))) {
        $errors['price'] = 'required number';
    } elseif ((float)$in['price'] < 0 || !is_finite((float)$in['price'])) {
        $errors['price'] = 'must be >= 0';
    } else {
        $data['price'] = (float)$in['price'];
    }

    // stock: optional integer >= 0, default 0
    if (!array_key_exists('stock', $in) || $in['stock'] === null) {
        $data['stock'] = 0;
    } else {
        $stock = is_bool($in['stock']) ? false : filter_var($in['stock'], FILTER_VALIDATE_INT);
        if ($stock === false || $stock < 0) {
            $errors['stock'] = 'must be an integer >= 0';
        } else {
            $data['stock'] = $stock;
        }
    }

    return [$data, $errors];
}

function read_json_body(): array {
    $body = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($body)) {
        respond(422, ['error' => 'validation', 'fields' => ['body' => 'invalid JSON object']]);
    }
    return $body;
}

try {
    $pdo = db();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $method = $_SERVER['REQUEST_METHOD'];

    // id from query string; non-integer -> 0 (never exists -> 404)
    $id = null;
    if (isset($_GET['id'])) {
        $parsed = filter_var($_GET['id'], FILTER_VALIDATE_INT);
        $id = ($parsed === false) ? 0 : $parsed;
    }

    switch ($method) {
        case 'GET':
            if ($id === null) {
                $rows = $pdo->query('SELECT id, name, price, stock FROM products ORDER BY id')
                            ->fetchAll(PDO::FETCH_ASSOC);
                respond(200, array_map('format_row', $rows));
            }
            $p = find_product($pdo, $id);
            $p ? respond(200, $p) : respond(404, ['error' => 'not found']);
            break;

        case 'POST':
            [$data, $errors] = validate(read_json_body());
            if ($errors) {
                respond(422, ['error' => 'validation', 'fields' => $errors]);
            }
            $st = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (:name, :price, :stock)');
            $st->execute([':name' => $data['name'], ':price' => $data['price'], ':stock' => $data['stock']]);
            respond(201, find_product($pdo, (int)$pdo->lastInsertId()));