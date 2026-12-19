# PHP Products API

A small, dependency-free PHP 8.1+ REST API that demonstrates JSON endpoints, input validation, prepared SQL statements, and SQLite persistence.

## Requirements

- PHP 8.1+
- PHP extensions: `pdo_sqlite`, `mbstring`

## Run locally

```bash
php -S 127.0.0.1:8000 -t public
```

The SQLite database is created automatically at `storage/products.sqlite`. To use another location, set `SQLITE_PATH` to an absolute file path before starting PHP.

## API

| Method | Path | Description |
| --- | --- | --- |
| GET | `/api/products` | List products |
| GET | `/api/products/{id}` | Get one product |
| POST | `/api/products` | Create a product |
| PUT | `/api/products/{id}` | Replace a product |
| DELETE | `/api/products/{id}` | Delete a product |

Create a product:

```bash
curl -i -X POST http://127.0.0.1:8000/api/products \
  -H 'Content-Type: application/json' \
  -d '{"name":"Desk lamp","price":29.99}'
```

Responses are JSON. Product names are required (up to 120 characters); prices must be numeric and non-negative. Invalid JSON or fields return `400`/`422`, missing products return `404`, and successful creates return `201`.

## Project structure

- `public/index.php` — HTTP entry point, routing, validation, and response handling
- `storage/` — SQLite database location (created at runtime)

## License

MIT
