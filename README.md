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
- **Object storage:** SeaweedFS (S3 compatible), private bucket + temporary URLs
- **Files & images:** Spatie Medialibrary (uploads, thumbnails), Intervention Image (comparison)
- **Local debugging:** Laravel Debugbar, Telescope (dev only)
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
- Comments on tickets, with **internal notes** that only support agents and admins can see
- File attachments on tickets and comments: private storage, short-lived temporary download links, automatic image thumbnails, size/type validation
- Email notifications (new ticket, assignment, new reply, status change) sent in the background through a Redis queue, in the recipient's language (English / Arabic)
- Scheduled tasks: overdue-ticket reminders and automatic closing of idle resolved tickets
- Authorization through `TicketPolicy` and `AttachmentPolicy`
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
| GET | `/api/tickets/{id}/comments` | The ticket's thread, oldest first (customers never get internal notes) | Yes |
| POST | `/api/tickets/{id}/comments` | Add a comment; optional `is_internal` (staff only) and `attachments[]` | Yes |
| GET | `/api/tickets/{id}/attachments` | Files attached to the ticket itself | Yes |
| POST | `/api/tickets/{id}/attachments` | Upload `attachments[]` to the ticket (multipart) | Yes |
| GET | `/api/attachments/{id}` | One file with fresh temporary links (`url`, `thumbnail_url`) | Yes |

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

## Comments and attachments

**Who can do what**

| | Customer | Agent | Admin |
|---|---|---|---|
| Read the thread | own tickets, public comments only | assigned or unassigned tickets, all comments | everything |
| Comment / upload | own ticket | only after claiming it | any ticket |
| Write an internal note | no (`is_internal: true` returns 422) | yes | yes |

A closed ticket accepts no new comments or files. Files on an internal note follow the note: customers cannot open them.

**Uploading** is `multipart/form-data` with an `attachments[]` field:

```bash
curl -X POST http://localhost/api/tickets/1/comments \
  -H "Accept: application/json" -H "Authorization: Bearer <token>" \
  -F "body=See the screenshot" \
  -F "attachments[]=@/path/to/screenshot.png"
```

Limits (see `config/attachments.php`): up to 5 files per request, 5 MB each, extensions `jpg, jpeg, png, webp, gif, pdf, txt, csv, docx, xlsx`. The real content type is checked, not only the extension. SVG and HTML are refused on purpose (they can carry scripts). PHP's `upload_max_filesize` and `post_max_size` must be larger than 5 MB x 5.

**How files are stored**

- Files live on the private `attachments` disk (SeaweedFS bucket), at `tickets/{ticket_id}/{uuid}/{random-name}`. Nothing is public.
- Images get a 320x320 `thumb` conversion made by Medialibrary while the request runs.
- The API never returns a permanent URL. `url` and `thumbnail_url` are temporary links valid for `ATTACHMENTS_URL_TTL` minutes (default 5, see `url_expires_in`). When they expire, call `GET /api/attachments/{id}` for fresh ones: the access check happens there, every time.
- In Docker the app reaches storage at `http://seaweedfs:8333`, but the browser needs `http://localhost:8333`, and the host is part of the link's signature. That is why there is a second disk, `attachments_signer`, used only to sign links (`ATTACHMENTS_PUBLIC_ENDPOINT`).

### Spatie Medialibrary vs Intervention Image

The same job (a 320x320 cropped thumbnail) is implemented with both, behind one interface (`app/Attachments/Thumbnailer.php`). Run the comparison yourself:

```bash
./vendor/bin/sail artisan attachments:compare --runs=15
```

On a 3000x2000 JPEG both took about 100-110 ms and produced a 28 KB file (both use GD here), so speed is not the deciding factor. The differences:

