# PROJECT RULES
## Dynamic E-commerce System — Official Development Guidelines

### 1) Stability First
- Any new change must not break working features.
- Preserve system stability before adding new functionality.
- Refactors must be careful, incremental, and validated.

### 2) Git Is the Source of Truth
- Starting with V42, the canonical project state lives in the Git repository.
- Do not create a new project folder for every version as the normal workflow.
- Use commits, branches, tags, and releases for history and rollback.
- ZIP packages are optional backups/handoffs, not the development source of truth.

### 3) Multi-language (Arabic / English)
- Every new feature must support Arabic and English.
- Any old untranslated area should be translated when touched.
- Use a unified translation system, not hardcoded UI text.

### 4) Dynamic & Reusable System
- Do not build features specifically for one niche only.
- Keep everything generic and reusable across store types.
- Support dynamic attributes such as color, size, weight, flavor, etc.

### 5) Clean Architecture
- Keep a clear separation between controllers and services.
- Avoid heavy business logic in Blade views.
- Reuse code instead of duplicating logic.

### 6) Performance Matters
- Prefer AJAX / Livewire / live updates where useful.
- Reduce unnecessary full-page reloads.
- Think about speed from the start.

### 7) Growth-first Mindset
- For each feature, ask whether it improves conversion, revenue, operations, reliability, or maintainability.
- Do not add features for appearance only.
- Prioritize measurable business impact.

### 8) Step-by-step Phases
- Work phase by phase.
- Each phase must be stable before moving to the next.
- Do not jump randomly across the roadmap.

### 9) Full Project Awareness
- All work must align with the master plan.
- Avoid isolated features that do not fit the system.
- Every addition should connect to the wider platform.

### 10) Test Before Moving
- Validate each phase before continuing.
- Use demo data when useful.
- Confirm stability before progressing.

### 11) Admin Control
- Any system such as growth, messaging, or automation should support ON/OFF control where operationally appropriate.
- Admin should be able to enable or disable safely.

### 12) Modular System
- Build each feature as a module-oriented unit.
- Make it easy to add, remove, or adjust later.

### 13) Mobile-ready Mindset
- Design features with future API/mobile support in mind.
- Keep long-term mobile expansion possible.

### 14) Documentation Is Part of Done
- Important status and decisions must be stored inside the project docs.
- Update `PROJECT_MASTER_STATUS.md` and `CURRENT_PHASE.md` with meaningful project changes.
- Do not depend on chat history as the only project record.

### 15) Environment & Secrets Policy
- `.env`, private keys, passwords, API secrets, and production credentials must never be committed to Git.
- Keep real values only in local/server environments or approved secret stores such as GitHub Actions Secrets.
- `.env.example` and `.env.production.example` contain names/placeholders only.
- Any credential that has been exposed in public Git history must be rotated.

### 16) Production Change Control
- Production deploys must start from a known Git commit on `main`.
- Create/confirm a recoverable backup before production changes.
- Verify the application after deploy.
- Use rollback when verification fails; database migrations/data changes need their own rollback plan.

### 17) Global Foundation Before Page Closure
- Before the full page-by-page pass, harden shared foundations once: Admin shell, Storefront shell, design tokens/components, forms, feedback states, responsive behavior, bilingual/RTL rules, motion, accessibility and Livewire interaction conventions.
- Fix a shared defect at the shared layer instead of repeating local patches across pages.

### 18) Strict Page Closure / Definition of Done
- Treat every Admin and Customer page as a production closure milestone.
- A page is not CLOSED until every relevant dimension has been reviewed and known issues are resolved: product completeness, UI/UX, information architecture, section/action placement, EN/AR/RTL, responsive/mobile behavior, accessibility, security/permissions, validation, loading/empty/error/success states, performance, help/onboarding, maintainability, automated regression coverage and QAS acceptance.
- Reopen a CLOSED page only for a genuinely new requirement or a newly discovered regression/bug, not deferred polish.

### 19) Livewire 4 Interaction Standard
- Actively use Livewire 4 or an equivalent progressive live pattern to remove unnecessary full-page reloads, scroll jumps and lost UI state.
- Prefer immediate server-confirmed calculations, live search/autocomplete, filters, pagination, inline actions and partial updates while preserving server authority for money, stock, permissions and destructive operations.
- Preserve the user's useful context where possible: scroll position, focus, filters, pagination and open workspace state.

### 20) Customer Experience Is First-Class
- Storefront/Customer pages have the same quality priority as Admin pages because they directly shape merchant customer trust and conversion.
- Existing layouts may be simplified, reorganized, replaced or rebuilt when that materially improves clarity, visual quality, responsiveness, trust or conversion.
- Remove prototype-like, noisy or unnecessary UI even when technically functional.

