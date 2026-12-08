# ResolveHub

ResolveHub is a Laravel-based application designed with a scalable development environment and a service-oriented infrastructure.

## Tech Stack

- **Framework:** Laravel 13
- **Language:** PHP 8.5
- **Dependency Manager:** Composer 2
- **Database:** MySQL 8.4
- **Caching & Queues:** Redis
- **Search Engine:** Meilisearch
- **Object Storage:** SeaweedFS (S3 Compatible)
- **Email Testing:** Mailpit
- **Containerization:** Docker & Laravel Sail
- **Version Control:** Git & GitHub
- **Code Formatting:** Laravel Pint
- **CI:** GitHub Actions

---

## Development Environment

ResolveHub uses Docker Compose with Laravel Sail to provide a consistent local development environment.

### Docker Services

| Service | Image | Purpose |
|---|---|---|
| Laravel Application | Sail PHP 8.5 | Application runtime |
| MySQL | mysql:8.4 | Relational database |
| phpMyAdmin | phpmyadmin:latest | Database management |
| Redis | redis:alpine | Caching and queues |
| Meilisearch | getmeili/meilisearch:latest | Full-text search |
| Mailpit | axllent/mailpit:latest | Local email testing |
| SeaweedFS | chrislusf/seaweedfs:latest | S3-compatible object storage |

### Service URLs

| Service | Default URL |
|---|---|
| Laravel Application | http://localhost |
| phpMyAdmin | http://localhost:8081 |
| Meilisearch | http://localhost:7700 |
| Mailpit Dashboard | http://localhost:8025 |
| SeaweedFS S3 API | http://localhost:8333 |

Ports can be customized through environment variables in `.env`.

### Persistent Storage

Docker named volumes are used to persist service data:

- `sail-mysql`
- `sail-redis`
- `sail-meilisearch`
- `seaweedfs-data`

---

## Installation

### 1. Clone the Repository

```bash
git clone https://github.com/mennaglal/resolvehub.git

cd resolvehub
```

### 2. Install Dependencies

Install PHP dependencies using Composer inside Docker:

```bash
docker run --rm \
  -u "$(id -u):$(id -g)" \
  -v "$PWD":/app \
  -w /app \
  composer:2 install
```

### 3. Configure Environment

Copy the example environment file:

```bash
cp .env.example .env
```

Configure the database and service credentials in `.env`.

### 4. Start Docker Services

```bash
./vendor/bin/sail up -d
```

### 5. Generate Application Key
