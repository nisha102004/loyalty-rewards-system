# AI Log

Tools: Claude (chat) for design, code and review. I ran everything myself on a real PHP + MariaDB stack and checked results.
> Student note: edit this file so each entry matches what *you* actually asked and saw. Keep at least 2 "AI was wrong" cases.

## 1. Design the proof-of-purchase and fraud approach
**Prompt:** "Factory sells products in boxes; design a loyalty reward system. Customer must prove purchase, prevent reuse/fraud, owner must manage it."
**Result:** Unique single-use code inside each box, hashed in DB, one-time redemption in a transaction, lockouts, admin fraud monitor.
**My decision:** Chose codes *inside* the box (not on the outside) and chose hashing over storing plaintext. Logged in ASSUMPTIONS.md.

## 2. Code format
**Prompt:** "Make codes hard to guess and easy to type."
**Result:** 32-char alphabet without look-alikes, 11 random + 1 HMAC check char.
**Why I accepted:** check char catches typos without a DB query and without counting innocent typos as guesses against valid codes.

## 3. Atomic redemption
**Prompt:** "Make sure two simultaneous requests can't both redeem the same code."
**Result:** `SELECT ... FOR UPDATE` plus `UPDATE ... WHERE status='unused'` and checking `rowCount()==1`.
**Verified by:** automated test "same/other user cannot reuse code".

## 4. AI WAS WRONG - broken admin navigation links
**What happened:** The AI built the nav so links inside `/admin/` were `../customers.php` (it prefixed the "go up one folder" path even when already in admin).
**How I noticed:** Reading the generated `layout_start()` and tracing the URL for an admin page by hand; the grep of the HTML showed the wrong path.
**Fix:** Removed the extra `../` prefix for admin links; admin links are now relative to `/admin/`.

## 5. AI WAS WRONG - lockout never expired
**What happened:** The first version also logged "locked" events as failed attempts. A locked user who kept trying kept refreshing their own lockout forever.
**How I noticed:** Reviewing the lockout query against my own rule ("5 failures in 15 minutes").
**Fix:** Lockout counts exclude `reason='locked'`.

## 6. AI WAS WRONG - environment assumptions
**What happened:** Code used `mb_strlen()`; the smoke test returned HTTP 500 "undefined function mb_strlen" because the extension was not enabled in the test environment.
**How I noticed:** Running a real HTTP test (curl) and reading the PHP error log instead of trusting that it "looked right".
**Fix:** Replaced with `strlen()` so no optional extension is needed.

## 7. Prevent a MySQL strict-mode failure
**Prompt:** "Review my SQL for MySQL 8 compatibility."
**Result:** The fraud query selected columns not in `GROUP BY`, which fails under `ONLY_FULL_GROUP_BY` in many MySQL setups (works in MariaDB). I added those columns to `GROUP BY`.

## 8. Tests
**Prompt:** "Write tests that attack the system: reuse, revoked, expired, brute force, blocked user, ledger integrity."
**Result:** 22 automated checks in `tests/run_tests.php`, all passing; see TEST_PLAN.md.
