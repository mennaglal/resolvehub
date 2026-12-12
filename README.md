# ResolveHub

[![CI](https://github.com/mennaglal/resolvehub/actions/workflows/laravel.yml/badge.svg)](https://github.com/mennaglal/resolvehub/actions/workflows/laravel.yml)

ResolveHub is an API-first customer support (helpdesk) platform built with Laravel.
Customers open tickets, support agents resolve them, admins oversee everything.
The project is built phase by phase, with tests and CI from day one.

## Tech Stack

- **Framework:** Laravel 13 / PHP 8.5
- **Auth:** Laravel Sanctum (Bearer tokens)
- **Database:** MySQL 8.4
- **Cache & Queues:** Redis
- **Search (planned):** Meilisearch + Laravel Scout
- **Object storage:** SeaweedFS (S3 compatible)
- **Email testing:** Mailpit
- **Testing:** Pest
- **Code style:** Laravel Pint
- **CI:** GitHub Actions
- **Containers:** Docker & Laravel Sail

## Current Features

- Registration, login, logout and profile (`/api/register`, `/api/login`, `/api/logout`, `/api/user`)
- Three roles: `customer`, `support_agent`, `admin` (backed enum, never mass-assignable)
- Tickets: create, list, show, edit and delete, scoped per role (customers see their own, agents see assigned ones, admins see all)
- Ticket lifecycle with enforced status transitions and `closed_at`
- Support queue: unassigned tickets sorted by priority, atomic claim, and admin assignment
- Authorization through `TicketPolicy`
- Localized ticket categories (English / Arabic) with locale fallback
- Unified JSON response format and centralized API error handling
- Rate limiting on register/login

## API

All endpoints are under `/api`. Protected routes need `Authorization: Bearer <token>`.

| Method | Endpoint | Description | Auth |
|---|---|---|---|
| POST | `/api/register` | Create a customer account | No |
| POST | `/api/login` | Get an access token | No |
| GET | `/api/user` | Current user | Yes |
| POST | `/api/logout` | Revoke the current token | Yes |
| GET | `/api/tickets` | List tickets (scoped by role) | Yes |
| POST | `/api/tickets` | Create a ticket (customer / admin) | Yes |
| GET | `/api/tickets/queue` | Unassigned tickets, most urgent first (agent / admin) | Yes |
| GET | `/api/tickets/{id}` | Show a ticket | Yes |
| PATCH | `/api/tickets/{id}` | Edit subject, description, category or priority | Yes |
| DELETE | `/api/tickets/{id}` | Delete a ticket (admin) | Yes |
| PATCH | `/api/tickets/{id}/status` | Change status (assigned agent / admin) | Yes |
| POST | `/api/tickets/{id}/claim` | Take an unassigned ticket (agent) | Yes |
| POST | `/api/tickets/{id}/assign` | Assign a ticket to an agent (admin) | Yes |

Responses always use this shape:

```json
{ "success": true, "message": "...", "data": {}, "errors": null, "meta": null }
```

## Getting Started

### Prerequisites

Docker (with WSL2 on Windows). PHP is not required locally.

### 1. Clone

```bash
git clone https://github.com/mennaglal/resolvehub.git
cd resolvehub
```

### 2. Install PHP dependencies (inside Docker)

```bash
docker run --rm \
  -u "$(id -u):$(id -g)" \
  -v "$PWD":/app \
  -w /app \
  composer:2 install --ignore-platform-reqs
```

### 3. Configure the environment

```bash
cp .env.example .env
```

The defaults in `.env.example` work with the services in `compose.yaml`.
If a port is already in use, uncomment and change the matching `FORWARD_*` / `APP_PORT` variable.

### 4. Start the services

```bash
./vendor/bin/sail up -d
```

### 5. Application key, migrations and demo data

```bash
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed
```

### Demo accounts (local only, password: `password`)

| Role | Email |
|---|---|
| Admin | admin@resolvehub.test |
| Support agent | agent@resolvehub.test |
| Customer | customer@resolvehub.test |

### Try it

```bash
curl -X POST http://localhost/api/login \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"email":"customer@resolvehub.test","password":"password"}'
```

## Services

| Service | URL |
|---|---|
| Application | http://localhost |
| phpMyAdmin | http://localhost:8081 |
| Mailpit | http://localhost:8025 |
| Meilisearch | http://localhost:7700 |
| SeaweedFS S3 API | http://localhost:8333 |

Check object storage from tinker:

```php
Storage::disk('s3')->put('test.txt', 'hello');
Storage::disk('s3')->get('test.txt'); // "hello"
```

## Testing & Code Style

```bash
./vendor/bin/sail test              # Pest
./vendor/bin/sail bin pint --test   # code style check
./vendor/bin/sail bin pint          # fix code style
```

The test suite runs on in-memory SQLite, so it needs no external services. CI runs Pint and Pest on every push to `main` and on every pull request.

## Pinning image versions

`compose.yaml` still uses `latest` for some images. Before deploying, pin each one to the exact image you have been running:

```bash
docker inspect --format '{{index .RepoDigests 0}}' getmeili/meilisearch:latest
```

Then use the printed `name@sha256:...` value as the `image:` in `compose.yaml` (repeat for `axllent/mailpit`, `chrislusf/seaweedfs` and `phpmyadmin`).

## Roadmap

1. Foundation, auth, roles and tickets API (in progress)
2. Comments and attachments (S3, image processing)
3. Queues, notifications and scheduling
4. Production-ready API (versioning, docs, caching)
5. Search with Meilisearch
6. Real-time updates with Reverb
7. Frontend (Vue)
8. Deployment and monitoring