### 21) Completion Before Expansion
- During this pass, new ideas are recorded but do not interrupt closure unless they are blockers, regressions, security issues, direct dependencies or prevent imminent rework.
- Help and onboarding should explain unfamiliar flows proactively with contextual guidance, examples, useful validation messages and meaningful empty states.

### 22) Buyer-grade Evidence and Honest Scope
- Maintain an inventory of actual pages, roles, variants and business journeys. Each CLOSED page needs exact source/CI/QAS evidence, EN/AR + responsive/keyboard checks, relevant permission and failure-path checks, and no known blocking defect in its active scope.
- Test cross-page money/stock/identity workflows, clean install and upgrade/restore separately from page appearance. Keep implemented, source-verified, QAS-accepted, Production-verified and planned claims distinct.
- Prepare reproducible documentation and repeatable checks for independent developer, tester and AI-assisted review. Do not promise a zero-defect score or describe future SaaS/mobile/social/payment capabilities as complete without proof.

### 23) Fast, Reliable Collaboration
- Work in coherent, reviewable batches; use focused reads and bounded tool output, then verify the latest batch HEAD in CI. Save meaningful decisions, defects and next actions to the repository as work progresses.
- Record source, CI, QAS and Production state separately at each checkpoint. During a long session, give concise progress updates. Before changing chat, provide a self-contained handoff pointing to the current commit and `docs/NEW_CHAT_HANDOFF_2026-09-26.md`.
- A chat handoff or an asynchronous CI run never counts as acceptance; record the actual result before changing a closure status.

### 24) Assistant-led Testing and Business-Flow Acceptance — Standing Agreement
- Make automated testing and QAS verification the **default responsibility of the assistant**, not a repetitive task delegated to the product owner. This applies to every current and future Flowra module, including Admin, Storefront, POS, Workforce, HR, Payroll, financial flows and SaaS.
- Before implementation, define representative end-to-end scenarios and failure paths. Implement and run unit/integration/regression, permission/ownership, data-integrity, cross-module and CI checks, followed by QAS smoke and authorized browser automation whenever usable.
- Set up safe, isolated **demo personas and datasets** for realistic employee/manager/finance/customer/tenant scenarios; never treat live user, medical, salary or real-payment data as disposable test fixtures.
- Use authenticated browser automation (e.g. Playwright, where available), screenshots and role-specific journeys for QAS EN/AR, RTL, mobile and interactive acceptance. If necessary tools, test accounts or visual access are missing, clearly report BLOCKED rather than claim PASS; request only the smallest targeted owner check.
- Keep product owner involvement primarily for business policy decisions, usability judgments, legally regulated signoff and final acceptance, with documented exceptions for account authorization and true external-provider confirmations.
- Never close a phase based only on CI Green, a page HTTP 200, migration success or test count. Closure requires evidence for business outcomes and applicable QAS/role/visual checks on the exact revision.
- Follow the authoritative [assistant-led QA and acceptance charter](docs/ASSISTANT_LED_QA_AND_ACCEPTANCE_CHARTER_2026-10-14.md). It governs testing responsibilities, status truth, safety, fixtures, evidence and defect management for all coherent slices. Do not rewrite completed work without an observed defect.

### 25) One-click Next Step & Tool-First Collaboration
- **Outcome & rationale summary:** end each meaningful Flowra work checkpoint with a concise, plain-language recap: what was actually changed or verified, why it was needed (problem, business value or improvement), the actual result/evidence, and any remaining blocker or untouched environment. Distinguish completed work from pending checks; do not claim acceptance without proof.
- **Roadmap-driven continuation:** immediately after the summary, offer one recommended, actionable continuation with a clickable button where supported. Derive it from the canonical approved Commercial V1 roadmap, current phase, verified HEAD/CI, dependencies, outstanding gates and owner authorization boundaries. Explain briefly why it is the right next step; finish or verify the current slice first, avoid speculative expansion and do not bypass required approvals. If blocked, the next action is the smallest legitimate unblock or verification, not a new workstream.
- For long collaborative Flowra development sessions, end each meaningful checkpoint with **one clearly labeled actionable next step**; when the chat UI supports interactive controls, provide a clickable next-step action that submits the precise continuation instruction. Otherwise provide a short copy-ready instruction.
- Make next-action prompts specific: identify the current verified commit, workstream, target environment, verification gates and what must remain untouched. Do not present a decorative/inert button or imply it schedules independent background work.
- Favor purpose-built capabilities when genuinely beneficial: copy-ready full-file code blocks, linked evidence and diffs, searchable source/connected tools, automated tests, screenshots/visual review, browser automation where actually available, and progress/checkpoint documents. Use tools for real output rather than UI novelty.
- Preserve a tight **one coherent slice per continuation**, with options only when there is an actual user decision. Never replace assistant-led execution with a button that makes the owner manually do the technical work.
- If a capability is unavailable, blocked or unsafe, say so and give the next safe action instead of implying the button can bypass the blocker.
