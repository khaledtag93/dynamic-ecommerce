# CURRENT PHASE

## 2026-11-28 — Commercial V1 strategic alignment (CURRENT; documentation only)

- Owner-approved D01–D10 are recorded once in the [canonical Product Roadmap](docs/PRODUCT_ROADMAP_2026-09-24.md#2026-11-28--commercial-v1-owner-approved-strategic-direction-current). That section supersedes conflicting historical sequence below. No new parallel roadmap. Commercial V1 with a dedicated first-customer installation; retain existing architecture and freeze nonessential expansion.
- **Verified pre-documentation source:** [`089b966c0e7f796b974ad56f28213e7a8314c619`](https://github.com/khaledtag93/dynamic-ecommerce/commit/089b966c0e7f796b974ad56f28213e7a8314c619) / [Hardening CI #41353763292](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/41353763292), completed/success on 2026-11-01: 1,063 PHPUnit tests / 20,318 assertions; PHP audit and npm audit (0 vulnerabilities), JS and frontend build passed then. This is historical exact-source evidence, not a fresh 2026-11-28 audit. The documentation commit requires its own exact-HEAD CI result.
- Last recorded QAS checkout `0b54e9f16670ca7ae1fae8cc5a0cabd4bdff349e` (operator report, not freshly verified); application source was eight commits ahead of that checkout before this documentation change. Production not checked. M3 BLOCKED / M4 PARTIAL-BLOCKED / C1-A #2 BLOCKED; QAS #3–#6 and Growth #12 acceptance remain OPEN. Production **NO-GO**.
- **NOW / R1:** GitHub source-only baseline revalidation: exact current HEAD and full CI, current dependency/security evidence and bounded review of QAS preflight requirements; no application changes without separate authorization. If fresh CI/audit cannot be obtained, state the blocker.
- **NEXT:** separately authorize read-only QAS identity, actual checkout, isolation and deployment preflight under existing [#2](https://github.com/khaledtag93/dynamic-ecommerce/issues/2). Do not deploy, change runtime or perform stateful cases as part of R1 source-only review. After safe QAS readiness, R2 Communication & Identity: Email/Forgot Password first. Preserve C1-A pack and existing C1–C5 acceptance gates; no new feature expansion.
- D07 no automatic simulated Growth replay; implementation/terminal-state idempotency and QAS acceptance remain OPEN. D08 secure email verification link direction; phone OTP/social login and verification enforcement details remain decision-open. No issues closed and no implementation inferred. Scope G01 and remaining release gates remain open.
- This checkpoint updates documentation only; no code, workflows, environments, credentials, provider calls, queue or deployment changes. Older entries below are historical.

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

- GitHub [#38988254957](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38988254957) later verified **completed/success** on exact source `f156f52a` (after the earlier in-progress snapshot). CI subgate cleared; **no QAS writes**.
- [C1-A preflight report](docs/C1A_QAS_PREFLIGHT_EXECUTION_REPORT_2026-10-17.md) documents all A0–A8 gates. Current QAS runtime Git/DB identity, outbound Email/WhatsApp/automation isolation, store configuration and reconciliation channel remain BLOCKED/UNVERIFIED; all 15 planned cases NOT RUN; 0 orders. Do not resume until mandatory gates are proven through an authorized read-only route. Phase1 NO-GO.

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


## LATEST — QAS DEPLOYED AND BASIC OPS HEALTH GREEN (2026-10-16)

- **QAS operator deployment PASSED** using `bash deploy-qas.sh sec03-framework-upgrade`: before `a62ad480`, after **`a682074f`**, Laravel runtime connected to **`u637857322_v42_rehearsal`**; both October 15 leave migrations reported DONE. Application and static health each HTTP 200; maintenance OFF.
- Owner-supplied server output of **`php artisan ops:health --strict` PASS**: Scheduler OK, Queue worker OK, database queue driver, **1 pending / 0 failed jobs**. Check if the pending job persists, but do not mark it failed without evidence.
- Matching source [CI #38839902319](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38839902319) **GREEN: 981 PHPUnit / 18,794 assertions, JS 10/10, frontend build PASS**. This proves technical promotion and basic health, **NOT** full authenticated QAS functional acceptance.
- Follow-up `php artisan migrate:status` output from QAS **PASS**: all listed migrations show `Ran`, including both October 15 migrations in **Batch 22**. No pending migrations appeared in the provided output.
- Fresh QAS backup explicitly deferred for disposable test data (owner accepts loss); Production out of scope. **Next:** detailed QAS guest smoke across Storefront, then Admin/POS/Inventory/Workforce plus authenticated role/RTL/mobile acceptance. **W-ORG-01b DEFERRED; Workforce Concurrency BLOCKED.**
- `OPS-QAS-DEPLOY-01` **OPEN**: investigate tool safety refusal for direct ChatGPT deployment and build a formally approved repeatable QAS release channel. Current owner-operated deployment **succeeded**, so this is future reliability work, not a QAS outage. Full evidence: `docs/QAS_PROMOTION_AND_DEPLOY_AUTOMATION_CHECKPOINT_2026-10-16.md`.

## HISTORICAL PRE-DEPLOY PRIORITY — QAS PROMOTION HANDOFF (2026-10-16)

- **Freeze new feature slices.** Target release code `a682074f` on `sec03-framework-upgrade` is synchronized with origin; [Hardening CI #38839902319](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38839902319) **GREEN: 981 tests / 18,794 assertions**, JavaScript 10/10 and frontend build PASS.
- Last **directly verified QAS SHA** remains `a62ad480` (read on October 16), while QAS `.env` identifies Staging and `u637857322_v42_rehearsal`; SSH/read-only HTTP checks PASS. Actual Laravel DB connection has NOT been verified and deployment has NOT run.
- Owner explicitly defers fresh backup for expendable QAS test data only; production is out of scope. Tool safety blocked the Laravel DB query and later QAS deploy command **before execution**, although ordinary SSH reads succeeded. Do not bypass tool blocks; guide approved, operator-controlled checks step by step.
- **Future priority OPS-QAS-DEPLOY-01:** investigate and formally resolve repeat-use ChatGPT QAS deployment/tool-safety issue; design approved, guarded, auditable QAS-only automation with SHA, DB and health gates. Not implemented, not authorized to bypass security controls.
- Full verified facts, pending migrations, preserved runtime cron/storage files and next acceptance steps: `docs/QAS_PROMOTION_AND_DEPLOY_AUTOMATION_CHECKPOINT_2026-10-16.md`. **W-ORG-01b QAS Acceptance DEFERRED; Workforce Concurrency BLOCKED.** Historical development checkpoints below.

## ACTIVE DEVELOPMENT — W-APP-03b PENDING APPROVAL READINESS (2026-10-15)

- Baseline `afbdcbb4` / [CI #38653785977](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38653785977) GREEN (941 tests / 18,529 assertions). W-ORG-01b authenticated QAS acceptance remains OPEN/DEFERRED.
- New read-only, **caller-scoped page-only** readiness: `mine` (reviewable by current user), `other` (another eligible reviewer, identity withheld), `unassigned` (no reviewer proven under active mode), or `configuration` (invalid/uncertain routing). Honors default scoped/global hierarchy and opt-in direct-manager with no missing-manager fallback. Existing mutation permission gates unchanged.
- Full and X-Live-List partial show matching status per pending row and page-only counts; no cross-team request data or global metrics, no automatic assignment/escalation/delegation or writes.
- **8/8** new DB-backed privacy/permission/transition/pagination tests PASS; PHP lint/translation JSON/Git diff PASS. Source `d4d8a8e6`, [isolated CI #38655138345](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38655138345) **GREEN: 949 PHPUnit tests / 18,613 assertions, 9/9 offline QA contracts, frontend build PASS**. **W-APP-03b SOURCE + CI CLOSED; live authenticated QAS acceptance remains PENDING.** Evidence: `docs/WAPP03B_PENDING_REVIEW_READINESS_2026-10-15.md`.
- No prohibited SSH, QAS or Production operations.

## ACTIVE DEVELOPMENT — W-APP-03 APPROVAL ROUTING FOUNDATION (2026-10-15)

- Base checkpoint `afe65e66` / [CI #38651633408](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38651633408) GREEN: 933 tests / 18,460 assertions. W-ORG-01b QAS authenticated acceptance is still **OPEN / DEFERRED**. No SSH retries, QAS or Production changes.
- `LeaveApprovalRoutingService` centralizes reviewer eligibility in HTTP endpoints, domain-service transaction and paginated/live leave-review UI. Default `scoped` preserves existing `workforce.manage`, `workforce.scope.all`, reporting descendants and deny-self rules; actions are hidden for unauthorized rows. Review service now enforces its own authorization before mutation.
- `direct_manager` is **explicit opt-in only**, controlled by `WORKFORCE_LEAVE_APPROVAL_ROUTING_MODE`; NO automatic activation, fallback on missing manager, OOO deputy, escalation or SLA. Invalid mode fails closed. Further tenant/business approval is required before mode changes in any live environment.
- All 8 new regression tests PASS for legacy behavior, direct/indirect manager, self/cross-team access, missing/inactive manager, invalid mode, service-level bypass denial, transitions and privacy. Local PHP lint/i18n/diff PASS; [full isolated MySQL CI #38653194254](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38653194254) on `0e44efe0` **GREEN: 941 tests / 18,529 assertions, 8/8 routing cases, 9/9 QA contracts and frontend build**. **W-APP-03 FOUNDATION SOURCE + CI CLOSED**; advanced delegated/multi-step routing and QAS acceptance remain OPEN. `docs/WAPP03_APPROVAL_ROUTING_FOUNDATION_2026-10-15.md`.

## ACTIVE DEVELOPMENT — W-LEAVE-02d HISTORICAL POLICY SNAPSHOT (2026-10-15)

- Baseline `12363cdb` with [CI #38646030979](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38646030979) GREEN (927 tests / 18,402 assertions). Owner requested a single source-only W-LEAVE-02d slice. W-ORG-01b authenticated QAS acceptance remains OPEN/DEFERRED; no remote SSH, QAS or Production operation.
- The new versioned, nullable `policy_snapshot` preserves new-request live type policy inputs at creation, rejects later Eloquent edits, and displays a minimal submission-policy summary only in existing scoped user/reviewer views. Pre-existing NULL records are not backfilled or assigned invented past policies. Stored leave dates/requested days, approval, balance, audit and payroll logic remain unchanged.
- **Effective-date policy activation NOT ENABLED**: requires separate approved business semantics; no retroactive scheduling or historical entitlement freeze in this slice. Six MySQL feature regressions prepared for changed policy after pending/approved request, legacy NULL rows, immutability, scoped access and preview/forgery guards.
- Local PHP lint/diff/i18n checks PASS; [full isolated CI #38651114216](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38651114216) on `438c3dff` **GREEN: 933 tests / 18,460 assertions, 6/6 historical snapshot feature tests and 9/9 QA contract tests**, frontend build PASS. **W-LEAVE-02d SOURCE + CI CLOSED**; live QAS acceptance PENDING. Runbook: `docs/WLEAVE02D_HISTORICAL_POLICY_SNAPSHOT_2026-10-15.md`.

## ACTIVE DEVELOPMENT — W-LEAVE-02c SELF-SERVICE POLICY PREVIEW (2026-10-15)

- Starting checkpoint `6e6cb99b`: [CI #38643359924](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38643359924) **GREEN: 919 tests / 18,295 assertions**. Owner continues the roadmap; W-ORG-01b real authenticated QAS acceptance is **OPEN/DEFERRED**.
- New read-only leave `POST /admin/workforce/my-leave/preview` under authenticated `workforce.clock`: own employee only, same validation/leave policy, active profile/type and overlap guards as real submission, shared `LeaveBalanceService` for current/projected balances. No reservation, write, approval or activity logging; insufficient available balance is a warning (same approval-stage policy).
- Added accessible bilingual My Leave preview control, server-authoritative date/day/balance results, stale-input reset, no HTML injection, no-cache response. Existing Legacy and Fixed/Flexible modes unchanged; history and payroll not modified.
- Eight DB-backed feature tests for permission, user isolation, no-write, Legacy/Fixed/Flexible projection, overlap, inactive profiles/types, insufficient balance and live pending updates. Initial CI had **two test expectation issues** for role guard redirect and normalized Cache-Control; fixed in `ef0d5024`. Full [CI #38645441904](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38645441904) **GREEN: 927 tests, 18,402 assertions, 8/8 preview tests and 9/9 QA contracts**, frontend build PASS. **W-LEAVE-02c SOURCE + CI CLOSED; real QAS acceptance pending**.
- W-LEAVE-02c detailed plan: `docs/WLEAVE02C_SELF_SERVICE_PREVIEW_CHECKPOINT_2026-10-15.md`. No SSH, QAS, Production or unidentified local DB use.

## ACTIVE DEVELOPMENT — W-LEAVE-02b CONFIGURABLE LEAVE POLICY FOUNDATION (2026-10-15)

- W-ORG-01b authenticated QAS acceptance remains **OPEN / DEFERRED** by owner request, not considered closed; no remote SSH attempts, no QAS/Production changes.
- Base code and Green CI: `b1c0b24a`, [run #38640323401](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38640323401) SUCCESS.
- W-LEAVE-02b opt-in policy: leave-type `legacy` defaults retain existing inclusive calendar-day contract; an admin can explicitly configure `fixed` or `flexible` days, `calendar` or chosen ISO `workdays`, and explicitly listed holiday dates. Fixed leave end is computed by server and client conflicts rejected. No assumed weekday/holiday policy, no automatic historical mutation or payroll changes, and same-year restriction remains.
- Added reversible migration, LeavePolicyService, Leave Type/employee forms, 26 EN/AR translations and **8/8 PASS** DB-backed feature cases. Initial CI `#38642092446` found one old static accessibility-attribute regression while all new policy tests passed; fixed the dynamic `aria-required` state on the leave end field in `933f6393`. [Full CI #38642738390](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38642738390) **SUCCESS: 919 tests / 18,295 assertions**, including **9/9** offline QAS contract tests. **W-LEAVE-02b SOURCE + CI CLOSED; QAS acceptance PENDING**.
- W-LEAVE-02 overall remains OPEN (company/branch calendar, partial days, effective policy and balance rules require deliberate product decisions). See `docs/WLEAVE02B_OPT_IN_POLICY_FOUNDATION_2026-10-15.md`.

## ACTIVE DEVELOPMENT — W-LEAVE-02a LOCAL CALENDAR CONFLICT INTEGRITY (2026-10-15)

- Owner explicitly chose to **continue the Flowra roadmap and defer W-ORG-01b authenticated QAS acceptance** rather than repeat blocked SSH attempts. W-ORG-01b remains OPEN; the approved 7-persona QAS journey will resume only when authorized access is available.
- Previous green source baseline: `bd31a74e` / [CI #38637806904](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38637806904) SUCCESS. No QAS or Production deployment.
- Next roadmap boundary **W-LEAVE-02a (W-11)**: correct mismatch between Workforce local calendar leave dates and UTC-stored shift instants. `LeaveRequestService::approve` now uses local-day-to-UTC half-open bounds, and `WorkShiftService` computes local dates with an exclusive shift end. New feature tests cover Cairo midnight and New York spring/fall DST, including valid boundary cases.
- **Scope remains intentionally narrow**: no business leave-day policy was invented; W-LEAVE-02 overall remains OPEN pending flexible/fixed duration, working/holiday calendars, projected balance and partial-year decisions. W-APP-03 follows after these policy foundations.
- Local lint/diff PASS. Isolated MySQL [CI #38639696072](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38639696072) on `dbb3edfb` **GREEN: 911 tests / 18,243 assertions**, including **4/4 new local-day/DST tests** and 9/9 QA contracts. **W-LEAVE-02a SOURCE + CI CLOSED, QAS acceptance PENDING**. See `docs/WLEAVE02A_LOCAL_DAY_CONFLICT_CHECKPOINT_2026-10-15.md`.

## LATEST VERIFIED GATE STATUS — 2026-10-15 (NO QAS REMOTE EXECUTION)

- Starting from the existing checkpoint `60ad98ea`, rechecked actual GitHub workflow **[38637044525](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38637044525)** associated with `60ad98ea`: **SUCCESS**; PHPUnit **907 PASS / 18,230 assertions** and offline Workforce QA contract **9/9 PASS**, both explicitly verified in workflow logs.
- Local `sec03-framework-upgrade` HEAD `60ad98ea`, tracking `origin/sec03-framework-upgrade`, clean before this documentation. Desktop Commander is ONLINE, but **device availability is not permission to connect to QAS**.
- No new formal tool-safety authorization or clearance was supplied in the conversation or surfaced by available tool metadata. The pre-existing remote SSH safety block **remains the working stop condition**: NO SSH retry, no alternative access, no QAS runtime DB query, no seed/browser mutation/cleanup. This check performed **no** QAS or Production action.
- **W-ORG-01b remains OPEN / BLOCKED.** Owner needs explicit approved clearance of the existing remote access safety restriction before the recorded one-pass QAS acceptance can proceed. Do not restart backups or Hostinger key setup.

## CURRENT W-ORG-01b GATE DECISION — 2026-10-15

- Source `5064ad81` reviewed, local branch clean on `sec03-framework-upgrade`; Desktop Commander online. GitHub Actions [38635954311](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38635954311) **SUCCESS**: PHPUnit **907 tests / 18,230 assertions**, offline Workforce QA contract **9/9 PASS**.
- **Formal QAS acceptance BLOCKED by tool safety authorization**: earlier post-key-enrollment standard SSH authentication check was blocked **before execution**; there is no documented subsequent clearance. Do **not** retry with alternative transports, the old key, browser, CI or database consoles. New Hostinger key registration is owner-reported, not successful server authentication.
- Not performed: live running-app `APP_ENV`/`SELECT DATABASE()`, deployed SHA, seven QAS persona seed/authenticated login, 28 EN/AR desktop/mobile role journeys, controlled 403 forbidden writes, private-manifest cleanup dry-run, exact-ID cleanup and reconciliation. No QAS/Production writes this continuation.
- **W-ORG-01b = OPEN/BLOCKED**. No repeated backup needed. Final gate-by-gate evidence and one-pass execution after formal authorization: `docs/WORG01B_QAS_ACCEPTANCE_GATE_DECISION_2026-10-15.md`.

## LATEST W-ORG-01b — LOCAL QA READINESS SLICE COMPLETE (2026-10-14)

- Work started from `b7a1eb31` (`sec03-framework-upgrade`); [CI #38633838075](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38633838075) finished **GREEN**.
- Corrected QAS fixture runner `ops/qa/worg01b_personas.php` Laravel root and bootstrap guards; preserved existing `--verify-auth`, 7 synthetic personas, attendance and leave fixture semantics. Added `--cleanup-dry-run`, FK / exact-ID dependency checks, transactional row-count reconciliation, strict private manifest cleanup, and crash-safe `.pending` escrow requiring manual review on a failed finalize.
- Preserved prior local browser acceptance edits and improved `tests/browser/workforce-authenticated-readonly.cjs`: searchable `QA-` lists, explicit opt-in `--mutation-denials` using only synthetic IDs, strict 403 checks. Existing GET-only English/Arabic desktop/mobile journeys unchanged by default.
- Preserved `ops/qa/worg01b_browser_login_diagnostic.cjs`; added `tests/browser/workforce-qa-contract.test.cjs` (**9/9 local offline tests PASS**) and CI step running it, plus `php -l` and browser diagnostic syntax check. `git diff --check` PASS.
- Detailed repeatable instructions, residual limitations and acceptance workflow: `docs/WORG01B_LOCAL_QA_READINESS_SLICE_2026-10-14.md`. Source code review only — **no SSH, QAS/Production writes, remote persona seed, authentication browser run or cleanup executed**.
- **Critical gate remains blocked:** OpenAI/Desktop Commander safety denied remote SSH. Only after permitted access and read-only runtime `APP_ENV`, live DB and deployed SHA verification can a single 7-persona QAS seed → 28 GET journeys → opt-in forbidden mutation requests → dry-run cleanup/reconciliation → closure decision proceed. **W-ORG-01b OPEN**.

## LATEST W-ORG-01b — ONE-PASS ACCEPTANCE READINESS REVIEW (2026-10-14)

- **Source baseline** `28c4bf44` on `sec03-framework-upgrade`; GitHub Hardening [run 38632785294](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38632785294) **SUCCESS**. This is isolated CI; **no authenticated QAS execution**.
- **Three local QA files reviewed in full READ-ONLY**: modified `ops/qa/worg01b_personas.php`, modified `tests/browser/workforce-authenticated-readonly.cjs`, untracked `ops/qa/worg01b_browser_login_diagnostic.cjs`. PHP and Node syntax PASS; local hashes recorded in `docs/WORG01B_QAS_ONE_PASS_READINESS_2026-10-14.md`. **Do not stage, reset, rewrite or claim these files deployed** without a new explicit development scope.
- **Confirmed blocker B1:** `ops/qa/worg01b_personas.php` line 14 computes `dirname(__DIR__, 3)`, which points to the workspace/parent instead of Laravel root; should use **two** levels before any seed. Additional readiness gaps: GET-only browser coverage (no forbidden mutations), first-page pagination false negatives, private manifest secure transfer from QAS host to external test device, cleanup relationship/baseline proof and crash consistency.
- **Safe repo-only fix:** added `/storage/app/private/` to `.gitignore`; `git check-ignore -v --no-index storage/app/private/worg01b-personas-manifest.json` PASS. No private file was read or committed. Application code in the three local QA scripts was not modified.
- **Remote safety stop unchanged:** new public key registered at Hostinger per owner, but authorized post-registration SSH verification was blocked by tool safety checks before execution. **No alternate SSH/CI/browser/phpMyAdmin workaround.** Live QAS APP_ENV, `SELECT DATABASE()`, deployed source SHA and persona logins remain **UNVERIFIED**; zero new QAS or Production changes.
- **Execution plan:** `docs/WORG01B_QAS_ONE_PASS_READINESS_2026-10-14.md` documents stage gates: approved access → targeted QA helper fixes + Green CI / deployment check → runtime QAS read-only identity → 7 synthetic fixtures + private exact-ID manifest → 28 EN/AR desktop/mobile login journeys, scoped read and forbidden write assertions → reconciliation/cleanup → closure decision. **W-ORG-01b OPEN/BLOCKED.**

## LATEST W-ORG-01b — HOSTINGER KEY ADDED / AUTH CHECK TOOL-BLOCKED (2026-10-14)

- Owner confirms successfully registering the **NEW** Hostinger SSH public key `flowra-qas-2026-10-14` via **Add SSH key**, after the prior screenshot showed only `Default-1` (legacy key). The local new public key still matches ED25519 fingerprint `SHA256:7mWQz6twAkpXaQRIaCng5DYCqNIapsx+4+InbV1qdX8`; Windows private-file permissions remain restricted.
- Attempt to recheck **standard new-key-only** SSH authentication via approved Desktop Commander was **BLOCKED by OpenAI safety checks BEFORE execution**. **This attempt provides NO new Hostinger authentication result**; do not call it server rejection or claim login success. A prior `Permission denied (publickey,password)` was from BEFORE correcting Hostinger key registration.
- **Stop rule:** No alternate transport, old exposed key, verbose SSH workaround, browser/CI remote shell, or phpMyAdmin write to circumvent tool safety. QAS runtime database `u637857322_v42_rehearsal` remains confirmed by deploy script only, NOT by fresh running-app read-only query.
- Source baseline `08c4f487`, CI [38631413916](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38631413916) **GREEN** (prior 907 passing tests / 18,230 assertions). Newest pass verified local PHP and Node syntax of the **three untouched pre-existing uncommitted** W-ORG files. Local fixture code supports `--preflight`, `--verify-auth`, `--seed`, `--cleanup`, and authenticated browser tests; these tools were **NOT executed against QAS**.
- The only permitted next administrative action is to resolve the safety restriction through the approved OpenAI/Desktop Commander support/authorization path. Once properly approved, run a fresh, minimal *new-key-only* SSH preflight, verify QAS runtime APP_ENV/DB read-only, then seven synthetic personas/authenticated role journeys and controlled exact-ID cleanup. **W-ORG-01b = OPEN / BLOCKED**. QAS DB and Production untouched.
- Relevant docs: `docs/QAS_SSH_KEY_ROTATION_2026-10-14.md`, `docs/QAS_WORG01B_EXPORT_EVIDENCE_2026-10-14.md`, `docs/WORG01B_SEVEN_PERSONA_QA_MATRIX_2026-10-14.md`.

## LATEST W-ORG-01b CHECKPOINT — NEW SSH KEY AUTH DENIED (2026-10-14)

- Owner confirmed `flowra-qas-2026-10-14` public key was added to Hostinger SSH keys; local new Ed25519 fingerprint `SHA256:7mWQz6twAkpXaQRIaCng5DYCqNIapsx+4+InbV1qdX8` and protected Windows ACL independently verified. Hostinger SSH status ACTIVE and host/user/port match earlier screenshots.
- A single standard SSH preflight using **ONLY the new identity**, disabling SSH agent identities, returned **`Permission denied (publickey,password)` (exit 255)**. **NO SSH LOGIN**; current QAS APP_ENV/DB mapping NOT verified. No local changes to the existing three uncommitted W-ORG files, no QAS writes or Production access.
- A further attempt to obtain sanitized `ssh -vv` diagnostic *flags* was blocked by tool safety checks. **Stop all SSH/alternate transport attempts**, including the old potentially exposed identity; no bypass. Requested next owner action is to inspect the new **PUBLIC** key under Hostinger SSH keys > Edit and confirm it matches the local `.pub` entry; if it matches, contact Hostinger support to validate server installation/permissions. Never paste private key or passwords.
- Latest previously completed CI [38629501593](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38629501593) GREEN **907 tests / 18,230 assertions** on `9d7d0d94` (PHPUnit isolated); Git source head at start of this pass `9d7d0d94`. **W-ORG-01b remains OPEN/BLOCKED**, authenticated 7-role QAS acceptance and cleanup NOT RUN. See `docs/QAS_SSH_KEY_ROTATION_2026-10-14.md`.

## CURRENT W-ORG-01b CHECKPOINT — SSH KEY ROTATION STAGED (2026-10-14)

- **CI:** source baseline `ac621f4d`, Hardening run [38622853104](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38622853104) GREEN, **907 tests / 18,230 assertions** (including seven isolated Workforce personas). QAS authenticated role acceptance remains untested.
- **Diagnosis corrected:** prior Windows PowerShell `ssh-keygen -y -P ''` failed due to empty argument handling (`Too many arguments`), **not proven key corruption**. A corrected **local-only** public key extraction test succeeded. Windows ssh-agent also holds the old identity, but remote SSH login remains unverified.
- **Preventative key rotation:** because old private key material appeared in earlier tool output, the old identity is treated as potentially compromised. A **new** Ed25519 dedicated QAS identity was staged locally as `~/.ssh/id_ed25519_flowra_qas_20261014` and `.pub`, with Windows ACL limited to the owner, Administrators and SYSTEM. The new public fingerprint is `SHA256:7mWQz6twAkpXaQRIaCng5DYCqNIapsx+4+InbV1qdX8`; public key copied to the owner's clipboard (private never displayed). **NOT YET REGISTERED IN HOSTINGER**. Existing old key/agent/hosting configuration untouched.
- Owner step: Hostinger `tag-marketplace.com > Advanced > SSH Access > SSH keys > Add SSH key`; name `flowra-qas-2026-10-14` and paste the **public** key from Windows clipboard. No secret sharing. Verify new key only via permitted access; after authorized success, separately revoke old possibly exposed identity. Full instructions: `docs/QAS_SSH_KEY_ROTATION_2026-10-14.md`.
- Pre-existing local modifications **left untouched and unstaged**: `ops/qa/worg01b_personas.php`, `tests/browser/workforce-authenticated-readonly.cjs`, untracked `ops/qa/worg01b_browser_login_diagnostic.cjs`. PHP and Node syntax passed. **Do not reset/rebase/overwrite these pending changes.**
- **Security boundary:** no remote SSH login, DB runtime check, fixture creation, cleanup, deployment, or Production change was performed in this step. A platform safety restriction must never be bypassed. **W-ORG-01b remains OPEN/BLOCKED** until an approved new SSH identity authenticates, QAS runtime DB is checked read-only, and seven role journeys pass with evidence.

## LATEST SSH STATUS EVIDENCE — 2026-10-14

- Owner hPanel screenshot for **Websites > tag-marketplace.com > Advanced > SSH Access** visibly shows **SSH status ACTIVE**. This establishes enabled hosting SSH service; **it does not establish successful account login**. The SSH details section in the screenshot is cut off.
- A **local-only** Windows OpenSSH `ssh -G` configuration check (no network or SSH login) returned the previously configured `user u637857322`, `hostname 145.79.20.185`, `port 65002`, `batchmode yes`, `connecttimeout 8`, exit code 0. The local private key and known_hosts exist; `.ssh/config` does not exist. No secret key contents or password were read. Local Git branch clean at `045afb20` prior to documenting this status.
- Previous TCP socket reachability PASS, prior SSH login attempt did **not** succeed. **Do not equate ACTIVE/TCP/config validity with successful SSH authentication or live DB mapping.**
- **Next owner action:** scroll down within this same hPanel SSH Access page to **SSH details** and compare its username, server/hostname/IP, and port with the existing local values. Report only matching / differing fields or share a cropped screenshot of those **non-secret** fields; hide any password, private key or one-time tokens. If all match, use Hostinger's official support path to diagnose the failed login rather than bypass the tool safety limitation.
- CI run `38619975255` completed **SUCCESS** on `045afb20` (last check); the previous fully inspected PHPUnit log showed **907 PASS / 18,230 assertions**. **W-ORG-01b remains OPEN**; seven QAS accounts and authenticated role tests not yet executed; QAS/Production database unchanged.

## LATEST CHECKPOINT — 2026-10-14 (CI GREEN / SSH TCP REACHABLE / ADMIN LOGIN STILL BLOCKED)

- Source branch: `sec03-framework-upgrade`; base checkpoint `ca6a5059`. Desktop Commander device `DESKTOP-KOG45HP` returned ping successfully and local working tree was clean before this documentation update.
- **CI verified GREEN**: [Hardening Actions #38618515986](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38618515986), application job completed successfully. Job log confirms `907 passed (18230 assertions)`, including `Tests\\Feature\\WorkforceDemoPersonaMatrixTest` PASS. This is isolated CI coverage, not authenticated QAS acceptance.
- **Read-only local diagnostics (NO SSH LOGIN / NO QAS WRITES):** Windows OpenSSH client present; previously configured SSH private key file exists locally; a TCP-only connect probe to the already documented Hostinger endpoint on its existing port 65002 returned `QAS_SSH_TCP_REACHABLE=YES`. This proves a network socket accepted a connection, **not** that SSH login, authentication, application runtime or DB mapping was verified.
- Prior approved SSH read-only probe failed to complete; remote login is therefore **NOT VERIFIED**. No SSH login, alternate tool/channel, privilege changes, credentials collection, phpMyAdmin writes, fixtures, deployment, or Production action was attempted in this follow-up. Existing QAS SQL export remains untouched and SHA-256 static check recorded in `docs/QAS_WORG01B_EXPORT_EVIDENCE_2026-10-14.md`.
- **Next owner-only check:** in Hostinger hPanel for `tag-marketplace.com`, go to **Websites > Dashboard > Advanced > SSH Access**, confirm `Enabled` / `Disabled` / not available, and compare the **hostname/IP + SSH port + username** with the values already saved on the owner's device. **Do not paste passwords, keys or tokens.** Hostinger documentation: https://support.hostinger.com/en/articles/1583645-how-to-enable-ssh-access and https://support.hostinger.com/en/articles/1583245-how-to-connect-to-a-hosting-plan-via-ssh .
- Once an admin channel is specifically approved AND login succeeds, confirm current live QAS `APP_ENV` and `SELECT DATABASE()` read-only without printing secrets. Only then provision seven synthetic QA personas and run real authenticated EN/AR desktop/mobile role checks, collecting PASS/FAIL and cleanup manifest. **W-ORG-01b remains OPEN/BLOCKED** until those steps succeed.

## CURRENT CONTINUATION — 2026-10-14 (Desktop restored; QAS SSH preflight failed)

- Desktop Commander `DESKTOP-KOG45HP` became **responsive** again after reconnect (new device registration). Local `sec03-framework-upgrade` was at `56c0ebc7` while remote GitHub was at `afbc5755`. The pending, **non-sensitive** SOP modification was protected with a file-specific Git stash, remote changes were fast-forwarded, and the stash reapplied cleanly without conflict. Branch is now based on `afbc5755`.
- **GitHub CI now confirmed:** workflow run [38617350433](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38617350433) succeeded for `afbc5755`. Historical latest verified suite includes 907 tests / 18,230 assertions; do not misrepresent CI as authenticated QAS acceptance.
- `deploy-qas.sh` code enforces staging env, DB name `u637857322_v42_rehearsal`, and `SELECT DATABASE()` matching before deployments. No live read of QAS `.env` or `SELECT DATABASE()` performed this pass.
- One **unchanged standard SSH read-only `true` preflight** attempted through Desktop Commander after reconnect. The process remained pending and was stopped after approximately 61 seconds; wrapper returned `FAILED_EXIT_1`. **QAS SSH NOT VERIFIED / ADMIN ACCESS BLOCKED.** No retry through an alternate shell, PHP, DB console, CI or Hostinger path. No QAS database writes, personas, migrations, or deployment; Production untouched.
- SQL export evidence remains recorded at `docs/QAS_WORG01B_EXPORT_EVIDENCE_2026-10-14.md`; 7,306,278 bytes, 101 tables, checksum saved in private local Downloads; no re-export performed. Isolated restore NOT verified; owner accepted disposable-QAS risk.
- **Next gated action:** restore an explicitly approved QAS admin channel without circumventing safety restrictions, confirm the running app DB read-only, provision the seven QA-only personas with exact-ID manifest, run role EN/AR desktop/mobile acceptance, and capture PASS/FAIL and fixture lifecycle. **W-ORG-01b stays OPEN/BLOCKED.**

## LATEST QAS SQL EXPORT EVIDENCE — 2026-10-14

- **GitHub evidence:** `docs/QAS_WORG01B_EXPORT_EVIDENCE_2026-10-14.md`; recorded on source checkpoint after `56c0ebc7`. Original sensitive SQL dump remains solely in the owner's local Downloads directory, not GitHub or chat.
- **Owner-local export checked:** `u637857322_v42_rehearsal.sql`, **7,306,278 bytes**, **20,069 lines**, SHA-256 `65a626a55fb7188715194fc7b0084e68a03469a6f2749db174e39b3976e42d3f` verified twice and saved to a local `.sha256` sidecar. phpMyAdmin header, UTF-8, 101 unique created tables, 192 INSERT statements, 11/11 expected Workforce tables and transaction markers confirmed by static inspection. **Restore unverified.**
- **QAS deployment-script mapping:** `deploy-qas.sh` expects `DB_DATABASE=u637857322_v42_rehearsal`, requires staging APP_ENV and checks `SELECT DATABASE()` equals expected; **current live runtime mapping not freshly revalidated**.
- **Previous CI:** run `38614394503` was Green on `56c0ebc7` (previously 907 passing tests/18,230 assertions). QAS SSH remains blocked by safety control, and Desktop Commander local file/process access timed out on the latest continuation despite listed online. **No workaround attempted, no new QAS accounts or writes; W-ORG-01b OPEN/BLOCKED.** Production unchanged.
- **Next allowed action:** restore Desktop Commander response and establish an expressly approved QAS admin access method permitted by safety checks, verify live database identity read-only, then execute seven persona acceptance tests and evidence/cleanup. Do not require another export of existing garbage data; isolated restore drill is deferred per owner decision.



## CURRENT OWNER DECISION — DISPOSABLE QAS ONE-PASS TESTING (2026-10-14)

- QAS is a temporary test environment: existing QAS records are expendable; the owner accepts their loss. Avoid repeated screenshots/manual confirmation for routine harmless steps. No authorization to touch Production or other environments.
- Finish **one** QAS-only phpMyAdmin SQL archive export (optional safety copy) with Structure+Data, file output, transaction, no DROP/CREATE DATABASE, then check private download filename/size/hash; do not upload SQL to Git or chat. Successful isolated restore remains *UNVERIFIED* and can be tested separately for future important-data/Production recovery planning.
- **Blocking issue for actual QAS personas remains authorized remote admin access**: the standard SSH command was rejected by the tool safety filter. Never bypass it through another remote channel, phpMyAdmin SQL writes, or credentials pasted into chat. Confirm app-to-database mapping independently before any fixture writes/reset.
- Authenticated browser guard accepts either existing full verified backup/restore OR explicit disposable-QAS acceptance plus read-only app DB confirmation, with seven valid synthetic accounts in an external private manifest. No QAS test accounts have been created and no authenticated QAS run has happened.
- Current source work: `docs/QAS_BACKUP_RESTORE_AND_PERSONA_ACCEPTANCE_RUNBOOK.md`, `tests/browser/workforce-authenticated-readonly.cjs`, `docs/WORG01B_SEVEN_PERSONA_QA_MATRIX_2026-10-14.md`.

## ACTIVE W-ORG-01b CHECKPOINT — 2026-10-14 (Seven-Persona CI PASS, QAS Gate Blocked)

- **Latest verified test source SHA:** `f0392366` on `sec03-framework-upgrade`. Hardening CI [run 38607285162](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38607285162) **Green: 907 tests / 18,230 assertions**; the two new seven-persona Workforce authorization regression tests PASS. This is **isolated CI MySQL** evidence, not QAS functional acceptance.
- Seven synthetic roles in the tests: Alpha Manager, Alpha Lead, Alpha Worker; Beta Manager, Beta Worker; Operations Manager, Finance Manager. Verified direct/indirect reporting isolation, cross-team denial, employee self-service, global Operations access without payroll, Finance payroll access without Workforce directory rights, and self leave-approval denial. Code: `tests/Feature/WorkforceDemoPersonaMatrixTest.php`.
- **Owner authorizes disposable synthetic data on QAS** during testing and expects a later clean reset. This does not override safeguards for existing records or authorize Production changes. **QAS direct remote command was explicitly blocked by tool safety checks**, and no workaround was attempted.
- **QAS last directly verified application is still `a62ad480`**. No new QAS backup/restoration proof, accounts, personas, fixture mutation, application deployment or Production modification in the continuation. Older baseline dump presence does **not** prove restorability of a current pre-fixture snapshot. **Backup Safety Gate NOT CLEARED; authenticated browser ROLE-01…ROLE-06 BLOCKED; W-ORG-01b OPEN.**
- Persona/evidence plan: `docs/WORG01B_SEVEN_PERSONA_QA_MATRIX_2026-10-14.md`; prior browser and backup evidence: `docs/WORG01B_BROWSER_ACCEPTANCE_2026-10-14.md`.
- **Read-only preflight rerun (2026-10-14):** local connected device online, source `e38215a9` and CI run `38607965110` GREEN. A single authorized SSH connectivity command (`true`) was **blocked by safety checks**. No bypass attempt. Guest-only Chrome/Playwright recheck **4/4 PASS** on public QAS; screenshot files refreshed locally. **Fresh backup/isolated restore unverified; seven QAS personas never created; ROLE-01…ROLE-06 BLOCKED; fixture cleanup N/A** (no QAS inserted test rows). QAS deployed application previously proven `a62ad480`, not reconfirmed through remote SSH in this pass. Detailed ledger: `docs/WORG01B_SEVEN_PERSONA_QA_MATRIX_2026-10-14.md`.
- **Prepared (source-only):** guarded authenticated browser runner `tests/browser/workforce-authenticated-readonly.cjs` for seven synthetic roles × EN/AR × desktop/mobile, route/visibility access checks, fixed QAS hostname, external private credentials manifest and fail-closed prerequisites. Local Node syntax passed; without fixtures the runner blocks before any network access. CI enforces this guard. **No authenticated QAS run or mutation has occurred.**
- **Repeatable safety/runbook (2026-10-14):** owner reached Hostinger hPanel > Databases > Management > `u637857322_v42_rehearsal` (40 MB) > phpMyAdmin > Export. Custom SQL Export options have been opened; the selected checkbox states are not established by pasted text, and no fresh export/restore proof exists yet. Full future procedure and exact gate evidence documented in `docs/QAS_BACKUP_RESTORE_AND_PERSONA_ACCEPTANCE_RUNBOOK.md`. Database name strongly indicates QAS but app's authoritative configuration match remains open; another database exists, so do not assume or touch Production. **Owner action:** Custom SQL Export options now visible in pasted page text. Exact target choices have been preserved in `docs/QAS_BACKUP_RESTORE_AND_PERSONA_ACCEPTANCE_RUNBOOK.md`; checkbox states were not included, so the selections are not yet verified. Select all table Structure+Data, output file, transaction, compatible SQL definitions with no destructive DROP/CREATE DATABASE, then confirm controls before downloading. No fresh file or isolated restore has been verified.
- **Next:** get approved QAS access restored without bypassing tool checks → verified fresh backup/isolated restore drill → fixture insert by manifest → authenticated Playwright/EN/AR/RTL/mobile and prohibited write checks → exact cleanup → formal acceptance. Preserve Production unchanged.

## ACTIVE CONTINUATION / UI PREFERENCE — 2026-10-14

- The owner explicitly prefers a **clickable next-action control** at the end of meaningful development checkpoints (similar to the earlier ICA collaboration), with the exact next instruction embedded. Use it when the current chat interface supports a working action; otherwise give a copy-ready instruction. This is an interaction preference, not a substitute for executing assistant-led tests.
- Project-wide rule: `PROJECT_RULES.md` section 25, charter: `docs/ASSISTANT_LED_QA_AND_ACCEPTANCE_CHARTER_2026-10-14.md`.
- W-ORG-01b historical browser checkpoint: QAS application last proven `a62ad480`, earlier CI 905 tests/18,188 assertions Green (superseded for isolated test-source CI by 907/18,230 above). **Actual Playwright guest-only QAS smoke 4/4 PASS** on desktop/mobile with RTL login; portable source `tests/browser/workforce-guest-smoke.cjs`, evidence `docs/WORG01B_BROWSER_ACCEPTANCE_2026-10-14.md`. Authenticated multi-persona authorization remains OPEN/BLOCKED: QAS demo users were **not created**, since the pre-fixture backup attempt was blocked by a safety check. Temporary remote fixture scripts were cleaned. Do not close W-ORG-01b or insert fixtures without a verified approved backup/rollback path.

## STANDING QUALITY AGREEMENT — 2026-10-14 (All Flowra Modules)

- **Assistant-led testing is the default:** inspect → define scenarios → implement/regression tests → CI Green → QAS backend/API + authenticated browser automation where available → locale/responsive/accessibility evidence → fix/retest → recorded acceptance before CLOSED.
- Owner primarily validates business policy and product experience; do not assign routine page-by-page technical testing to the owner. If browser tools/test personas are unavailable, mark specific checks BLOCKED rather than claiming acceptance.
- Canonical charter: `docs/ASSISTANT_LED_QA_AND_ACCEPTANCE_CHARTER_2026-10-14.md`; integrated with `PROJECT_RULES.md` and `TEST_PLAN.md`.
- This is a **documentation/process agreement only**; the latest QAS app remains `a62ad480`, W-ORG-01b authenticated multi-persona browser acceptance still OPEN, and Production unchanged.

## LATEST VERIFIED QAS CHECKPOINT — 2026-10-14 (W-ORG-01b Security Scope)

- **Verified application/CI/QAS SHA `a62ad480`** on branch `sec03-framework-upgrade`. Hardening CI https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38599716356 **Green, 905 tests / 18,188 assertions**.
- QAS application/static HTTP 200, maintenance OFF, scope/role migration `2026_10_14_180000_add_workforce_scope_permissions` **Ran [21]**, Scheduler/Queue strict health Green, failed jobs 0.
- **Team Supervisor** role manages direct/indirect reporting team only; no organization-wide Workforce access, salary or payroll data permission. Explicit `workforce.scope.all` maintains the current Operations Manager and Super Admin organization-wide access. Employee lists/stats, attendance, shifts, correction and leave review are scoped server-side; approvals of own leave/correction denied; leave policy and adjustments reserved for organization admins. Workflow details in `docs/QAS_WORKFORCE_ORG_01B_SECURITY_SCOPE_CHECKPOINT_2026-10-14.md`.
- Live QAS read-only smoke: scope permission present; team role present but without global or payroll access, operations manager global scope present; one existing employee unchanged. Pre-deploy DB backup `deploy_backups/qas_before_workforce_scoped_access_20261014_164209.sql` held privately.
- **Remaining manual QAS role acceptance:** add isolated Demo personas and direct-manager hierarchy to test EN/AR/RTL pages; single existing employee cannot demonstrate true cross-team UI behavior. Finance organization's payroll read access, private document classifications and tenant/branch scoping remain open security gates.
- **Payroll/incentives roadmap** `docs/WORKFORCE_COMPENSATION_PAYROLL_ENTERPRISE_ROADMAP_2026-10-14.md` covers raises, compliant deductions, bonus/allowances, automatic overtime, commissions and profit share; do not conflate roadmap with delivered Payroll V1 manual adjustments.
- Production unchanged. **Next:** demo-persona QAS authorization acceptance → leave-duration policy W-LEAVE-02 → assigned manager approval W-APP-03; separate W-PAY-07a payroll confidential-field scope before sensitive rollout.

### Prior review below

## ACTIVE SECURITY WORKSTREAM — W-ORG-01b (Completed, historical implementation notes)

- After QAS `bedb9fc0` W-ORG-01a, work on **team-scoped read and mutation authorization** began. New `WorkforceAccessService` uses employee reporting ancestry for Team Supervisors. `workforce.scope.all` is a separate explicit organization-wide permission; legacy Operations Manager and Super Admin retain authorized global access to avoid silent outages. Team Supervisor lacks that permission, and never receives payroll salary visibility by default.
- Target Workforce endpoints for scoping: Employee Directory and employment mutations, attendance list/void, schedules and assignment, leave request review and corrections, leave-type and balance admin-only settings. Payroll compensation continues under independent `workforce.payroll.*` permissions; a broader payroll field-level/security review is a separate mandatory W-PAY-07a gate.
- **Security acceptance:** direct links to outsiders must 403; filtered lists, counts and live fragments must not leak cross-team data; self approval refused; global organization-only actions denied to team managers. Need PHPUnit/CI Green before any deployment.
- **New enterprise roadmap** `docs/WORKFORCE_COMPENSATION_PAYROLL_ENTERPRISE_ROADMAP_2026-10-14.md`: salary increases, earnings/deductions, rules-driven overtime/leave, bonuses, commission, profit share, compliance and configured payroll policies. Present manual payroll adjustments already exist but automatic overtime/unpaid-leave/proration explicitly do not.
- Historical note at drafting time: QAS previously `bedb9fc0`. **This workstream passed and QAS is now `a62ad480`** per the latest checkpoint above.

## LATEST VERIFIED QAS CHECKPOINT — 2026-10-14 (W-ORG-01a Reporting Hierarchy Foundation)

- Branch `sec03-framework-upgrade`, **QAS application SHA `bedb9fc0`**, Hardening CI https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38595362470 **Green** (901 tests / 18,150 assertions).
- Non-destructive migration `2026_10_14_170000_add_employee_reporting_manager` Ran [20]. Employee profiles have optional direct reporting manager; manager candidate authorization, no self/cycles, audited assignment and EN/AR employee form. No existing employee data assigned automatically.
- QAS app/static HTTP 200, maintenance OFF, strict Scheduler + Queue healthy, failed jobs 0; read-only DB smoke `ORG_SCHEMA=PASS`, employee count 1, assigned manager count 0; pre-migration DB backup retained privately.
- Official evidence: `docs/QAS_WORKFORCE_ORG_01A_CHECKPOINT_2026-10-14.md`.
- **NOT DONE:** W-ORG-01b *employee-scoped* authorization, assigned leave approval and notifications, secured documents, shift template/roster/live status/break policy systems. No Production changes.
- **Next implementation boundary:** W-ORG-01b scoped employee data access, then W-LEAVE-02/W-APP-03/W-DOC-04, followed by versioned configurable Workforce Settings and W-SCHED-05a…05f. Authenticated QAS manager selector visual acceptance remains open.

## CURRENT ACTIVE WORKSTREAM — 2026-10-14 (Workforce Enterprise E2E Review)

- **Additional scheduling/break operations design:** `docs/WORKFORCE_SCHEDULING_BREAK_OPERATIONS_ARCHITECTURE_2026-10-14.md`. Source review confirms no reusable shift templates/rosters, no separate Ready/Not Ready operational presence, no planned break quotas/windows/reminders, and current shift grace 5 minutes is hard-coded. Planned Workforce Settings must expose editable versioned tenant/branch/team policies rather than hardcoding business rules.
- **W-ORG-01a delivered on QAS:** optional direct reporting manager, relationship traversal, cycle guards, audited changes and tests. Separate W-ORG-01b scoped authorization, leave approvals, and document access **remain pending**; hierarchy alone does not confer approval privileges.

- User observed two Draft shifts in admin Scheduled Shifts but no shifts in My Schedule. **Confirmed expected existing behavior:** My Schedule displays Published shifts only. Improved publishing clarity is included in W-SCHED-05.
- Comprehensive code-grounded audit: `docs/WORKFORCE_ENTERPRISE_E2E_AUDIT_2026-10-14.md`.
- Priority gaps: hierarchy is now modeled but globally privileged managers can still act across all leave requests until W-ORG-01b/W-APP-03; leave annual entitlement confused with per-request duration; leave requests Pending even with insufficient annual entitlement until approval; no private employee/leave multi-attachments or assigned approver notifications; leave approval currently blocks even overlapping Draft shifts; UTC/local-day business policy needs deliberate alignment.
- **Execution order:** W-ORG-01 hierarchy and employee-scoped authorization → W-LEAVE-02 leave policy/calendar engine → W-APP-03 assigned approvals/delegation and notifications → W-DOC-04 secure multi-file attachments → W-SCHED-05 schedule/attendance/leave consistency → W-PAY-06 payroll policy/integration and full UAT.
- **Status:** Enterprise E2E architecture audited; W-ORG-01a foundation shipped to QAS at `bedb9fc0`. Planning-only components: scheduling templates/rosters, break quota/notifications, leave routing and sensitive documents. Production unchanged.

## LATEST CONTINUATION CHECKPOINT — 2026-10-14 (Workforce Timezone & Attendance UX)

> This is the current application/QAS state; subsequent October 14 schema-recovery and October 2 financial checkpoints below are historical.

- Branch: `sec03-framework-upgrade`. **Verified application/CI/QAS commit: `a83bc8f0`**.
- **Hardening CI:** https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38587254674 — Green, **896 tests / 18,108 assertions**; schema migrations, Blade/config, PHP, reviewed npm audit, browser interactions and frontend build passed.
- **QAS READY:** deployed `a83bc8f0`, app/static HTTP 200, maintenance OFF, migration `2026_10_14_150000_add_attendance_session_void_audit` Ran, strict Scheduler/Queue health Green, failed jobs 0.
- **Workforce timezone UX:** UTC stored canonically; `WORKFORCE_TIMEZONE` default `Africa/Cairo`; local display and local form input conversion for attendance/scheduling/corrections; readable RTL dates, explicit original vs approved time, live browser-only net/break display, local-day filters.
- **Audited Attendance Void:** manager permission, required explanation, immutable original attendance, no deletion; blocks active/pending-correction/previously voided rows and any overlapping employee payroll snapshot; voided rows excluded from future payroll and active attendance counts.
- **Verified live QAS read-only smoke:** timezone UTC vs Africa/Cairo, previous `14:35 UTC → 17:35 Cairo`; three existing session rows intact, no rows voided, void columns present; pre-deploy private DB backup preserved at `deploy_backups/qas_before_attendance_timezone_void_20261014_151347.sql`.
- **Production unchanged**. Detailed evidence: `docs/QAS_WORKFORCE_TIMEZONE_ATTENDANCE_UX_CHECKPOINT_2026-10-14.md`.
- **Remaining acceptance:** manual authenticated EN/AR/RTL/mobile UI review, open counter, correction forms and demo-only Void; no user records have been modified during validation. Existing Payroll periods still use UTC date clipping and are not silently reallocated to Cairo local days; any change requires explicit payroll policy/reconciliation.
- OPS-01/PAY-01/OPS-02/Production scheduler-queue remain open.

**Next action:** finish authenticated QAS visual acceptance and only then resume the first genuinely unclosed monetary/accounting boundary from SHA `a83bc8f0`.

### Historical checkpoints below

## LATEST CONTINUATION CHECKPOINT — 2026-10-14

> This section is authoritative. The 2026-10-02 financial-integrity checkpoint below remains historical.

- Active branch: `sec03-framework-upgrade`.
- **Latest verified application, CI and QAS SHA:** `c4801411`.
- **Hardening CI** https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/38578100532 **Green**: 889 PHPUnit tests, 18,015 assertions, fresh MySQL migration, Blade/config, browser interactions, frontend audit baseline and build.
- **QAS deployed `c4801411`**: application/static HTTP 200, maintenance OFF, new Workforce recovery migration Ran, Scheduler/Queue strict health Green, zero failed jobs.
- **Workforce 500 root cause confirmed in QAS log:** table `employee_attendance_breaks` was absent while its original migration was recorded as Ran. The new idempotent recovery migration restored its original table structure. Read-only QAS smoke passed table/columns, attendance relations and schedule relations.
- **White-label-aware sidebar clarity source/QAS deployed:** higher-contrast hover, active page, group indicator, RTL logical active rail, keyboard focus; uses existing Brand & Identity sidebar/primary colors.
- **QAS backup before schema recovery:** `deploy_backups/qas_before_workforce_schema_repair_20261014_135752.sql` (server only, not committed).
- **Open acceptance:** authenticated browser review of My time clock / Work schedule / Attendance in EN/AR, plus current white-label theme/mobile/RTL hover/active appearance. Schema repair alone does not recover any missing historical break rows. Cause of table disappearance is not yet confirmed.
- **Production unchanged.** OPS-01, PAY-01, OPS-02 and Production scheduler/queue gates remain open.
- Detailed evidence: `docs/QAS_WORKFORCE_SIDEBAR_RECOVERY_CHECKPOINT_2026-10-14.md`.

**Immediate next action:** complete targeted authenticated QAS Workforce page and sidebar visual acceptance, fix only reproduced defects, then resume the remaining genuine monetary/accounting integrity audit from verified application SHA `c4801411`. Do not reopen previously closed financial boundaries without evidence.

### Historical checkpoints below

## LATEST CONTINUATION CHECKPOINT — 2026-10-02

> This section is authoritative for continuation. Older checkpoints below are historical and must not override this state.

- Active branch: `sec03-framework-upgrade`.
- **Latest verified application / CI SHA:** `94a1facad7e5eca2b45c624ac83c438cec2d2870` (`94a1faca`).
- **Hardening CI #2436: Green** on that exact application revision. The Admin Orders Row Payment & Currency Integrity checkpoint is `94a1faca`.
- **Latest verified QAS application SHA:** `94a1facad7e5eca2b45c624ac83c438cec2d2870` (`94a1faca`). Promotion from `e42f2fba` completed successfully with application/static health HTTP 200, maintenance OFF, no pending migrations, scheduler + queue worker healthy, failed jobs 0, one non-failed database-queue job pending during verification, and strict ops health Green.
- **Order Discount Line-Profit Integrity is CLOSED for source + full CI.** Accounting line profit now allocates discounted merchandise revenue deterministically in exact cents across order lines before subtracting authoritative lot/fallback COGS. This closes the storefront coupon/promotion gap without double-applying POS discounts. The policy is accounting allocation by gross line value, not marketing attribution. Historical discounted orders have a bounded dry-run/apply repair command: `commerce:reconcile-order-line-profit`.
- **Offer Analytics Discount Economics is CLOSED for source + full CI.** Paid and partially-refunded discounted orders drive offer/coupon performance, effective discount rate and margin. Fully-refunded discounted losses remain visible in a separate loss bucket instead of distorting coupon rankings or realized promotion KPIs; cancelled orders remain excluded.
- **Paymob Checkout Currency Integrity is CLOSED for source + full CI.** Provider checkout is blocked before any Paymob request when gateway currency, order currency, payment currency, payment ownership or payment amount diverge. The provider payload uses the authoritative validated order currency/amount.
- **Customer business-time chronology and Growth experiment attribution are CLOSED for source + full CI.** Customer recent-order logic and experiment attribution use business timestamps rather than mutation timestamps, preventing later updates from rewriting commercial chronology.
- **Exchange / Replacement Financial Integrity remains CLOSED for source + full CI + QAS.** The earlier Returns / Refunds / POS, partial-return quantity, non-monetary RMA restatement, order completion reporting and customer-value currency integrity slices remain closed unless a reproduced defect reopens them. Order Cash Summary was legitimately reopened by a reproduced QAS defect and is reclosed at the explicit checkpoint below.
- **Refunded-loss Analytics / Growth Integrity remains CLOSED**, with one clarified offer boundary: fully-refunded completed orders do not inflate purchase/conversion/order/quantity counts; their non-restocked COGS and negative profit remain visible in core analytics, product/category/variant profitability, Growth attribution and the dedicated offer refunded-loss evidence, while coupon performance/ranking contains only commercially realized orders.
- **Refund Component Allocation Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** Refunds now persist explicit merchandise/shipping/tax/payment-excess allocation; `refund_total` remains total cash returned while `commercial_refund_total` tracks only commercial order-value refund. Payment-excess returns therefore do not reduce realized commercial revenue. Legacy rows retain merchandise-first compatibility. QAS refund-ledger dry-run scanned 1 candidate with `changed=0` / `applied=0`; a transaction-wrapped QAS refund smoke passed automatic allocation, component bounds, payment-excess isolation, realized revenue and rollback cleanup.
- **Shipping Money Boundaries are CLOSED for source + full CI + deployed-QAS runtime evidence.** Shipping rate and free-shipping threshold inputs reject monetary over-precision, threshold calculations use exact cents, exact-threshold and one-cent-below behavior are deterministic, and before/after-discount policies remain explicit. Transaction-wrapped QAS smoke passed and rolled all test rows back.
- **Product Cost Money Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** Cost Calculator money/quantity inputs now enforce persisted precision/ranges, calculations use exact `BigDecimal` arithmetic, material line costs round Half-Up to cents, derived totals/profit/margin are range-guarded, overflow rolls back atomically, and `cost_price` remains separate from `inventory_cost_price`. The deployed controller-path smoke passed exact arithmetic, over-precision rejection, overflow rollback, margin overflow protection, and cleanup.
- **Coupon Money Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** Coupon value/minimum/cap inputs now match `DECIMAL(12,2)`, percentage values use exact decimal comparison, minimum-subtotal eligibility and discount calculation share the same cent-normalized rule, percentage discounts round Half-Up to cents, caps/subtotal clamps are exact, and the deployed smoke passed threshold/binary-noise/half-cent/cap/clamp/validation cases with rollback cleanup.
- **Promotion Money Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** Promotion discount/minimum inputs match `DECIMAL(12,2)`, percentage comparisons and order/category percentage calculations use exact decimals with Half-Up cent rounding, Buy-X-Get-Y accumulates cheapest eligible units in exact cents, best-discount selection is exact, and legacy invalid discounts are clamped to the subtotal. The deployed smoke passed threshold, half-cent, category, Buy-X-Get-Y, legacy clamp and validation cases with rollback cleanup.
- **Catalog Price Money Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** Product and Variant selling prices now enforce the real `DECIMAL(10,2)` limit across full editor, bulk variant and inline-price flows; sale-vs-regular comparisons are exact decimals; variant normalization preserves decimal strings; and QAS runtime evidence passed max/range/precision/comparison/persistence/rollback cases.
- **Refund Entry Money Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** Admin refund and RMA inputs enforce exact persisted precision, controllers preserve decimal strings, order refund/idempotency/refundable-balance/full-refund logic is cent-authoritative, refund allocation removes float-to-cent conversion, RMA capacity compares cents, EN/AR failures are covered, and the deployed smoke passed generic/RMA over-precision, exact full-refund, canonical idempotency and rollback cleanup.
- **Fulfillment Payment Money Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** COD completion and non-COD paid-ledger readiness now compare payment evidence and order totals in exact cents instead of binary float/round arithmetic while preserving existing currency and lifecycle guards. The deployed transaction-wrapped smoke passed split `0.10 + 0.20 = 0.30`, rejected `0.29` mismatches, completed exact-cent COD, preserved mismatch state, and rolled all test rows back.
- **Payment Capture & Reconciliation Money Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** Manual capture guards, gateway over-capture detection, payment/refund ledger synchronization and provider-reversal reconciliation now make monetary decisions in exact cents while preserving the existing manual-vs-gateway lifecycle policy. The deployed smoke passed exact split captures/refunds, rejected a one-cent manual over-capture, recorded a one-cent gateway over-capture, and rolled all test rows back.
- **Cart & Checkout Money Composition is CLOSED for source + full CI + deployed-QAS runtime evidence.** Cart subtotal/discount/total composition and checkout subtotal/discount/shipping/tax/grand-total persistence now use exact cents. Coupon-first stacking remains intact, promotion discount is capped to the remaining subtotal, combined effective discount cannot exceed merchandise subtotal, and QAS verified `0.10 × 3 = 0.30`, stacked discount capping, exact Order/Payment/OrderItem persistence and rollback cleanup.
- **POS Cash Shift Money Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** Opening/closing cash validates exact persisted precision, reconciliation converts cash sales/refunds to integer cents, expected drawer cash and variance are composed in cents, and the existing `999999999.99` user-facing amount limit remains unchanged. QAS verified split `0.10 + 0.20 = 0.30`, exact refund `0.10`, expected `0.30`, counted `0.20`, variance `-0.10`, over-precision rejection and rollback cleanup.
- **POS Sale Money Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** POS price resolution, discount calculation/allocation, tender validation, change and persisted Order/Payment/line totals are cent-authoritative. Monetary inputs reject over-precision, 5% of `0.30` rounds Half-Up from `0.015` to `0.02`, exact `0.28` sale totals and `0.02` change persist correctly, and empty/no-discount semantics remain compatible.
- **Customer Account Statement Money Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** Order/payment/refund totals and movement amounts remain canonical two-decimal strings through aggregation and CSV export instead of binary floats. QAS reproduced and then closed a strict-MySQL `ONLY_FULL_GROUP_BY` defect by grouping all currency aggregates on the selected `statement_currency` alias. Final QAS smoke verified exact `0.10 + 0.20 = 0.30`, exact refund `0.10`, canonical movement values, exact CSV output and rollback cleanup.
- **Customer Commercial KPI Money Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** Customer list realized spend, aggregate customer revenue, profile gross/refund/net spend and average order value now use exact decimal/cents arithmetic instead of binary floats. AOV rounds Half-Up at cent precision, existing commercially-realized/ranking policy remains unchanged, strict-MySQL grouping uses selected aliases, and QAS verified exact list spend/revenue `0.10`, profile gross `0.20`, refund/net `0.10`, AOV `0.03`, and rollback cleanup.
- **Payment Captured Summary Money Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** Admin Payments now groups captured history by a canonical currency using Payment-to-Order-to-EGP fallback, normalizes case before aggregation, and preserves SQL DECIMAL totals as exact two-decimal strings. QAS first reproduced a strict-MySQL grouping defect on `94cb9b30`; final `13c20685` groups by the selected `statement_currency` alias and the same smoke then passed blank-currency USD fallback, lowercase `usd` normalization, exact `0.10 + 0.20 = 0.30`, and rollback cleanup.
- **Order Cash Summary Money Integrity is CLOSED again for source + full CI + deployed-QAS runtime evidence.** A read-only QAS probe reproduced MySQL error 1055 in the actual Admin Orders finance summary, so the previously closed boundary was legitimately reopened. Final `3ed0bfda` normalizes Payment/Order currency before aggregation, groups captured/refund totals by the selected `statement_currency` alias, and computes net/refund money with exact `BigDecimal` decimals instead of float/round arithmetic. QAS then passed exact USD `0.10 + 0.20 - 0.10 = 0.20`, EGP `1.00 - 0.25 = 0.75`, currency separation and rollback cleanup.
- **Analytics Dashboard Summary Money Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** QAS first reproduced binary-float drift in both daily-aggregate and raw-event summary paths: `0.10 + 0.20` surfaced internally as `0.30000000000000004` and AOV as `0.15000000000000002`. Final `d0059ee8` keeps revenue, discount, shipping, realized revenue, AOV and money comparison deltas as exact two-decimal `BigDecimal`-derived strings; AOV rounds Half-Up. Its daily/raw QAS smoke remains Green after the later Product / Category change.
- **Analytics Product / Category Money Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** QAS on `d0059ee8` reproduced float drift in Product Drilldown totals (`0.30000000000000004` revenue, `0.21000000000000002` profit, `0.15000000000000002` ARPP), float money in raw Top Product/Category and Top Variants, with `AGG_EXACT=NO`, `VARIANT_EXACT=NO`, and `RAW_EXACT=NO`. Final `538ce8fc` keeps Product/Category revenue, realized COGS, profit and ARPP as exact two-decimal decimals and Top Variant economics in integer cents/canonical money strings. The identical QAS probe then passed `AGG_EXACT=YES`, `VARIANT_EXACT=YES`, `RAW_EXACT=YES` and rollback cleanup.
- **Admin Dashboard Currency Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** QAS on `538ce8fc` reproduced a real multi-currency defect: a temporary EGP `1.00` order plus USD `2.00` order were combined into the single KPI `EGP 10,003.00`, and the mixed-currency AOV became `EGP 2,500.75`. Final `8a7e5414` groups Gross Order Value and AOV by normalized currency, uses exact decimal AOV rounding, and shows each Recent Order with its own currency. The same transaction-wrapped QAS probe then matched exact per-currency expected values with `DASHBOARD_CURRENCY_EXACT=YES` and rollback cleanup.
- **Analytics Aggregation write path was inspected on QAS and intentionally left unchanged.** The real `aggregateDay()` persistence path preserved exact DECIMAL values for `0.10 + 0.20`, product COGS/profit and the Half-Up AOV case `0.29 / 2 = 0.145 -> 0.15`; the probe returned `PERSISTED_EXACT=YES` with rollback cleanup. No persistence defect was reproduced.
- **Admin Orders Row Payment & Currency Integrity is CLOSED for source + full CI + deployed-QAS runtime evidence.** QAS on `8a7e5414` first proved that a USD order row was hard-coded as EGP for Total, Refunded and Net paid. Intermediate `e42f2fba` fixed row currency labels, then QAS proved a second defect: an unpaid USD `4.00` order with zero Payment rows still displayed `Net paid: USD 4.00`. Final `94a1faca` derives row Net paid from captured Payment ledger rows minus processed OrderRefund rows with exact decimal arithmetic, while normalized order currency labels remain correct. Final QAS returned `ADMIN_ORDERS_CURRENCY_DEFECT=NO`, `ADMIN_ORDERS_NET_PAID_DEFECT=NO`, and rollback cleanup.
- A separate transaction-wrapped QAS runtime smoke also passed discounted Storefront/POS profit, Offers refunded-loss rendering and Paymob currency preflight, leaving no test rows behind. Authenticated browser acceptance remains a separate gate.
- Detailed evidence: `docs/REFUND_COMPONENT_ALLOCATION_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/SHIPPING_MONEY_BOUNDARIES_CHECKPOINT_2026-10-01.md`, `docs/PRODUCT_COST_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/COUPON_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/PROMOTION_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/CATALOG_PRICE_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/REFUND_ENTRY_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/FULFILLMENT_PAYMENT_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/PAYMENT_CAPTURE_RECONCILIATION_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/CART_CHECKOUT_MONEY_COMPOSITION_CHECKPOINT_2026-10-01.md`, `docs/POS_CASH_SHIFT_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/POS_SALE_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/CUSTOMER_ACCOUNT_STATEMENT_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/CUSTOMER_COMMERCIAL_KPI_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/PAYMENT_CAPTURED_SUMMARY_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/ORDER_CASH_SUMMARY_MONEY_INTEGRITY_CHECKPOINT_2026-10-01.md`, `docs/ANALYTICS_DASHBOARD_SUMMARY_MONEY_INTEGRITY_CHECKPOINT_2026-10-02.md`, `docs/ANALYTICS_PRODUCT_CATEGORY_MONEY_INTEGRITY_CHECKPOINT_2026-10-02.md`, `docs/ADMIN_DASHBOARD_CURRENCY_INTEGRITY_CHECKPOINT_2026-10-02.md`, and `docs/ADMIN_ORDERS_ROW_PAYMENT_CURRENCY_INTEGRITY_CHECKPOINT_2026-10-02.md`.
- Production remains unchanged.

**Immediate next action:** re-scan the remaining business-critical monetary, payment and currency calculations from exact verified QAS revision `94a1faca`, then choose one genuinely unclosed boundary with reproduced evidence. Do not reopen the closed Admin Orders row payment/currency boundary, Admin Dashboard currency boundary, Analytics Summary/Product/Category/Variant slices, or Analytics Aggregation write path without new evidence. Keep controlled authenticated browser acceptance queued for the dedicated testing phase. Production release gates remain OPS-01 credential rotation evidence, PAY-01 real Paymob E2E, OPS-02 isolated DB restore rehearsal, and Production scheduler/queue verification.

### Historical checkpoints below

## Sales COGS / Profit Integrity — QAS checkpoint — 2026-09-29

- Active branch: `sec03-framework-upgrade`.
- **Verified application / CI / QAS SHA:** `7c66bc19f074d69c007be8fcc1027fb011f7af0d` (`7c66bc19`) — `fix: derive sales cogs from lot provenance`.
- **Hardening CI #2252: Green** on that exact revision.
- QAS is deployed on the exact same SHA; maintenance OFF, application/static health HTTP 200.
- Immutable tag: `qas-sales-cogs-integrity-2026-09-29`.
- Order-level COGS/profit now derives from actual FEFO lot provenance, including mixed-cost lots, POS consumption, POS/RMA restock recovery and online-payment re-reservation.
- Legacy orders without lot provenance retain their historical `unit_cost` fallback.
- `order_items.profit_amount` is not accounting-authoritative until an explicit storefront order-discount allocation policy is defined.
- Detailed evidence: `docs/SALES_COGS_INTEGRITY_CHECKPOINT_2026-09-29.md`.

**Immediate next action:** continue the Business Process & ERP Integrity Audit at the next unclosed profitability/accounting boundary. Audit any reporting or inventory history that still treats aggregate `inventory_movements.unit_cost` as actual COGS instead of lot provenance; fix only if it is consumed as accounting evidence.


## Workforce Payroll Integrity — QAS checkpoint — 2026-09-29

- Active branch: `sec03-framework-upgrade`.
- **Verified application / CI / QAS SHA:** `123fcbc9f10eb5fb6b6ed24bf628af877aa31ee6` (`123fcbc9`) — `fix: clarify payroll paid settlement boundary`.
- **Hardening CI #2250: Green** on that exact application revision.
- QAS was promoted from `523af8f8` to `123fcbc9`; all 25 pending ERP-integrity migrations ran successfully through `2026_09_29_001000_enable_compensation_history`.
- QAS post-deploy evidence: remote HEAD `123fcbc9`, maintenance OFF, Home HTTP 200, Login HTTP 200, static asset HTTP 200, normal Admin redirect, unauthenticated Payroll route redirects to Login.
- Immutable repository tag: `qas-payroll-integrity-2026-09-29`.
- **Payroll Integrity is CLOSED for source / full CI / deployed-QAS integrity evidence.** Authenticated manual/destructive Payroll browser acceptance remains a separate acceptance gate.
- Closed rules include effective-dated compensation history, retroactive rate authority, explicit proration blockers, stable attendance/leave inputs, strict money precision, exact-cent summaries, currency separation, model-level finalized-run immutability and explicit Paid-vs-bank-settlement semantics.
- V1 intentionally does not claim statutory tax/social insurance, leave monetization, salary/rate proration, payroll bank settlement, payroll-file acceptance, or full effective-dated employment-status history.
- Production remains unchanged. OPS-01, PAY-01, OPS-02 and Production scheduler/queue verification remain independent release gates.
- Detailed evidence: `docs/PAYROLL_INTEGRITY_CHECKPOINT_2026-09-29.md`.

**Immediate next action:** run the controlled authenticated Workforce / Payroll QAS acceptance checklist against `123fcbc9` using controlled test data only. Fix only reproduced defects with regression coverage; then continue the next genuinely unclosed Business Process & ERP Integrity boundary.


## Payment disputes / chargebacks readiness — active source checkpoint — 2026-09-29

- Active branch: `sec03-framework-upgrade`.
- Latest application source HEAD: `b42e525b` — `fix: preserve provider reversal evidence`.
- Provider refund/void evidence is preserved without downgrading paid payments or fabricating canonical `order_refunds` rows.
- Replayed identical reversal evidence is idempotent; the related order retains the reconciliation evidence.
- Current Paymob callback data does not provide a trusted dispute/chargeback lifecycle, so Flowra does not infer chargebacks from failures, declines, refunds, voids, or free-form provider statuses.
- A future dispute module must be driven by a real provider/API/webhook source and model its own immutable lifecycle, amount/currency, evidence deadlines, outcomes, fees and reconciliation/accounting effects.
- Full local PHPUnit is unavailable in the current checkout because `vendor/` is absent; syntax/JSON/diff checks passed before the application commit. Integrated CI remains the authoritative full-suite gate.
- QAS and Production remain unchanged for this newer source.
- Detailed checkpoint: `docs/PAYMENT_DISPUTE_READINESS_CHECKPOINT_2026-09-29.md`.

**Immediate next action:** verify the latest-head CI evidence, then continue the Business Process & ERP Integrity Audit at the next unclosed financial/ERP boundary. Do not create a synthetic chargeback workflow without a trusted dispute source.


## Supplier obligations / Operational AP integrity — active source checkpoint — 2026-09-28

- Active branch: `sec03-framework-upgrade`.
- **Latest application source HEAD:** `523af8f8` — `fix: restore admin products index`.
- **Latest confirmed Green CI:** Hardening CI **#2177** on `523af8f8`.
- **Latest verified QAS application is `523af8f8`** — `fix: restore admin products index`. Deploy completed successfully on 2026-09-28 with application HTTP 200, static assets HTTP 200, maintenance OFF, and an authenticated manual smoke confirming Admin → Products opens successfully on QAS.
- **Production remains unchanged.** OPS-01, PAY-01, OPS-02 and Production scheduler/queue verification remain independent release gates.

Closed in the current Supplier Obligations / Operational AP source slice:
- received-item-value supplier payable authority; shipping/tax remain outside Operational AP until a deliberate invoice/GL layer exists;
- partial supplier settlement, overpayment prevention, idempotent recording and void ledger;
- receipt reversal blocked when active supplier payments would exceed remaining received value;
- finance vs inventory responsibility split, including dedicated `purchasing.settlements.manage` permission and role-aware UI actions;
- supplier payment effective dates cannot predate the first active receipt or be future-dated;
- backdated payments are bounded by received value available **as of the payment date**, not current receipts;
- voiding a settlement does not erase it from historical as-of calculations before its `voided_at` timestamp;
- supplier-payment service boundary enforces exact `DECIMAL(12,2)` money format and rejects over-precision/scientific notation instead of truncating silently;
- Purchase currency display/aggregation is currency-safe and mixed currencies are never summed under one currency label;
- new Purchase Orders require an active Supplier both at validation time and again under transaction lock to avoid inactive-supplier race conditions;
- supplier deletion remains serialized and purchase history prevents deletion of a supplier already referenced by procurement history.

**Immediate next action:** finish CI confirmation for the newest Supplier/AP commits, then continue the same Business Process & ERP Integrity Audit at the next accounting boundary. Do not start visual-polish or unrelated feature work while this integrity slice is active. After a stable source/CI checkpoint, deploy deliberately to QAS and run a controlled authenticated supplier-settlement smoke before calling the slice QAS-closed.

### Earlier checkpoints below

## Purchasing + Inventory / Lot-Batch QAS checkpoint — 2026-09-28

- Active branch: `sec03-framework-upgrade`.
- **Verified source / CI / QAS application:** `1c90222e4cedabe49ac9e704401e9890875095f1` (`1c90222e`) — `test: preserve bounded sellable stock export`.
- **Hardening CI #2151: Green** on that exact SHA. The gate passed Composer validation/audit, PHP/Bash syntax, clean MySQL migration, Laravel boot/routes, config/Blade compilation, full PHPUnit, frontend dependency audit, shared browser interactions and production asset build.
- **QAS is deployed on the exact same SHA.** Deployment completed successfully with application health HTTP 200, static asset health HTTP 200 and maintenance mode OFF.
- Immutable repository checkpoint tag: `qas-lot-batch-integrity-2026-09-28`.
- The deployment applied the Purchasing/Inventory schema through `2026_09_28_005000_create_inventory_lot_ledger`, including partial receiving, cancellation audit, inventory valuation cost, purchase receipt reversal audit and the inventory lot ledger.
- **Lot/Batch Integrity V1 is CLOSED for the audited source/CI/QAS slice.** Physical lot availability is FEFO-aware; reservation release restores the original lot allocations; expired lots are excluded from sellable stock; cancellation/POS/RMA return flows preserve stock origin; legacy negative aggregate stock repair does not create fake lots; lot tracking represents physical on-hand only.
- **Sellable Inventory alignment is CLOSED for the audited slice.** Storefront/catalog/admin stock availability now uses sellable lot-aware quantity instead of raw aggregate stock where appropriate, including catalog list hydration, recommendation ranking, Admin dashboard/product workspace stock views and bounded export behavior.
- CI #2150 failure on `7e61ff07` was a regression-test expectation mismatch after the stock semantics changed, not a business-logic failure. `1c90222e` updates that bounded-export contract and #2151 is fully Green.
- QAS was upgraded from `0054e7d1` to `1c90222e` using the versioned `deploy-qas.sh sec03-framework-upgrade` path with the dedicated SSH key; future QAS deploys can be executed directly from the connected personal device when it is online and the key remains valid.
- **Production remains unchanged.** Do not infer Production readiness from this QAS closure. OPS-01 credential rotation evidence, PAY-01 real Paymob E2E, OPS-02 isolated database restore rehearsal and Production scheduler/queue setup/verification remain release gates.
- **Immediate next action:** run a short authenticated QAS smoke/acceptance pass for the new Purchasing + Inventory / lot-batch journeys using controlled test records, fix only reproduced defects, then continue the Business Process & ERP Integrity Audit with the next unclosed domain. Do not reopen Commerce Financial Integrity or Lot/Batch Integrity V1 without a reproduced defect.

### Earlier checkpoints below

## Financial Integrity QAS checkpoint — 2026-09-27

- Active branch: `sec03-framework-upgrade`.
- **Verified source / QAS application:** `0054e7d110520d3f9c9c3b3275e02c71e8eec978` (`0054e7d1`).
- **Hardening CI #2135: Green** on that exact SHA.
- QAS deployment is operator-confirmed on the same SHA. Deployment completed with application health HTTP 200 and static asset health HTTP 200; maintenance mode is off.
- Immutable repository tag: `qas-financial-integrity-2026-09-27`.
- The current closed source/QAS slice is **Commerce Financial Integrity**: Orders, Payments, Refunds, POS cash-shift reconciliation, customer commercial value, offer/coupon analytics, and realized-commerce metrics.
- Key lifecycle contracts now enforced include: paid balances must be refunded before cancellation; cancelled orders cannot be manually reopened through payment status changes; late gateway payment after cancellation preserves financial truth without reactivating stock/fulfillment and raises a refund-required exception; full refund resolves that exception; POS cash reconciliation preserves the original cash sale and records refunds as separate cash outflows.
- Realized-commerce reporting uses completed + paid/partially-refunded orders and net revenue after recorded refunds; cancelled/unpaid orders are excluded from customer value, growth, cohort, attribution and offer analytics.
- Matching regression coverage and the full Hardening suite are green. Public QAS sanity checks for storefront, login, admin redirect, static assets and baseline security headers pass.
- **Status:** this financial-integrity slice is CLOSED for source/CI/QAS deployment evidence. Authenticated destructive browser scenarios should only be rerun when needed against controlled QAS test records; do not mutate arbitrary QAS business data merely to repeat CI-proven invariants.
- **Next source slice:** Purchasing + Inventory lifecycle integrity — receiving, cancellations/reversals, supplier obligations, stock valuation/cost lineage, partial receiving, duplicate/replayed receipts, and cross-module accounting boundaries.
- Production remains unchanged. Production release gates remain separate and include OPS-01 credential rotation evidence, PAY-01 real Paymob E2E, OPS-02 isolated database restore rehearsal, and Production scheduler/queue verification.

### Earlier checkpoints below

## QAS candidate gate — 2026-09-27

- Active branch: `sec03-framework-upgrade`.
- Application candidate: `583717c655b21bb7803ce86cc6cac1ddaa2bb6aa` (`583717c6`), with Hardening CI **#2073 Green**.
- Order Cancel live state and Address Book Save/Delete live state are already closed in source with regression coverage; do not reopen them without a reproduced defect.
- The later hardening chain also closes cart busy-state alignment, Admin order/payment contracts, Inventory adjustment/variant risks/translation parity, POS form contracts, purchase monetary bounds, supplier-delete serialization, and Customer Account Statement scalability.
- There is no known source blocker that should delay refreshing QAS to this candidate. The next meaningful gate is exact-revision authenticated QAS acceptance, not another speculative source sweep.
- Deploy this rehearsal branch explicitly because `deploy-qas.sh` defaults to `v42-clean-baseline`: `./deploy-qas.sh sec03-framework-upgrade`.
- After deployment, execute `docs/COMPLETION_PASS_QAS_CHECKLIST_2026-09-25.md` and fix only reproduced findings before release-readiness review.
- Production remains unchanged. OPS-01, PAY-01 and OPS-02 remain separate Production release blockers; OPS-03 still requires Production runtime setup/verification at release.

### Earlier checkpoints below
## Storefront account/auth semantics checkpoint — 2026-09-26

- Active source branch: `sec03-framework-upgrade`. GF-17 application source is `e82b3f9d82afdc3be71506827b29f71fb377f967`.
- Shared account navigation now uses an exact Account Overview match instead of broad `account.*`, preventing Address Book from exposing two different destinations as `aria-current="page"`. The desktop account dropdown now exposes and styles the actual current account/order/address/notification destination.
- Login and Register now use the same `lc-page-shell` geometry as the rest of customer account access and explicitly associate labels with every credential field. Regression coverage renders the Address Book route and protects the auth label/shell contract.
- **Gate:** GF-17 is source-implemented but remains **IN REVIEW**. The branch workflow is configured to run Hardening CI on every push, but the available GitHub connector does not expose push-triggered workflow runs for this commit, so no green CI claim is recorded here yet. Matching-revision EN/AR desktop/mobile keyboard QAS acceptance is also outstanding. Production unchanged.
- **Next:** verify the final Hardening CI evidence when available, then continue the remaining shared Storefront/customer shell review before strict page-by-page closure.

### Earlier checkpoints below

## Shared Storefront performance/accessibility checkpoint — 2026-09-26

- Active source branch: `sec03-framework-upgrade`. Final application HEAD for this checkpoint is `ba00f303b2e32fb8cb76ce84f25af89d449fadf7`.
- GF-14 follow-up/page actions: `3fe0f28` keeps merchant-configured Home/hero/banner actions navigable when known target sections are hidden; [CI 36256650267](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36256650267) passed.
- GF-15 performance: `a536b22` reuses shared Storefront view data once per HTTP request and replaces per-category product-count queries with bounded `withCount`; [CI 36256978023](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36256978023) passed.
- GF-16 accessibility/motion: Admin + Storefront now have bilingual skip-to-content links, explicit focusable main landmarks and reduced-motion behavior. Storefront account-nav auto-scroll is decoupled from the `/` search shortcut and respects reduced-motion preference. Final `ba00f303` passed [Hardening CI 36257847029](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36257847029): 470 PHP tests / 13,982 assertions plus shared JS interaction tests, clean MySQL, Composer audit, Blade/config compile and frontend build.
- Last documented QAS application remains `f1f20297a27e2236603788ac7cc343dbbf86d0b6`; none of GF-14/15/16 is QAS-accepted merely because source CI is green. Production remains unchanged. OPS-01, PAY-01 and OPS-02 remain P0 release gates.
- **Next:** continue the shared Storefront/customer shell review (footer/account/auth, conditional navigation, mobile/RTL/accessibility and only worthwhile CSS/JS cleanup), then move into strict page-by-page closure. When this newer source is deployed to QAS, perform exact-revision EN/AR desktop/mobile keyboard/reduced-motion acceptance before marking these findings CLOSED.

### Earlier checkpoints below

## Registered route inventory checkpoint — 2026-09-26

- Active branch: `sec03-framework-upgrade`. GF-01 Page Closure/mini-sidebar passed [CI 36249023102](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36249023102); GF-11 shared confirmation passed [CI 36250710952](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36250710952); GF-12 collapsed-group labels/sidebar-only scroll passed [CI 36250969555](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36250969555). Their source CI is green, but authenticated QAS acceptance has not occurred.
- The route-export source commit `11cd7770ef20a91a693936e1ae249c9354dfccda` passed [CI 36251293003](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36251293003). Its Laravel JSON artifact was normalized to [337 registered routes and 160 GET-capable discovery entries](docs/PAGE_INVENTORY_2026-09-26.md); all 142 literal GET seed URIs matched. The generated CSV and reproduction scripts are included with this checkpoint; routes are not equivalent to accepted pages.
- GF-13 public health-probe/trace fix passed [CI 36251884894](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36251884894) on `39c6a87b7e475f70d9d81b4d569e3208c443a999`; QAS acceptance remains separate.
- GF-14 Storefront shell source work fixes dead shared-navigation fragments on non-Home pages or when configurable Home sections are disabled. Three focused PHP tests cover Home, other pages and disabled sections. Source `7ceff28f05cd7e79c5007a74ee2e2195a2f959a3` passed [Hardening CI 36252296274](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36252296274): 463 PHP tests / 13,936 assertions, 4 JS interaction tests, clean MySQL, Composer audit, Blade compile and frontend build. Matching-revision QAS checks remain open; see [Global Foundation Audit](docs/GLOBAL_FOUNDATION_AUDIT_2026-09-26.md).
- Last documented QAS application remains `f1f20297a27e2236603788ac7cc343dbbf86d0b6`; GF-01/GF-11/GF-12 remain IN REVIEW. Production unchanged. OPS-01 historical secret rotation, PAY-01 Paymob E2E and OPS-02 restore rehearsal are open release gates.
- **Next:** continue actual Admin/Storefront navigation, conditional UI and role-variant review against the registered routes and shared-shell foundation. Review user-configured Home/hero/banner anchors against disabled sections. When the matching source is on QAS, carry out authenticated EN/AR/mobile/keyboard acceptance before any CLOSED claim. Do not infer this from the route manifest.

### Earlier checkpoints below

Read the newest section first; older CI-pending statements describe their earlier checkpoints.

## Admin navigation continuation — 2026-09-26

- GF-12 source work names all seven collapsed sidebar groups for assistive technology/tooltips and confines current-item auto-scroll to the sidebar instead of the document. See [Global Foundation Audit](docs/GLOBAL_FOUNDATION_AUDIT_2026-09-26.md). CI and QAS acceptance for this newest slice are pending.
- The previous GF-11 source commit `6e6d75eb54dda8efa86420d3a26f34aa13847f41` passed [Hardening CI 36250710952](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36250710952). Use the latest branch-head CI as the GF-12 source gate.
- QAS application evidence remains `f1f20297`; GF-01/GF-11/GF-12 are not yet CLOSED there. Production unchanged. Next: finish the shared Admin shell source slice, confirm latest-head CI, then matching-revision authenticated QAS acceptance and route/page inventory reconciliation.

### Earlier checkpoints below

Read the latest section first; prior "next" statements are dated.

## Latest shared-foundation source slice — 2026-09-26

- The pre-slice application/Page Closure commit `3ba6d5a` passed [Hardening CI 36249023102](https://github.com/khaledtag93/dynamic-ecommerce/actions/runs/36249023102). This proves source CI, not authenticated QAS acceptance of GF-01.
- GF-11 Admin confirmation/submit feedback is implemented in the current source workstream and covered by four Node interaction tests. See [Global Foundation Audit](docs/GLOBAL_FOUNDATION_AUDIT_2026-09-26.md). Record the final commit/CI outcome before describing this new slice as source-verified.
- Latest QAS application evidence remains `f1f20297` in the existing ledger; neither GF-01 nor GF-11 is CLOSED on QAS. Production remains unchanged.
- Next: obtain latest-head CI for GF-11, then seek matching-revision authenticated QAS acceptance for GF-01/GF-11 and continue the Admin shell foundation/page inventory. OPS-01, PAY-01 and OPS-02 remain separate release blockers.

### Earlier decisions below

Their "next" lines describe their prior checkpoints.

## Latest execution decision — 2026-09-26 (buyer-grade closure)

- The current source branch for the modernization pass is `sec03-framework-upgrade`; plan-review starting HEAD `3ba6d5ab0a6196d32805ce9e7f64585c2d6682a3`. CI/QAS acceptance for its Page Closure + mini-sidebar changes has not been established in this plan update.
- The latest QAS application revision already verified in the project ledger remains `f1f20297a27e2236603788ac7cc343dbbf86d0b6`. Production is unchanged. Do not infer QAS acceptance of newer source commits.
- The authoritative execution method is [buyer-grade plan](docs/BUYER_GRADE_EXECUTION_PLAN_2026-09-26_AR.md) + [Page Closure System](docs/PAGE_CLOSURE_SYSTEM_2026-09-26.md). Inventory actual page/role variants, close shared foundation on representative surfaces, then close every page and linked journey with exact-revision evidence.
- Initial static source discovery is saved in [Page Inventory](docs/PAGE_INVENTORY_2026-09-26.md) and its 142-GET-declaration CSV seed. This is not the complete live route/page inventory; reconcile generated Auth routes, mutations, Livewire and conditional UI on a PHP/QAS environment.
- Buyer/developer/AI inspection is an explicit quality gate: repeatable installation, permissions/security, critical money/stock flows, EN/AR browser evidence, performance, operations and honest feature boundaries. There is no evidence for a guaranteed zero-defect score.
- Work in coherent bounded batches with frequent repository checkpoints and short updates. For a new chat, use [handoff](docs/NEW_CHAT_HANDOFF_2026-09-26.md), updated with source/QAS/Production separation and the first next action.
- OPS-01 credential rotation evidence, PAY-01 Paymob E2E and OPS-02 database restore rehearsal remain Production blockers. OPS-03 is accepted on QAS only; Production setup/verification remains.
- **Next source/acceptance slice:** check CI for the mini-sidebar/page-closure HEAD, accept GF-01 on the matching QAS application revision, and create the actual route/navigation/role/page inventory; then continue the Admin shell foundation. Release blockers can be progressed independently in parallel.

### Earlier checkpoints below

Their "next action" lines are historical unless repeated in the latest section above.

## Product modernization execution mode — 2026-09-26

- Permanent workflow: **Global Foundation -> Page-by-Page Closure -> consolidated QAS -> defect closure -> release review**.
- Authoritative method: [Page Closure System](docs/PAGE_CLOSURE_SYSTEM_2026-09-26.md).
- Global shared-layer audit: [Global Foundation Audit](docs/GLOBAL_FOUNDATION_AUDIT_2026-09-26.md).
- Current source baseline for this pass: `sec03-framework-upgrade` (Laravel 13 / Livewire 4 rehearsal line); Production remains unchanged.
- First global-shell source fix in this pass: collapsed Admin sidebar utility actions are icon-only in mini mode, with accessible labels/tooltips retained. CI/QAS acceptance is still required before this item is CLOSED.
- Do not call a page CLOSED because styling alone is finished; all relevant product, interaction, bilingual, mobile, accessibility, security, performance, help, code-quality and test gates must be reviewed.

## Authoritative continuation checkpoint — 2026-09-26

- New-chat continuation reference: [docs/NEW_CHAT_HANDOFF_2026-09-26.md](docs/NEW_CHAT_HANDOFF_2026-09-26.md).
- Active hardening branch: `sec03-framework-upgrade`.
- Latest QAS application/operations code: `f1f20297`; latest branch HEAD after documentation updates is newer and documentation-only.
- Laravel 13 / Livewire 4 / Sanctum 4 migration is source/CI/QAS verified.
- QAS uses database queue mode and automatic hPanel Scheduler + bounded Queue worker execution is verified across multiple minute cycles.
- OPS-03 is accepted on QAS; Production still needs the same runtime configuration before promotion.
- Remaining P0 release gates: OPS-01 credential rotation evidence, PAY-01 Paymob E2E, OPS-02 database restore rehearsal.
- Authenticated consolidated QAS acceptance remains required before Production.
- Production remains unchanged.
- Continue completion before expansion.
- OPS-01 historical exposure scope is now documented in `docs/OPS01_CREDENTIAL_ROTATION_EVIDENCE_2026-09-26.md`: confirmed historical secrets are the Laravel APP_KEY and Paymob API/HMAC credentials; DB/Mail/AWS/Redis/Pusher secrets were not populated in the tracked historical `.env` snapshot.
- **Exact next action:** complete OPS-01 runtime verification/rotation (verify QAS/Production are not using the historical APP_KEY; rotate/revoke historical Paymob API/HMAC credentials; record dates only), then PAY-01 Paymob E2E, then OPS-02 database restore rehearsal.

### Historical checkpoints below

Older source/QAS/CI/“next” statements below describe their own dates. They do not override the checkpoint above. Use the new audit to distinguish implemented features from pending acceptance and genuinely unimplemented scope.


## 2026-09-25 — Consolidated QAS Acceptance

### Current source state
- Working branch: `v42-clean-baseline`.
- The major commerce, POS, workforce, customer-account and Admin V2 foundations are implemented in source.
- Admin V2 consistency is considered source-complete for the known high-impact workspaces.
- Broad live/no-reload migration is closed for safe read-side flows; mutations remain server-authoritative.
- Production remains unchanged.

### What is completed
- Commerce hardening and safe deploy/rollback foundations.
- Shipping Engine V1.
- Online-payment stock reservation V1.
- Returns / RMA V1.
- POS / Cashier Foundation, receipt printing, customer attach, hold/resume and manager shift review.
- Barcode/SKU and purchase/inventory receiving foundations.
- Workforce Foundation, scheduling, attendance/corrections, leave and Payroll Foundation V1.
- Customer profile/password/address-book foundation.
- Roles & Permissions V2 + explicit Admin role hardening.
- Analytics, Branding, Categories, Catalog, Commerce Settings and Admin V2 consistency sweeps.
- Shared Admin Page Header / Stat Card / Section Tabs / switch / RTL / confirmation contracts.


### Development continuation decision — 2026-09-25
- Consolidated QAS acceptance remains required before Production, but manual acceptance is intentionally deferred while ordered source development continues.
- Current source slice: Growth Workspace V2, following the recorded UI/UX concern that the Growth area was crowded, inconsistent and still mixed EN/AR.
- Growth source checkpoint: `f32fba8a`; CI and authenticated QAS visual acceptance remain separate gates.
- New ideas continue to be recorded and placed into the roadmap by dependency/priority rather than interrupting the active slice unless they are blockers, regressions or security issues.

### Current objective
Run the consolidated authenticated QAS acceptance pass on the operator-confirmed QAS deployment of `v42-clean-baseline`.

### QAS deployment checkpoint
- QAS deployment is operator-confirmed complete on 2026-09-25.
- Deployed source commit: `899e6410331543fa3c2a807c788ccf4d066a25f5` (`899e6410`).
- QAS URL: `https://v42.tag-marketplace.com`.
- First deployment attempt stopped safely during route verification because duplicate invalid frontend return routes referenced a non-imported `FrontendReturnController`; source was fixed before retry.
- Second attempt stopped safely during the Blade namespace preflight because Inventory, Payment details, and Purchases still contained corrupted namespace references; all were corrected before the successful deployment.
- Added `BladeNamespacePreflightTest` to guard against recurrence of the corrupted Blade namespace pattern.
- Production remains unchanged.

### QAS acceptance priorities
1. Admin shell/navigation, EN/AR/RTL, responsive layout.
2. Categories / Brands / Attributes / Products CRUD and list interactions.
3. Coupons / Promotions / Suppliers create-edit flows.
4. Payments + Payment Settings + Shipping Methods/Zones/Rates.
5. Returns / RMA workflows.
6. POS sale / receipt / customer / hold-resume / shift review.
7. Workforce Employees / Schedule / Attendance Corrections / Leave / Payroll pages.
8. Customer account / addresses / My Orders / Notifications.
9. Analytics / Branding / Notification Center / WhatsApp settings.

### Remaining product work after QAS
- Storefront UI/UX polish and mobile/RTL pass.
- Deeper theme/preset redesign.
- Real CSV import execution pipeline.
- Online order invoice / printable invoice.
- Verified reviews/moderation.
- Delivery operations V3.
- Workforce V2 policy-dependent work.
- Tax/VAT only after explicit jurisdiction/business policy.
- Later Laravel/platform modernization and broader E2E/static-analysis coverage.

### Release rule
- QAS is now refreshed to `899e6410` for consolidated acceptance.
- Production stays unchanged until consolidated QAS acceptance and remaining operational release gates are explicitly cleared.

### Reference
See `docs/PROJECT_CHECKPOINT_2026-09-25.md` for the detailed checkpoint and remaining roadmap.


### Latest QAS verification note
- Media-root regression is verified resolved in QAS.
- Category list/edit images now render correctly after the isolated QAS public-root fix and one-time uploads synchronization.
- Continue with the remaining consolidated QAS acceptance backlog; do not reopen the media issue unless it regresses.


## 2026-09-26 — Green Growth closure checkpoint

### Verified source / CI state
- Working branch remains `v42-clean-baseline`.
- Latest verified green source HEAD: `9526d27537f7e5268422a9422a450af87242edbb` (`9526d275`).
- GitHub Actions run `36208265474` completed successfully on that exact HEAD.
- This is the current source baseline for continuation unless a newer branch commit is verified.
- Production remains unchanged.

### QAS separation
- Operator confirmed a QAS deployment earlier in this session from the prior green baseline `5e2a393abfa9e7773846a463ccd674afe717d0e3`.
- Growth commits after `5e2a393a`, including the bounded-insight and CRUD-return-flow changes through `9526d275`, are source/CI verified but are **not yet recorded as deployed to QAS**.
- Do not assume QAS contains `9526d275` until the operator explicitly deploys and confirms it.

### Growth Workspace closure progress
- Content lists are paginated independently: campaigns, automation rules, templates, audience segments and experiments.
- Operations lists are paginated independently: deliveries, trigger logs and message logs.
- Insights experiment performance is paginated.
- Attribution, cohort, predictive and adaptive insight reads are database-bounded; predictive/adaptive top-row reads now request exactly the 5 rows displayed by the UI.
- `GrowthWorkspaceV2Test` guards the pagination/bounded-read contract.
- Growth CRUD create/update flows now return to `Content & Journeys` and the relevant module anchor instead of dumping the operator back on Overview.
- Regression coverage guards the Growth journey return flow.
- Latest Growth closure commits:
  - `19fbb152` — align Growth insight query bounds.
  - `3f46148f` — guard Growth insight result bounds.
  - `84011ac4` — keep Growth CRUD in journey workspace.
  - `9526d275` — guard Growth journey return flow.
- Remaining acceptance is targeted authenticated QAS EN/AR/RTL/responsive/functional review, not another broad source redesign unless that review finds a real regression.

### Newly recorded roadmap item — Social sign-in
- Customer social login is **not implemented yet**.
- Current authentication remains standard Laravel `Auth::routes()`; the repository currently has no Laravel Socialite dependency and no Google/Facebook/Apple OAuth routes/controllers.
- Future Customer Account / Authentication slice: configurable social sign-in, with Google as the natural first provider, Apple important for the planned iOS/mobile product, and Facebook optional based on product need.
- Provider enable/disable and credentials must be Admin-configurable and handled securely.
- This is recorded for later and must not interrupt the current close-existing-work-first sequence.

### Working rule reaffirmed
- Close existing in-progress modules to production-grade quality before starting unrelated new features, unless a new finding is a blocker, regression, security issue or prevents avoidable rework.
- New useful ideas should be recorded in the roadmap and picked up in dependency/priority order.