| | Spatie Medialibrary | Intervention Image |
|---|---|---|
| What it is | A file-management package (uses `spatie/image` for resizing) | An image-processing library only |
| Database record, collections, custom properties | Built in (`media` table) | You build them |
| Upload to S3, delete files with the model | Built in | You write it with `Storage` |
| Conversions (thumb), regeneration, queues | Built in | You write it |
| Small image (100x100) -> 320x320 thumb | Enlarged to 320x320 | `coverDown` keeps 100x100 |
| Best when | Users upload files that belong to models | You need to edit images (watermark, filters, encoding) |

The app uses Medialibrary for storage and its own `thumb` conversion, and keeps the Intervention version as the comparison.

## Queues, notifications and scheduling

**Flow.** A controller (or the scheduler) fires an *event*; a *listener* decides who must be told; each email is a *queued notification* (one Redis job per recipient); the `queue` worker sends it through Mailpit.

```
POST /api/tickets  ->  TicketCreated  ->  NotifyAboutNewTicket  ->  3 jobs on Redis  ->  worker  ->  Mailpit
```

| Event | Fired by | Who gets an email |
|---|---|---|
| `TicketCreated` | `POST /api/tickets` | the customer (confirmation) and every agent/admin |
| `TicketAssigned` | claim, admin assign | the customer, and the agent unless they claimed it themselves |
| `CommentAdded` | `POST /api/tickets/{id}/comments` | public reply from the customer: the owning agent. Public reply from staff: the customer (and the owning agent if somebody else wrote it). **Internal notes: nobody** |
| `TicketStatusChanged` | `PATCH /api/tickets/{id}/status`, auto-close | the customer, and the owning agent when somebody else changed it |

**Language.** `User::preferredLocale()` returns the user's `locale` (`en` / `ar`). Laravel switches to it while building each email, so the subject, the body, the status/priority labels and the category name are all in that person's language (`lang/en/mail.php`, `lang/ar/mail.php`, `lang/ar.json`). Arabic emails are right-to-left (`resources/views/vendor/mail/html/layout.blade.php`).

**Queue, retries, failures.**
- Connection: `QUEUE_CONNECTION=redis`. Emails use the `notifications` queue; the worker (`queue` service in `compose.yaml`) listens to `notifications,default`.
- Each email job: 4 attempts, waiting 10 s, then 60 s, then 300 s between them (`TicketNotification::backoff()`). After the last failure it is stored in `failed_jobs` and logged.
- `after_commit` is on, so a job never runs before the database transaction that created it has committed.
- Look at failures and retry them:

```bash
./vendor/bin/sail artisan queue:failed           # list failed jobs
./vendor/bin/sail artisan queue:retry all        # or: queue:retry <uuid>
./vendor/bin/sail artisan queue:forget <uuid>    # delete one
./vendor/bin/sail artisan queue:flush            # delete all
./vendor/bin/sail logs -f queue                  # watch the worker
```

The worker keeps the code in memory: after changing a Job, Listener or Notification run `sail artisan queue:restart`.

**Scheduler** (`routes/console.php`, run by the `scheduler` service with `schedule:work`; thresholds in `config/tickets.php`):

| Command | When | What it does |
|---|---|---|
| `tickets:remind-overdue` | every hour | `open` / `in_progress` tickets with no activity for 24 h: reminder to the owning agent, or to all staff if unassigned. At most one reminder per ticket per 24 h (`last_reminded_at`) |
| `tickets:close-idle` | daily 02:00 | `resolved` tickets with no activity for 3 days: queues one `AutoCloseIdleTicket` job each, which re-checks and closes it; the customer gets an email saying it was automatic |

"Activity" is the ticket's `updated_at`: edits, status changes and every comment (including internal notes) move it. A reminder does not.

Run them by hand: `sail artisan tickets:remind-overdue`, `sail artisan tickets:close-idle`, list them with `sail artisan schedule:list`.

