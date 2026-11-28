# MASTER PROJECT STATUS

## 2026-11-28 — Commercial V1 strategic alignment (CURRENT)

Owner approved D01–D10. The [canonical Product Roadmap](docs/PRODUCT_ROADMAP_2026-09-24.md#2026-11-28--commercial-v1-owner-approved-strategic-direction-current) records decisions, proposed scope boundaries and R0–R7 sequence; [CURRENT_PHASE.md](CURRENT_PHASE.md) owns the one active next step. The [Phase 1 closure register](docs/PHASE1_PRODUCTION_CLOSURE_REGISTER_2026-10-17_AR.md) and [C1–C5 acceptance roadmap](docs/FLOWRA_TESTING_ACCEPTANCE_ROADMAP_2026-10-17_AR.md) retain evidence gates and cases, not competing plans.

- **Verified pre-documentation source:** [`089b966c0e7f796b974ad56f28213e7a8314c619`](https://github.com/khaledtag93/dynamic-ecommerce/commit/089b966c0e7f796b974ad56f28213e7a8314c619) / [Hardening CI #41353763292](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/41353763292), completed/success on 2026-11-01: 1,063 PHPUnit tests / 20,318 assertions; PHP audit and npm audit (0 vulnerabilities), JS and frontend build passed then. This is historical exact-source evidence, not a fresh 2026-11-28 audit. The documentation commit requires its own exact-HEAD CI result.
- Last recorded QAS checkout `0b54e9f16670ca7ae1fae8cc5a0cabd4bdff349e` (operator report, not freshly verified); application source was eight commits ahead of that checkout before this documentation change. Production not checked. M3 BLOCKED / M4 PARTIAL-BLOCKED / C1-A #2 BLOCKED; QAS #3–#6 and Growth #12 acceptance remain OPEN. Production **NO-GO**.
- Strategic alignment recorded; detailed scope/acceptance not closed. R1 source-only baseline revalidation next; R2 Email/Forgot Password after authorized QAS safety. D07/D08 approved direction only; no provider or application implementation. Existing features preserved; no production release, issue closure or runtime action. Older status entries remain historical.

## M3/M4 Growth concurrency/atomic-claim entrypoint audit — source-only (2026-10-17)

- [Bounded Growth entrypoint review](docs/GROWTH_ENTRYPOINT_ATOMIC_CLAIM_SOURCE_AUDIT_2026-10-17_AR.md): scheduled `growth:run` uses `withoutOverlapping`, but `GrowthController::runNow` and `retryDelivery` are independent call paths. Inspected `processDuePending`/`send`/`SendGrowthDeliveryJob` do not show an atomic per-delivery claim or terminal-state early guard; **source-level re-entry risk only**, no proven concurrent or duplicate real send. No new test churn or implementation; Issue #12 terminal/replay/concurrency contract stays OPEN.
- Authorized QAS phpMyAdmin SQL tab unavailable; `SELECT DATABASE()` **NOT RUN**, zero QAS SQL, no SSH/DB PHP/bypass, no queue/job/scanner/retry/schedule or provider invocation and no writes/config/policy changes. Prior verified exact-SHA [CI #39059767896](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/39059767896) at `52d942f7` **completed/success, 1,024 tests / 19,761 assertions**; this documentation-only commit needs independent exact-SHA full CI. M3 BLOCKED / M4 PARTIAL-BLOCKED / C1-A #2 BLOCKED / QAS #3–#6 OPEN / Production NO-GO.


## Growth due eligibility, fairness and trigger-cooldown source-only slice — 2026-10-17

- [Source-only eligibility & cooldown tests commit `e54c3431a512232f75c7493602fdaebb85a6eb9c`](https://github.com/khaledtag93/dynamic-ecommerce/commit/e54c3431a512232f75c7493602fdaebb85a6eb9c) / [exact-SHA full CI #39059384954](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/39059384954) **completed/success: 1,024 PHPUnit tests / 19,761 assertions, 0 failed steps**. Two added read-only-source contracts PASS. This proves only CI selector/cooldown observations, NOT queue execution, deliverability or QAS acceptance. Final documentation commit must have its own independent exact-SHA CI.
- [Source-only due-selector and cooldown evidence](docs/GROWTH_DUE_ELIGIBILITY_COOLDOWN_SOURCE_AUDIT_2026-10-17_AR.md). Existing `processDuePending` SELECT includes due `pending/scheduled/simulated` ordered by oldest `scheduled_for` and `LIMIT`; older simulated entries can occupy selection ahead of newer pending, **conditional queue starvation risk**. `recentlyTriggered` provides scoped time-limited trigger cooldown, **not delivery idempotency**. Two isolated read-only-test query contracts in CI with synthetic fixtures; `processDuePending/dispatchSync/job/queue/scanner/retry/provider` were NOT invoked. No policy fix or app change.
- Baseline `d87cbaa7` / [CI #39058542900](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/39058542900) completed/success (1,022/19,737). New exact-SHA CI pending proof. [Growth replay Product decision #12](https://github.com/khaledtag93/dynamic-ecommerce/issues/12) remains OPEN. No phpMyAdmin authorized browser, **SELECT DATABASE() not run**; no QAS/Prod SQL or writes, outbound sends or config/policy change. M3 BLOCKED / M4 PARTIAL-BLOCKED / C1-A #2 BLOCKED / QAS #3–#6 OPEN / Production NO-GO.


## Growth simulated-delivery OFF→ON and idempotency — source-only (2026-10-17)

- [Growth simulated-delivery evidence and OPEN Product decision](docs/GROWTH_SIMULATED_DELIVERY_SOURCE_CONTRACT_2026-10-17_AR.md): source-only OFF→ON risk and repeated direct `send` calls audited in synthetic CI DB, with guarded router and Mail/Notification fakes. `send()` returns early for future scheduled; repeated simulated OFF re-increments attempt count but reuses log; previously simulated/sent with ON reaches **mocked router hard stop**, **not a Provider**. No decision to automatically replay old simulated records; terminal-state policy OPEN. Three isolated tests added, new exact-SHA full CI verification required.
- Authenticated QAS phpMyAdmin browser unavailable, **SELECT DATABASE() NOT RUN**, QAS runtime flags, backlog and recipients UNKNOWN. No QAS/Production writes, Queue/Job handle/Scanner/Retry, SMTP/SMS/WhatsApp send, settings/secrets/permissions/policies change. Previous checkpoint [0a943abb CI #39054925464](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/39054925464) GREEN (1,019 / 19,701); QAS previously deployed `de180de6`, `MAIL_MAILER=array`. **M3 BLOCKED / M4 PARTIAL-BLOCKED / C1-A #2 BLOCKED / QAS #3–#6 OPEN / Production NO-GO**.



## M3/M4 Source-only fallback, Growth jobs & scheduled entrypoints (2026-10-17)

- [Test commit `b033f8476a4df6dcff610994b496f74cb47f57d4`](https://github.com/khaledtag93/dynamic-ecommerce/commit/b033f8476a4df6dcff610994b496f74cb47f57d4) and [full Hardening CI #39054552582](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/39054552582) **completed/success on exact SHA**, 1,019 PHPUnit tests / 19,701 assertions, all workflow steps successful. 2 added zero-network routing tests PASS; no app defect confirmed. Documentation pointer follow-up commit needs its own exact-SHA CI, not assumed green.
- [Static source audit + isolated non-sending routing contracts](docs/QAS_M3_M4_FALLBACK_GROWTH_SCHEDULE_SOURCE_AUDIT_2026-10-17_AR.md). Authenticated QAS phpMyAdmin SQL UI unavailable, **SELECT DATABASE() NOT RUN**, no alternative SSH/DB PHP or QAS SQL.
- Source inspected `NotificationAutomationService` automatic/manual gating, fallback/same-channel retry, database/email/WhatsApp leaves, `GrowthDeliveryService` dispatchSync entrypoints, `SendGrowthDeliveryJob`, `GrowthDeliveryRouter`, and both scheduled command handlers. **No scanner, job, queue, retry or provider path executed.** New tests intercept only non-sending route boundary; do not infer actual QAS flags or backlog.
- Baseline [CI #39053796255](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/39053796255) completed/success at `e4cb5dda` (1,017 tests / 19,679 assertions); **new exact-SHA CI must be verified independently**. Prior QAS `de180de6`, mail `array`. M3 BLOCKED, M4 PARTIAL/BLOCKED, C1-A #2 BLOCKED, QAS #3–#6 OPEN, Production NO-GO.


## M3/M4 Outbound Email Routing Source-only Contract Audit — 2026-10-17

- Second full [CI #39053528659](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/39053528659) RED at 1305c113 (1,015 passed; 2 fake-only expectation failures, 19,667 assertions): Laravel 13 MailFake recorded effective `Mailable::$mailer='array'`, not null. Changed only two test expectations to `array`; admin raw interception and missing-recipient paths already passed. **Still no confirmed app bug or QAS acceptance; new exact SHA CI pending.**
- Initial new [CI #39053079488](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/39053079488) **RED** at d7ac8ac5: 3 contract tests failed on callback/assertion assumptions, 1,014 passed (19,657 assertions). Corrected *test-only* checks (split mail capture assertions and check admin order number in subject rather than body). **No application bug yet proven**; new exact-SHA CI pending, old RED must not be called Green.
- [Outbound route source-only contract audit](docs/QAS_M3_M4_OUTBOUND_MAIL_ROUTE_FAKE_CONTRACT_AUDIT_2026-10-17_AR.md): phpMyAdmin authenticated browser unavailable; **SELECT DATABASE() not run**; all QAS SQL halted at identity gate. No SSH/DB PHP bypass, no runtime writes or transport activity.
- Source shows Password Reset notification (no named mailer), Order Update, Admin escalation raw email and Growth SMTP mail all rely on existing global mail route; added **four** zero-network tests with \`Mail::fake()\`, \`Notification::fake()\`, and one isolated \`Mail::raw\` mock interception (MailFake raw is a no-op). Direct order/admin/Growth mail leaves only — no scanner, queue or retry invoked; no app code/config/permission/policy/secret change. No future reset sandbox isolation or QAS delivery claimed.
- Baseline [CI #39052017455](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/39052017455) completed/success at 0ccdc2d8 (1,013 tests / 19,644 assertions); **new commit's own full exact-SHA CI requires fresh verification**. QAS prior deployed de180de6, mail=array. **M3 BLOCKED / M4 PARTIAL-BLOCKED, C1-A #2 BLOCKED, QAS #3–#6 OPEN, Production NO-GO**.



## Source-only password-reset fake contracts / QAS operator gate (2026-10-17)

- [New source-only regression and operator evidence](docs/QAS_RESET_ONLY_MAILER_FAKE_CONTRACTS_2026-10-17_AR.md): authorized phpMyAdmin UI unavailable to assistant, **SELECT DATABASE() NOT RUN**, all SQL evidence STOP. Existing operator packet remains first gated step, no SSH/DB PHP substitute or safety bypass.
- Added 2 isolated \`Notification::fake()\` / \`Mail::fake()\` contracts covering customer/legacy staff reset mailer default (no named override), unknown-account generic response, and unchanged array/60m/60s config. **No named sandbox mailer implemented** and no QAS inbox or future route isolation proven. New exact-SHA full CI MUST be verified independently.
- Baseline [CI #39050928061](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/39050928061) completed/success on b6c3a7ef (1,011 tests / 19,626 assertions). QAS still deployed de180de6, mail=array (prior evidence). M3 BLOCKED / M4 PARTIAL-BLOCKED, C1-A #2 BLOCKED, QAS #3–#6 OPEN, Production NO-GO.


## M3/M4 operator phpMyAdmin packet & scoped reset-only mail design (2026-10-17)

- [Operator-assisted read-only SQL packet](docs/QAS_M3_M4_PHPMYADMIN_OPERATOR_READONLY_PACKET_2026-10-17_AR.md): **first run SELECT DATABASE() ALONE**; stop unless exact QAS rehearsal DB u637857322_v42_rehearsal. Later read-only SELECTs return allowlisted flags ON/OFF/OTHER, grouped automation and backlog counts, queue-type hints only. No phpMyAdmin browser session available to assistant; **NO SQL executed**, so M3 BLOCKED / M4 PARTIAL/BLOCKED.
- [Reset-only mail sandbox architecture](docs/QAS_RESET_ONLY_MAIL_SANDBOX_SOURCE_DESIGN_2026-10-17_AR.md): **SOURCE DESIGN ONLY**, global QAS mail=array preserved. Future separate staging synthetic-only ResetPassword notification mailer could select named Mailtrap Email Testing via Laravel 13 MailMessage::mailer. No code/config/secret/permission/policy changes, real sends, or QAS/Production writes; preserve order/admin/growth global isolation.
- Baseline [CI #39049409471](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/39049409471) completed/success at 0cf08936 (1,011 tests / 19,626 assertions). Latest documentation-only checkpoint needs independent exact-SHA CI. C1-A #2 BLOCKED, QAS #3–#6 OPEN, Production NO-GO; QAS deployed source de180de6.


## M3/M4 bounded evidence unblock (2026-10-17)

- [Bounded read-only outcome](docs/QAS_M3_M4_SAFE_READ_ONLY_EVIDENCE_UNBLOCK_2026-10-17_AR.md) builds on [initial M3/M4 audit](docs/QAS_M3_M4_OUTBOUND_ISOLATION_READ_ONLY_AUDIT_2026-10-17_AR.md): GitHub baseline `56c22726`, CI #39048347893 `completed/success` (1,011 tests / 19,626 assertions); QAS deployed code `de180de6`, mail `array` per prior runtime evidence.
- Previous read-only probe sessions were absent from Desktop Commander session list; **one** guarded read-only SQL aggregate probe in this slice again did **not** yield a completed output and was locally terminated. Do not assert exact DB root cause or successful data retrieval. No extra retries/bypass. Effective notification/WhatsApp flags, automation fallbacks/admin emails, Growth real-email and pending job classes **UNKNOWN**.
- **M3 BLOCKED; M4 PARTIAL/BLOCKED** (prior one pending/zero failed and worker/scheduler OK), no outbound isolation sign-off. Alternative owner-approved QAS read-only console and non-PII aggregate SELECT statements documented for a later separate authorization. `mail=array` stays unchanged; Mailtrap plan-only, QAS #3–#6 OPEN, C1-A #2 BLOCKED, Production NO-GO. Documentation CI on newest SHA not assumed success.


## M3/M4 QAS read-only outbound isolation audit — 2026-10-17

- [M3/M4 evidence and gate matrix](docs/QAS_M3_M4_OUTBOUND_ISOLATION_READ_ONLY_AUDIT_2026-10-17_AR.md), extending the [Mailtrap Sandbox readiness plan](docs/QAS_SAFE_MAIL_SANDBOX_READINESS_2026-10-17_AR.md). Read-only observed QAS app SHA **`de180de6`**, effective `mail=array`, `queue=database`, Scheduler/Worker both **OK**, **1 pending job**, **0 failed jobs**. This proves current Laravel mail capture and runtime liveness, NOT full outbound isolation.
- Two allowlisted PHP/DB aggregate inspection attempts did **not** yield a completed result. Actual QAS notification event/email/WhatsApp flags, active retry/fallback/admin automation, Growth real-email, pending-job type and delivery backlog **UNKNOWN**. **M3 BLOCKED**, **M4 PARTIAL/BLOCKED**; don't substitute source defaults for live DB state. No sending, scanner, queue retry or config change.
- Mailtrap **Email Testing (Sandbox)** remains preferred but **PLAN ONLY**, QAS mail stays `array`. C1-A #2 BLOCKED; acceptance #3–#6 OPEN; Phase1 Production NO-GO. QAS deployed SHA and docs-only branch SHA tracked separately. New checkpoint CI must be independently verified.


## QAS Safe Mail Sandbox readiness — PLAN ONLY (2026-10-17)

- [QAS Safe Mail Sandbox Readiness](docs/QAS_SAFE_MAIL_SANDBOX_READINESS_2026-10-17_AR.md): recommend **Mailtrap Email Testing** (sandbox, **not** Email Sending) over self-hosting Mailpit on current Hostinger environment; requires explicit owner approval and a verified isolated test inbox before any SMTP changes. QAS effective mail remains `array`, From placeholder `@example.com`; public Forgot Password success does not prove email dispatch/delivery or account membership. No QAS/provider writes, no messages.
- **Critical blast radius:** Laravel global mailer also backs order-update mail, admin escalation, automation retry/fallback and Growth email; scanners/queue can wake up independent of a Reset Password request. Actual runtime toggles, active automation, pending jobs and any sandbox forwarding require separate read-only verification. Mailtrap does **not** isolate WhatsApp or payments.
- **Next:** M0–M7 isolation/preflight and explicit bounded consent, THEN one synthetic reset acceptance. C1-A #2 BLOCKED, QAS #3–#6 OPEN, Phase 1 Production NO-GO. Last deployed source SHA `de180de6`; latest documentation SHA CI is separate/not assumed GREEN.


## New standing QA execution roadmap — 2026-10-17

- [Testing & Acceptance Master Roadmap](docs/FLOWRA_TESTING_ACCEPTANCE_ROADMAP_2026-10-17_AR.md), [98-case execution ledger](docs/FLOWRA_TEST_CASE_LEDGER_2026-10-17.md) and [tracking Issue #11](https://github.com/khaledtag93/dynamic-ecommerce/issues/11) established as **planning/tracking only**, linked to the 26-journey inventory and standing assistant-led QA charter.
- C1 → C2 → C3 → C4 → C5 plus ten actual E2E business cycles; per-case PASS/FAIL/BLOCKED/NOT RUN tracked separately from journey ACCEPTED; cross-cutting permissions/EN-AR/stock/money/performance gates required.
- **No new QAS/Production tests or writes authorized/executed.** Seed 98 cases start NOT RUN; keep historical limited guest PASS separate. C1-A #2 BLOCKED preflight, Phase1 NO-GO. Exact-SHA CI of this documentation-only commit not assumed Green. Continue one safe bounded C1 slice.


## C1 Registration Concurrent Integrity — reproducible RED → minimal fix → GREEN (2026-10-17)

- [Audit and exact-SHA evidence](docs/C1_REGISTRATION_CONCURRENT_INTEGRITY_2026-10-17_AR.md). Baseline [CI #39042089781](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/39042089781) **completed/success** at `cb5b8b60` (1,010 tests / 19,609 assertions). Merchant data migration roadmap commit `540151e2` was preserved.
- **REAL BUG CONFIRMED**: two independent PHP HTTP kernels, with separate encrypted guest session cookies and MySQL connections, both passed the `unique:users` validator before a controlled simultaneous INSERT into the isolated `dynamic_test` DB. [RED CI #39042824372](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/39042824372) at `400ff428`: one signup HTTP 302, the other HTTP 500, only ONE user created; 1 failing new test / 1,010 passing, 19,623 assertions. No raw SQL detail reached response with `APP_DEBUG=false`, but unhandled server error is a reproducible integrity/UX defect.
- **MINIMAL FIX** `app/Http/Controllers/Auth/RegisterController.php`: catch ONLY `UniqueConstraintViolationException` during `User::create`; if the attempted email now exists, throw the regular email `ValidationException`; otherwise rethrow original DB exception. DB unique index remains; account role/validation/email visibility, session/CSRF, abuse/rate policies unchanged.
- [GREEN full CI #39043137013](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/39043137013), exact fix SHA `ea672d5888fb3eb5a7d9b4232f555100f3119e78`: **completed/success, 1,011 tests / 19,626 assertions**; independent two-worker HTTP race regression PASS. No QAS/Production writes, external messages, OTP/OAuth, config, permission, policy or secret changes.
- **Remaining OPEN**: registration/IP abuse policy, duplicate-email privacy policy, actual QAS/browser/backend provider acceptance. C1-A issue #2 **BLOCKED**, QAS issues #3–#6 **OPEN**, Phase 1 Production **NO-GO**. Documentation checkpoint CI must independently be completed/success before calling that commit green.


## C1 REGISTRATION ABUSE READINESS — SOURCE PASS / POLICY OPEN (2026-10-17)

- [Audit + CI evidence](docs/C1_REGISTRATION_ABUSE_READINESS_2026-10-17_AR.md): [full CI #39041666884](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/39041666884) `completed/success` at exact SHA `18cd82a8`: **1,010 tests / 19,609 assertions**. Three new registration abuse-readiness tests passed: no explicit POST register throttle, two isolated guest signups from same synthetic IP accepted, and duplicate/invalid registrations rejected. Existing CSRF/session/privilege defenses previously tested. No newly proven non-policy bug; no app fix.
- **DEC-REG-RATE and DEC-REG-ENUM OPEN** — no invented IP/account throttling or changed duplicate-email UX. Identity OTP/OAuth/verification and all-device sign-out decisions remain OPEN. C1-A #2 BLOCKED, QAS #3/#4/#5/#6 OPEN, Phase1 Production NO-GO. Source-only; no live writes or messages.
- This pointer commit CI is pending independent exact-SHA success verification; see audit for test-SHA evidence.


## ACTIVE — C1-B TWO REAL STORED SESSION IDs / V1 REVOCATION DECISION (2026-10-17)

- Verified **CI [#38998589662](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38998589662) `completed/success`** on test SHA `af3baceffb36a7cc4fa019d135160accf0d86be1`: **1,000 PHPUnit PASS / 19,405 assertions**. Two source-only HTTP tests log in twice with independent stored session IDs and correct cookies; source proves active B remains logged in after A's profile password change, and independently active A/B remain logged in after C's password reset. `viaRemember()` false: this is not persistent-cookie reauthentication. Details: [C1-B Account Session Audit](docs/C1B_ACCOUNT_SESSION_SECURITY_SOURCE_AUDIT_2026-10-17_AR.md).
- Two prior RED runs `#38997904422`/`#38998270324` were **test-harness contamination** (cached guard and `Session\Store::loadSession` array_replace); the corrected test clears only in-memory state, not stored sessions. No application bug proved and **ZERO application-code/config/permission/policy changes**.
- Dedicated **[DEC-SESSION-REVOCATION-V1 Issue #9](https://github.com/khaledtag93/dynamic-ecommerce/issues/9) OPEN**: retain current; balanced revoke other customer sessions but retain current; or strict revoke all. None approved, and staff/Workforce/POS/admin need separate treatment. Do not assume active-server-session survival is a bug. This documentation checkpoint's own CI status must be independently verified (no auto-green claim).
- No QAS/Production writes, no external sends, no OTP/OAuth. **C1-A Issue #2 BLOCKED**; QAS Issues #3/#4/#5/#6/#8 OPEN; Phase1 **NO-GO**.

## ACTIVE — C1-B LOGOUT / RESET HTTP + CSRF SOURCE VERIFICATION (2026-10-17)

- [Session Security Audit](docs/C1B_ACCOUNT_SESSION_SECURITY_SOURCE_AUDIT_2026-10-17_AR.md): Login with Remember Me, Logout and real HTTP Password Reset lifecycle via two simulated browser sessions passed [CI #38996910142](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38996910142) (997 tests / 19,289 assertions; exact SHA `58f2a751`). Session/cookie invalidation, remember-token cycling, reset token single-use and post-reset login covered.
- Added a separate **actual CSRF middleware** regression forcing normal Laravel 13 validation in a test-only binding: missing token returns 419 for Logout and Reset; correct token permits the POST. Final checkpoint CI **PENDING**, never call Green before exact-SHA completed/success.
- No app-code changes or new policy. Active sessions on other devices are a separate OPEN revocation policy/acceptance issue; no claim of automatic all-device logout. No QAS/Production writes, no real provider delivery, settings, permissions, secrets or OAuth/OTP. C1-A #2 BLOCKED, QAS #3/#4/#5/#6 OPEN; Phase1 NO-GO.

## ACTIVE — C1-B ACCOUNT SESSION FRAMEWORK CORRECTION (2026-10-17)

- **Correction, not a security fix:** Laravel 13 `SessionGuard::userFromRecaller` already validates a password-derived HMAC, so password changes invalidate old Remember Me recaller cookies even without rotating the DB `remember_token`. Test-only CI #38995215153's RED established unchanged token only; the unneeded app-side rotation in `06002ada` was **reverted**. [Corrected session audit](docs/C1B_ACCOUNT_SESSION_SECURITY_SOURCE_AUDIT_2026-10-17_AR.md) and [Issue #7](https://github.com/khaledtag93/dynamic-ecommerce/issues/7) supersede the **historical mistaken hypothesis** below.
- Corrected tests simulate real browser Login with Remember Me and second browser without its session, proving original cookie valid before password change and invalid after. **Await exact-SHA CI; do not claim green before completed/success.** No app behavior/config/permission/policy changes in the final corrective tree.
- Cross-device **already active** session revocation remains an OPEN product policy/acceptance question; `auth.session` not enforced on customer routes. C1-A BLOCKED, QAS Issues #3/#4/#5/#6 OPEN; Phase1 NO-GO.

## SUPERSEDED / HISTORICAL INCORRECT HYPOTHESIS — Remember Me token rotation (2026-10-17)

- [Account session security audit](docs/C1B_ACCOUNT_SESSION_SECURITY_SOURCE_AUDIT_2026-10-17_AR.md) reviews Laravel Auth Login/Logout, password reset/change, Remember Me, sessions and effective cookie gaps. A real high-impact flaw was isolated in `AccountController::updatePassword`: unchanged `remember_token` left persistent recaller credentials usable after password rotation.
- Pre-fix [CI #38995215153](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38995215153) confirmed **RED**: exactly one new `AccountRememberTokenRotationTest` fails on unchanged old token, with actual browser-style session cookie, remember recaller cookie issued and current session preserved; 993 existing tests pass / 19,230 assertions. Fix rotates remember token alongside password using one Eloquent save; adds denied-current-password regression; final CI must be checked separately (source submitted, not yet called GREEN).
- Active other-device sessions are **not** blanket-invalidated by token rotation; `auth.session` middleware is not applied on account routes. All-device revocation is a separate security/UX policy decision **OPEN**, not presumed required. No QAS/Production writes, external provider calls, config/permissions/secrets, OTP/OAuth additions. C1-A [#2](https://github.com/khaledtag93/dynamic-ecommerce/issues/2) BLOCKED; QAS issues #3/#4/#5/#6 OPEN; Phase1 NO-GO.

## ACTIVE — C1-B PASSWORD RESET PRIVACY SECURITY FIX (2026-10-17)

- [C1-B Auth audit](docs/C1B_AUTH_ACCOUNT_SOURCE_AUDIT_2026-10-17_AR.md): generated password reset routes present, verification routes absent; existing `expire=60m` / `throttle=60s` broker policy unchanged, link-delivery QAS unverified. Verification / numeric OTP / Google-Facebook decisions remain OPEN.
- Test-only [CI #38994321204](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38994321204) **RED confirmed** (2 privacy tests fail: unknown email reveals membership, throttled registered email reveals account; 990 tests pass). SOURCE-only fix normalizes password reset failed broker response; retains malformed-email validation, broker throttle and existing notification mechanism. Add no-real-email tests for reset TTL and single-use, and verify final exact-SHA CI separately (pending).
- NO QAS/Production writes or email/SMS/WhatsApp sends; no config, permissions, secrets, provider or mandatory-verification policy changes. C1-A #2 BLOCKED; QAS visual #4 and mail #3 and cart #5 acceptance OPEN; Phase1 NO-GO.

## ACTIVE — C1-B AUTH SOURCE AUDIT + GUEST CART SESSION BUG (2026-10-17)

- Starting from verified `cabc2238` / [CI #38992730518 GREEN](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38992730518); audited J02/J25 email login/register/reset/profile verification, phone-OTP and Google/Facebook identity. [Detailed source/gap inventory](docs/C1B_AUTH_ACCOUNT_SOURCE_AUDIT_2026-10-17_AR.md) distinguishes IMPLEMENTED / PARTIAL / MISSING / unverified QAS; DEC-AUTH-SOC/EM/PH remain OPEN. Did **not** turn on email verification, OTP or OAuth.
- **Confirmed pre-fix RED** [CI #38993158677](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38993158677): 2 new real POST Login/Register guest-cart feature tests fail because Laravel rotates session ID and post-auth cart merge reads the new ID; 987 existing tests pass. Fix in source only passes server-captured old ID through request attributes into CartService; session rotation and cart ownership rules unchanged. Record final fix/CI GREEN separately after run; do not treat pending as PASS.
- **No QAS/Production writes, external sends, source config/permission/identity policy changes.** C1-A [#2](https://github.com/khaledtag93/dynamic-ecommerce/issues/2) BLOCKED; Notification Center visual [#4](https://github.com/khaledtag93/dynamic-ecommerce/issues/4) and email QAS acceptance [#3](https://github.com/khaledtag93/dynamic-ecommerce/issues/3) OPEN; Phase1 remains NO-GO.

## ACTIVE — Notification Center secondary Page DoD (source only, 2026-10-17)

- Following [source checkpoint `7fb7b1ef`](https://github.com/khaledtag93/dynamic-ecommerce/commit/7fb7b1ef67828b532ef60600df9a8a21921ed772) + [CI #38992209938 GREEN](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38992209938), [Issue #4](https://github.com/khaledtag93/dynamic-ecommerce/issues/4) secondary Templates / Automation / Diagnostics source slice.
- Template editor, preview/test-send and automation rule builder field labels now use unique id/for associations, including per-event/channel/locale suffixes; localized template title, subject and body input direction respects locale. Existing field names, form methods, event/channel values and routes unchanged. Accordion has paired aria-controls/labelledby.
- Diagnostics no longer interpolates failed-job `exception` or notification/WhatsApp incident `error_message` in general operator UI: uses allowlisted safe summaries from existing `NotificationFailureSummary`; original records remain unchanged. Adds keyboard-focusable named health table with scoped headers, mobile/RTL focus and overflow styles.
- Added authorized-test-admin route regressions for Templates/Automation form label associations and Diagnostics failed-jobs/incident redaction. Commit, CI and visual QAS acceptance recorded separately in [Issue #4](https://github.com/khaledtag93/dynamic-ecommerce/issues/4); **do not claim QAS visual acceptance**.
- No QAS/Production writes, external messaging, config/policy/permission change. **C1-A BLOCKED** [Issue #2](https://github.com/khaledtag93/dynamic-ecommerce/issues/2); [Issue #3](https://github.com/khaledtag93/dynamic-ecommerce/issues/3) QAS email acceptance still OPEN. Phase1 NO-GO.

## ACTIVE — Notification Center SOURCE UI/UX closure slice (2026-10-17)

- [Issue #4](https://github.com/khaledtag93/dynamic-ecommerce/issues/4): Overview/Logs source-only enhancements: stacked full-width channel/matrix panels to remove unmatched desktop column whitespace; responsive 4/2/1 channel grid and 3/1 guidance cards; semantic matrix column/row headers, labels for all event toggles, tab-focusable horizontal scrolling, mobile/RTL focus; Arabic translations. Existing event/channel form names and POST actions unchanged.
- Admin Logs now display only allowlisted `NotificationFailureSummary` strings (template, timeout, provider throttling, recipient or generic) rather than raw exception paths/provider error text in table/recovery cards/WhatsApp cards. Originals stay in stored logs; controller/dispatch/retry behavior unchanged. Labeled filters, corrected table colspan, explicit queue-vs-dispatch metric distinction.
- Feature regressions cover authenticated admin GET Overview/Logs, safe HTML presentation and retry action preservation, and EN/AR status summaries. Source CI and real visual/browser acceptance tracked in [Issue #4](https://github.com/khaledtag93/dynamic-ecommerce/issues/4); don't mark rendered QAS visual PASS until actually verified.
- **NO QAS/Production writes, no external messaging, no configs/permissions/policy modifications**. C1-A remains BLOCKED [Issue #2](https://github.com/khaledtag93/dynamic-ecommerce/issues/2), email-template Issue #3 QAS acceptance OPEN; overall Production NO-GO.

## ACTIVE — ORDER UPDATE EMAIL TEMPLATE FIX SOURCE SLICE (2026-10-17)

- Direct QAS notification logs (owner-supplied read-only screenshots) showed two email template failures. [Issue #3](https://github.com/khaledtag93/dynamic-ecommerce/issues/3) tracks the confirmed Laravel-reserved `$message` collision. Do not publish screenshot recipient/order identifiers.
- Pre-fix **RED** reproduction: [CI #38990983764](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38990983764), SHA `18bf7693`, `OrderUpdateMailRenderingTest` failed with the same `htmlspecialchars(): Illuminate\\Mail\\Message given` exception; **981 existing tests passed / 18,794 assertions**. The new regression sends only into an in-memory Laravel array transport; zero external deliveries.
- Minimal SOURCE-only fix: rename promoted Mailable public `$message` to `$orderUpdateBody`, `with()` data key and Blade interpolation. Customer wording/layout/call sites unchanged; EN/AR HTML body escaping tested. Source final SHA and its CI status are tracked in [issue #3](https://github.com/khaledtag93/dynamic-ecommerce/issues/3); CI on this source fix must be verified independently as `completed/success` before source closure.
- **No QAS or Production writes, no config/permission/schema change, no real emails/WhatsApp.** Do not retry historical failed QAS sends. C1-A still BLOCKED by [issue #2](https://github.com/khaledtag93/dynamic-ecommerce/issues/2) until runtime identity, outbound isolation, COD/pickup and reconciliation gates PASS. Notification Center responsive redesign stays separate in [issue #4](https://github.com/khaledtag93/dynamic-ecommerce/issues/4). Overall Phase1 NO-GO.

## ACTIVE — C1-A PREFLIGHT CONTINUATION: STOP WITHOUT QAS WRITES (2026-10-17)

- Starting [checkpoint `905d7aa6`](https://github.com/khaledtag93/dynamic-ecommerce/commit/905d7aa61ebe1f2389cf97d2ad97e1c3c306c64d). [CI #38988626064](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38988626064) directly checked repeatedly on exact SHA: **in_progress / conclusion=null** at last check, so not Green yet.
- Read-only public QAS GET `/ping` from authorized desktop `DESKTOP-KOG45HP`: HTTP 200 / `{"ok":true,"message":"web pong"}`. **Not** runtime SHA/APP_ENV/DB proof. Git `a682074f...905d7aa6` only docs/status changes (16 commits ahead, 57 files); does not prove runtime identity.
- Focused current-source check confirms external WhatsApp order confirmation, configurable email/WhatsApp cancellation and active notification automation/admin email possibilities. Effective QAS channels, transport and test sink **UNVERIFIED**; no authenticated authorized runtime settings or stock/ledger evidence channel established. **A4 BLOCKED / mandatory STOP**.
- [C1-A continuation A0–A8 evidence report](docs/C1A_QAS_PREFLIGHT_CONTINUATION_2026-10-17.md): A5 consent PASS, A0/A1/A2/A3/A4/A7/A8 BLOCKED, A6 NOT RUN. All A01–A15 NOT RUN. **0 synthetic accounts/products/orders**, no login submit, QAS/Production/provider/config/source writes or SSH bypass. Phase1 NO-GO.
- Next action: verify previous/new CI, then obtain current QAS read-only **authorized** runtime release/DB and outbound-notification settings + independent reconciliation evidence. Resume original C1-A only after *every* gate PASS. Older sections below are history; do not repeat the plan.

## ACTIVE UPDATE — C1-A SOURCE CI GREEN, RUNTIME ISOLATION BLOCKED (2026-10-17)

- [CI #38988254957](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38988254957) **completed/success** verified after initial `in_progress` preflight read, exact head `f156f52a`. No QAS mutation. [C1-A observed preflight report](docs/C1A_QAS_PREFLIGHT_EXECUTION_REPORT_2026-10-17.md) records 0/15 executed tests and 0/12 allowed COD orders.
- A0 current app/DB identity and A4 no-external-email/WhatsApp/automation proof remain unverified, with further A1/A2/A3/A7 access/fixture/setting gaps. Work stopped as instructed; no scope bypass. Phase1 NO-GO.

## ACTIVE — C1-A QAS PREFLIGHT STOP / NO WRITES (2026-10-17)

- Owner explicitly authorized the bounded C1-A QAS synthetic journey only **after** CI green, verified QAS/DB identity and proven external-delivery isolation. Preflight [execution report](docs/C1A_QAS_PREFLIGHT_EXECUTION_REPORT_2026-10-17.md) records real observations and A0–A8 gates.
- On source `f156f52a`, CI [#38988254957](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38988254957) remained **in_progress / conclusion=null** at last check. QAS public `GET /ping` returned HTTP 200, **not** DB/app identity. Prior QAS `a682074f` and staging DB were operator-supplied evidence only; not re-read. Git compare `a682074f...f156f52a` shows documentation/status-only changes.
- Effective email/WhatsApp/SMS/automation delivery isolation is **UNVERIFIED**, source contains checkout/cancel paths that can dispatch externally. STOP BEFORE ALL WRITES, without SSH bypass or setting changes. Preflight: A5 consent PASS; A0–A4/A7–A8 blocked; A6 not run. All C1-A A01–A15 **NOT RUN / BLOCKED**. Actual synthetic orders **0**.
- Recheck CI on exact source head, then acquire permitted read-only evidence for runtime app SHA, staging DB, effective delivery isolation, store contract, operator/fixture/reconciliation channels. Only resume QAS stateful work when every preflight gate passes. Phase1 remains NO-GO; no application code/QAS/Production/provider changes.
- This is a documentation-only checkpoint; CI of the new doc commit is independent.

## ACTIVE — PHASE 1 FULL-CAPABILITY GAP TRIAGE (2026-10-17)

- Previous checkpoint `39a33021` / [CI #38987285763](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38987285763) directly checked: **completed/success** on the exact head.
- Added [complete 26-journey capability overlay + source-verified identity/OTP/barcode gap triage](docs/PHASE1_COMPLETE_CAPABILITY_COVERAGE_2026-10-17_AR.md). This is coverage design, **not new QAS acceptance**. Existing C1-A 15-case pack remains the next authorized acceptance boundary.
- Key findings: Google/Facebook identity **foundation** exists but no wired OAuth flow found in inspected routes/login/composer; email link verification UI exists but numeric OTP and enforcement unverified; phone OTP unproven; barcode inventory/labels/purchase/POS are source-tested but not physical-scanner/receipt QAS-accepted. Existing P2 social-login suggestion is **reopened for explicit V1 scope decision**, not silently deferred or invented as complete.
- Confirmed Git `a682074f...39a33021` comparison: 13 documentation-only commits, no app-code file differences. QAS deployed app `a682074f` still only prior operator evidence; no runtime read this slice. Phase1 **NO-GO**; G01–G10 still apply.
- No application code, schema, configuration, permissions, QAS data, Production, or external provider activity. New documentation commit CI must be verified independently. Older entries below are historical.

## ACTIVE — C1-A CONCRETE ACCEPTANCE PACK; EXECUTION AWAITS BOUNDED SCOPE (2026-10-17)

- Previous checkpoint `c5fb8c62` / CI [38985883662](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38985883662) directly verified **completed/success** on the exact SHA.
- [C1 acceptance pack](docs/C1_CORE_COMMERCE_ACCEPTANCE_PACK_2026-10-17.md) now contains 15 case families, exact test-method/source references, preflight, fixture caps, money/stock expectations and controlled retention. C1-A: 2 synthetic customers, 1 category, 3 products/2 variants, at most 12 unpaid COD/pickup orders across EN/AR desktop/mobile; all cancelled after verification. Expected scenario totals 100.00 / 150.50 / 0.30 EGP; captured money zero. Arithmetic independently checked; no application tests or QAS actions run this slice.
- Observed side effects: checkout notifies customer and all role_as=1 admins in the database, may dispatch WhatsApp after commit, and records behavior; cancellation can trigger configured email/WhatsApp/automation. Require proof of existing external-delivery isolation before mutations; no global setting changes or pretending browser request blocking prevents server sends.
- **Next is execution, not another generic plan:** after explicit authorization of this bounded pack, verify CI and permitted QAS/runtime/settings/fixtures once, then run cases and save actual PASS/FAIL/BLOCKED evidence. Current explicit no-write/login/cart/checkout boundary remains in force; the user's quoted next-step text did not explicitly authorize mutations. No tool safety bypass.
- C1-B offers/shipping/auth recovery, C1-C Paymob, C1-D fulfillment/returns/concurrency and C1-E page DoD remain Phase1 acceptance work; none was silently moved to Phase2. Phase1 NO-GO. QAS app a682074f is still prior operator evidence, not a fresh runtime check.
- Documentation only; no code/schema/permissions/settings, QAS or Production changes. New commit CI independent. Older sections below remain history.


## ACTIVE — PHASE 1 SOURCE INVENTORY COMPLETE; NEXT CORE COMMERCE ACCEPTANCE (2026-10-17)

- Owner priority: **close Phase 1**, no new feature expansion. Starting checkpoint `8b62fe81` / CI [#38984262494](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38984262494) directly verified **completed/success** on the exact SHA.
- Current source inventory: **317 explicit route declarations, 229 Blade templates, 116 public Livewire methods (including lifecycle/helpers), 6 default roles / 34 permission definitions**. 148 source test files / 981 test methods indexed; 212 routes have literal test references, NOT a coverage score. All extracted routes point to source lines/handlers/journey criteria.
- [Detailed inventory and 26 journey groups](docs/PHASE1_DETAILED_INVENTORY_2026-10-17_AR.md) links five CSV registers for routes/actions, Livewire, default roles, view surfaces and view-route references. Generated Auth/package runtime manifest and conditional UI acceptance remain open; no full runtime coverage claim.
- Confirmed source boundaries: Import drafts do not execute CSV (execution proposed for Phase 2; not silently excluded); GET POS can create a cart and GET Paymob redirect initiates payment; do not crawl these under read-only authorization. Default role candidates are not controller/service authorization.
- **Next C1: core commerce acceptance**, using existing inventory and exact test assertions/fixtures/expected money-stock outcomes; then authorized isolated QAS stateful cases. Do not repeat proven Guest Slice04/05 unless impacted by change. Current no-write/login/cart/checkout restrictions preserved; no QAS/Production action this slice.
- Phase1 release **NO-GO** until existing G01–G10 release gates close. Application/QAS record remains `a682074f`; this is documentation only, no new runtime SHA verification. New checkpoint CI must be verified independently.
- Older headings below are historical. The closure register remains the roadmap; this inventory is its execution, not a competing plan.


## CURRENT RELEASE PRIORITY — PHASE 1 PRODUCTION CLOSURE (2026-10-17)

- Owner requested a project-wide evidence-based inventory: what is closed, incomplete, missing for Production, and explicitly deferred to Phase 2. **Release decision: NO-GO; no honest completion percentage until the current scope/inventory is reconciled.** Freeze new feature expansion; preserve completed source boundaries and proven guest checks.
- Authoritative current closure register: [Phase 1 Production Closure + Phase 2 Register](docs/PHASE1_PRODUCTION_CLOSURE_REGISTER_2026-10-17_AR.md). Extends existing buyer-grade/page DoD rules; it does not declare the full source or runtime audit complete.
- Latest guest evidence: Slice 04 24/24 renders plus locale switches; **Slice 05 32/32 GET interaction checks PASS** in EN/AR desktop/mobile, documented at `f36df56e`. Its CI #38983940256 was **in_progress** at this audit check, NOT yet claimed Green. QAS application `a682074f` remains owner-deployment-record evidence, not newly read from runtime here.
- Open: stateful commerce/authenticated roles acceptance, Paymob E2E (PAY-01), credential rotation evidence (OPS-01), isolated DB restore (OPS-02), page/performance/security acceptance, release SHA/upgrade/rollback and Production operations. Workforce W-ORG-01b DEFERRED and runtime concurrency BLOCKED; decide module scope explicitly before release, never silently mark deferred acceptance closed.
- **Next coherent slice A:** reconcile current routes/views/navigation/actions/roles/tests into a current per-page/per-journey release inventory, carrying known evidence and UNKNOWN honestly. Existing September route counts are historical, not today's denominator. Identify exact Phase 1/Phase 2 scope decisions and dependencies. Do not repeat passing guest tests without change.
- Documentation only. No application code, policies/permissions, schema, SSH bypass, QAS data, external messaging or Production changes authorized by this plan. Stateful tests need their own authorization/fixtures. Older sections below remain dated history.


## VERIFIED QAS TECHNICAL PROMOTION — 2026-10-16

- **QAS deployed:** `a62ad480` to **`a682074f`** via owner-operated `bash deploy-qas.sh sec03-framework-upgrade`; application verified QAS DB connection `u637857322_v42_rehearsal`; both October 15 leave migrations DONE; HTTP app/static 200 and maintenance OFF.
- **Post-deploy strict operations health PASS:** Scheduler OK; Queue worker OK; database queue; one pending job, **zero failed jobs**. Operator-provided `php artisan migrate:status` output **PASS**: all listed migrations `Ran`; both October 15 leave migrations in **Batch 22**. CI [#38839902319](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38839902319) GREEN 981/18,794. Full QAS functional acceptance remains pending.
- Backup refresh explicitly deferred only for expendable QAS test data. **Production unchanged by QAS work.** W-ORG-01b remains DEFERRED and Workforce Concurrency BLOCKED. Next: Storefront guest smoke, then consolidated QAS feature/role/locale/mobile acceptance; stop new feature scopes meanwhile.
- `OPS-QAS-DEPLOY-01` **OPEN (future)**: approve/repair direct ChatGPT-triggered QAS deployments after tool safety refusal; owner-controlled shell deployment worked. Full evidence and scope boundary in `docs/QAS_PROMOTION_AND_DEPLOY_AUTOMATION_CHECKPOINT_2026-10-16.md`.

## HISTORICAL PRE-DEPLOY RELEASE HANDOFF — QAS CONSOLIDATED PROMOTION (2026-10-16)

- **Current priority:** pause new scopes, promote verified source `a682074f` to QAS under permitted safety gates, then perform consolidated functional/browser acceptance. Latest [CI #38839902319](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38839902319) GREEN (981 PHPUnit / 18,794 assertions; JS 10/10; frontend build PASS).
- QAS directly checked October 16 at `a62ad480`; Staging `.env` and QAS DB name match expected configuration, but Laravel's actual DB connection remains unverified. Fresh QAS backup deferred only because owner explicitly accepts disposable test-data loss. An attempted assistant-side QAS deploy was blocked before execution; no QAS promotion was performed. Production unchanged by this work.
- **Tracked future operational gap `OPS-QAS-DEPLOY-01`:** resolve the repeated tool-safety obstacle via approved, secure QAS-only deployment automation rather than ad-hoc manual commands; preserve DB/environment checks, SHA pinning, CI, runtime cron files and evidence. Not yet implemented. W-ORG-01b QAS Acceptance DEFERRED; Workforce Concurrency BLOCKED.
- Detailed durable handoff: `docs/QAS_PROMOTION_AND_DEPLOY_AUTOMATION_CHECKPOINT_2026-10-16.md`. Previous roadmap entries below are historical source/CI statuses, not evidence of QAS acceptance.

## ROADMAP — W-APP-03b PENDING APPROVAL READINESS (2026-10-15)

- From `afbdcbb4` and [CI #38653785977](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38653785977) GREEN, adds a read-only per-page Pending Leave readiness result with four scoped states: own-actionable, another eligible reviewer, no eligible reviewer, or routing needs attention.
- Existing Leave review UI and X-Live-List partial show **only current permission-scoped page** counts. No reviewer names exposed; no new assignment, delegation, escalation, approval policy or DB migrations. W-ORG-01b QAS remains OPEN/DEFERRED.
- Eight feature regressions for self-review/cross-team denial, missing/inactive manager, invalid mode, legacy org admin, live pagination and terminal transitions **PASS**. Source commit `d4d8a8e6`, full [isolated CI #38655138345](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38655138345) **GREEN: 949 tests / 18,613 assertions, 8/8 new readiness tests, 9/9 offline QA contracts and frontend build**. **W-APP-03b SOURCE + CI CLOSED**; live QAS acceptance pending. `docs/WAPP03B_PENDING_REVIEW_READINESS_2026-10-15.md`.

## ROADMAP — W-APP-03 REVIEWER ELIGIBILITY FOUNDATION (2026-10-15)

- Following `afe65e66` / [CI #38651633408](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38651633408) GREEN, W-APP-03 introduces a shared scoped leave approval routing gate to synchronize existing HTTP review checks, domain-service enforcement and approval-button eligibility. Default stays `scoped`, compatible with historical decisions.
- An optional `direct_manager` config switch is **not enabled by default**; it denies absent/inactive managers and has no escalation/fallback. Any activation remains subject to explicit business approval and future operational acceptance. No historical request, policy snapshot, leave balance or payroll rewrite.
- Eight new regression tests **PASS** and local lint/JSON/diff PASS. Full [isolated MySQL CI #38653194254](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38653194254) on `0e44efe0` **GREEN: 941 tests / 18,529 assertions**, 8/8 new approval routing cases, 9/9 QA contracts, frontend build PASS. **W-APP-03 FOUNDATION SOURCE + CI CLOSED**, advanced routing business approvals and live QAS remain OPEN. See `docs/WAPP03_APPROVAL_ROUTING_FOUNDATION_2026-10-15.md`. W-ORG-01b QAS acceptance OPEN/DEFERRED; QAS and Production untouched.

## ROADMAP — W-LEAVE-02d HISTORICAL POLICY EVIDENCE (2026-10-15)

- Starting source `12363cdb`, [CI #38646030979](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38646030979) GREEN, W-LEAVE-02d adds immutable, versioned request-time leave-policy JSON snapshots for **new** requests only. Old rows remain NULL; staff/reviewer UIs accurately label historical evidence without assuming a prior policy.
- No effective-date business rules were invented, no historical leave or financial data migration, no change to dates/charged days/approval/leave balance algorithms. Six new scoped tests **PASS** on [isolated MySQL CI #38651114216](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38651114216): **933 tests / 18,460 assertions** and 9/9 offline QA contracts, full frontend build PASS. **W-LEAVE-02d SOURCE + CI CLOSED**, live QAS acceptance pending. See `docs/WLEAVE02D_HISTORICAL_POLICY_SNAPSHOT_2026-10-15.md`.
- W-ORG-01b QAS authentication remains OPEN / DEFERRED. No SSH bypass, QAS or Production writes.

## ROADMAP — W-LEAVE-02c SELF-SERVICE LEAVE PREVIEW (2026-10-15)

- Following `6e6cb99b` and Green [CI #38643359924](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38643359924), W-LEAVE-02c adds a read-only, authorized employee-own policy/balance preview with current, pending and projected-after-request values; shared validation and overlap rules. Preview does not submit, approve, adjust, reserve or rewrite any historical leave/payroll record.
- Implemented My Leave bilingual accessible control and 8/8 passing feature regression tests. Initial CI exposed two test-only role guard/cache header assumptions, fixed in `ef0d5024`. Full isolated MySQL [CI #38645441904](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38645441904) **GREEN: 927 tests / 18,402 assertions**, plus 9/9 QA contracts and frontend build PASS. **W-LEAVE-02c SOURCE + CI CLOSED; real QAS acceptance pending.** See `docs/WLEAVE02C_SELF_SERVICE_PREVIEW_CHECKPOINT_2026-10-15.md`.
- W-ORG-01b authenticated QAS acceptance stays **OPEN/DEFERRED** as owner requested; no SSH attempt or QAS/Production deployment.

## ROADMAP — W-LEAVE-02b OPT-IN POLICY FOUNDATION (2026-10-15)

- Starting from `b1c0b24a`, W-LEAVE-02b adds **opt-in configurable leave-type fixed/flexible length and explicit working weekdays/holiday dates**, reversible migration and bilingual admin/employee UI. All existing leave types remain `legacy` and preserve prior calendar-day calculations; historical leave requests/payroll records are not changed.
- **W-LEAVE-02b SOURCE + CI CLOSED** at `933f6393`: [isolated-MySQL CI #38642738390](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38642738390) **GREEN: 919 tests / 18,295 assertions**, 8/8 new policy feature tests plus 9/9 QA contract tests. The first code CI had one old ARIA contract failure; corrected it before final Green CI. Evidence: `docs/WLEAVE02B_OPT_IN_POLICY_FOUNDATION_2026-10-15.md`. No QAS/Production deployment; W-ORG-01b authenticated QAS acceptance still OPEN/DEFERRED.
- No unapproved company policy assumptions: yearly carryover, branch/public holiday calendars, accrual, partial days and end-of-year rules remain future policy gates.

## ROADMAP RESUMPTION — W-LEAVE-02a (2026-10-15)

- The product owner chose to resume development according to the roadmap, with **W-ORG-01b QAS persona acceptance deferred but OPEN** due to remote access safety. No SSH workaround, QAS deploy, or Production operation.
- Beginning after verified `bd31a74e` and green [CI #38637806904](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38637806904), the W-LEAVE-02a W-11 boundary corrects local-calendar leave-vs-UTC shift conflicts at approval and shift creation/update. New Cairo midnight and New York DST feature tests; policy semantics and financial snapshots unchanged.
- This source slice is **CI-verified** on `dbb3edfb`: [CI #38639696072](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38639696072) GREEN (**911 tests / 18,243 assertions**, four new local-day/DST cases). **W-LEAVE-02a SOURCE + CI CLOSED**, while W-LEAVE-02 overall and W-ORG-01b QAS acceptance remain OPEN. See `docs/WLEAVE02A_LOCAL_DAY_CONFLICT_CHECKPOINT_2026-10-15.md`. Fixed/flexible leave policy, holidays/workdays and annual balance decisions remain future work.

## PARTIAL QAS BROWSER ACCEPTANCE — 2026-10-14

- Read-only Chrome/Playwright guest acceptance against deployed `a62ad480`: **4/4 PASS** (unauthenticated Workforce redirect + Arabic RTL login on desktop/mobile). Portable runner `tests/browser/workforce-guest-smoke.cjs`; documented evidence `docs/WORG01B_BROWSER_ACCEPTANCE_2026-10-14.md`.
- Authenticated cross-team role matrix has **not** run on QAS. No demo users or test HR records created. QAS backup execution was blocked by a safety check; temporary server-side setup scripts removed. W-ORG-01b remains OPEN for full QAS browser role acceptance.
- Owner's preferred working convention: one clickable, real next-step action when the chat UI supports it; project rule 25. Process/docs only; Production unchanged.

## PROJECT-WIDE ASSISTANT-LED QA AGREEMENT — 2026-10-14

- The assistant takes the lead on repeatable unit/integration, permissions, business E2E, CI, QAS backend and browser automation whenever connected, capable tooling/test personas allow. The owner focuses on policy/product judgment and final targeted acceptance.
- Exact PASS/FAIL/BLOCKED evidence is mandatory for each scope; no CI-only or HTTP-only closures. Use isolated demo datasets and role/tenant boundaries; never treat real QAS personal or financial records as disposable.
- Standing charter: `docs/ASSISTANT_LED_QA_AND_ACCEPTANCE_CHARTER_2026-10-14.md`, incorporated into `PROJECT_RULES.md`, `TEST_PLAN.md` and `CURRENT_PHASE.md`.
- **Status:** process/documentation only. Last deployed QAS app remains `a62ad480`; W-ORG-01b authenticated multi-persona browser acceptance is still pending. Production unchanged.

## LATEST VERIFIED STATE — 2026-10-14 (Workforce Team-Scoped Authorization)

- Branch `sec03-framework-upgrade`; verified code, Hardening CI and QAS SHA `a62ad480`, CI https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38599716356 **Green: 905 tests, 18,188 assertions**.
- QAS migration `2026_10_14_180000_add_workforce_scope_permissions` Ran, HTTP/static 200, maintenance OFF, queue/scheduler healthy, zero failed jobs.
- Separate `workforce.scope.all` organization authorization for existing Operations Manager/Super Admin and scoped Team Supervisor read/write access to reporting descendants, not salary; team list/count and direct-URL guards on employees, shifts, attendance, corrections, leave; restricted global leave settings. Refuses self-review.
- Pre-migration QAS backup retained privately; all existing employee records unchanged (QAS currently one profile). Demo-persona authenticated EN/AR/RTL acceptance remains **open**, and fine-grained payroll/HR document privacy requires further role/field/branch scope work.
- Roadmap for pay raises, deductions, overtime, bonuses, commissions and profit sharing: `docs/WORKFORCE_COMPENSATION_PAYROLL_ENTERPRISE_ROADMAP_2026-10-14.md` (design only); current Payroll still manual adjustment foundation.
- Detailed verified checkpoint: `docs/QAS_WORKFORCE_ORG_01B_SECURITY_SCOPE_CHECKPOINT_2026-10-14.md`. Production unchanged.
- Next: isolated role-matrix acceptance then W-LEAVE-02/W-APP-03; enforce W-PAY-07a on salary data before enterprise payroll extension.

### Historical checkpoints below

## LATEST VERIFIED STATE — 2026-10-14 (Workforce Timezone & Attendance UX)

- Branch `sec03-framework-upgrade`; verified application, Hardening CI and deployed QAS SHA `a83bc8f0` (https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38587254674) Green, 896 tests / 18,108 assertions.
- QAS app/static HTTP 200, maintenance OFF, `2026_10_14_150000_add_attendance_session_void_audit` Ran, operations strict health Green, failed jobs 0.
- Workforce timestamp display now uses local `Africa/Cairo` by deployment config and UTC canonical storage; local input conversion protects corrections/schedules, local-day filters account for timezone/DST; Arabic dates show dd/mm/yyyy HH:mm, active net/break display refreshes, original/approved time clarified.
- Attendance sessions support audited manager-only Void with non-destructive history, approval/pending/open/payroll guards, future-payroll exclusion and activity log. No actual QAS sessions were voided in tests.
- Original QAS attendance timestamps verified unchanged via read-only smoke; UTC 14:35 displayed as Cairo 17:35. QAS pre-migration DB backup preserved.
- Manual EN/AR/RTL/mobile authenticated visual acceptance remains open. Existing payroll UTC period boundaries were not redefined; local-day accounting policy would need separate work.
- Details: `docs/QAS_WORKFORCE_TIMEZONE_ATTENDANCE_UX_CHECKPOINT_2026-10-14.md`.
- Production unchanged. Resume verified financial audit after QAS visual acceptance, and retain OPS-01/PAY-01/OPS-02/Production scheduler+queue release gates.

### Historical checkpoints below

## LATEST VERIFIED STATE — 2026-10-14

- Working branch: `sec03-framework-upgrade`; verified application/CI/QAS SHA `c4801411`.
- Hardening CI https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38578100532 Green (889 tests / 18,015 assertions). QAS deployed application and static assets HTTP 200; maintenance OFF; strict operations health Green; zero failed jobs.
- October 14 Workforce 500 evidence: `employee_attendance_breaks` was absent on QAS despite original migration marked Ran. Backed up the QAS DB, restored schema using a guarded, idempotent migration, and passed live read-only attendance/schedule relation smoke.
- Admin Sidebar contrast and hover/active/keyboard states now follow the configurable white-label sidebar palette with RTL-safe current-page indication.
- Authenticated QAS Workforce browser and sidebar visual review remain explicitly pending; any lost historical break entries were not recreated. Production unchanged.
- Detailed checkpoint: `docs/QAS_WORKFORCE_SIDEBAR_RECOVERY_CHECKPOINT_2026-10-14.md`.
- Next: targeted QAS browser acceptance, then resume remaining genuinely unclosed monetary/accounting audit. OPS-01 / PAY-01 / OPS-02 / Production queue-scheduler gates remain open.

### Historical checkpoints below

## LATEST VERIFIED STATE — 2026-10-02

- Branch: `sec03-framework-upgrade`.
- Latest verified application / CI revision: `94a1facad7e5eca2b45c624ac83c438cec2d2870`.
- Hardening CI #2436 is Green on that exact application SHA. The Admin Orders Row Payment & Currency Integrity checkpoint is `94a1faca`.
- Latest verified QAS application revision is `94a1facad7e5eca2b45c624ac83c438cec2d2870`. QAS promotion from `e42f2fba` completed successfully with application/static HTTP 200, maintenance OFF, no pending migrations, scheduler + queue worker healthy, failed jobs 0, one non-failed database-queue job pending during verification, and strict ops health Green.
- Order Discount Line-Profit Integrity is source/CI closed: discounted merchandise revenue is allocated in exact cents across lines before authoritative COGS, POS net lines are not discounted twice, and historical discounted rows can be audited/repaired with bounded dry-run/apply command `commerce:reconcile-order-line-profit`.
- Offer analytics now separates commercially realized promotion performance from fully-refunded discounted losses. Fully-refunded orders do not rank as coupon performance but their negative profit remains visible as separate loss evidence.
- Paymob checkout preflight is source/CI closed for order/payment/gateway currency and amount consistency before provider initiation.
- Customer order chronology and Growth experiment attribution now use business time rather than mutable update timestamps.
- Exchange/Replacement, Returns/Refunds/POS, Customer Value Currency, Sales COGS/Lot provenance, Purchasing/Inventory, Supplier Operational AP and Payroll integrity remain closed at their recorded scopes unless a reproduced defect reopens them. Order Cash Summary was reopened by a reproduced QAS defect and is reclosed at the explicit checkpoint below.
- Refund Component Allocation Integrity is closed for source + full CI + deployed-QAS runtime evidence. Refund ledger rows persist explicit merchandise/shipping/tax/payment-excess allocation; `refund_total` remains all cash returned while `commercial_refund_total` excludes payment-excess returns from realized commercial revenue. Legacy rows preserve merchandise-first compatibility.
- QAS refund-ledger reconciliation dry-run scanned 1 candidate with `changed=0`, `commercial-refund-snapshot-changes=0`, `payment-status-changes=0`, `applied=0`. Transaction-wrapped QAS refund smoke passed automatic allocation, component bounds, payment-excess isolation, realized revenue, allocation reload and rollback cleanup.
- Shipping Money Boundaries are closed for source + full CI + deployed-QAS runtime evidence: admin shipping rate/threshold inputs reject monetary over-precision, threshold math uses exact cents, and exact-threshold / one-cent-below behavior is deterministic across explicit before/after-discount policies.
- Product Cost Money Integrity is closed for source + full CI + deployed-QAS runtime evidence: Cost Calculator input precision matches persisted decimals, calculations use exact `BigDecimal` arithmetic, derived money/margin ranges are guarded before persistence, overflow rolls back atomically, and product costing remains separate from inventory valuation.
- Coupon Money Integrity is closed for source + full CI + deployed-QAS runtime evidence: persisted monetary precision is enforced, percentage comparison and calculation use exact decimals, minimum-subtotal eligibility and discount calculation share one cent-normalized rule, and exact cap/subtotal clamp behavior is verified on QAS.
- Promotion Money Integrity is closed for source + full CI + deployed-QAS runtime evidence: persisted monetary precision is enforced, order/category percentage and Buy-X-Get-Y calculations use exact cents, best-discount selection is exact, and legacy invalid discounts are clamped to subtotal.
- Catalog Price Money Integrity is closed for source + full CI + deployed-QAS runtime evidence: Product/Variant selling prices enforce `DECIMAL(10,2)` across editor/bulk/inline flows, sale comparisons are exact, normalization preserves decimal strings, and QAS runtime evidence verifies exact range and persistence.
- Refund Entry Money Integrity is closed for source + full CI + deployed-QAS runtime evidence: manual refunds and RMA completion enforce exact cent inputs, canonical refund/idempotency/balance/full-refund logic runs in integer cents, refund allocation no longer converts through binary float, and deployed runtime evidence passed exact-cent and rejection/rollback cases.
- Fulfillment Payment Money Integrity is closed for source + full CI + deployed-QAS runtime evidence: COD completion and non-COD fulfillment readiness compare paid ledger evidence against order totals in exact cents while preserving currency/lifecycle guards; QAS accepted exact split cents, rejected one-cent mismatches, completed exact COD, and rolled smoke data back.
- Payment Capture & Reconciliation Money Integrity is closed for source + full CI + deployed-QAS runtime evidence: manual capture guards, gateway over-capture detection, payment/refund ledger synchronization and provider-reversal reconciliation now use exact cents for monetary decisions while preserving existing lifecycle policy; QAS verified exact split captures/refunds plus one-cent over-capture behavior with rollback cleanup.
- Cart & Checkout Money Composition is closed for source + full CI + deployed-QAS runtime evidence: cart subtotal/discount/total and checkout subtotal/discount/shipping/tax/grand-total composition are cent-authoritative; coupon-first stacking remains, promotion is capped to the remaining subtotal, combined discount cannot exceed merchandise subtotal, and QAS verified exact Order/Payment/OrderItem persistence.
- POS Cash Shift Money Integrity is closed for source + full CI + deployed-QAS runtime evidence: opening/closing cash precision is enforced, cash sales/refunds reconcile in integer cents, expected drawer cash and variance are cent-authoritative, the existing `999999999.99` public amount limit is preserved, and QAS verified exact split-cent sales/refund/variance behavior plus over-precision rejection and rollback cleanup.
- POS Sale Money Integrity is closed for source + full CI + deployed-QAS runtime evidence: product/variant price resolution avoids float conversion before cent normalization; discount math/allocation, tender/change and persisted Order/Payment/line totals are cent-authoritative; monetary inputs reject over-precision; exact small-value and Half-Up rounding behavior is verified on QAS; empty/no-discount carts remain compatible.
- Customer Account Statement Money Integrity is closed for source + full CI + deployed-QAS runtime evidence: per-currency Order/Payment/Refund totals and movement amounts remain canonical two-decimal strings through aggregation and CSV export. QAS reproduced a strict-MySQL grouping defect on the first exact-money revision; the final revision groups all three aggregates by the selected currency alias and passed the same runtime smoke with exact `0.10 + 0.20 = 0.30`, exact refund `0.10`, canonical movement/CSV values and rollback cleanup.
- Customer Commercial KPI Money Integrity is closed for source + full CI + deployed-QAS runtime evidence: customer list realized spend, aggregate customer revenue, profile gross/refund/net spend and average order value now use exact decimal/cents arithmetic; AOV rounds Half-Up at cent precision; commercially-realized/ranking semantics are unchanged; strict-MySQL grouping uses selected aliases; QAS verified exact list spend/revenue `0.10`, profile gross `0.20`, refund/net `0.10`, AOV `0.03` and rollback cleanup.
- Payment Captured Summary Money Integrity is closed for source + full CI + deployed-QAS runtime evidence: Admin Payments aggregates captured history under canonical Payment-to-Order-to-EGP currency fallback, normalizes case before grouping, and keeps SQL DECIMAL totals as exact two-decimal strings. The first QAS smoke reproduced strict-MySQL grouping failure on `94cb9b30`; final `13c20685` groups by `statement_currency` alias and passed the same runtime scenario with blank-currency USD fallback, lowercase normalization, exact `0.10 + 0.20 = 0.30`, and rollback cleanup.
- Order Cash Summary Money Integrity is closed again for source + full CI + deployed-QAS runtime evidence: a real QAS controller probe reproduced MySQL error 1055, legitimately reopening the previously closed summary. Final `3ed0bfda` normalizes Payment/Order currencies, groups captured/refund totals by the selected `statement_currency` alias, and composes net/refund money with exact `BigDecimal` decimals. QAS then passed exact USD `0.10 + 0.20 - 0.10 = 0.20`, EGP `1.00 - 0.25 = 0.75`, currency separation and rollback cleanup.
- Analytics Dashboard Summary Money Integrity is closed for source + full CI + deployed-QAS runtime evidence: the pre-fix QAS probe reproduced `0.30000000000000004` revenue and `0.15000000000000002` AOV in both daily-aggregate and raw-event fallback paths. Final `d0059ee8` uses exact two-decimal decimal strings for revenue/discount/shipping/realized revenue/AOV and exact money comparison deltas, with Half-Up AOV rounding. Its daily/raw QAS smoke remained exact after the later Product / Category deployment.
- Analytics Product / Category Money Integrity is closed for source + full CI + deployed-QAS runtime evidence: QAS on `d0059ee8` reproduced Product Drilldown float drift plus float money in raw Top Product/Category and Top Variants, with `AGG_EXACT=NO`, `VARIANT_EXACT=NO`, and `RAW_EXACT=NO`. Final `538ce8fc` keeps Product/Category revenue, realized COGS, profit and ARPP exact and keeps Top Variant economics in integer cents/canonical strings. The same QAS probe then passed all three `EXACT=YES` markers with rollback cleanup.
- Admin Dashboard Currency Integrity is closed for source + full CI + deployed-QAS runtime evidence: QAS on `538ce8fc` proved that EGP and USD order values were being numerically combined and labeled EGP. Final `8a7e5414` groups Gross Order Value and AOV by normalized currency, rounds AOV exactly with `BigDecimal`, and labels Recent Orders with their own currencies. The same QAS probe matched exact per-currency expected values with `DASHBOARD_CURRENCY_EXACT=YES` and rollback cleanup.
- Analytics Aggregation write path was inspected on QAS and intentionally left unchanged: the real persistence path stored exact DECIMAL values for split-cent sums, product COGS/profit and the Half-Up AOV case `0.29 / 2 = 0.145 -> 0.15`; runtime evidence returned `PERSISTED_EXACT=YES` with rollback cleanup, so no persistence defect was reproduced.
- Admin Orders Row Payment & Currency Integrity is closed for source + full CI + deployed-QAS runtime evidence: QAS on `8a7e5414` first proved that a USD order row was hard-coded as EGP for Total, Refunded and Net paid. Intermediate `e42f2fba` fixed the currency labels; QAS then reproduced a second defect where an unpaid USD `4.00` order with zero Payment rows still displayed `Net paid: USD 4.00`. Final `94a1faca` derives row Net paid from captured Payment ledger rows minus processed OrderRefund rows with exact decimal arithmetic while preserving normalized currency labels. Final QAS returned both defect markers as `NO` with rollback cleanup.
- A separate transaction-wrapped QAS runtime smoke passed discounted Storefront/POS profit, Offers refunded-loss evidence and Paymob currency preflight, leaving no test rows behind. Authenticated browser acceptance remains distinct evidence.
- Detailed evidence: `docs/REFUND_COMPONENT_ALLOCATION_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/SHIPPING_MONEY_BOUNDARIES_CHECKPOINT_2026-10-01.md`, `docs/PRODUCT_COST_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/COUPON_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/PROMOTION_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/CATALOG_PRICE_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/REFUND_ENTRY_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/FULFILLMENT_PAYMENT_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/PAYMENT_CAPTURE_RECONCILIATION_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/CART_CHECKOUT_MONEY_COMPOSITION_CHECKPOINT_2026-10-01.md`, `docs/POS_CASH_SHIFT_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/POS_SALE_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/CUSTOMER_ACCOUNT_STATEMENT_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/CUSTOMER_COMMERCIAL_KPI_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/PAYMENT_CAPTURED_SUMMARY_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/ORDER_CASH_SUMMARY_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/ANALYTICS_DASHBOARD_SUMMARY_MONEY_INTEGRITY_CHECKPOINT_2026-10-02.md`, `docs/ANALYTICS_PRODUCT_CATEGORY_MONEY_INTEGRITY_CHECKPOINT_2026-10-02.md`, `docs/ADMIN_DASHBOARD_CURRENCY_INTEGRITY_CHECKPOINT_2026-10-02.md`, and `docs/ADMIN_ORDERS_ROW_PAYMENT_CURRENCY_INTEGRITY_CHECKPOINT_2026-10-02.md`.
- Production remains unchanged.

**Next execution:** re-scan remaining business-critical monetary, payment and currency calculations from exact verified QAS revision `94a1faca`, then select one genuinely unclosed boundary with reproduced evidence. Do not reopen the closed Admin Orders row payment/currency boundary, Admin Dashboard currency boundary, Analytics Summary/Product/Category/Variant slices, or Analytics Aggregation write path without new evidence. Keep controlled authenticated browser acceptance queued for the dedicated testing phase. Production gates remain OPS-01, PAY-01, OPS-02 and Production scheduler/queue verification.

## LATEST VERIFIED STATE — 2026-09-29

> Authoritative continuation state. Older sections below remain historical evidence only.

- Branch: `sec03-framework-upgrade`.
- Verified application / CI / QAS revision: `cc8a3406ea4ada2bcdbcbec064b283296dc236b4`.
- Hardening CI #2258 is Green on the exact application SHA.
- Full PHPUnit: 770 passed / 17,099 assertions; browser interaction tests and frontend build also passed.
- Immutable application checkpoint tag: `qas-sales-cogs-reconciliation-2026-09-29`.
- QAS remote HEAD matches `cc8a3406`, maintenance is OFF, application/static health are HTTP 200, and no migrations were pending.
- Sales COGS / Profit Integrity now includes line-profit reconciliation from actual FEFO lot provenance. New POS/storefront flows refresh line profit after lot allocation, and the historical reconciliation command audits aggregate totals plus stale line-profit snapshots.
- QAS dry-run found no lot-provenance historical rows requiring correction, so no `--apply` was run.
- Detailed evidence: `docs/SALES_COGS_RECONCILIATION_CHECKPOINT_2026-09-29.md`.
- Commerce Financial Integrity, Lot/Batch Integrity V1, Payroll Integrity, and the current Sales COGS reconciliation slice remain closed unless a reproduced defect reopens them.
- Production remains unchanged and still requires OPS-01, PAY-01, OPS-02 and Production scheduler/queue verification.

**Next execution:** audit accounting-facing reports/history for misuse of aggregate `inventory_movements.unit_cost` as actual COGS, then continue the next genuinely unclosed ERP/accounting boundary. Keep controlled authenticated QAS acceptance across Workforce/Payroll, Purchasing/Inventory and role-based end-to-end journeys as separate evidence.

### Historical checkpoints below

## Sales COGS / Profit Integrity QAS checkpoint — 2026-09-29

- Branch: `sec03-framework-upgrade`.
- Verified application / CI / QAS revision: `7c66bc19f074d69c007be8fcc1027fb011f7af0d`.
- Hardening CI #2252 is Green on the exact application SHA.
- QAS is deployed on `7c66bc19`; maintenance OFF and application/static health checks are HTTP 200.
- Immutable checkpoint tag: `qas-sales-cogs-integrity-2026-09-29`.
- Order-level profitability is now lot-provenance-aware: FEFO allocation costs, POS consumption, original-lot restock recovery and online re-reservation are reflected in authoritative order COGS/profit.
- Legacy order lines without lot provenance retain their historical unit-cost fallback.
- Line-level `profit_amount` remains non-authoritative until storefront order-level discounts have an explicit line-allocation policy.
- Detailed evidence: `docs/SALES_COGS_INTEGRITY_CHECKPOINT_2026-09-29.md`.
- Next accounting-integrity check: identify whether aggregate inventory-movement unit cost is consumed as actual COGS/reporting evidence anywhere; use lot provenance instead where required.


## Workforce Payroll Integrity QAS checkpoint — 2026-09-29

- Branch: `sec03-framework-upgrade`.
- Verified application / CI / QAS revision: `123fcbc9f10eb5fb6b6ed24bf628af877aa31ee6`.
- Hardening CI #2250 is Green on the exact application SHA.
- QAS deployment from `523af8f8` to `123fcbc9` completed successfully, including 25 pending ERP-integrity migrations; application and static-asset health are HTTP 200 and maintenance is OFF.
- Immutable checkpoint tag: `qas-payroll-integrity-2026-09-29`.
- Payroll Foundation V1 is now hardened across effective-dated compensation history, historical rate resolution, proration blockers, unstable attendance/leave input guards, strict monetary precision, exact-cent/currency-safe summaries, finalized-history immutability and explicit separation of internal Paid status from bank settlement.
- Payroll V1 does not claim statutory payroll rules, bank reconciliation/disbursement proof, payroll-file acceptance, automatic leave monetization, or undefined proration policy.
- Authenticated Payroll/Workforce browser acceptance on the exact QAS revision remains the next acceptance task; source/CI/public-QAS evidence must not be confused with that manual gate.
- Production remains unchanged and still requires the independent OPS-01, PAY-01, OPS-02 and runtime scheduler/queue gates.


## Supplier obligations / Operational AP integrity source checkpoint — 2026-09-28

- Branch: `sec03-framework-upgrade`.
- Latest application source HEAD: `523af8f8` — `fix: restore admin products index`.
- Hardening CI #2177 is Green on `523af8f8`.
- Latest verified QAS application: `523af8f8`. QAS deploy completed successfully on 2026-09-28 with application HTTP 200, static assets HTTP 200, maintenance OFF, and authenticated Admin → Products smoke passed.
- Production is unchanged and remains behind OPS-01, PAY-01, OPS-02 and Production scheduler/queue gates.
- The active ERP-integrity slice now protects Supplier Operational AP across received-value payable authority, payment/void idempotency, payment-vs-receipt reversal constraints, least-privilege settlement permissions, effective-date bounds, historical as-of payable calculations, historical treatment of later voids, strict money precision, currency-safe Purchase reporting/details, and active-Supplier enforcement when creating new POs.
- Shipping/tax are intentionally not added to Operational AP payable yet; invoice matching / GL / landed-cost allocation require an explicit later accounting design rather than silently changing the current payable contract.
- Next: obtain Green CI for the newest source head, continue the next genuine accounting/business-integrity boundary, then deploy a stable checkpoint deliberately to QAS for controlled authenticated smoke before any QAS-closed claim.

## Roadmap refresh — external product review synthesis — 2026-09-28

This refresh does **not** change the active execution order. Correctness, financial/business integrity and Production safety remain ahead of visual polish. The external review is treated as a checklist, not as an evidence-based score of Flowra.

Add/retain these future closure tracks after the current ERP-integrity work reaches the appropriate checkpoint:

- **UI Design System Closure:** normalize design tokens, palette semantics, typography scale, spacing rhythm, buttons, forms, cards, tables, modals, empty/loading/error states, product-image ratios and responsive behavior across Admin and Storefront.
- **UX Friction Audit:** measure real task completion by role, including unnecessary clicks/reloads, unclear decisions, dead ends, error recovery, action feedback, scroll stability, mobile handling and accessibility. Cover Customer, Cashier, Warehouse, Purchasing, Manager and Admin workflows rather than checkout alone.
- **Consistency & Terminology Audit:** enforce shared visual/action patterns plus one canonical business vocabulary across Order, Purchase, Sale, Receipt, Payment, Refund, Return, Reversal, Settlement and Payable. Continue the existing EN/AR and RTL/LTR integrity rules.
- **Security Closure Audit before Production:** re-verify authorization matrices, horizontal/vertical privilege boundaries, CSRF/XSS, upload handling, rate limits, session/auth/reset abuse, webhook/payment replay, IDOR-style access, mass assignment, audit logging, secrets/config exposure, security headers and dependency audits. Existing hardening evidence is preserved; this is a release-quality closure pass, not a restart.
- **Business Validation Standard:** syntactic validation is insufficient for critical domains. Keep server-authoritative checks for stock availability/reservations/lots/expiry, money/currency limits, settlement/payable bounds, refund/return limits, reversal/idempotency/concurrency and lifecycle state transitions.
- **Role-based Business Journey Acceptance:** test the product as a real operating system, not only page-by-page: Supplier -> PO -> Receive -> Inventory -> Sale -> Payment -> Return/Refund -> Accounting, plus Customer and POS journeys. A role should be able to complete a day-to-day task without unexplained state, hidden dependency or inconsistent terminology.
- **Real-user usability review:** before commercial/Production readiness, run small observed acceptance sessions with representative users/roles and record concrete friction as backlog defects rather than relying on developer intuition alone.

These are additive roadmap items only. Do not interrupt an active integrity/domain slice unless a real blocking defect is discovered.

## Purchasing + Inventory / Lot-Batch closure checkpoint — 2026-09-28

- Active branch: `sec03-framework-upgrade`.
- **Current verified application SHA:** `1c90222e4cedabe49ac9e704401e9890875095f1` (`1c90222e`).
- **Hardening CI #2151: Green** on the exact application SHA, including full PHPUnit, clean MySQL, Laravel boot/routes, Blade/config compile, dependency audits, shared browser interactions and frontend build.
- **QAS:** deployed on the exact same SHA; application health HTTP 200, static-asset health HTTP 200, maintenance OFF.
- Immutable repository checkpoint tag: `qas-lot-batch-integrity-2026-09-28`.
- QAS migrations now include the 2026-09-28 Purchasing/Inventory chain through `005000_create_inventory_lot_ledger`.
- **Commerce Financial Integrity remains CLOSED** from the prior checkpoint.
- **Purchasing/Inventory hardening now closes the audited Lot/Batch Integrity V1 + Sellable Inventory slice on source/CI/QAS.** Covered contracts include FEFO lot consumption, exact lot allocation release, expired-lot exclusion, physical-on-hand handling across legacy negative stock correction, POS/RMA/cancellation return origin integrity, inventory valuation/cost separation, partial receiving and safe purchase receipt reversal auditing, plus sellable-stock alignment across commerce/catalog/Admin surfaces.
- The final stock-view/export follow-up is `1c90222e`; CI #2150's PHPUnit failure on the previous SHA was an outdated test expectation, and CI #2151 passed after the regression contract was corrected.
- QAS deployment can now be operated directly from the connected personal Windows device through the existing dedicated SSH key and `deploy-qas.sh`; still verify exact target SHA and CI before every deploy.
- **Production is unchanged.** OPS-01, PAY-01, OPS-02 and Production scheduler/queue setup remain independent release gates.
- **Next major work:** controlled authenticated QAS acceptance of the new Purchasing/Inventory/lot-batch journeys, then continue the broader Business Process & ERP Integrity Audit with the next unresolved business domain instead of adding unrelated features.

### Earlier checkpoints below

## Financial Integrity closure checkpoint — 2026-09-27

- Active branch: `sec03-framework-upgrade`.
- **Current verified application SHA:** `0054e7d110520d3f9c9c3b3275e02c71e8eec978` (`0054e7d1`).
- **Hardening CI #2135: Green** on the exact application SHA.
- **QAS:** deployed on the exact same SHA; deploy completed successfully with HTTP 200 application health and HTTP 200 static-asset health.
- Repository checkpoint tag: `qas-financial-integrity-2026-09-27`.
- **Commerce Financial Integrity is CLOSED at this checkpoint** for the audited slice spanning Orders, Payments, Refunds, POS cash reconciliation, realized-commerce analytics, customer value metrics and offer/coupon revenue semantics.
- Closed integrity contracts include cancellation/refund ordering, refund idempotency and bounds, late-payment-after-cancellation handling, payment terminal-state protection, refund-ledger authority, POS sale/refund cash-flow separation, realized/net revenue reporting, and exclusion of unrealized commerce from customer/growth/offer metrics.
- QAS public sanity checks confirm storefront/login availability, expected Admin redirect behavior, static assets and baseline security headers on the deployed revision.
- Production is unchanged and must not inherit a CLOSED claim from QAS. OPS-01, PAY-01, OPS-02 and Production scheduler/queue setup remain independent release gates.
- **Next major audit:** Purchasing + Inventory lifecycle integrity, then continue the broader Business Process & ERP Integrity Audit.

### Earlier checkpoints below

## QAS candidate checkpoint — 2026-09-27

- Active branch: `sec03-framework-upgrade`.
- **QAS candidate application source:** `583717c655b21bb7803ce86cc6cac1ddaa2bb6aa` (`583717c6`) — `perf: scale customer account statements`.
- **Hardening CI #2073 is Green** on that exact application SHA. It passed Composer validation/security audit, PHP/Bash syntax, clean MySQL migration, Laravel boot/routes, config/Blade compilation, the full PHPUnit suite, shared browser interaction tests and the frontend production build.
- The previously open customer live-state items are already source/CI closed and must not be reimplemented without a new defect:
  - `0b494b99` — Order Cancel duplicate-submit, confirmation reset, accessible busy/loading and failure recovery.
  - `d5935067` — Address Save duplicate-submit, accessible busy/loading and failure recovery.
  - `2e7f3c53` — Address Delete confirmation/pending-state hardening.
- Additional source/CI closures after the customer-action chain include storefront cart busy-state alignment, Admin order/payment contract alignment, Inventory adjustment and variant-risk hardening, POS form contracts, inventory translation parity, purchase money boundaries, serialized supplier deletion, and the bounded Customer Account Statement implementation.
- Customer Account Statement now uses database pagination/aggregation, hydrates only the current page, adds supporting indexes, bounds Print/CSV output, and discloses truncation. This removes the known unbounded-history memory risk before QAS.
- **Pre-QAS source gate:** no currently known source defect from the active hardening queue is blocking deployment of this candidate. Remaining unchecked items in the consolidated checklist are intentionally **QAS acceptance work**, not a reason to keep making speculative source changes.
- Latest previously confirmed QAS application on this branch remains `71d9b6e1abf0b99a2d3953ae448b22598a5c3001`. QAS must therefore be refreshed to the new candidate before newer work can be accepted.
- After deployment, run the consolidated authenticated EN/AR, RTL/LTR, desktop/mobile, keyboard/accessibility, permission, money, stock and failure-state checks in `docs/COMPLETION_PASS_QAS_CHECKLIST_2026-09-25.md`. Any real defect found there returns to source for closure.
- Production remains unchanged. Production promotion is still blocked by the separate release gates **OPS-01 credential rotation evidence**, **PAY-01 real Paymob E2E**, and **OPS-02 isolated database restore rehearsal**; OPS-03 also requires Production runtime setup/verification at release.
- Deployment note: `deploy-qas.sh` defaults to `v42-clean-baseline`, so this rehearsal candidate must be deployed explicitly as `./deploy-qas.sh sec03-framework-upgrade` unless/until the branch is merged.

### Earlier checkpoints below
## GF-17 — Storefront account/auth semantics — 2026-09-26

- Source `e82b3f9d82afdc3be71506827b29f71fb377f967` on `sec03-framework-upgrade` removes ambiguous Account Overview current-state matching, adds current-state semantics to the desktop account dropdown, and aligns Login/Register shell + form-label associations with the shared customer auth pattern.
- Regression coverage now protects real Address Book rendering and auth field labels.
- Status is **IN REVIEW**, not CLOSED: final push-triggered Hardening CI evidence is not readable through the current connector endpoint yet, and matching-revision QAS EN/AR/mobile/keyboard acceptance remains outstanding. Production is unchanged; OPS-01/PAY-01/OPS-02 remain release gates.

### Earlier checkpoints below

## Shared Storefront foundation ledger — 2026-09-26

- Active hardening line `sec03-framework-upgrade` application HEAD: `ba00f303b2e32fb8cb76ce84f25af89d449fadf7`.
- Storefront action destinations were hardened through `3fe0f28`; request-scoped shared-view/query efficiency through `a536b22`; shared keyboard landmarks/reduced motion plus the decoupled mobile account-nav/search shortcut contract through `ba00f303`.
- Green evidence: CI `36256650267` on `3fe0f28`, CI `36256978023` on `a536b22`, CI `36257428543` on `72cf678`, and final CI `36257847029` on `ba00f303` with 470 PHP tests / 13,982 assertions, JS interaction tests, dependency audit, clean MySQL migration, Laravel boot/routes, Blade/config compile and frontend build.
- QAS separation is unchanged: last documented deployed application `f1f20297`. These newer GF-14/15/16 source slices remain IN REVIEW pending matching-revision authenticated EN/AR/mobile/keyboard/reduced-motion checks. Production unchanged.
- Continue Global Foundation with the remaining Storefront/customer shared shell and then strict Page Closure; do not bypass OPS-01/PAY-01/OPS-02 for Production.

### Earlier checkpoints below

## Buyer-grade route evidence and foundation ledger — 2026-09-26

- On `sec03-framework-upgrade`, GF-01 source passed Hardening CI `36249023102`, GF-11 passed `36250710952`, and GF-12 passed `36250969555`. All three still need authenticated matching-revision QAS acceptance; none is CLOSED or Production-verified.
- Source `11cd7770` passed [Hardening CI 36251293003](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36251293003), including the new Laravel `route:list --json` artifact. The [reconciled inventory](docs/PAGE_INVENTORY_2026-09-26.md) records 337 registered routes, 160 GET-capable entries and complete URI matching of the 142-entry literal GET seed. This is route coverage, not page/role/conditional UI acceptance.
- GF-13 removed environment/database metadata from public health probes and prevented trace-file writes when the local diagnostics flag is off; source `39c6a87` passed Hardening CI `36251884894`. GF-14 then corrected Storefront shared navigation fragments across pages/disabled Home sections with three focused tests; its newer branch-head CI and QAS gate are tracked in `CURRENT_PHASE.md`.
- Last documented QAS application SHA: `f1f20297a27e2236603788ac7cc343dbbf86d0b6`. Production unchanged. OPS-01, PAY-01 and OPS-02 remain P0 release gates. Continue the Global Foundation and real navigation/role/page reconciliation under `CURRENT_PHASE.md` before claiming page closure.

### Earlier checkpoints below

## Admin navigation foundation continuation — 2026-09-26

- GF-12 fixes names/tooltips for seven collapsed navigation groups and limits current-item scrolling to the sidebar. Source work and the acceptance gate are in [Global Foundation Audit](docs/GLOBAL_FOUNDATION_AUDIT_2026-09-26.md); latest-head CI and QAS acceptance remain to be recorded.
- GF-11 source commit `6e6d75e` passed Hardening CI run `36250710952`. No QAS/Production promotion is implied. The last documented QAS application is `f1f20297`.

### Earlier checkpoints below

Use `CURRENT_PHASE.md` for the current next action.

## Admin shared-action source checkpoint — 2026-09-26

- The earlier Page Closure/mini-sidebar source commit `3ba6d5a` passed Hardening CI `36249023102`. GF-01 still requires authenticated QAS visual acceptance.
- GF-11 shared Admin confirmation/submit feedback has a source fix and four Node interaction checks; see [Global Foundation Audit](docs/GLOBAL_FOUNDATION_AUDIT_2026-09-26.md). The latest-head CI and QAS acceptance for this slice are not yet recorded at this checkpoint.
- Last documented QAS application revision remains `f1f20297`; Production unchanged. Keep the source/CI/QAS/Production states separate, and retain OPS-01/PAY-01/OPS-02 as Production blockers.

### Earlier audit checkpoints below

Read `CURRENT_PHASE.md` for the next action.

## Buyer-grade modernization checkpoint — 2026-09-26

- Source plan-review baseline: `sec03-framework-upgrade` at `3ba6d5ab0a6196d32805ce9e7f64585c2d6682a3`. Its Page Closure/mini-sidebar CI and authenticated QAS checks must be confirmed before GF-01 is CLOSED. Latest QAS application evidence in this ledger is `f1f20297`; Production unchanged.
- The [buyer-grade execution plan](docs/BUYER_GRADE_EXECUTION_PLAN_2026-09-26_AR.md) extends Global Foundation and [Page Closure](docs/PAGE_CLOSURE_SYSTEM_2026-09-26.md) with a route/navigation/role inventory, per-page exact-revision evidence, cross-page business journeys and independent buyer-style checks.
- No page is CLOSED solely from a source test. The release gate additionally includes OPS-01, PAY-01, OPS-02 and Production scheduler/queue setup; OPS-03 QAS proof is already recorded below.
- Separate implemented/source verified/QAS accepted/Production verified/planned product claims. Real social sign-in, CSV import execution, tenant isolation, commerce API, native apps, tax/fiscal invoices and multi-currency are not implied complete by existing foundations.
- Checkpoint meaningful batches in the repo with source/CI/QAS/Production separated; use [new-chat handoff](docs/NEW_CHAT_HANDOFF_2026-09-26.md) to continue without relying on chat history.

### Earlier dated status below

The prior "authoritative" heading is retained as a historical snapshot. Use the latest decision above and `CURRENT_PHASE.md` for execution order.

## Authoritative audit checkpoint — 2026-09-26

- **Product modernization execution mode:** Global Foundation first, then strict page-by-page closure across Admin and Customer/Storefront. See [Page Closure System](docs/PAGE_CLOSURE_SYSTEM_2026-09-26.md).
- **Closure rule:** no page is considered CLOSED with known UI/UX, product-completeness, Livewire/reload, EN/AR/RTL, mobile, accessibility, security, validation, performance, help, maintainability or test/QAS gaps remaining.
- **First global-shell source fix:** collapsed Admin sidebar utility actions now collapse to centered icons instead of leaving Open Storefront / Sign Out text outside the mini sidebar; CI/QAS acceptance pending.
- Current audit and execution priorities: [Production foundation audit (Arabic)](docs/PRODUCTION_FOUNDATION_AUDIT_2026-09-26_AR.md).
- **Framework/security rehearsal branch:** `sec03-framework-upgrade`.
- **Current verified rehearsal HEAD:** `f1f20297a27e2236603788ac7cc343dbbf86d0b6`.
- **Hardening CI 36215421736:** passed on that exact SHA with Composer validation + security audit, dependency install, PHP/Bash syntax, clean MySQL migration, Laravel boot/routes, config/Blade compilation, full PHPUnit suite, and frontend production build.
- **QAS deployed checkpoint:** operator-confirmed `f1f20297` on 2026-09-26 03:44 UTC; deploy finished with HTTP 200 and applied the queue runtime + operations heartbeat migrations.
- **QAS runtime stack verified:** PHP 8.3.33, Laravel 13.33.0, Livewire 4.4.6, Sanctum 4.3.3, Tinker 3.0.2, Carbon 3.14.0.
- **QAS queue mode:** switched intentionally from `sync` to `database`; manual queue-worker proof succeeded with `Pending jobs=1 -> 0`, `Failed jobs=0`, and strict operations health green immediately after the worker consumed `RecordQueueHeartbeat`.
- **QAS scheduled operations:** two hPanel cron entries were configured as `* * * * *`: Laravel `schedule:run` and a bounded database `queue:work --stop-when-empty --max-time=50` worker.
- **QAS automatic operations evidence:** hPanel cron execution is now verified across multiple cycles. Scheduler and queue-worker heartbeats are fresh automatically, `QUEUE_CONNECTION=database`, failed jobs remain `0`, and scheduled Growth / notification escalation / stock-reservation-expiry commands have executed from the Laravel scheduler. A transient single pending heartbeat job can appear because scheduler and bounded queue cron start in the same minute; the next worker cycle consumes it.
- **QAS security headers verified on /login:** `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Strict-Transport-Security: max-age=31536000; includeSubDomains`; session cookie is Secure + HttpOnly + SameSite=Lax.
- **SEC-01:** closed in the rehearsal line by moving beyond the affected Livewire 2 release to Livewire 4.4.6, with Composer audit green.
- **SEC-03:** source/CI/QAS framework migration evidence is complete on the rehearsal branch; merge into `v42-clean-baseline` and consolidated authenticated QAS acceptance are still required before Production consideration.
- **SEC-04:** safe local locale redirect restriction is implemented on the hardening line; retain regression coverage during merge.
- **SEC-02:** upload extension/content hardening and upload-root execution guard are implemented in source; authenticated upload/QAS evidence remains part of consolidated acceptance.
- **Production:** unchanged. Do not promote until the rehearsal branch is merged through green CI, authenticated Admin/POS/Workforce/Customer/Checkout QAS checks are accepted, and remaining P0 operational/payment gates are closed.
- **Remaining P0 release gates:** historical credential rotation evidence (OPS-01), Paymob E2E (PAY-01), and database restore rehearsal (OPS-02). OPS-03 automatic scheduler/queue runtime proof is now complete on QAS; Production still needs the same operational setup before promotion.
- Continue completion before expansion, preserving the Android/iPhone readiness constraint and the rule that money/stock/permissions remain server-authoritative.

### Historical checkpoints below

Older source/QAS/CI/“next” statements below describe their own dates. They do not override the checkpoint above. Use the new audit to distinguish implemented features from pending acceptance and genuinely unimplemented scope.

## Dynamic E-commerce System (Tag Marketplace)

> Living status: start with [the documentation guide](docs/README.md) for the current implementation/CI/QAS/Production ledger and the dated audit links. Historical checkpoints below are retained as evidence; their “next step” statements describe the date they were written.

## Current state

## Current completion-pass ledger — 2026-09-25

- **Working branch HEAD before this reconciliation:** `18b37ec` on `v42-clean-baseline`.
- **Latest integrated green application checkpoint:** Hardening CI #1374 passed at `3645bdd` with **369 tests / 2499 assertions**, clean MySQL migration, Laravel routes, Blade compilation and frontend production build. The later `18b37ec` change is documentation-only.
- **Growth Workspace V2.4:** source/CI complete for the agreed completion-pass scope; authenticated QAS EN/AR/RTL/responsive and measured response/query review remain release gates, not another source redesign.
- **Helpdesk V2.1:** core support case lifecycle, SLA/reply templates and permission-aware customer/order/payment/delivery/return context are source/CI complete. Attachments, omnichannel ingestion, business-hours SLA calendars and support analytics remain backlog expansion items.
- **Customer Account Statement V1:** source/CI complete for canonical movement reporting, filtering, drill-through, print and CSV without inventing a financial balance.
- **Connected Identity Foundation:** collision-safe provider-neutral account-linking foundation is source/CI complete. Real Google/Facebook OAuth UI remains intentionally blocked until `laravel/socialite` is added through a legitimate Composer dependency/lock update.
- **Roles & Permissions V2 and Admin V2 workspaces:** source redesign work is complete for this pass; remaining work is consolidated authenticated QAS acceptance and defect closure.
- **Online Order Receipt V1:** source implementation and regression coverage are included in the later integrated green branch state; remaining work is consolidated EN/AR print/QAS acceptance and jurisdiction-specific tax/fiscal policy, not receipt reimplementation.
- **Storefront Cart live quantity update (2026-09-25):** quantity changes now update accepted quantity, line total and canonical cart totals without a full-page reload, while preserving server-side ownership/stock rules and a no-JS form fallback. The cart now renders coupon and promotion discounts from separate summary buckets. Arabic live-error copy and focused regression coverage were added. CI/QAS acceptance pending; Production unchanged. See `docs/STOREFRONT_CART_LIVE_UPDATE_2026-09-25.md`.
- **Storefront Cart Coupon live UX (2026-09-25):** coupon apply/remove now use server-confirmed in-place updates for coupon state and cart totals with normal form fallback; coupon validation strings were moved from hard-coded English into translation-aware service messages with Arabic coverage. Coupon usage remains consumed only by the existing checkout path. Focused regression coverage added; Hardening CI #1404 passed at `c0855b9` with 386 tests / 2624 assertions. QAS acceptance pending; Production unchanged. See `docs/STOREFRONT_CART_COUPON_LIVE_UX_2026-09-25.md`.
- **Storefront Checkout bilingual feedback hardening (2026-09-25):** empty-cart, order-success and online-payment handoff flash messages now use translation-aware copy with Arabic coverage; checkout/payment/shipping semantics are unchanged. Audit also records that EGP is currently embedded in the storefront order/shipping domain, so configurable/multi-currency behavior is deferred until a real currency policy is defined end-to-end rather than relabeling UI only. CI/QAS acceptance pending; Production unchanged. See `docs/STOREFRONT_CHECKOUT_BILINGUAL_FEEDBACK_2026-09-25.md`.
- **Storefront Add to Cart live UX (2026-09-25):** primary Add to Cart actions on product cards and Product Details now use a delegated server-confirmed no-reload flow, update the header cart count, preserve validation/stock rules and normal POST fallback, and intentionally leave Buy Now as checkout navigation. Hardening CI #1402 passed at `72b8528` with 383 tests / 2596 assertions; the Category Quick View consistency follow-up passed Hardening CI #1403 at `63f4d43` with 383 tests / 2598 assertions. QAS acceptance pending; Production unchanged. See `docs/STOREFRONT_ADD_TO_CART_LIVE_UX_2026-09-25.md`.
- **Customer Notifications live actions (2026-09-25):** mark-one and mark-all read actions now update in place with server-authoritative ownership/read state, no-JS PATCH fallback, immediate unread-count feedback, and intended navigation after reading actionable notifications. Mark-all no longer loads the full unread collection into memory. Arabic feedback and focused regression coverage were added. CI/QAS acceptance pending; Production unchanged. See `docs/CUSTOMER_NOTIFICATIONS_LIVE_ACTIONS_2026-09-25.md`.
- **Customer Support live UX (2026-09-25):** the customer Help & Support list now uses the shared no-reload pagination pattern with customer isolation verified by Hardening CI #1400 at `058cd0a` (377 tests / 2555 assertions). The follow-up reply composer now supports server-confirmed in-place replies, status/last-updated refresh, no-JS fallback, ownership/Closed-case rules and Arabic error feedback; branch-head CI for the reply batch remains the next gate. Production unchanged. See `docs/CUSTOMER_SUPPORT_LIVE_UX_2026-09-25.md`.
- **QAS:** code integration has been performed during the 2026-09-25 consolidation/recovery sequence, including the later media-root isolation fix. Authenticated functional acceptance is still deliberately deferred to the consolidated completion-pass review.
- **Production:** unchanged by the 2026-09-25 completion-pass work. Do not infer Production readiness from source/CI or QAS page-load success.
- **Operating rule:** treat older “CI pending”, “next slice”, and old QAS-HEAD notes below as dated historical checkpoints unless repeated in this ledger or a newer dated section.
- **Consolidated QAS checklist:** `docs/COMPLETION_PASS_QAS_CHECKLIST_2026-09-25.md` is the authoritative manual acceptance gate for Admin, Customer, POS, Workforce and Growth across EN/AR, RTL, desktop/mobile, permissions, money and stock workflows.


- **Growth Workspace V2.4 (2026-09-25):** Growth is now split into focused Overview / Content / Operations / Insights workspaces with no-reload safe mutations, GET-side recomputation removed, experiment-performance batching, and real server-side pagination for large campaigns/rules/templates/segments/experiments/deliveries/logs. Overview health uses targeted counts instead of loading full datasets. Hardening CI #1372 passed at `0f1317d` with 368 tests / 2487 assertions plus clean MySQL migration, routes, Blade compilation and frontend production build. Authenticated QAS EN/AR/RTL/responsive acceptance remains separate; Production unchanged. See `docs/GROWTH_WORKSPACE_V2_2026-09-25.md`.
- **Dynamic product-direction addendum (2026-09-25):** multi-vertical configurable-platform vision, global no-reload/readability principles, reusable in-product Help, customer UX modernization, legacy-data Migration Center, scalability measurement rules and target-business examples are now explicit project requirements. See `docs/PRODUCT_DIRECTION_ADDENDUM_2026-09-25.md`.
- **Online Order Receipt V1 (2026-09-25):** source now provides a shared A4/browser-print order receipt for authenticated customers and `orders.view` staff, using persisted order/item/payment/refund/delivery values and the order's real currency. The document is explicitly non-tax/non-fiscal until merchant/jurisdiction tax policy exists. Customer/Admin order detail currency hard-coding was also removed. See `docs/ONLINE_ORDER_RECEIPT_V1_2026-09-25.md`. CI/QAS acceptance pending; Production unchanged.

- **Permanent mobile-readiness rule (2026-09-25):** Dynamic is planned to gain Android and iPhone apps after the web platform matures. Existing modules should keep business rules outside Blade/browser-only code, preserve stable server-authoritative contracts/idempotency, and remain suitable for a future authenticated API, push notifications, deep links and mobile OAuth. Do not start the app until the current completion pass is closed; see `docs/PRODUCT_DIRECTION_ADDENDUM_2026-09-25.md`.
- **Expanded product direction (2026-09-24):** UI/UX/design-system modernization, POS/cashier, barcode scanning, invoice/receipt, employee attendance/shifts/leave/payroll, and expanded delivery operations are now tracked in `docs/PRODUCT_ROADMAP_2026-09-24.md`. These are phased roadmap items; they are not yet deployed features.
- **Official application baseline:** V42
- **Baseline description:** Cost Calculator refactor + Arabic/English translation updates
- **Current working branch:** `v42-clean-baseline`
- **Current phase:** Incremental commercial-readiness fixes on the V42 working line, with CI → QAS → review → Production promotion per exact commit
- **GitHub `main`:** still on the older baseline and has not yet been promoted to the validated V42 branch
- **Production:** V42 routine deployment flow is validated; exact application commit `95e9f50` was deployed successfully with HTTP 200
- **Production domain:** `tag-marketplace.com`
- **QAS deployment checkpoint (2026-09-24):** The operator reported uploading the clean working-line head targeted at `a1e8c57` after confirming a clean server checkout, staging environment and rehearsal database, creating a pre-deploy database snapshot, and checking the remote branch SHA. The public QAS login returned HTTP 200 with expected Arabic content afterward. Server deployed HEAD and authenticated customer/account behavior have not been independently verified; the account/address-book English/Arabic desktop/mobile review remains open. The backup is held outside the repository at `deploy_backups/qas_before_account_a1e8c57_20260924.sql` (157,110 bytes; SHA-256 `e1a0f552f1c84eaae56aa0a714bb798d8c559a1dd96802339086e43598b5de86`).
- **QAS Purchases V2 verified code revision (2026-09-24):** After the upload, the operator provided server-side `git rev-parse HEAD` output: `0a08253d61c26f7be841de93c9e5b7ad2d7efdfe`. Public `/login` responded HTTP 200. Authenticated purchase receipt, inventory and bilingual UI checks are still outstanding; this is not a QAS feature acceptance or Production promotion. Later repository commits that update documentation alone do not change the application revision on QAS.
- **Review timing decision (2026-09-24):** The owner asked to defer manual QAS tests and run them together in a later review phase while development continues. Automated CI remains part of each code batch. No unreviewed QAS feature is considered Production-ready.
- **Admin Customers live-list checkpoint (2026-09-25):** source revision `51a3418` migrates customer name/email search, role/activity/value filters, per-page changes, quick customer queues and pagination to the shared progressive live-list pattern. The same `customers.manage` authorization boundary remains server-side; live fragment requests skip full-page KPI/revenue work, and a focused feature test covers permissions, filtering and escaping. CI verification for this new head is still pending; QAS and Production are unchanged.
- **Procurement & Inventory live-list checkpoint (2026-09-25):** application revision `7df29ec` extends the reusable no-reload pattern to Suppliers, Purchases and Inventory Movement Explorer. Filters/search/pagination and safe queue/sort navigation are live; supplier deletion, purchase receiving and inventory mutations remain server-authoritative. Live fragment requests skip unrelated overview/KPI queries. Three focused feature-test files cover permissions, filtering, pagination and escaping. CI verification for this head is still pending; QAS remains at `0a08253` and Production is unchanged.
- **Finance & Promotions live-list checkpoint (2026-09-25):** application revision `b79177a` extends the shared live-list pattern to Payments, Coupons and Promotion Rules. Payment reads remain under `payments.view`; payment mutations are unchanged under `payments.manage`. Coupon Type sorting is corrected, promotion sorting is now exposed in the UI, and related destructive/pricing mutations remain backend-confirmed. Three focused feature-test files were added. CI verification remains pending; QAS remains `0a08253` and Production is unchanged.
- **Live / no-reload phase closed in source (2026-09-25):** application revision `eedd109` completes the broad read-side migration across Deliveries, Categories, Imports, storefront Catalog Search/Category browsing, My Orders pagination and Customer Notifications pagination. Product Admin remains Livewire; mutations that change money, stock, delivery, access, cancellation or destructive business state remain explicit backend requests. See `docs/LIVE_NO_RELOAD_CLOSURE_2026-09-25.md`. CI verification remains pending; QAS stays at `0a08253`, and Production is unchanged.
- **Workforce Foundation V1 (2026-09-25):** application revision `b0fc6d20` adds employee profiles, attendance sessions, scoped workforce permissions, manager Employee Directory / Attendance Review, personal Time Clock, transaction-safe attendance guards, activity auditing and POS cash-shift identity integration. Attendance and POS cash shifts remain separate concepts; checkout is not blocked by attendance. CI verification is pending; QAS remains `0a08253` and Production is unchanged. See `docs/WORKFORCE_FOUNDATION_2026-09-25.md`.
- **Workforce Shift Scheduling V1 (2026-09-25):** application revision `ff423286` adds Draft/Published/Cancelled employee work shifts, transaction-safe overlap protection, live manager schedule, employee My Schedule and Schedule-vs-Actual attendance comparison. Cancelled shifts are retained historically; published-only visibility is enforced for employees. CI pending; QAS stays `0a08253`; Production unchanged. See `docs/WORKFORCE_SHIFT_SCHEDULING_V1_2026-09-25.md`.


## Completion Pass decision — 2026-09-25

The current product-development mode is now **completion before expansion**.

- Do not start nonessential new modules while existing implemented areas still have correctness, security, performance, bilingual, responsive, testing, QAS or release gaps.
- A feature is considered source-complete when its agreed scope has stable business logic, authorization/data isolation, validation/error states, bounded performance behavior, EN/AR/RTL coverage, responsive/mobile-web behavior, automated regression coverage and clear documentation.
- QAS acceptance is a separate required gate: authenticated desktop/mobile EN/AR workflows must be exercised against realistic records and any findings fixed before Production consideration.
- New ideas are recorded in the backlog and deferred unless they are a blocker, security issue, direct dependency, or implementing them now clearly prevents near-term rework.
- Future Android/iPhone readiness is a permanent architecture constraint, but the native app itself remains deferred until this pass is closed.
- Current sequence: close active source gaps → reconcile stale project status → consolidated QAS acceptance → defect closure → release-readiness review → only then resume roadmap expansion.

See `docs/COMPLETION_PASS_2026-09-25.md`.

## Latest working-line update — 2026-09-23
- An admin daily-work UX batch is CI-verified in source, pending QAS review: the default dashboard now shows four clearly defined 30-day metrics, permission-scoped priorities, workspaces and recent records. Its controller no longer computes the unused deep-dive panels. The sidebar no longer queries order/coupon/supplier counts on every render. Topbar/search and order actions respect route permissions.
- **Branding & Appearance V2 (2026-09-24):** source implementation now adds the `professional_commerce` neutral default direction, visual preset cards, reapply-preset behavior, a focused core palette with Advanced controls, a more representative live preview, unsaved-change state/protection, semantic admin success/warning/danger colors, supported badge-style choices, and Arabic/English strings. During the pass, homepage visibility handling was repaired for Featured categories, Manual featured products and Trust blocks. Automated coverage was added in `tests/Feature/BrandingSettingsExperienceTest.php`. Detailed scope/QAS checks: `docs/BRANDING_APPEARANCE_V2_2026-09-24.md`. Final branch-head CI, authenticated QAS review and Production deployment remain separate gates.
- A shared accessible section navigator splits product editing, branding and content settings into focused sections while retaining one form and both product save controls. Order details now have section links and an even four-card status grid. The section helper selects the first error section and preserves the active tab across Livewire updates; this behavior requires authenticated desktop/mobile Arabic/English QAS review, including variants and uploads.
- Admin code revision `9fe1a96` passed [CI run 35919171926](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/35919171926): PHP syntax, clean MySQL migration, Blade compilation, 48 tests (208 assertions), frontend build. These changes have **not** been visually verified in QAS or deployed to Production. The [documentation ledger](docs/README.md) and [Admin UX QAS checklist](docs/ADMIN_UX_QAS_CHECKLIST.md) track the next gate.
- Batch 0 code now requires an explicit non-owner staff role when a customer receives admin access, assigns/removes that role transactionally, and prevents changing an owner through the customer profile. Customer-list access editing moved to the profile to simplify the table.
- The product page no longer creates synthetic ratings, reviews, sales, viewer and save counts; repeated unverified reassurance blocks were removed. The purchase/variant controls remain, and the initial stock note uses the selected variant stock.
- Growth validation demo seed/clear is now restricted to local, testing and QAS/staging at the HTTP and service layers; its operations controls are hidden in Production. Existing demo records have not been audited or removed.
- Focused promotion/demotion, permission-boundary and Production demo-guard regression tests were added. Code revision `f7ff4e8` passed [Hardening CI run 35916058338](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/35916058338): PHP syntax, clean MySQL migration, Blade compilation, 45 PHPUnit tests and frontend build. **QAS visual verification and Production deployment are still pending**; neither environment is recorded as running this batch.
- **Explicit Admin Role Hardening is source-closed:** the legacy roleless-admin Super Admin fallback has been removed. Existing legacy admins are migrated to explicit roles; `User::isSuperAdmin()` now requires `super_admin`, and `AdminMiddleware` requires an explicit staff role. QAS/Production acceptance remains a separate release gate.
- The source audit and UI review are dated baselines, and their later implementation states are tracked in the [documentation guide](docs/README.md). Update this section and the ledger for every subsequent batch.

## QAS Workforce migration recovery — 2026-09-25
- QAS deploy reached new Workforce migrations and failed on the attendance table's autogenerated composite index name exceeding MySQL's identifier-length limit.
- Source fix `f4dcf32e` assigns explicit short index names; follow-up `8272f14c` restores executable mode for `deploy-qas.sh`.
- Before rerun, inspect the failed `employee_attendance_sessions` migration state and only remove the partial table if it exists and has zero rows.
- The operator subsequently confirmed the QAS upload completed after this recovery procedure. Exact authenticated feature acceptance is still deferred; Production unchanged.

## QAS Workforce 500 diagnosis / Blade namespace repair — 2026-09-25
- QAS showed generic 500 pages on Employees, Schedule, Corrections and Leave after the interrupted Workforce deploy.
- Root causes are now separated: incomplete Attendance/Leave schema from the failed migration plus malformed PHP class references in 12 Workforce Blade files (`AppModels...` / `IlluminateSupport...`).
- The confirmed Blade namespace faults were repaired across Workforce views and a regression guard `WorkforceBladeIntegrityTest` was added.
- Fixes are not yet claimed on QAS; a clean schema recovery + successful deploy is required before feature acceptance.


## Connected Identity Foundation — 2026-09-25
- Source foundation adds a provider-neutral `connected_identities` ledger for Google/Facebook-ready account linking without changing the existing password login flow.
- Linking requires a verified provider email matching the already signed-in Dynamic account; provider identity collisions and multiple identities for the same provider/user are blocked.
- Future provider callbacks are explicitly forbidden from silently merging into an existing Dynamic account based only on matching email; existing-email users must authenticate normally and link from account settings.
- Focused regression coverage: `ConnectedIdentityFoundationTest`. Arabic validation copy is included.
- OAuth redirect/callback UI is intentionally deferred until `laravel/socialite` is added with a real Composer lock update; Production and QAS remain unchanged.
- Hardening CI #1368 passed at `8fb4667`, covering the Connected Identity foundation and its collision / verified-email / no-silent-merge tests.
- See `docs/CONNECTED_IDENTITY_FOUNDATION_2026-09-25.md`.

## New customer-platform roadmap requirements — 2026-09-25
- **Customer Service / Helpdesk:** add a professional customer-service workspace with support tickets/cases linked to customers, orders, payments, deliveries and returns where relevant; assignment/ownership, priority, status lifecycle, SLA/response tracking, internal notes, customer-visible replies, attachments where safe, searchable history, audit trail, reusable reply templates and permission-scoped access. Design it so email/WhatsApp/chat or other channels can later feed the same case timeline instead of creating separate disconnected tools.
- **Social Login / Connected identity:** add secure customer sign-in with Google and Facebook first, behind a provider-adapter design that can later support Apple/Microsoft or other providers. Requirements include safe account linking to existing email/password accounts, verified provider identity handling, duplicate-account protection, unlink/recovery rules, clear consent/error states, EN/AR/RTL UX and no silent account merges.
- **Customer Account Statement / movement ledger:** add an Admin customer statement workspace that explains the customer's commercial movement over time from canonical records: orders, captured/paid payments, refunds, returns and future credit/wallet/account adjustments when those modules exist. Include date/type/reference filters, drill-through to source records, debit/credit semantics where applicable, export/print, running balance only when backed by a real ledger, and full auditability. Do not invent a balance from unrelated totals.
- These are planned product requirements, not currently deployed capabilities. Sequence them with identity, support and financial-ledger dependencies rather than interrupting the active verified-reviews slice.

## Deferred cross-product UX backlog — 2026-09-25
- Roles & Permissions V2 is source-complete: the long legacy surface was split into Overview / Staff assignments / Roles / Permission matrix with EN/AR/RTL coverage and live permission discovery. Remaining work is consolidated authenticated QAS acceptance, not another source redesign. See `docs/ROLES_PERMISSIONS_V2_2026-09-25.md`.
- Global action UX must preserve context: avoid unnecessary full-page reloads and scroll-to-top jumps across Admin and Customer surfaces. POS add-product / quantity increment is a confirmed example. Migrate suitable safe inline mutations to reusable server-confirmed async interactions while preserving focus/scroll and explicit error/success feedback; sensitive mutations remain backend-authoritative.

## QAS Workforce FK-name recovery — 2026-09-25
- QAS deploy to `d8dce33c` failed at the new attendance-break migration because an autogenerated MySQL foreign-key constraint name exceeded the 64-character identifier limit.
- All new Attendance/Leave foreign keys in the affected pending migrations now use explicit short constraint names; source fix head `5d03a205`.
- The failed deploy's error handler restores QAS from maintenance mode. Before rerun, remove only an empty partial `employee_attendance_breaks` table if it exists. Production unchanged.

## QAS Workforce integration checkpoint — 2026-09-25
- Operator confirmed the latest Workforce build deployed successfully to QAS and the previously failing Workforce pages now open.
- Confirmed page-load recovery includes Employees, Work Schedule, Attendance Corrections and Leave.
- This closes the prior QAS blocker category caused by interrupted migrations, oversized MySQL FK names and corrupted Workforce Blade class references.
- Treat this as integration/page-load success only; full functional acceptance still requires consolidated EN/AR, responsive, permission and workflow validation.
- Production unchanged.

## Online-payment Stock Reservation V1 — 2026-09-25
- Added `order_stock_reservations` ledger with Reserved / Committed / Released / Expired lifecycle and one reservation per Order Item.
- New inventory movement types: `order_reservation` and `reservation_release`.
- Online checkout reserves inventory atomically; successful payment commits without another decrement; failed/expired/cancelled reservations release inventory idempotently.
- Configurable reservation TTL under Payment Settings: 5–1440 minutes, default 30.
- Paymob redirect/retry verifies inventory before opening the gateway and re-reserves released/expired stock only when available.
- Scheduled expiry command runs every five minutes and moves pending online payment to Failed after releasing expired stock.
- Late Paid callback after expiry preserves Paid financial truth; if stock cannot be re-reserved, no negative inventory is created and a `paid_without_fulfillable_reservation` exception is surfaced to Admin and customer UI for review.
- Online cancellation is reservation-aware and avoids double-restock.
- Inventory movement labels now distinguish reservations/releases from committed sales.
- Blade namespace preflight/test coverage expanded project-wide after an existing Inventory view corruption was found.
- Regression coverage: `OnlineStockReservationTest`; updated `CheckoutIdempotencyTest` and `BusinessIntegrityHardeningTest`.
- Application source: `e58e82e9`; CI pending; not yet on QAS; Production unchanged.
- Next critical-commerce slice: Returns / RMA V1.

## Shipping Engine V1 — 2026-09-25
- Added `shipping_methods`, `shipping_zones`, `shipping_zone_cities`, `shipping_rates` and explicit shipping snapshot references on Orders.
- Existing Standard / Express / Store Pickup method codes stay stable for Delivery V2 compatibility. Names, availability, ETA and sort order are configurable.
- Cities resolve to one active zone per country using normalized exact matching; duplicate assignment is rejected.
- One active rate per method/zone can define amount plus optional free-shipping threshold and explicit before/after-discount basis. Pickup is zero without a rate.
- Checkout live quote is server-authoritative, no-reload and stale-request safe. Place Order stays disabled until a valid quote is confirmed.
- CheckoutService re-quotes shipping inside the order transaction and writes immutable method/zone/rate/threshold/ETA snapshot data.
- Cart no longer advertises disconnected EGP 600 shipping progress or shipping = 0; it states that shipping is calculated at checkout.
- Shipping setup is split into three focused settings screens and uses existing `settings.manage`; configuration mutations are audited.
- MySQL FK/index names are explicit/short.
- Regression coverage: `ShippingEngineTest`; checkout idempotency constructor/scope updated.
- Application source: `97dc443d`. CI pending, not yet claimed on QAS, Production unchanged.
- Next: Online-payment stock reservation / expiry / release V1. Tax/VAT remains policy-gated.

## Workforce Payroll Foundation V1 — 2026-09-25
- Added `employee_compensations`, `payroll_periods`, `payroll_runs`, `payroll_entries` and `payroll_adjustments` with explicit short MySQL constraint/index names.
- Added scoped payroll permissions: `workforce.payroll.self`, `workforce.payroll.view`, `workforce.payroll.manage`. Finance Manager gets view/manage/self; Operations Manager/Cashier/Support get self only; Super Admin gets all.
- Compensation supports Salary-per-payroll-period or Hourly basis, base rate, currency, effective dates, overtime eligibility/reference multiplier and notes. Historical runs snapshot values and do not change after compensation edits.
- Payroll periods cannot overlap and must end before generation. Salary partial-period coverage is blocked until an explicit proration policy exists.
- Payroll generation snapshots effective attendance, breaks, approved corrections, paid/unpaid approved leave, compensation and employee identity. Pending attendance corrections/leave plus open attendance/breaks block included employees only.
- V1 deliberately does not auto-monetize paid/unpaid leave or calculate overtime, tax, social insurance or jurisdiction-specific deductions.
- Explicit pay components: Overtime, Allowance, Bonus, Deduction. Deduction rollback protects against negative Net pay.
- Lifecycle: Draft → Approved → Paid. Approval freezes adjustment changes and closes the period; Paid cannot be reached from Draft.
- Run summaries are grouped by currency; My Payslips shows only finalized own payroll entries; printable payslip view included.
- Audit coverage includes compensation, period creation, generation, component add/remove, approval and Paid transition.
- Regression coverage: `WorkforcePayrollTest` plus recursive `WorkforceBladeIntegrityTest`.
- Application source: `b51a93e6`. CI pending with no visible workflow/status. QAS Workforce remains unaccepted pending full recovery/redeploy and consolidated validation; Payroll is not on QAS. Production unchanged.
- Next: **Workforce QAS integration / consolidated validation** → critical commerce gaps → Payroll V2 only after real merchant/jurisdiction policy.

## Workforce Leave Management V1 — 2026-09-25
- Added `employee_leave_types` for configurable English/Arabic paid/unpaid leave policy and default annual entitlement.
- Added `employee_leave_requests` with Pending / Approved / Rejected / Cancelled lifecycle and reviewer audit fields.
- Added append-only `employee_leave_adjustments` for opening balance, carryover and documented signed credits/debits.
- `LeaveBalanceService` calculates Entitlement, Adjustments, Used, Pending, Available and Projected balances by employee/type/year.
- Employee requests use inclusive calendar days, cannot cross calendar years in V1 and reject overlapping Pending/Approved requests.
- Approval requires enough available balance and no unresolved work-shift conflict. Work Shift create/update rejects Approved leave overlap in the opposite direction.
- Leave approval lock order was hardened to Employee → Leave Request → related records to reduce lock inversion with scheduling.
- My Leave, live manager Leave Review, Leave Types and focused Balance Adjustment/history workspaces were added with EN/AR copy.
- Leave request/cancel/review, leave policy changes and balance adjustments are audited.
- Regression coverage: `WorkforceLeaveManagementTest`.
- Application source: `c6df3fc2`. CI pending; not yet claimed on QAS. Production unchanged.
- Next: **Payroll Foundation V1**.

## Workforce Attendance Rules & Corrections V1 — 2026-09-25
- Added `employee_attendance_breaks` and transaction-safe Start/End Break actions. Open breaks block clock-out and all break changes are audited.
- Attendance sessions now preserve Recorded time while exposing Effective time through the latest approved correction; raw clock-in/out history is never silently overwritten.
- Added `employee_attendance_corrections` with Pending / Approved / Rejected lifecycle, previous-effective snapshot, requested times, reason, manager notes, reviewer identity and timestamps.
- Correction requests enforce ownership, closed session, one-pending-request and corrected-time ordering; review is one-time and audited.
- Added `AttendanceRulesService` with centralized 5-minute start/end grace logic and late/early/early-departure/after-shift/absence/not-clocked-in/upcoming states.
- My Time Clock now supports breaks and correction requests. Attendance Review shows Recorded vs Effective, breaks and Net worked. Manager Correction Review is live/no-reload.
- Work Schedule uses the centralized rules output and displays effective attendance exceptions plus Net worked time.
- Regression coverage: `WorkforceAttendanceRulesTest`.
- Application source: `b7fe238d`. CI pending; this slice is not yet claimed on QAS. Production unchanged.
- Next: **Leave Management V1** → Payroll Foundation.

## Workforce Shift Scheduling V1 — 2026-09-25
- Added `employee_work_shifts` and `EmployeeWorkShift` with Draft / Published / Cancelled lifecycle.
- Added transaction-safe `WorkShiftService` with employee-first locking and overlap prevention. Adjacent shifts remain valid.
- Manager Work Schedule supports live search/filter/date range/pagination using the shared fragment helper.
- Staff My Schedule shows only published current/upcoming work shifts.
- Cancelled work shifts remain historical records and are no longer editable.
- Manager schedule compares planned shifts against overlapping attendance sessions and reports actual clock-in/out plus early/late/on-time start state.
- All create/update/cancel actions write to the existing admin activity audit log.
- Existing `workforce.view`, `workforce.manage`, `workforce.clock` permission boundaries are reused.
- Regression coverage: `WorkforceSchedulingTest`.
- Application source: `ff423286`. CI pending; QAS `0a08253`; Production unchanged.
- Next: **Attendance Rules & Corrections V1** → Leave → Payroll.

## Workforce Foundation V1 — 2026-09-25
- Added `employee_profiles` with one-to-one staff-user identity and employment metadata.
- Added `employee_attendance_sessions` plus transaction-safe `AttendanceService` for personal clock-in/out.
- New permissions: `workforce.view`, `workforce.manage`, `workforce.clock`; default roles receive least-privilege access.
- Employee Directory and Attendance Review use live server-rendered fragments with URL/history/no-JS fallback.
- My Time Clock supports personal attendance with optional notes and recent session history.
- Safety guards reject duplicate open sessions, clock-out without an open session, clock-in for non-active employees, and deactivation/leave/termination while a session is open.
- Attendance actions are written to `admin_activity_logs`.
- Cash Shift Review now exposes/searches employee code and department when the cashier has a workforce profile; attendance remains independent from POS drawer shifts.
- Regression coverage is concentrated in `WorkforceFoundationTest`.
- Application source: `b0fc6d20`. CI pending; QAS `0a08253`; Production unchanged.
- Next: **Shift Scheduling V1**, then leave balances/requests, then payroll/deductions.

## Live / no-reload phase closure — 2026-09-25
- Source checkpoint `eedd109` closes the broad migration of safe read-side search/filter/sort/queue/pagination flows.
- Added at closure: Admin Deliveries, Categories and Import pagination; storefront Catalog Search and Category browsing; customer My Orders and Notifications pagination.
- Category live replacement preserves Quick View through delegated events. Import KPI semantics were corrected to global counts.
- Existing live surfaces include POS lookup/shift review, Orders, Customers, Suppliers, Purchases, Inventory, Payments, Coupons and Promotion Rules; Product Admin remains Livewire.
- Explicit server mutations remain intentionally non-optimistic: money/refunds, stock/receiving, delivery updates, order cancellation, read-state writes, destructive actions, permissions/settings/deployment.
- Regression coverage and release boundaries are recorded in `docs/LIVE_NO_RELOAD_CLOSURE_2026-09-25.md`.
- CI remains pending independent verification; QAS is still `0a08253`; Production and `main` are unchanged.
- **Decision:** stop the broad reload sweep here and move development to the next roadmap priority. Apply the standard only when future screens are touched.

## Finance & Promotions live-list checkpoint — 2026-09-25
- Payments: live reference/order/provider search, status/method filters, attention/failed queues and pagination; fragment reads avoid the full finance KPI block. Payment update logic is unchanged and remains server-authoritative.
- Payment list links to Orders and Payment Settings now respect the current admin's actual permissions instead of offering navigation that can lead directly to a 403.
- Coupons: live search/type/status/usage/per-page filters, expired/limit-reached queues, sortable columns and pagination. The visible Type sort is now backed by the controller's sort allow-list.
- Promotion Rules: live search/type/status/schedule/per-page filters, schedule queues, pagination and explicit Name/Type/Discount/Priority sorting.
- Coupon and promotion create/edit/delete behavior is unchanged; destructive actions continue through confirmed backend requests.
- Regression coverage: `AdminPaymentLiveListTest`, `AdminCouponLiveListTest`, `AdminPromotionLiveListTest`.
- Application source revision: `b79177a`. CI is pending verification; no QAS, `main`, or Production promotion is claimed.

## Procurement & Inventory live-list checkpoint — 2026-09-25
- Suppliers: debounced search, status/usage/per-page filters, inactive/unused queues, sorting and pagination now update the server-rendered result fragment while preserving URL/history and GET fallback.
- Purchases: reference/supplier search, status, supplier, per-page, awaiting-receipt queue and pagination are live. The receive-stock action remains a confirmed POST using the existing receiving service and replay protections.
- Inventory: movement search/type/source/per-page/pagination are live; Low Stock and Near Expiry workspaces stay stable and are not recomputed on fragment requests.
- Inventory cards now avoid stale filter-dependent values: the global movement count is explicit, Movement types is stable, and matching/current-page counts live inside the dynamic results area.
- EN/AR copy was added for the new inventory result states. `AdminSupplierLiveListTest`, `AdminPurchaseLiveListTest`, and `AdminInventoryLiveListTest` add focused coverage.
- Application source revision: `7df29ec`. CI is pending verification; no QAS, `main`, or Production promotion is claimed.

## Admin Customers live-list checkpoint — 2026-09-25
- Customer search is debounced and updates the server-rendered result set without a full-page reload.
- Role, order-activity, customer-value and per-page filters update immediately; Buyers / No orders / Repeat buyers shortcuts and pagination use the same live navigation path.
- URL/history remain shareable and Back/Forward-compatible, with the original GET flow retained as the no-JavaScript/error fallback.
- Fragment requests do not recalculate the global customer KPI cards. Full-page linked-customer revenue is computed directly from linked orders instead of hydrating every user aggregate.
- Authorization remains unchanged under `customers.manage`; customer names/emails stay Blade-escaped. Focused regression coverage is included in `AdminCustomerLiveListTest`.
- Current application source revision: `51a3418`. Branch-head CI is pending verification; no QAS or Production promotion is claimed.

## Deliveries V2 hardening checkpoint — 2026-09-24
- Delivery mutations now use a row-locked transactional service with an explicit transition matrix for shipping and store-pickup flows.
- `shipped_at` and `delivered_at` now follow lifecycle rules instead of being rewritten on ordinary metadata saves; out-for-delivery requires prior shipment evidence.
- Customer database notifications and WhatsApp delivery updates are emitted only when the delivery status actually changes, so metadata-only saves and concurrent replays do not duplicate status messaging.
- The order delivery editor disables invalid next states, shows shipment/delivery timestamps, and requires in-app confirmation before a real status change. English/Arabic copy and focused regression coverage were added.
- Detailed scope and QAS checks: [`docs/DELIVERIES_V2_2026-09-24.md`](docs/DELIVERIES_V2_2026-09-24.md).
- Source implementation is complete for this slice; branch-head CI, authenticated Arabic/English QAS review, and Production promotion remain separate gates. Production is unchanged.

## Catalog Admin V2 checkpoint — 2026-09-24
- Catalog administration has expanded beyond Products into Categories, Brands, Attributes, and Attribute Values with operational queues, stronger filters, usage/health metrics, safer destructive actions, and editor workflow improvements.
- Category editing now enforces unique slugs, image type/size limits, translation-field validation, and protects categories linked to products from deletion.
- **Category bilingual hardening (2026-09-24):** canonical/base category fields now read raw stored values instead of locale-translated accessors, preventing an Arabic admin edit from overwriting the canonical record. Translation panes now use correct RTL/LTR direction with field-level errors, and clearing an optional Arabic translation removes the stale translation row. Regression coverage was added; branch-head CI/QAS remain pending. See `docs/CATEGORY_BILINGUAL_HARDENING_2026-09-24.md`.
- Brand management now surfaces empty/linked records and uses guarded deletion with a backend recheck for product dependencies.
- Attribute and Attribute Value management is variant-aware: attributes or values referenced by product variants are protected from deletion, while usage counts and cleanup queues are visible to admins.
- Arabic/English catalog-admin localization is now part of the ongoing definition of done. New strings introduced during the V2 work are being registered in English and translated into Arabic as the related screens are upgraded.
- Automated coverage has started for the upgraded catalog workflows. Final release readiness still requires green branch-head CI plus authenticated QAS review in English and Arabic before Production promotion.

## Analytics & Insights V2 checkpoint — 2026-09-24
- The Analytics overview now uses a shorter decision-first hierarchy: four primary KPIs → decision read → trends → funnel/period comparison → commercial drilldowns.
- Repeated operator/depth/pattern/storytelling layers were removed while preserving the underlying calculations, reporting windows, funnels, comparisons and drilldowns.
- The same consistency pass now covers Growth and Offers: duplicated growth signal/executive layers and offers hero/operator-summary layers were removed, while campaign/rule/product signals and coupon/promotion detail remain available.
- Growth Insights now reuses the shared admin metric-card language, and undefined legacy Growth semantic color variables were replaced with the defined admin theme tokens.
- Daily detail remains available under an expandable More diagnostics section instead of filling the default page.
- Shared Analytics navigation and report surfaces now use configurable admin theme tokens instead of hard-coded orange styling; the duplicate on-screen export summary table is hidden while CSV/print behavior remains available.
- English/Arabic hierarchy copy and a focused `AdminAnalyticsExperienceTest` were added. Detailed scope/QAS checks: `docs/ANALYTICS_INSIGHTS_V2_2026-09-24.md`.
- Source implementation and automated regression verification are complete for this iteration. Hardening CI run `36004327589` passed at `8b477d8`; authenticated English/Arabic desktop/mobile QAS review remains required. Production is unchanged.

## WhatsApp workspace UX checkpoint — 2026-09-24
- The long WhatsApp administration screen now uses focused Overview / Channel & queue / Provider & templates / Test tools / Logs navigation instead of reading as one oversized white panel.
- Five channel/queue switches now use aligned toggle cards and shared admin switch sizing; delivery/message summary metrics use the shared admin stat-card language.
- Provider/template/test/resend/log workflows and server-managed credential handling remain functionally unchanged.
- English/Arabic workspace copy and focused regression coverage were added. See `docs/WHATSAPP_WORKSPACE_UX_2026-09-24.md`.
- Source implementation and automated regression verification are complete for this UI iteration. Hardening CI run `36005416310` passed at `2a237e1`; authenticated English/Arabic desktop/mobile QAS review remains required. Production is unchanged.

## Cost Calculator UX checkpoint — 2026-09-24
- The existing V42 Cost Calculator received a focused UI polish without changing recipe/cost/profit/margin logic.
- Legacy orange workflow styling now follows configurable admin theme tokens; live cost summary cards reuse the shared admin stat-card language.
- Raw Materials / Product Recipe / Profit Calculation shortcuts were added, and raw-material deletion now uses the shared in-app confirmation flow instead of browser `confirm()`.
- English/Arabic copy and focused UI regression coverage were added. See `docs/COST_CALCULATOR_UX_2026-09-24.md`.
- Source implementation and automated regression verification are complete for this polish iteration. Hardening CI run `36005416310` passed at `2a237e1`; authenticated English/Arabic desktop/mobile QAS review remains required. Production is unchanged.

## Storefront Foundation UX checkpoint — 2026-09-24
- Customer-facing defaults are now marketplace-neutral instead of electronics-specific, while exact customized content remains untouched.
- Duplicate homepage shortcut navigation was removed; the hero keeps one concise shortcut row.
- Header search now uses a real `/search` product-results flow with availability/offer/sort filters and pagination instead of submitting an ignored home-page query.
- Known fake contact defaults are removed from code/seeding and safely scrubbed only on exact legacy-value matches.
- Product/category/cart/checkout missing-image fallbacks now use a local storefront SVG instead of `via.placeholder.com`.
- Checkout now advertises only enabled payment methods and uses an aligned billing-address toggle; Product Detail preserves uncropped merchandise imagery and reports the true gallery count.
- English/Arabic copy and focused `StorefrontExperienceTest` coverage were added. See `docs/STOREFRONT_FOUNDATION_UX_2026-09-24.md`.
- Source implementation is complete for this foundation iteration; branch-head CI and authenticated English/Arabic desktop/mobile QAS review remain required. Production is unchanged.

## Storefront safety & content checkpoint — 2026-09-24
- The storefront foundation now also hardens customer-facing support/payment/legal flows: raw Paymob errors are hidden, localized contact-hours fallback is respected, Category Quick View preserves product image ratio, Notifications hides empty bulk actions, and Cart removal uses the shared in-app confirmation.
- Default Privacy / Terms / Refund / Shipping bodies no longer publish assumed legal commitments; blank policies show an explicit unpublished state until reviewed content is configured.
- Store Content & Policies now carries a legal publishing caution and all seven contact/cancellation toggles use the shared aligned switch treatment.
- Regression coverage was expanded across these flows. Shared product cards are now theme-aware, Category result count duplication is fixed, and Contact hides empty business detail panels while linking configured WhatsApp numbers directly. Detailed scope/QAS checks: `docs/STOREFRONT_FOUNDATION_UX_2026-09-24.md`.
- Hardening CI run `36011846373` passed at `473a119e`. Production remains unchanged; authenticated English/Arabic desktop/mobile QAS is still required before promotion.

## Storefront customer UX checkpoint — 2026-09-24
- Customer-facing Product Detail copy was cleaned up: internal stock/settings wording and the technical gallery count were removed, and empty descriptions no longer show placeholder `coming soon` copy.
- Checkout keeps its already-correct aligned billing switch, while customer reassurance/offer labels were simplified to clearer production wording without changing payment/order logic.
- The Home hero now follows configurable storefront brand tokens instead of hard-coded dark-blue/orange campaign colors, and previous/next/CTA arrow direction is correct for both LTR and RTL.
- Customer Order Details and Order Success now hide raw gateway `checkout_error`/provider-status details and use safe retry/support guidance instead.
- Cart recommendation labels were cleaned up so internal-style wording (`Personalized offers`, `Smart offers`, `Return path`) is no longer exposed to customers; recommendation logic is unchanged.
- English/Arabic copy and focused storefront regression coverage were updated. See `docs/STOREFRONT_CUSTOMER_UX_2026-09-24.md`.
- Source implementation and automated regression verification are complete for this iteration. Hardening CI run `36014798313` passed at `d13e6a3`; authenticated English/Arabic desktop/mobile QAS review remains required. Production is unchanged.

## Customer account and address book checkpoint — 2026-09-24
- A customer account overview, editable name/email with current-password protection for email changes, and a separate password-change form are implemented in source.
- Customer-owned saved addresses now have shipping/billing defaults with serialized mutations and fallback on deletion. Checkout can prefill a selected address and the billing default; each placed order retains an independent address snapshot. The billing-same-as-shipping toggle now submits its off state explicitly.
- English/Arabic account and address-book copy, compact navigation, in-app deletion confirmation, and focused ownership/profile/default/checkout regression tests were added. See `docs/CUSTOMER_ACCOUNT_ADDRESS_BOOK_2026-09-24.md`.
- Hardening CI run `36019574401` passed at application commit `05c2c51`: PHP syntax, clean MySQL migration, Blade compile, 115 tests (579 assertions), and frontend build. Authenticated English/Arabic desktop/mobile QAS remains pending. `main` and Production are unchanged.

## POS / Cashier Foundation V1 checkpoint — 2026-09-24
- Back office now has a dedicated `pos.manage` permission and system Cashier role, plus a persistent database-backed POS cart per cashier.
- POS is scan-first: exact product/variant barcodes feed the cashier cart one unit at a time, with active-item checks, stock caps, stale quantity protection, remove/clear actions and no stock mutation before checkout.
- Cash and Card Terminal are dedicated POS payment methods and are not exposed through storefront payment options.
- Final checkout locks and rechecks the cashier cart, cart items, products and variants, recalculates current price/cost, creates a canonical completed POS Order and paid Payment, deducts inventory, captures profit, closes the cart and writes an admin audit entry in one transaction.
- POS orders use `sales_channel=pos`; fake customer email/address data is not generated. Completed-cart replay cannot duplicate the sale/payment/inventory deduction.
- Sale Summary access is cashier-owned unless broader order-view permission exists. Formal receipt/invoice printing is intentionally deferred to the next slice.
- [Hardening CI 36041425089](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36041425089) passed at application head `ef9797d` with **173 tests (969 assertions)** plus frontend production build.
- QAS remains on `0a08253`; Production and `main` are unchanged. See `docs/POS_CASHIER_FOUNDATION_V1_2026-09-24.md`.

## POS Receipt Printing V1 checkpoint — 2026-09-24
- Completed POS sales now expose a dedicated read-only Sales Receipt from the cashier Sale Summary.
- Receipt access reuses the existing cashier ownership / broader order-review boundary; printing cannot bypass sale authorization.
- Browser-print layouts support 58 mm, 80 mm and A4, with unsupported paper input falling back safely to 80 mm.
- V1 reuses the recorded POS order number as the receipt reference. Store name/address/support contact data come from existing Store Settings, and receipt values come from persisted Order / Order Items / Payment records.
- Receipt rendering is presentation-only: repeated viewing/printing does not create or update orders, payments, inventory movements or stock.
- English/Arabic receipt copy and focused safety regression coverage were added.
- [Hardening CI 36042936219](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36042936219) passed at application head `bca25c1` with **174 tests (983 assertions)** plus frontend production build.
- This V1 is intentionally a sales receipt, not a fiscal/tax invoice; no jurisdiction-specific tax identity, legal invoice numbering or fiscal claims were invented.
- QAS remains on `0a08253`; physical-printer and bilingual visual review stay queued for the consolidated phase. Production and `main` are unchanged. See `docs/POS_RECEIPT_PRINTING_V1_2026-09-24.md`.

## POS Customer Attach V1 checkpoint — 2026-09-24
- POS now supports a limited customer-account lookup by name/email, capped at 8 customer-only results and scoped under `pos.manage`; staff/admin accounts are not exposed by the lookup.
- Cashiers can attach/detach a customer account on their own active cart. Attachment persists through Hold / Resume, and full Clear removes it.
- Final checkout locks and rechecks the attached account, then links the canonical POS Order through `user_id` while snapshotting customer name/email. Walk-in sales remain unlinked.
- Customer eligibility changes are fail-safe: if an attached account becomes staff before checkout, Order/Payment/Inventory writes are rejected.
- Linked POS purchases now render correctly in customer My Orders as in-store/store-pickup purchases instead of showing blank shipping/courier content; POS Cash/Card Terminal account-area payment instructions were corrected.
- Sale Summary and printable receipt surface attached customer identity. Attach/detach are audit logged.
- [Hardening CI 36046473889](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36046473889) passed at application head `9129998` with **180 tests (1094 assertions)** plus frontend production build.
- QAS remains on `0a08253`; consolidated authenticated review is deferred. Production and `main` are unchanged. See `docs/POS_CUSTOMER_ATTACH_V1_2026-09-24.md`.

## POS Hold / Resume V1 checkpoint — 2026-09-24
- Cashiers can now pause a non-empty POS cart into a persistent held queue and immediately continue with a fresh active cart.
- Hold preserves cart items, quantities, optional customer name, notes, a hold label and held timestamp without creating an Order/Payment or mutating inventory.
- Resume is owner-only and transaction-protected. A cashier-row lock serializes competing resumes; a non-empty current sale cannot be overwritten, while an empty active cart is safely abandoned before the held cart becomes active.
- Held sales can be discarded into the existing abandoned state without inventory impact; hold/resume/discard actions are audit logged.
- The held queue is integrated into the POS workspace with EN/AR copy. Stored held totals are informational only; checkout still rechecks current product/variant validity, prices and stock.
- [Hardening CI 36044608065](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36044608065) passed at application head `8bf77cc` with **177 tests (1047 assertions)** plus frontend production build.
- QAS remains on `0a08253`; consolidated authenticated review is still deferred. Production and `main` are unchanged. See `docs/POS_HOLD_RESUME_V1_2026-09-24.md`.

## Purchase Barcode Receiving V1 checkpoint — 2026-09-24
- Ordered purchases now support persistent per-line barcode verification. Each accepted scan counts one physical unit without changing inventory.
- Exact simple/variant identity uses the shared barcode resolver; parent variant-product barcodes, unknown/out-of-purchase items, and ambiguous identifiers are rejected.
- Duplicate purchase lines require explicit line choice instead of automatic allocation across potentially different cost/expiry rows.
- Undo-one correction and over-scan caps are enforced before receipt.
- Barcode-verified final receipt requires every locked line's verified quantity to equal its ordered quantity before the existing all-or-nothing, replay-safe purchase receipt writes stock.
- Existing manual receive remains available as a protected operational fallback.
- [Hardening CI 36038635115](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36038635115) passed at application head `0a2ceb9` with 163 tests (889 assertions) and frontend production build.
- QAS remains on `0a08253`; Production and `main` are unchanged. See `docs/PURCHASE_BARCODE_RECEIVING_V1_2026-09-24.md`.

## Purchases V2 receipt hardening checkpoint — 2026-09-24
- The next working-line batch serializes receipt under a purchase row lock and transaction, permits only ordered nonempty purchases, validates every product/variant line before stock changes, and treats repeated receipt as an informational replay.
- Admin purchase creation validates product–variant ownership under lock; awaiting count and receive buttons only reflect ordered purchases. The form now requires variants where appropriate and escapes dynamic content. EN/AR confirmations, errors and regression coverage are included. See [`docs/PURCHASES_V2_HARDENING_2026-09-24.md`](docs/PURCHASES_V2_HARDENING_2026-09-24.md).
- [Hardening CI run 36023870549](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36023870549) passed at code commit `e723b0c` (122 tests, 628 assertions), including clean MySQL migration, Blade compilation and frontend build. Final application head `0a08253` passed CI run `36024229399` and matches the user-provided QAS server HEAD. Authenticated QAS review remains open. Production and `main` are unchanged.

## Inventory counted-stock adjustment checkpoint — 2026-09-24
- A dedicated admin workflow now takes an exact product/variant counted quantity and reason. The service locks the target, rejects mismatched variants and stale form counts, and records one signed inventory movement plus admin activity for a real change. A no-op creates no movement. See [`docs/INVENTORY_ADJUSTMENT_2026-09-24.md`](docs/INVENTORY_ADJUSTMENT_2026-09-24.md).
- English/Arabic copy and focused regression tests are included. [Hardening CI run 36028959639](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36028959639) passed at code commit `50cb707` (128 tests, 675 assertions). This new source batch is not on QAS `0a08253`. Manual QAS review is intentionally queued for the later consolidated pass. Production and `main` are unchanged.

## Catalog stock audit checkpoint — 2026-09-24
- The product editor now saves catalog data, variant rows and stock audit entries in one transaction after checking loaded product/variant quantities under lock. Opening stock and real editor changes write signed movements and admin activity; no-op saves do not. Stale editors are stopped, stocked variants cannot be silently deleted, and stocked simple products cannot be converted to variants until counted to zero.
- Catalog quick quantity edits use the counted-stock service with stale-count protection and a distinct source. Product duplication starts at zero independent stock. Inventory history labels the three admin sources. English/Arabic UI and focused regression coverage are included; see [`docs/CATALOG_STOCK_AUDIT_2026-09-24.md`](docs/CATALOG_STOCK_AUDIT_2026-09-24.md).
- The catalog stock batch is CI-verified: [Hardening CI 36031782934](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36031782934) passed at `6889248` with 135 tests (736 assertions) and the frontend production build. The operator-confirmed QAS application HEAD remains `0a08253`; manual review is deferred to the consolidated phase. Production and `main` are unchanged.

## Barcode Label Printing V1 checkpoint — 2026-09-24
- Inventory scanner results can now open a real-size barcode-label preview for exact simple products and variants. Variant products require an explicit variant before a stock-level label is printable.
- A dependency-free Code 128B service generates checksum-correct inline SVG barcodes from existing printable-ASCII identifiers; missing/unsupported identifiers remain non-printable instead of being rewritten.
- Label controls support 1–100 copies, 50 × 30 / 60 × 40 / 70 × 40 mm sizes, optional price display and browser print CSS that hides admin chrome.
- Unit/feature coverage validates encoding, checksum, SVG geometry, variant ownership, copy count and safe error states. See `docs/BARCODE_LABEL_PRINTING_V1_2026-09-24.md`.
- No catalog or stock mutation is introduced by label printing. [Hardening CI 36037456794](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36037456794) passed at application head `83d5ee6` with 156 tests (826 assertions) and the frontend production build. QAS remains on `0a08253`; Production and `main` are unchanged.

## Barcode Scan-to-Find V1 checkpoint — 2026-09-24
- Inventory now has a dedicated scanner workspace that accepts HID keyboard-mode barcode input and uses the shared exact barcode resolver rather than fuzzy search.
- Exact simple-product and variant matches link into the existing counted-stock adjustment workflow; scanner lookup itself does not mutate inventory.
- Parent product barcodes on variant products require explicit variant selection, while unknown and legacy ambiguous barcodes cannot reach stock actions.
- Inventory/Adjust Stock navigation, English/Arabic copy and focused regression coverage are included. See `docs/BARCODE_SCAN_TO_FIND_V1_2026-09-24.md`.
- Camera scanning, barcode label printing and POS cart behavior remain future slices. [Hardening CI 36036425394](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36036425394) passed at application head `fea30ea` with 147 tests (794 assertions) and the frontend production build. QAS remains on `0a08253`; Production and `main` are unchanged.

## Barcode / SKU Foundation V1 checkpoint — 2026-09-24
- The active product editor now applies SKU uniqueness across products and variants, matching the existing cross-catalog barcode safety rule. Duplicate identifiers inside the same pending product/variant payload are rejected before save.
- The shared identifier service now resolves exact SKU values as well as barcodes and refuses ambiguous legacy matches instead of guessing. Catalog search can find a parent product by variant SKU or barcode.
- Product duplication clears SKU and barcode while preserving the existing zero-stock copy rule so a copied record cannot inherit a sellable retail identity.
- English/Arabic guidance and focused regression coverage are included. See `docs/BARCODE_SKU_FOUNDATION_V1_2026-09-24.md`.
- No risky database-wide product identifier uniqueness migration was added; legacy collisions remain detectable and must be audited before stronger schema constraints. [Hardening CI 36035395851](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36035395851) passed at `05eb13c` with 141 tests (762 assertions) and the frontend production build. QAS remains on `0a08253`; Production and `main` are unchanged.

## Product Admin commercial UX checkpoint — 2026-09-24
- Product catalog management now has combined search/status/category/brand/content-readiness/inventory/featured filters, catalog-health counters, actionable low-stock and out-of-stock views, inline simple-product pricing/quantity controls, and clearer stock/content/featured state badges.
- Bulk operations now cover storefront visibility and featured merchandising. Activation intentionally keeps the current non-blocking content-readiness policy; incomplete content is advisory until barcode/variant/retail publication rules are finalized.
- Single-product and bulk destructive deletion now use explicit guarded confirmation state and in-app confirmation modals instead of immediate deletion/browser-only prompts. Managed product images remain part of the deletion flow.
- Regression coverage now exercises product editor retail identifiers, advisory readiness, bulk visibility, featured actions, and guarded bulk deletion. Additional bulk-visibility tests are currently running in CI at working-line head; do not treat this Product Admin checkpoint as QAS-verified until the final branch-head CI and authenticated visual checks pass.
- Product Admin remains source-complete for this iteration but not Production-promoted. Next gate: green branch-head CI, authenticated QAS desktop/mobile + Arabic/English review, then resolve any findings before moving the module to release-ready status.

## V42 baseline status
- Clean V42 Git baseline completed and verified.
- Expected V42 source files matched the source snapshot by Git blob hash after intentional exclusions.
- Dependency/runtime/local-data artifacts are no longer tracked in the V42 branch.
- `.env` is no longer tracked in the V42 branch.
- Local DB, logs, sessions, uploads, generated Laravel cache files, and backup files are excluded from the baseline.

## Completed / strongly implemented
### Commerce core
- storefront, categories, brands, products, variants and attributes
- cart, checkout, orders and coupons
- cancellation/refund foundations
- Arabic/English translation foundation

### Operations
- suppliers and purchases
- inventory movement foundations
- cost/profit foundations
- Cost Calculator module introduced in V42

### Payments
- payment records/settings
- Paymob gateway foundation
- callback/result flows
- payment admin visibility

### Growth / intelligence foundations
- analytics events and daily stats
- growth automation rules
- message templates/logs
- audience segments
- experiments/validation foundations
- attribution/cohort/customer-scoring foundations

### Platform/admin foundations
- roles/permissions foundations
- notifications and settings
- branding/content controls
- deployment and rollback scripts

## Production-hardening priorities
1. **P0 — Credential rotation:** credentials previously committed to Git history must be treated as exposed and rotated before Production.
2. Verify payment callback/HMAC behavior and idempotency.
3. Verify authorization and privilege-escalation paths.
4. Verify concurrency behavior for stock, coupons, refunds, and orders.
5. Verify Cost Calculator formulas and reporting semantics.
6. Add/repair automated CI coverage for critical flows.
7. Execute deployment, health-check, and rollback validation.
8. Promote V42 to `main` only after verification.

## Planned / not yet closed
- WhatsApp/SMS multi-channel expansion beyond the current WhatsApp foundation
- remaining measured analytics/dashboard polish discovered through QAS, not broad redesign for its own sake
- final cross-product Arabic/English/RTL acceptance and defect closure
- wishlist/comparison/smart-search/customer feature expansion after the completion pass
- subscription/trial/renewal controls
- deeper AI personalization
- SaaS multi-tenancy
- native Android/iPhone application implementation after the web completion pass; current work must remain mobile-app ready

## Release rule
No commercial handoff or Production deployment is considered complete until the production-hardening priorities are closed or explicitly accepted with documented risk.


## V42 hardening checkpoint — 2026-09-20
### Newly closed
- duplicate checkout protection using transactional cart locking
- atomic inventory decrement / oversell protection
- atomic coupon usage-limit enforcement
- order cancellation idempotency and row-level serialization
- refund race / over-refund protection
- payment/refund-ledger consistency
- permissions self-escalation path
- deploy-center safe default and mandatory verified health check
- clean MySQL migration compatibility for growth learning index
- GitHub Actions hardening CI established

### CI status
A production-like GitHub Actions build on PHP 8.2 + MySQL 8 is green for the V42 hardening branch. It validates Composer, PHP syntax, a clean migration, Laravel boot/routes, config/views, the existing PHPUnit suite, and the frontend production build.

### Still required before Production
- rotate credentials that were historically committed
- execute a Paymob sandbox/test end-to-end transaction and negative-path callback checks
- rehearse deploy/rollback against the target server or staging-like environment
- validate the explicit database recovery procedure using the pre-migration SQL snapshot
- run final smoke checks, then promote V42 to `main`

### Additional V42 hardening — 2026-09-20
- custom role deletion now refuses assigned roles, preventing foreign-key cascade from leaving admins in implicit legacy Super Admin state
- permission-role deletion now has targeted automated regression coverage
- remaining tracked Livewire temporary files and product runtime uploads were removed from Git and their runtime storage paths are ignored

### Financial integrity follow-up — 2026-09-20
- Paymob/gateway status transitions are now row-locked and transactional, closing the simultaneous paid-vs-failed callback race
- order payment-state synchronization is row-locked
- permanent order hard-delete is disabled to retain financial and inventory audit history
- targeted tests now cover terminal paid state, retained cancelled orders, and assigned-role deletion protection


### Final V42 code-hardening checkpoint — 2026-09-20
Additional closures verified by green CI:
- full-refund Payment ledger synchronization and terminal refunded state
- consistent Order → Payment lock ordering for payment/refund concurrency
- checkout transaction rollback regression coverage for late failures
- cancellation inventory-restock audit movements without changing current product cost valuation
- correct Profit Margin semantics in Cost Calculator (profit / selling price)
- deploy backup secret minimization (`.env` excluded from app snapshot; private file creation)
- manual rollback maintenance mode + HTTPS health verification
- Paymob callback raw-payload/full-URL log minimization

The latest production-like GitHub Actions run for code head `b9a46a6` passed the complete pipeline on PHP 8.2 + MySQL 8, including the expanded PHPUnit regression suite and frontend production build.

Historical Git inspection confirms that `.env` existed in the older repository history before the hardening removal commit. Credential rotation therefore remains a mandatory P0 release gate even though V42 no longer tracks the file.


### Recovered legacy deployment/payment notes — 2026-09-20
Recovered from the user's old local notes (non-secret facts only):
- Paymob Merchant ID: `1147230`
- Paymob Test Integration ID previously used: `5596653`
- Paymob legacy IFrame previously used: `1024107`
- Production Laravel app path historically used: `/home/u637857322/domains/tag-marketplace.com/laravel_app`
- Production public webroot historically used: `/home/u637857322/domains/tag-marketplace.com/public_html`
- Historical SSH port used: `65002`
- Historical deploy routine used `deploy.sh` / `rollback.sh` from the Laravel app directory.

Security note:
- The recovered notes also contained plaintext provider, database, SSH, and account credentials.
- No credential values are copied into this repository documentation.
- Treat all historical credentials from those notes as exposed and rotate them before Production promotion.
- The recovered Paymob Integration ID / IFrame ID are identifiers, not secrets, and may be used for compatibility diagnostics.


### Gmail evidence for Paymob account state — 2026-09-20
Connected Gmail history confirms:
- Paymob welcomed the merchant account on 2026-03-31 after dashboard onboarding.
- Multiple Paymob TEST card transactions were executed on 2026-03-31 for EGP 98.00 through the hosted IFRAME flow; all surfaced transaction-status emails were declined.
- Starting 2026-04-01, Paymob repeatedly sent "Document Resubmission Required" onboarding emails for Merchant ID `1147230`.
- The same resubmission notice was still being sent as recently as 2026-09-18.
- Gmail search found no Paymob email confirming successful verification, activation, or Live-mode approval.
- Gmail search also found no sent support thread to `support@paymob.com` or `support@weaccept.co`.

Operational conclusion:
- The merchant account was integrated enough for Test IFRAME transactions, but onboarding/verification appears to have remained incomplete.
- This account state likely contributes to current dashboard limitations and is a separate concern from Laravel integration correctness.
- Continue V42 release hardening independently; do not block non-payment readiness work on Paymob verification.


### Production server discovery — 2026-09-20
- SSH login to Hostinger succeeded.
- The historical application path `/home/u637857322/domains/tag-marketplace.com/laravel_app` exists.
- Running `git status --short --branch` inside that directory returned: `fatal: not a git repository`.
- Therefore the current production Laravel directory is not a Git worktree. Do not run fetch/pull/reset/checkout there until the actual deployment layout is inspected and a safe migration/rehearsal plan is chosen.


### Production filesystem inspection — 2026-09-20
At `/home/u637857322/domains/tag-marketplace.com/laravel_app`:
- Laravel application files are present, including `artisan`, `composer.json`, `vendor/`, `storage/`, `.env`, `deploy.sh`, and `rollback.sh`.
- No `.git/` directory is present; this is a deployed file snapshot, not a Git checkout.
- Most application files are dated around 2026-04-17, while `.env` is server-local.
- Do not convert this live production directory into a Git worktree in place before a controlled rehearsal/backup plan.
- Preferred next step: inspect server runtime/tooling and free space, then prepare a separate V42 rehearsal directory so production remains untouched.


### Production runtime check — 2026-09-20
- Hostinger CLI PHP version: `PHP 8.3.33` (NTS) with Zend OPcache.
- This satisfies the application's Composer requirement (`php ^8.1`) at the runtime version level.


### Production Composer check — 2026-09-20
- Hostinger Composer version: `2.9.8`.
- Composer is running under PHP `8.3.33` from `/opt/alt/php83/usr/bin/php`.


### Production PHP extension check — 2026-09-20
Required runtime extensions were confirmed present on Hostinger CLI PHP 8.3.33:
- bcmath
- curl
- dom
- intl
- mbstring
- pdo_mysql
- xml / SimpleXML / xmlreader / xmlwriter
- zip

This clears the PHP-extension portion of the server preflight.


### Production Laravel runtime check — 2026-09-20
Hostinger production runtime currently reports:
- Application: Tag Marketplace
- Laravel: 10.48.29
- PHP: 8.3.33
- Composer: 2.9.8
- Environment: production
- Maintenance mode: OFF
- APP_DEBUG/runtime debug mode: ENABLED

Security/release note:
- Debug mode being enabled in production is a release blocker and should be changed to disabled before the next production deployment.
- Do not change it blindly mid-audit; verify the current server .env values first, then update in a controlled step and clear/rebuild config cache.


### Production debug configuration fix — 2026-09-20
- Confirmed production `.env` had `APP_DEBUG=true`.
- Created a server-side backup: `.env.backup_before_debug_fix`.
- Updated production `.env` to `APP_DEBUG=false`.
- Next step is to rebuild Laravel config cache and verify runtime reports Debug Mode disabled.


### Production debug verification — 2026-09-20
- Rebuilt Laravel config cache after changing production `APP_DEBUG=false`.
- Verified with `php artisan about --only=environment` that runtime Debug Mode is now OFF.
- Production remains out of maintenance mode.


### Production database connectivity check — 2026-09-20
- `php artisan migrate:status` completed successfully on production, confirming Laravel can connect to the configured database.
- Every migration file currently present in the deployed production snapshot is marked Ran.
- The V42 hardening branch contains three newer migration files not present in this production snapshot yet:
  - `2026_06_24_000000_create_cost_calculator_tables.php`
  - `2026_09_20_000000_normalize_growth_offer_learning_index.php`
  - `2026_09_20_235900_scrub_plaintext_provider_secrets.php`
- These must only be applied during the controlled V42 deployment/rehearsal after a database snapshot; do not run them on the current production snapshot now.


### Production env permission hardening — 2026-09-20
- Confirmed production `.env` and the temporary debug-fix backup were mode `644`.
- Changed both to mode `600`.
- Verified owner remains `u637857322`.
- This removes group/other read access from files containing production secrets.


### Production public webroot inspection — 2026-09-20
- `/home/u637857322/domains/tag-marketplace.com/public_html` exists and contains the deployed public assets.
- Visible entries include `index.php`, `.htaccess`, `build/`, `assets/`, `admin/`, `storage/`, and `uploads/`.
- The current deployment uses a split layout: Laravel application code under `laravel_app`, with web-facing public assets under `public_html`.
- Next check: inspect `public_html/index.php` to confirm exactly which Laravel application path it boots.


### Production bootstrap linkage confirmed — 2026-09-20
- `public_html/index.php` requires `../laravel_app/vendor/autoload.php`.
- It boots `../laravel_app/bootstrap/app.php`.
- Therefore the live webroot is explicitly wired to the sibling `laravel_app` directory.
- Any rehearsal must use a separate directory and must not repoint `public_html/index.php` until the release gate is approved.


### Production health check after hardening — 2026-09-20
- After setting `APP_DEBUG=false`, rebuilding config cache, and tightening `.env` permissions, the live site returned `HTTP 200` from `https://tag-marketplace.com`.
- Current production remains healthy after the server-side safety fixes.
- Next phase: prepare a separate V42 rehearsal directory; do not repoint `public_html` or run V42 migrations yet.


### Production Node.js check — 2026-09-20
- `node` is not installed/available in the Hostinger SSH shell.
- This is not a production deploy blocker for the current V42 flow because frontend assets are built in CI and `public/build` is committed/deployed with the application.
- The hardened `deploy.sh` does not require Node/npm on production.
- Do not install Node on the live server solely for deployment unless the deployment strategy changes.


## Post-deployment cleanup — 2026-09-23
- Routine QAS -> Production promotion was already validated end-to-end with application commit `95e9f50`.
- Two homepage labels used only as visible deployment markers were still present after validation: `V42 Special Offers` and `V42 Popular Products`.
- Cleanup commit `41a2f99` restores the intended customer-facing labels: `Today offers` and `Popular now`.
- Cleanup commit is pushed to `v42-clean-baseline` and is **not yet recorded as QAS/Production deployed**.
- Next operational step: deploy `41a2f99` to QAS, browser-verify, then Production dry-run + exact-commit execution if approved.
- After the cleanup is verified in Production, promote the validated V42 history to `main` so source control matches the production release line.


## Full project audit — 2026-09-23
- A repository-wide architecture, commercial-readiness, security, UX, bilingual, performance, testing, and operations audit is recorded in `docs/FULL_PROJECT_AUDIT_2026-09-23.md`.
- Immediate priority sequence: explicit owner/Super Admin authorization; remove fabricated storefront social proof; close credential-rotation evidence; real storefront search; shipping/tax; unpaid-online-order stock release; Paymob E2E; returns/reviews/addresses; then architecture/framework modernization.
- Latest audited `v42-clean-baseline` CI is green.

## UI/UX and commercial-readiness addendum — 2026-09-23
- Detailed screen and journey review: `docs/UI_UX_AND_COMMERCIAL_READINESS_REVIEW_2026-09-23.md`; baseline inspected at `c1f2146` on `v42-clean-baseline`.
- Live Production storefront inspection found `Moble`/`Toolsssss`, an unrelated product description, default support email/phone, mixed Arabic/English text, fabricated review and activity counts, repeated single-product merchandising, and the still-deployed V42 marker labels. A no-match header search returned the ordinary homepage.
- Additional code finding: the EGP 600 free-shipping progress message is disconnected from the current zero-valued shipping calculation; “best sellers” may use non-paid order items and falls back to newest products; authenticated Growth Operations exposes demo-data seed/clear without an environment guard.
- Admin UX implementation order: section the Livewire product form while preserving its state/save behavior; focus order-detail actions; separate branding workspaces; shorten the dashboard's default operator view. Growth already provides an example of focused subpages. Admin visual/mobile behavior still needs authenticated QAS review.
- Before real commercial traffic, close public-content/trust and authorization gates; then implement search, honest shipping/tax totals and unpaid-order stock lifecycle. Measure search, checkout, payment, fulfillment, support and Web Vitals against non-demo baselines rather than assuming a design change guarantees sales.
- This addendum is documentation only. No application code, QAS, Production, database, payment configuration, or public content was changed by the review. The cleanup commit `41a2f99` remains not recorded as deployed; `main` remains on the older baseline until separately reconciled.


## Admin Commerce Operations V2 — 2026-09-24
The current `v42-clean-baseline` branch now includes a broad operational-admin pass across the commercial back office. This work is branch-level only unless a later deployment checkpoint explicitly says otherwise.

- **Catalog / Products:** operational filters, readiness and inventory queues, catalog health KPIs, guarded delete flows, inline simple-product editing, featured controls, saved views, and advisory content readiness. Product activation intentionally remains non-blocking while retail/barcode/variant policy is finalized.
- **Categories / Brands / Attributes:** usage and content-coverage filters, guarded destructive actions, improved editor workspaces, and attribute-value operational visibility. Attribute-value scoped editing and in-use rename integrity remain follow-up items.
- **Orders / Inventory / Purchases / Suppliers:** action queues, financial and inventory context, improved procurement/supplier workspaces, bilingual UI coverage, and safer operational presentation. Purchase receive idempotency/transaction semantics and deeper order transition/refund tests remain release-hardening work.
- **Customers:** retention workspace with buyer/no-order/repeat/high-value views, customer revenue context, net spend and average-order detail metrics, and improved account/access presentation.
- **Coupons / Promotions:** promotion operations queues and builder UX, percentage validation, schedule visibility, real PromotionEngine regression coverage, required category targeting for category-percentage rules, and normalization that clears stale fields when promotion type changes.
- **Deliveries / Payments:** action/exception queues and reconciliation-oriented detail UI. Delivery transition rules and payment transition/idempotency hardening remain explicit follow-up items.
- **Localization:** English and Arabic strings were expanded across the touched admin workspaces; touched legacy screens should continue to be checked for untranslated strings during each subsequent batch.
- **Localization / consistency:** English and Arabic coverage was expanded across touched workspaces. Attribute Values now follows the same operational Admin V2 language for headers, metrics, protected actions, search/empty states, loading feedback, and destructive confirmations.
- **Verified CI:** Product/Promotion regression suite was clean at run `35932953241`. Attribute Value integrity fixes and their final UI/i18n batch are verified green at run `35934209260` on commit `1672bc9a`.

## Attribute Values integrity + UX closure — 2026-09-24
- Scoped edit/save prevents a value ID from another attribute from being edited or reassigned through the current attribute workspace.
- Variant usage remains keyed by attribute + textual value; therefore an in-use value cannot be renamed because that would silently desynchronize existing variant records.
- In-use values cannot be deleted. Unused values remain editable/deletable and same-attribute duplicates remain rejected.
- Total / in-use / unused KPIs are calculated from the complete attribute value set rather than the current search result.
- Added `AdminAttributeValueIntegrityTest` coverage for cross-attribute access, protected rename/delete, normal unused rename/delete, and duplicate rejection.
- UI now communicates the lock directly, disables invalid edit/delete actions, distinguishes search-no-results from a genuinely empty attribute, and shows save progress.
- Missing English/Arabic copy for the workspace and protection states was completed.
- Final Attribute Values batch CI: **green**, run `35934209260`, head `1672bc9a`.

### Next hardening sequence
1. Harden delivery transition/status/timestamp/notification rules.
2. Verify purchase receiving transaction/idempotency and inventory movement behavior.
3. Continue Settings/branding/colors UX overhaul.
4. Build employee operations, POS/cashier, barcode workflows, and detailed invoice printing as separate coherent product batches.

> Standing Definition of Done for each batch: business safety + UI/UX + Admin V2 consistency + EN/AR localization + regression tests + documentation + verified CI.


## Payments V2 hardening closure — 2026-09-24
- Explicit safe manual transition allow-list; refunded is terminal and paid cannot be manually downgraded.
- Gateway callbacks are row-locked and replay-safe; terminal paid/refunded states reject stale downgrades.
- Regression coverage includes invalid manual regression, callback replay idempotency, and late-failure protection after paid confirmation.
- Payment Details locks terminal financial states, exposes only safe next states, points returned-money handling to the order refund workflow, and surfaces HMAC plus gateway reconciliation evidence.
- English/Arabic safety and reconciliation copy completed for the touched payment workflow.
- Final Payments V2 CI: **green**, run `35935259115`, head `48fc7c0d`.


## Admin UI/UX consistency backlog — 2026-09-24
These are cross-admin requirements, not isolated screen fixes, and should be applied progressively to every touched admin workspace.

- **Theme system:** redesign the current admin themes/colors; the existing palette is not the desired quality bar. Build a more polished, cohesive theme/token system rather than page-specific color patches.
- **Page structure:** long or visually flat screens must be divided into clear sections/cards/workspaces. The Brand create/edit screen is a concrete example of a form that currently feels insufficiently structured.
- **KPI/header cards:** redesign the recurring header metric cards (for example Open/Closed/count cards) into a stronger reusable component and migrate the improved pattern across admin pages instead of fixing individual screens.
- **Switch alignment:** audit toggle/switch controls globally. Current switches can sit outside or misalign with their label/form row, especially in RTL; fix the shared layout/component so the correction propagates consistently.
- **Analytics & Insights:** treat this as a major redesign target. The current long page lacks hierarchy and does not consistently follow the Admin V2 visual language; improve information architecture, sectioning, metric presentation, spacing, responsive behavior, and shared components.
- **Categories:** explicitly audit Arabic/English parity, mixed-language copy, RTL/LTR layout, labels, validation, empty/loading states, and terminology.
- **Consistency rule:** every subsequent admin batch must reuse the same page shell, section/card language, KPI components, filters, actions, spacing, typography, states, confirmations, and bilingual/RTL behavior. Avoid one-off UI patterns unless the workflow genuinely requires them.
- **Quality rule:** when an old screen is touched, fix obvious UI/UX, localization, RTL, and consistency defects encountered in that screen rather than preserving them as legacy debt.


## Live / no-reload interaction standard — 2026-09-24
- This is a cross-product requirement for both **Admin** and **Customer** interfaces, not a POS-only enhancement.
- Search, autocomplete, filters, sorting, pagination, tab/workspace switching, and safe inline actions should progressively avoid unnecessary full-page reloads and use reusable live/AJAX-style interaction when it preserves context and improves speed.
- Operational search should normally be debounced, contains-style, keyboard-accessible, and expose enough result context for safe selection.
- Every touched Admin/Customer screen must be checked for legacy reload-based controls and suitable interactions should be migrated as part of that screen's UX hardening.
- Live behavior must retain loading, empty, validation and error states, EN/AR + RTL, accessibility, authorization, CSRF, and server-side business rules. Sensitive/destructive/financial/inventory/permission actions remain server-authoritative and require explicit outcome feedback; no optimistic UI may imply success before the backend confirms it.
- POS is the first current implementation example: product/customer lookup is moving from GET + page reload to debounced live autocomplete while barcode scanning remains a dedicated fast path.

### Implementation checkpoint: manager Cash Shift Review
- The POS product/customer lookup now uses live autocomplete and the legacy reload search path has been removed from the current branch.
- Manager Cash Shift Review now uses the reusable server-rendered live-list helper for debounced cashier search, status filtering, and pagination. It retains GET/URL navigation, Back/Forward, a no-JavaScript path, and an explicit error fallback to the full page.
- Both full and fragment reads keep the existing `pos.shifts.review` authorization boundary; a feature test checks access, filtering and escaped notes. The live slice changes no cash, order, payment, stock or shift records.
- The earlier branch CI at `a4fbfe9` had five failing POS tests. The working batch fixes stale role/search/schema expectations, missing-variant validation feedback, and the Sale Summary Blade syntax fault; a separate Address Book Blade syntax fault found during the compiled-view check is also fixed.
- Local verification passed: POS 32 tests / 330 assertions and Customer Account 3 tests / 58 assertions using a separate SQLite test worktree with temporary MySQL-to-SQLite compatibility changes; all 166 compiled Blade views passed PHP syntax lint. `node --check`, EN/AR JSON parsing and `git diff --check` also passed. Integrated [Hardening CI 36059356857](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36059356857) then passed on MySQL 8 at `19a4b8c` with 197 tests / 1248 assertions and frontend build.
- After explicit owner approval, the GitHub connection published the identical source trees as `bb10f96` (shift review) and `19a4b8c` (Orders). The new commit IDs reflect GitHub API metadata; the final tree matches local `f69d5cb` exactly. QAS was last confirmed at `0a08253`; `main` and Production remain unchanged.

### Implementation checkpoint: Admin Orders live list
- The same reusable helper now supports operational queue and column-sort links in addition to debounced search, filters and pagination. Queue selection, results and sorting refresh together while the GET form, shareable URL, Back/Forward and full-page fallback stay in sync.
- The permission-protected `orders.view` action returns the same server-filtered rows as a full page or a results fragment; read-only staff no longer see quick-status controls or unrelated navigation without access. Status changes stay on the existing server-authoritative `orders.manage` route, with a saving state after live replacement.
- The fragment avoids full-page financial summary queries and preserves Blade escaping. Global KPI cards remain unfiltered and refresh on a normal page load. EN/AR loading, success and error copy is reused.
- Local verification: two new feature tests passed (29 assertions) in the isolated SQLite compatibility worktree; compiled Blade templates, PHP/JavaScript syntax and whitespace checks passed. Integrated MySQL [CI 36059356857](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36059356857) passed at `19a4b8c` with 197 tests / 1248 assertions.
- The owner explicitly approved publication after the earlier automatic review block. The published `v42-clean-baseline` source matches the local final tree exactly. QAS remains operator-confirmed at `0a08253`; no `main` or Production change is claimed.


## Returns / RMA V1 — 2026-09-25
- Added customer-owned return requests for eligible paid delivered/completed orders, with explicit item quantities, reason and requested Refund/Exchange resolution.
- Active return quantities reduce each order item's remaining returnable quantity so repeated requests cannot exceed the original purchase.
- Customer workspace: My Returns, request form, return details/status timeline, return history on Order Details, and customer cancellation while still Requested.
- Admin workspace: live/no-reload search/status/pagination under `orders.view`; lifecycle mutations remain under `orders.manage`.
- Lifecycle: Requested → Approved → Received → Completed, with Requested → Rejected and customer Requested → Cancelled side paths.
- Approval does not restore stock. Receiving requires the full approved quantity in V1 and records an explicit restock quantity, allowing damaged/unsellable goods to stay out of saleable inventory.
- Restocked units use `return_restock` inventory movements with RMA metadata.
- Completion reuses the canonical order refund ledger and links refunds through `order_refunds.return_request_id`.
- Financial hardening: RMA refund amount cannot exceed the value of received items whose requested resolution is Refund; the normal remaining order refundable balance is still enforced.
- Exchange hardening: linked exchange order must differ from the original order and belong to the same customer.
- EN/AR copy and RTL-compatible customer/admin views are included.
- Focused regression coverage: `ReturnRequestWorkflowTest` for lifecycle/restock/refund linkage, RMA over-refund prevention, and cross-customer exchange prevention.
- Detailed implementation note: `docs/RETURNS_RMA_V1_2026-09-25.md`.
- Source is on `v42-clean-baseline`; final integrated CI verification is pending at this checkpoint. QAS and Production are unchanged until the normal consolidated review/deployment gate.


## Explicit admin role hardening — 2026-09-25
- Closed the legacy roleless-admin Super Admin fallback.
- Existing `role_as = 1` accounts without a staff role are converted by migration to an explicit `super_admin` assignment before fallback removal.
- The migration self-heals the Super Admin system role on older databases and attaches current permissions when available.
- `User::isSuperAdmin()` now requires explicit `super_admin`; missing role data no longer equals full access.
- `AdminMiddleware` now requires an explicit staff role in addition to the admin flag.
- Roleless admins are labeled `Unassigned admin` and receive no implicit permissions.
- Focused regression coverage: `ExplicitAdminRoleHardeningTest`.
- Detailed note: `docs/EXPLICIT_ADMIN_ROLE_HARDENING_2026-09-25.md`.
- CI/QAS verification remains pending for this new head; Production is unchanged.

## Roles & Permissions V2 — 2026-09-25
- Rebuilt the previously long, mixed-language access-control page into four focused workspaces: Overview, Staff assignments, Roles, and Permission matrix.
- Reused the shared accessible Admin section-tab pattern with keyboard navigation and RTL-aware arrow behavior.
- Added explicit unassigned-admin warning; missing role data is never presented as Super Admin.
- Staff assignment cards now focus on one account, current role, and one server-authoritative role change.
- Custom role creation/editing groups capabilities by access area instead of rendering one giant checkbox wall; existing custom roles stay collapsed until edited.
- Role deletion now uses the shared in-app confirmation flow; system-role and assigned-role backend protections remain unchanged.
- Permission matrix now has client-side no-reload search across permission name, description, group, slug and assigned roles, plus visible-result counting and automatic group filtering.
- Completed EN/AR copy for the new workspace, system roles, built-in permission names/descriptions, and access-area labels.
- Added PermissionsWorkspaceV2Test covering structure/search markup, Arabic copy, unassigned-admin presentation, and absence of legacy fallback wording.
- Fixed duplicate Return controller imports found during the pass before continuing the UI work.
- Detailed note: docs/ROLES_PERMISSIONS_V2_2026-09-25.md.
- CI/QAS verification pending for the current head; Production unchanged.

## Admin UI consistency foundation V2 — 2026-09-25
- Added a real shared admin Stat Card component instead of relying on repeated hand-written KPI markup.
- Standardized the component contract for label/value/icon/help/meta plus semantic success/warning/danger accents.
- Rolled the shared KPI card into Analytics, Permissions, Orders, Deliveries, Customers, Purchases, Payments, Inventory, and Workforce Employees/Schedule/Corrections/Leave.
- Analytics KPI presentation now uses the same shared component rather than its own competing label/value/help structure.
- Added a global admin switch layout contract that neutralizes conflicting spacing utilities and aligns control/label/help consistently.
- Switch layout is RTL-aware and supports reverse mode without physical left/right assumptions.
- Added AdminUiConsistencyV2Test covering the component contract, core rollout, and RTL-safe switch foundation.
- Detailed note: docs/ADMIN_UI_CONSISTENCY_V2_2026-09-25.md.
- CI/QAS verification pending for the current head; Production unchanged.

## Analytics workspace V2 — 2026-09-25
- Reworked Revenue Intelligence from one long anchor-scrolled page into focused shared section tabs: Performance, Decision read, Trends, Funnel & comparison, and Drilldowns.
- Moved More diagnostics under Trends and Session watchlist under Drilldowns without removing any existing data or calculations.
- Reworked Offers drilldown into Summary, Coupon charts, Management view, and Detailed table tabs.
- Converted Offers KPI cards to the shared Admin Stat Card component.
- Reworked Growth Automation into Growth overview, Campaigns & automation, Product signals, and Offers & coupons.
- Preserved all existing analytics calculations, date/range logic, charts, recommendations, funnel metrics, product/coupon data, and server-side authorization.
- Added EN/AR labels for the new workspaces and reused RTL-aware shared section-tab behavior.
- Added AnalyticsWorkspaceV2Test covering the three analytics workspaces, removal of old anchor navigation, shared KPI usage, and Arabic labels.
- Detailed note: docs/ANALYTICS_WORKSPACE_V2_2026-09-25.md.
- CI/QAS verification pending for the current head; Production unchanged.

## Branding workspace V2 — 2026-09-25
- Reduced the White-label / Branding page height without changing settings keys, upload behavior, theme application, or the update endpoint.
- Replaced the three top summary cards with the shared Admin Stat Card component.
- Split Homepage CMS into focused collapsible sections: Visibility & order, Hero content, Merchandising sections, Manual featured products, and Trust & legacy content.
- Isolated legacy promo fields from current homepage merchandising settings instead of mixing them into one flat form.
- Converted all three promo banner editors into collapsible cards with title and active-state summaries.
- Converted all four trust block editors into the same collapsible pattern.
- Kept the shared RTL-safe switch presentation for homepage visibility and active-state controls.
- Added EN/AR labels for the new Branding workspace structure.
- Added BrandingWorkspaceV2Test covering shared KPI adoption, Homepage CMS sections, promo/trust collapse behavior, and Arabic labels.
- Detailed note: docs/BRANDING_WORKSPACE_V2_2026-09-25.md.
- CI/QAS verification pending for the current head; Production unchanged.

## Categories workspace V2 — 2026-09-25
- Aligned Categories index with Admin V2 shared page header and Stat Card components.
- Preserved live/no-reload category search, filtering, sorting, cleanup queues, and pagination.
- Reworked Create/Edit from anchor-scroll sections into focused Basics, Translations, SEO, and Media & visibility tabs.
- Clarified fallback/default content versus localized EN/AR content.
- Arabic translation panes now use explicit RTL direction and language metadata while slug fields remain LTR.
- Removed the external via.placeholder.com category-image dependency and replaced it with a local empty preview state.
- Fixed invalid IlluminateSupportStr::limit usage in category result rendering.
- Added missing Arabic copy for category help text, media/visibility, translation guidance, image state, save guidance, success messages, and linked-product delete protection.
- Added shared logical RTL alignment helpers for table/action layouts.
- Added CategoryWorkspaceV2Test covering shared components, editor tabs, RTL/LTR behavior, local image preview, valid Str namespace, and Arabic labels.
- Detailed note: docs/CATEGORIES_WORKSPACE_V2_2026-09-25.md.
- CI/QAS verification pending for the current head; Production unchanged.

## Catalog workspace V2 — 2026-09-25
- Aligned Brands, Attributes, and Attribute Values with the shared Admin V2 Page Header and Stat Card components.
- Preserved existing Livewire search, filters, pagination, inline editing, protected deletes, and catalog business rules.
- Added logical RTL Actions alignment across Brands, Attributes, Attribute Values, and Products.
- Converted Product Catalog / Active / Hidden health cards to shared Stat Cards.
- Kept Needs content / Low stock / Out of stock as interactive Livewire KPI filters while applying the same Stat Card V2 visual contract.
- Removed browser-native confirm() dialogs from Product bulk Activate/Hide and replaced them with in-app confirmation modals while preserving bulkSetStatus behavior.
- Fixed mixed-language Product SEO label by using the complete Meta Description translation key.
- Added missing Arabic cleanup/status/confirmation copy for catalog management.
- Added CatalogWorkspaceV2Test covering shared primitives, RTL actions, Product health-card consistency, in-app confirmations, and Arabic labels.
- Detailed note: docs/CATALOG_WORKSPACE_V2_2026-09-25.md.
- CI/QAS verification pending for the current head; Production unchanged.

## Admin consistency sweep V2 — 2026-09-25
- Continued Admin V2 normalization across Suppliers, Coupons, Promotions, Import Jobs, and Admin Notifications.
- Replaced remaining manual KPI/summary-card markup in those workspaces with the shared Admin Stat Card component.
- Moved Coupons, Promotions, and Imports from legacy custom page headers to the shared Admin page-header component.
- Preserved existing live-list search, filters, sorting, pagination, notification actions, and server-authoritative mutations.
- Added logical RTL alignment to Supplier, Coupon, and Promotion action columns.
- Fixed three runtime rendering hazards discovered during the sweep: invalid IlluminateSupportStr::limit, AppModelsCoupon::TYPE_PERCENT, and IlluminateSupportStr::headline references.
- Added AdminConsistencySweepV2Test covering shared primitives, valid namespaces, RTL actions, and removal of old KPI markup.
- Detailed note: docs/ADMIN_CONSISTENCY_SWEEP_V2_2026-09-25.md.
- CI/QAS verification pending for the current head; Production unchanged.

## Admin form workspace V2 — 2026-09-25
- Reworked Coupon Create/Edit into shared Offer, Limits & eligibility, and Schedule & notes tabs while preserving its live preview and existing request contract.
- Reworked Promotion Create/Edit into shared Rule, Eligibility, and Schedule & status tabs while preserving buy-X-get-Y UI logic and server-side validation.
- Moved Coupon and Promotion forms to the shared Admin page-header component.
- Kept Supplier Create/Edit structure but removed redundant local switch sizing so it follows the global Admin switch contract.
- Added Arabic labels for all new Coupon/Promotion form sections.
- Added AdminFormWorkspaceV2Test covering shared headers/tabs, coupon preview preservation, promotion buy-X-get-Y behavior marker, Supplier switch cleanup, and Arabic labels.
- Detailed note: docs/ADMIN_FORM_WORKSPACE_V2_2026-09-25.md.
- CI/QAS verification pending for the current head; Production unchanged.

## Commerce settings workspace V2 — 2026-09-25
- Split Payment Settings into focused Payment methods, Gateway & stock, Paymob setup, and Bank transfer tabs without changing provider, callback, stock-reservation, secret-management, or update semantics.
- Added one shared Shipping settings navigation partial across Methods, Zones & cities, and Rates; removed duplicated cross-links from page headers.
- Preserved shipping method updates, zone/city uniqueness rules, rate upserts, threshold-basis validation, and checkout behavior.
- Reviewed Notification Center and intentionally kept its existing modular Overview / Logs / Templates / Automation / Diagnostics structure unchanged.
- Added Arabic labels for the new Payment and Shipping workspace navigation.
- Added CommerceSettingsWorkspaceV2Test covering Payment tabs, Paymob callback presence, shared Shipping navigation, Notification Center modularity, and Arabic labels.
- Detailed note: docs/COMMERCE_SETTINGS_WORKSPACE_V2_2026-09-25.md.
- CI/QAS verification pending for the current head; Production unchanged.

## Final Admin V2 cleanup — 2026-09-25
- Replaced the remaining manual WhatsApp summary KPI cards with the shared Admin Stat Card component.
- Removed the local WhatsApp switch sizing override so the page follows the global Admin switch contract.
- Consolidated duplicate primary topbar search CSS declarations in the global Admin layout while preserving final visual behavior and responsive overrides.
- Confirmed the global Admin layout contains no browser-native confirm()/alert() calls.
- Added FinalAdminV2CleanupTest covering WhatsApp KPI consistency, switch cleanup, topbar CSS deduplication, and browser-native interaction regression.
- Admin V2 consistency can now be treated as source-complete for the known high-impact Admin workspaces; future fixes should be targeted regressions or feature-driven UI work rather than another broad consistency pass.
- Detailed note: docs/FINAL_ADMIN_V2_CLEANUP_2026-09-25.md.
- CI/QAS verification pending for the current head; Production unchanged.


## Consolidated QAS deployment checkpoint — 2026-09-25
- QAS deployment is operator-confirmed successful on `https://v42.tag-marketplace.com`.
- Deployed commit: `899e6410331543fa3c2a807c788ccf4d066a25f5` (`899e6410`) from `v42-clean-baseline`.
- The deploy script safety gates prevented unsafe continuation twice before the final successful deployment:
  - route verification exposed duplicate frontend Return routes referencing non-imported `FrontendReturnController`; the duplicate invalid block was removed in `64740cb3`;
  - Blade namespace preflight exposed corrupted class references in Inventory, Payment details and Purchases; they were corrected before deployment.
- Added `BladeNamespacePreflightTest` to recursively scan Admin Blade files for corrupted `AppModels...` / `IlluminateSupport...` namespace patterns.
- QAS now contains the accumulated 2026-09-25 source work: Returns/RMA, explicit admin-role hardening, Roles & Permissions V2, Admin UI consistency foundation, Analytics/Branding/Categories/Catalog workspaces, Admin consistency/form/settings sweeps and final Admin V2 cleanup.
- QAS deployment confirmation establishes code integration only; authenticated functional, EN/AR, RTL, responsive and workflow acceptance remains the next phase.
- Production is unchanged and no Production deployment is implied by this checkpoint.


## Open issue — Growth Engine workspace review
- The Growth Engine / Growth Automation area is **not accepted as final UI/UX quality** despite the earlier structural Analytics/Growth workspace work.
- Owner feedback: current page division, hierarchy, UI, UX, and cross-page consistency are still below the desired professional standard.
- A dedicated review is required for:
  - page structure and section grouping;
  - visual hierarchy, card density and information prioritization;
  - consistency with the newer Admin V2 design language;
  - responsive behavior;
  - Arabic/English translation completeness and mixed-language copy;
  - RTL alignment and control placement;
  - duplicated, unclear, demo-like or operationally confusing text;
  - functional issues or broken/unclear actions discovered during QAS.
- Treat this as both a **UI/UX audit and functional audit**, not a cosmetic-only task.
- Do not mark Growth Engine accepted until it is reviewed in authenticated QAS in EN/AR and any discovered issues are fixed.


## QAS regression — public media root isolation
- Operator reported broken category images in QAS list and edit preview after the consolidated deployment.
- Root cause: `MediaPath::publicRootPath()` auto-detected the sibling Production `public_html` directory from the QAS application path, while the QAS virtual host serves `public_html/v42`.
- Result: media writes/path resolution and browser URLs could target different public roots.
- Fix:
  - added optional `PUBLIC_ROOT_PATH` configuration;
  - `MediaPath` now honors that explicit environment root before legacy split-root auto-detection;
  - `deploy-qas.sh` sets QAS `PUBLIC_ROOT_PATH` to `/home/u637857322/domains/tag-marketplace.com/public_html/v42`;
  - deploy creates/preserves the QAS `uploads` directory while the normal rsync still excludes uploads;
  - Production behavior stays unchanged when `PUBLIC_ROOT_PATH` is unset.
- Added `MediaPublicRootIsolationTest`.
- Existing public media must be copied once into the isolated QAS uploads directory so cloned database records can resolve their current relative image paths.


## QAS verification — media root fix resolved
- Operator-confirmed on 2026-09-25 that the broken-image regression is resolved on QAS.
- Category images now render correctly in both the category list and category edit preview.
- Resolution was completed by:
  - deploying the environment-specific `PUBLIC_ROOT_PATH` / `MediaPath` fix;
  - keeping QAS media isolated under `public_html/v42/uploads`;
  - synchronizing existing public uploads into the QAS uploads directory for cloned database records.
- The media-root finding is now **verified resolved in QAS**.
- Production behavior remains unchanged; no Production media migration was performed.

## 2026-09-25 — Growth Engine integrity & UX hardening

- Fixed Growth settings persistence so saving the visible Overview controls no longer disables advanced Growth capabilities that were not submitted by that form.
- Changed Growth default seeding to create-if-missing behavior so opening the workspace or running the engine no longer overwrites admin-customized default campaigns, rules, audience segments, message templates, or experiments.
- Made automation-rule linkage explicit: a rule now selects an existing campaign and uses that campaign key, matching the runtime contract used by the engine and preventing rules that can never execute.
- Added an Overview health signal for active campaigns that are missing an active linked automation rule.
- Reworked the Overview switches into RTL-safe, consistently aligned control rows and added explicit false values for unchecked controls.
- Fixed the disabled-engine Run Now path so the UI shows the disabled note instead of an incomplete metrics message.
- Filled the remaining Growth workspace Arabic copy gaps for page metadata, CRUD feedback, validation/demo feedback, and the new integrity labels.
- Added source-level and database regression coverage for selective settings updates, preservation of admin Growth customizations, rule-link UX, and disabled-run result shape.
- Added Growth V2.1 progressive no-reload mutations for the four Overview engine controls, campaign/rule/experiment toggles, and failed-delivery Retry. Server responses now support JSON for enhanced requests while preserving redirect/flash fallbacks.
- Added in-place state/status updates plus bilingual non-disruptive feedback; broad mutations such as Run Engine and demo-data seed/clear intentionally continue to reload because they change wider page state.
- Added regression coverage for the no-reload source contract and Arabic error feedback.
- Completed the Growth navigation performance slice: normal Growth GET requests no longer recompute attribution, cohort, predictive, or adaptive-learning datasets; those refreshes remain behind scheduled/explicit Growth processing.
- Removed duplicate predictive/adaptive refresh work from the scheduled command and scoped Growth snapshots by active workspace so Overview, Content, Operations, and Insights no longer load each other's unrelated datasets.
- Added regression coverage for the read-only-heavy-computation boundary and workspace-scoped data loading.
- Completed experiment-performance batching: Insights now loads eligible experiment deliveries once and matching orders once per experiment, then evaluates each delivery conversion window in memory instead of issuing Order queries inside the delivery loop.
- Regression coverage verifies overlapping delivery windows preserve conversion counts/rates and revenue while guarding the batched query contract.
- Next Growth performance target: measure real QAS response/query counts and add pagination or bounded result windows where campaigns, templates, deliveries, scores, or analytics datasets can grow beyond comfortable Admin-page sizes.

## Online Order Receipt V1 — 2026-09-25
- Added customer-owned and `orders.view` Admin printable Order Receipt routes using one shared read-only A4 view.
- Receipt reference is the persisted order number and content comes from order/item/payment/refund/delivery snapshots; no receipt action mutates business data.
- Added an explicit non-tax/non-fiscal disclaimer. Tax/VAT invoice compliance remains policy-gated.
- Fixed hard-coded EGP presentation on touched customer/admin order detail surfaces so persisted order currency is respected; customer line totals now use persisted `line_total`.
- Regression coverage: `OnlineOrderReceiptTest`.
- Source/QAS/Production remain separate gates; consolidated EN/AR print review is still required.

## Customer Support / Helpdesk Foundation V1 — 2026-09-25
- Added a unified customer-service case model instead of creating separate disconnected tools per channel.
- Added support case lifecycle: Open, Waiting for Customer, Waiting for Team, Resolved, and Closed.
- Added Low / Normal / High / Urgent priority, staff ownership, optional customer and order linkage, category, source, first-response timestamp, last customer/staff activity timestamps, resolution and closure timestamps.
- Added case messages with explicit Customer-visible vs Internal visibility. Internal staff notes are never returned by the customer case timeline.
- Added customer portal flows for creating a support request, optionally linking an owned order, viewing only the signed-in customer's cases, and replying to non-closed cases.
- Added Admin Customer Support workspace with live search/filter/pagination, owner/status/priority filters, summary cards, case detail timeline, assignment, workflow status, priority control, customer-visible replies and internal notes.
- Added explicit `support.view` and `support.manage` permissions. Operations Manager and Support Agent receive both by default; Cashier does not.
- Added Admin activity audit entries for case creation, workflow updates, customer-visible staff replies, and internal notes.
- Hardened ownership rules so customers cannot link another customer's order or open another customer's case, and staff accounts cannot be selected as support customers.
- First-response timing starts only on the first customer-visible staff reply; internal notes do not falsely satisfy the response metric.
- Added full Arabic copy for the Helpdesk surfaces and customer account navigation.
- Added `SupportCaseFoundationTest` covering role boundaries, order ownership, cross-customer isolation, internal-note privacy, first-response behavior, reopen/closed lifecycle behavior, staff-customer rejection, and audit trail.
- Source commits in this slice: `b0116d0`, `d342153`, `09da0c0`, `7054729`, `74eba22`, `4c6ab52`, `a1b0ee2`.
- Production unchanged. QAS deployment and authenticated EN/AR/RTL/responsive acceptance remain separate gates.
- Remaining Helpdesk expansion after V2.1: attachments with safe file policy, customer-service analytics, business-hours/SLA pause policy, and channel ingestion for email/WhatsApp/chat into the same case timeline. Core customer/order/payment/delivery/return commerce context is now source-complete and permission-aware.

## Helpdesk V2.1 commerce context — 2026-09-25
- Added a reusable permission-aware support commerce context service for linked Customer / Order / Delivery / Payment / Return data.
- Order/return drill-through respects `orders.view`, delivery drill-through respects `delivery.view`, customer statement respects `customers.manage`, and payment-specific context is withheld unless the viewer has `payments.view`.
- The context is read-only and designed outside Blade so a future mobile/API client can reuse the same authorization-aware contract.
- Regression coverage added in `SupportCaseFoundationTest`.
- Hardening CI #1374 passed at `3645bdd` with 369 tests / 2499 assertions plus clean MySQL migration, routes, Blade compilation and frontend production build. Authenticated QAS acceptance remains separate.

## Customer Account Statement V1 — 2026-09-25
- Added an Admin customer statement built only from canonical Orders, captured Payments, Order Refunds and Return Requests.
- Added date/type filters, source-record drill-through, print view and UTF-8 CSV export.
- Kept totals separated by recorded currency; no FX conversion is invented.
- Explicitly does not calculate debit/credit or a running balance because Dynamic does not yet have a formal customer financial ledger.
- Default statement window is the last 12 months.
- Access stays behind `customers.manage`.
- Regression coverage: `CustomerAccountStatementTest`.
- Merged to `v42-clean-baseline`; authorization-test alignment completed at `962cce1`.
- Hardening CI #1363 passed on `962cce1`.
- Production unchanged; QAS/Production remain separate gates.

## Helpdesk V2 SLA + Reply Templates — 2026-09-25
- Merged to `v42-clean-baseline` at `173c14e`; namespace integrity follow-up completed at `45e85e4`.
- Added first-response and resolution due timestamps driven by case priority.
- Added configurable per-priority SLA hours in Support Settings.
- Added breach indicators and an SLA-breached Support queue count.
- Internal notes do not satisfy first-response SLA.
- Added reusable bilingual reply templates with customer/internal default visibility, ordering and enable/disable state.
- Active templates prefill the case reply composer but do not bypass the existing authorization, visibility or audit path.
- Added Arabic coverage and focused `SupportSlaAndTemplatesTest` regression coverage.
- Attachments, business-hours/SLA pause policy, richer commerce context, customer-service analytics, and external channel ingestion remain deliberately separate future slices.
- Hardening CI #1365 passed on `45e85e4`: 362 tests / 2454 assertions, clean MySQL migration, Laravel boot/routes, Blade compilation, and Vite production build.
- Production unchanged; QAS acceptance remains a separate gate.



## Growth closure + authentication roadmap checkpoint — 2026-09-26
- Pre-checkpoint Growth source HEAD `9526d275` passed Hardening CI run `36208265474`.
- Growth scalability closure now has independent pagination for Content and Operations lists, paginated experiment performance, and DB-bounded attribution/cohort/predictive/adaptive insight reads.
- Predictive and adaptive insight queries now fetch exactly the five rows rendered in their compact Insight panels.
- Growth create/update actions preserve operator context by returning to Content & Journeys at the relevant Campaign / Rule / Template / Segment / Experiment anchor.
- Regression coverage in `GrowthWorkspaceV2Test` guards both result bounds and CRUD return-flow behavior.
- QAS was operator-refreshed earlier from green baseline `5e2a393a`; later Growth commits through `9526d275` are not yet recorded as deployed to QAS.
- Production remains unchanged.
- Social sign-in audit: not implemented. No Socialite dependency or Google/Facebook/Apple OAuth flow exists in the current source. Record a future configurable Customer Account / Authentication slice for Google, Apple and optionally Facebook; do not start it before current in-progress work is closed.
- Product sequencing remains: finish and harden existing work first; record non-blocking new ideas for later rather than interrupting the active closure sequence.

