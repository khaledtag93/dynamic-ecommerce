# Deploy Flow — release boundary and QAS readiness

This guide describes review and release preparation, not execution authorization. The historical production mutation commands were superseded by [Production recovery boundary](docs/PRODUCTION_RECOVERY_BOUNDARY.md). Legacy deploy and rollback scripts intentionally refuse execution. Do not enable them, or invoke Deploy Center or operational workflows as a substitute for an unavailable or stopped execution channel.

## Source-control workflow

- `main` remains the canonical production branch.
- Prepare and qualify an exact integrated application commit on a separate release candidate ref. A workflow-only qualification child is not a release artifact.
- Review the actual candidate versus the last verified deployed source, including application and public assets, dependencies, migrations, configuration, permission definitions, operational code and protected paths.
- Keep credentials, private environment files, customer data and host snapshots out of Git.

## QAS promotion review (not execution)

QAS is a separate experimental environment, not production. The existing owner-approved QAS-proportionate delivery policy does not confer automatic permission for a different commit. The historical role-only preflight cannot certify a later integrated release. For the new candidate:

- Establish exact source and current QAS identity, host/DB/runtime and provider isolation using an authorized channel. An old observation is not a fresh host attestation.
- Confirm exact release CI, migration/dependency differences, required public assets and configuration compatibility. An unchanged migration tree does not establish a read-only upgrade: framework boot can synchronize system permissions and roles.
- Verify scoped role changes and all existing assignments/custom grants. Stop on unexplained state drift or writes beyond the approved change.
- Establish a reviewable, host-compatible maintenance/quiescence and recovery contract, with protected configuration/data/media, known recoverability, and bounded post-checks. No broad backup waiver or automatic database restore. A quiet observation or HTTP 503 alone does not prove writers stopped.
- Preserve the stopped recovery boundary and disabled legacy execution paths. If required protection or authorized execution is unavailable, keep promotion NO-GO and continue independent source work.
- Require a separate explicit owner decision for the exact QAS candidate and approved execution scope. No production access, real provider activation, or actual role change is authorized by this guide.

## Production and operational workflows

Production release requires its own complete commercial and operational gates and operator authorization. See [Production recovery boundary](docs/PRODUCTION_RECOVERY_BOUNDARY.md) and [Protected recovery qualification](docs/PROTECTED_RECOVERY_QUALIFICATION.md). Operational workflows are maintained separately on `ops-control`; this guide does not qualify, enable, or change them.