**Try it.** Open Mailpit (http://localhost:8025), create a ticket through the API, and the emails appear a moment later. To see a retry: `sail stop mailpit`, create a ticket, watch `sail logs -f queue` fail, then `sail start mailpit`; the job succeeds on a later attempt. Horizon is not installed (it is optional); `queue:work` is enough for now.

## Debugging locally

Dev-only tools, never installed in production. Telescope is already wired into the project (provider, config, migration); you only install the package and migrate:

```bash
./vendor/bin/sail composer require --dev laravel/telescope
./vendor/bin/sail artisan migrate
```

Do **not** run `telescope:install` again: it would add `TelescopeServiceProvider` to `bootstrap/providers.php`, which would register it in every environment.

How Telescope is wired:

- `composer.json` lists `laravel/telescope` under `extra.laravel.dont-discover`, so Laravel does not register it by itself.
- `AppServiceProvider::register()` registers it only when `APP_ENV=local`, `TELESCOPE_ENABLED` is true and the package is installed (`class_exists` guards), so production installs (`composer install --no-dev`) and the test suite never load it. The GitHub Actions test job sets `TELESCOPE_ENABLED=false`, because `.env.example` is `APP_ENV=local` with Redis and CI has no Redis.
- `app/Providers/TelescopeServiceProvider.php` (generated) holds the `viewTelescope` gate (nobody outside `local` until you add emails to it) and hides cookies/tokens from the recorded requests outside `local`.
- `config/telescope.php` (generated) controls the watchers and the path (`/telescope`).
- The migration `*_create_telescope_entries_table.php` creates the `telescope_entries*` tables. It also runs in production; the tables stay empty there. Run `sail artisan telescope:prune` now and then, they grow quickly.

Using it on the API: send a request (for example `GET /api/tickets/1/comments` from Postman), open `http://localhost/telescope`, and look at **Requests** (request and response), **Queries** (every query with its time; repeated queries mean N+1) and **Exceptions**.

- **N+1 queries:** the app already turns them into exceptions outside production (`Model::preventLazyLoading()` in `AppServiceProvider`), and `TicketCommentApiTest` fails if the comment list's query count grows with the number of comments.
- **Debugbar** (`sail composer require --dev barryvdh/laravel-debugbar`) needs no wiring. It registers itself when `APP_DEBUG=true`; for JSON responses open its history at `/_debugbar/open`.

## Services

| Service | URL |
|---|---|
| Application | http://localhost |
| phpMyAdmin | http://localhost:8081 |
| Mailpit (all emails sent by the app) | http://localhost:8025 |
| Meilisearch | http://localhost:7700 |
| SeaweedFS S3 API | http://localhost:8333 |

Check object storage from tinker:

```php
Storage::disk('attachments')->put('test.txt', 'hello');
Storage::disk('attachments')->get('test.txt'); // "hello"
```

## Testing & Code Style

```bash
./vendor/bin/sail test              # Pest
./vendor/bin/sail bin pint --test   # code style check
./vendor/bin/sail bin pint          # fix code style
```

The test suite runs on in-memory SQLite, so it needs no external services. File uploads are tested against `Storage::fake()` (set up for every Feature test in `tests/Pest.php`), so tests never touch the real bucket. Thumbnail tests need the PHP `gd` extension (Sail has it). CI runs Pint and Pest on every push to `main` and on every pull request.

## Pinning image versions

`compose.yaml` still uses `latest` for some images. Before deploying, pin each one to the exact image you have been running:

```bash
docker inspect --format '{{index .RepoDigests 0}}' getmeili/meilisearch:latest
```

Then use the printed `name@sha256:...` value as the `image:` in `compose.yaml` (repeat for `axllent/mailpit`, `chrislusf/seaweedfs` and `phpmyadmin`).

## Roadmap

1. Foundation, auth, roles and tickets API (in progress)
2. Comments and attachments (S3, image processing) - done
3. Queues, notifications and scheduling - done
4. Production-ready API (versioning, docs, caching)
5. Search with Meilisearch
6. Real-time updates with Reverb
7. Frontend (Vue)
8. Deployment and monitoring
