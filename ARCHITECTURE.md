# Architecture

## Stack choice
| Choice | Reason |
|---|---|
| PHP 8, no framework | The environment is XAMPP; zero install, easy to read and fully explain. |
| MySQL/MariaDB (InnoDB) | Needs real transactions and row locks so codes/points cannot be double-spent. |
| PDO prepared statements | Prevents SQL injection. |
| Server-rendered HTML | No build step; fewer moving parts; output escaped with `htmlspecialchars`. |
| `.env` file | Secrets stay out of Git. |

## Structure
```
index/login/register/logout.php   public + auth pages
dashboard.php  rewards.php        customer pages
admin/*.php                        owner pages (every page calls require_admin())
src/bootstrap.php                  session, DB, CSRF, auth helpers, layout
src/CodeService.php                generate, validate, redeem codes, lockout
src/RewardService.php              claim, fulfil, cancel+refund
database/schema.sql, setup.php     schema and installer
tests/run_tests.php                automated tests
```

## Diagram - redeeming a code
```mermaid
flowchart TD
  A[Customer enters code] --> B{Logged in and not blocked?}
  B -- no --> X[Reject]
  B -- yes --> C{Locked out? 5 fails/user or 20/IP in 15 min}
  C -- yes --> X
  C -- no --> D{Format and check char valid?}
  D -- no --> F[Log failed attempt] --> X
  D -- yes --> E[BEGIN; SELECT code by HMAC hash FOR UPDATE]
  E --> G{Exists, batch active, not expired, unused?}
  G -- no --> F
  G -- yes --> H[UPDATE codes SET redeemed WHERE status=unused]
  H --> I{1 row changed?}
  I -- no --> F
  I -- yes --> J[Add points + ledger row; COMMIT; log success]
```

## Data model
```mermaid
erDiagram
  users ||--o{ batches : creates
  batches ||--o{ codes : contains
  users ||--o{ codes : redeems
  users ||--o{ point_ledger : has
  users ||--o{ reward_claims : makes
  rewards ||--o{ reward_claims : "claimed as"
  users ||--o{ attempts : triggers
  users { int id PK
    string email UK
    string password_hash
    enum role
    int points
    bool is_blocked }
  batches { int id PK
    string product_name
    int points
    int quantity
    date expires_at
    enum status }
  codes { int id PK
    int batch_id FK
    char code_hash UK
    enum status
    int redeemed_by FK
    datetime redeemed_at
    string redeemed_ip }
  rewards { int id PK
    string name
    int points_cost
    int stock
    bool is_active }
  reward_claims { int id PK
    int user_id FK
    int reward_id FK
    int points_spent
    enum status }
  point_ledger { int id PK
    int user_id FK
    int delta
    string reason }
  attempts { int id PK
    int user_id
    string ip
    bool success
    string reason }
```

## Fraud and security controls
| Threat | Control |
|---|---|
| Guessing codes | 2^55 space, HMAC check char, per-user + per-IP lockout, all attempts logged |
| Reusing a code / race condition | `UPDATE ... WHERE status='unused'` inside a transaction with `FOR UPDATE`; unique hash column |
| Database leak | Only keyed hashes stored |
| Stolen batch | Owner revokes the batch |
| Fake accounts farming | Admin fraud monitor, block users, IP and per-account failure stats |
| Double claiming rewards | Balance and stock checked under row locks in one transaction |
| Points tampering | Append-only `point_ledger` for audit; tests check ledger equals balance |
| CSRF / XSS / SQLi | CSRF token on all POSTs; output escaped; prepared statements |
| Session fixation | `session_regenerate_id` on login/register; HttpOnly + SameSite cookies |
| Link prefetch burning codes | Redeem only via POST; `?code=` only pre-fills the form |

## Known limits
No email verification, no password reset, and the IP limit uses `REMOTE_ADDR` (behind a proxy this needs configuring). Someone with the physical box can still redeem it; the system stops *repeat* use, not a thief of the box.
