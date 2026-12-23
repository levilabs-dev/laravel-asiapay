# Changelog

All notable changes to `levilabs/laravel-asiapay` will be documented in this file.

## Unreleased

- Refund responses sign `biz_content` as a Java Map string (`{merch_order_id=…, refund_status=…}`); its fields are now parsed and checked like any other claim, so `refund_status` / `refund_amount` are verified against the body.
- Fix: refunds failed with `49401024995 Parameter:.refund_reason type mismatch` — `refund_reason` now gets the same cleanup as `title`.
- Add `OrderStatus::PayFailed` (`PAY_FAILED`, what the testbed returns for failed payments) and `OrderStatus::isFailed()`; it's terminal, so sync stops re-checking it.
- Fields AsiaPay signs but leaves out of the body (e.g. `trans_id` on a paid `queryOrder`) are copied into `biz_content` after signature verification, so `OrderStatusData::$transId` is filled.
- Fix: paid `queryOrder` responses were rejected with "response signature verification failed". AsiaPay signs extra fields in a different format than the body (e.g. `total_amount` 2000 vs "2000.000"). The HMAC must still be valid and critical fields (order id, statuses, amounts — compared numerically — currency, result, code) must match; other differences are reported, not fatal. `JwtSigner::inspect()` returns the full report.
- Add optional debug logging (`ASIAPAY_LOG_CHANNEL`): every request, response and signature check, never the token, app secret or private key.
- Add `php artisan asiapay:inspect {merch_order_id}` and `inspectOrder()` to print an order's raw response and signature report.
- Strip characters AsiaPay forbids from `title` (`~ ` ! # $ % ^ * ( ) - + = | / < > ? ; : " [ ] { } \ &`) — previously `preOrder` failed with `49401024995 Parameter:.title type mismatch`. See `Support\OrderTitle`.
- Persist the order's `trade_type` (Checkout / Cross-App / PWA) on `asiapay_payments`; `PaymentCreated` now carries it. Existing installs get the `update_asiapay_payments_add_trade_type` migration.
- Store `redirect_url` as `text`: Cross-App URLs (~1,100 chars) overflowed `string(255)`. Existing installs get the `widen_asiapay_payments_redirect_url` migration.
- Fix response and webhook signature verification: AsiaPay signs a flattened subset of fields (e.g. `msg`, `result`, `nonce_str`, `code`, `merch_order_id`, `order_status`), not the whole body. Re-signing the body and comparing strings rejected every real response; signed claims are now decoded and matched field by field.
- Add `OrderStatus::WaitPay` (`WAIT_PAY`, the testbed status for unpaid orders) and `OrderStatus::isPending()`.
- Read `errorCode` / `errorMsg` from failed gateway responses so exceptions carry AsiaPay's code (e.g. `60200099`, `60320031`).
- Default token cache TTL lowered to 40 minutes, matching AsiaPay's official SDK (tokens live 60 minutes).
- Add an opt-in live testbed suite (`tests/Live`), verified against Checkout, Cross-App and PWA.
- Bump `firebase/php-jwt` to `^7.2` (security hardening; HS256 usage unchanged).
- Security: webhooks are rejected unless AsiaPay signed `merch_order_id` and `trade_status`. Before, any JWT made with the same key could be attached to a forged notification.
- Orders and refunds are never sent twice. Only read-only requests are retried, and a failed retry throws the package exception instead of Laravel's `RequestException`.
- The sync command checks the least recently checked rows first, so rows that never resolve no longer block newer ones.
- A missing or numeric `total_amount` no longer overwrites the stored amount with 0.
- The stored currency is the one the order was created with; `PaymentCreated` now carries it.

## 1.0.0

- Initial release: AsiaPay Iraq (`asiapay.iq`) merchant gateway — token auth, JWT-signed `preOrder` / `queryOrder` / `refund`, webhook verification, persistence, and `asiapay:sync-statuses`.
