# Assumptions

| # | Gap in the brief | Choice made | Why |
|---|---|---|---|
| 1 | How does a customer prove purchase? | A unique single-use code is printed **inside** each box (under a tear/scratch area, or on an inner flap). | Someone who only photographs a shelf product cannot see it. Opening the box is proof of purchase. |
| 2 | Code format | 12 chars from a 32-char alphabet (no I, O, 0, 1), shown as `XXXX-XXXX-XXXX`. 11 random + 1 HMAC check character. | ~2^55 possibilities makes guessing infeasible; the check char rejects typos without a DB hit; no look-alike characters. |
| 3 | How are codes stored? | Only HMAC-SHA256(code, APP_SECRET) is stored. | A database leak does not reveal usable codes. |
| 4 | How does the owner get codes to print? | CSV downloaded once right after generating. | Plaintext is never stored so it can be shown only once. If lost, revoke the batch and make a new one. |
| 5 | Code reuse | One code = one redemption, ever, enforced atomically in the database. | Prevents double-spend even with simultaneous requests. |
| 6 | Brute-force guessing | 5 failed attempts per user or 20 per IP in 15 minutes -> temporary lock. | Makes guessing codes impractical. |
| 7 | Account needed? | Yes, email + password. | Points must belong to someone; ties fraud to an identity. |
| 8 | Email verification / password reset | Out of scope. | Needs an email service; noted as future work. |
| 9 | Points value | Set per batch (e.g. a larger box = more points). | Owner flexibility. |
| 10 | Rewards | Physical/voucher rewards with limited stock, fulfilled manually by the owner. Claim spends points immediately; cancel refunds points and stock. | Matches a small factory; no payment integration needed. |
| 11 | Expiry | Optional expiry date per batch. | Supports promotions. |
| 12 | Leaked/stolen batch | Owner can revoke a whole batch (and reactivate). | Quick response to a supply-chain leak. |
| 13 | Single factory owner | One admin account created by setup script; customers cannot become admins. | Simplest safe model. |
| 14 | Hosting | Local XAMPP (Apache + MySQL). HTTPS assumed in real deployment. | Student environment; cookies are HttpOnly/SameSite. |
| 15 | Scale | Up to ~5000 codes per batch, thousands of customers. | Typical for a small factory. |
| 16 | QR codes | Not generated; `dashboard.php?code=...` pre-fills (never auto-redeems), so a printed QR could encode that link later. | Keeps scope manageable; prevents link-prefetch from burning codes. |
