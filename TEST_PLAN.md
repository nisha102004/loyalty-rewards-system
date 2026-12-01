# Test Plan

## Automated (`php tests/run_tests.php`)
Last run: **22 passed, 0 failed.** Covers code format and check character, hash-only storage, batch generation uniqueness,
valid redemption, reuse by same/other user, unknown code, revoked and expired batches, lockout after 5 failures,
blocked users, reward claim (points + stock), out-of-stock/insufficient points, cancel refund, double-processing, ledger = balance.

## Manual end-to-end (checked via HTTP smoke test)
| # | Step | Expected | Result |
|---|---|---|---|
| 1 | Admin logs in | Redirect to admin dashboard | Pass |
| 2 | All 6 admin pages open | HTTP 200, no PHP errors | Pass |
| 3 | Generate batch of 3 codes | CSV with 3 codes downloads | Pass |
| 4 | Download CSV a second time | Refused (one-time) | Pass |
| 5 | Customer registers | Logged in, 0 points | Pass |
| 6 | Customer redeems valid code | +30 points shown | Pass |
| 7 | Same code again | "already been used" | Pass |
| 8 | Customer opens `/admin/index.php` | 403 | Pass |
| 9 | POST without CSRF token | 403 | Pass |
| 10 | DB inspection | `codes.code_hash` is a 64-char hash, no plaintext | Pass |
