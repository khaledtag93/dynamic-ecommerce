#!/usr/bin/env bash
# No production command or network access: run the actual helper with synthetic state and stubs.
set -Eeuo pipefail
umask 077
ROOT="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)"
source "$ROOT/ops/production-recovery-guard.sh"
tmp="$(mktemp -d)"
trap 'rm -rf -- "$tmp"' EXIT
APP_DIR="$tmp/app"; LOG_DIR="$tmp/log"; mkdir "$APP_DIR" "$LOG_DIR"
INCIDENT_FILE="$LOG_DIR/production-recovery-required"
BUILD_ID=synthetic
INCIDENT_OWNED=0
PHP_BIN=stub_php
HEALTHCHECK_URL=http://invalid.example.test
TRACE="$tmp/trace"
DOWN_STATUS=0
HTTP_STATUS=503
log() { printf '%s\n' "$*"; }
stub_php() { printf '%s\n' "$*" >> "$TRACE"; [[ "$*" = 'artisan down --retry=60' ]] && return "$DOWN_STATUS"; return 97; }
curl() { printf '%s' "$HTTP_STATUS"; }
test_case() { printf 'RECOVERY_CHECK %s PASS\n' "$1"; }

production_guard_lock
production_guard_fail 1 preflight
[[ ! -e "$INCIDENT_FILE" && ! -e "$TRACE" ]]
test_case preflight_no_mutation
# Independent lock acquisition must fail while this process owns it.
if (exec 9>&-; production_guard_lock); then exit 11; fi
test_case exclusive_lock
production_guard_begin
production_guard_phase migration
grep -q '^phase=migration$' "$INCIDENT_FILE"
production_guard_fail 7 migration
grep -q '^failed_phase=migration$' "$INCIDENT_FILE"
grep -q '^exit=7$' "$INCIDENT_FILE"
test_case failed_migration_preserves_incident
HTTP_STATUS=200
if production_guard_fail 8 final_health; then exit 12; fi
test_case failed_health_not_claimed_isolated
DOWN_STATUS=1
if production_guard_fail 9 public_sync; then exit 13; fi
test_case failed_maintenance_not_claimed_isolated
[[ "$(sort -u "$TRACE")" = 'artisan down --retry=60' ]]
test_case no_reopen_or_automatic_restore
# Simulate a new operator process AFTER the original lease ends.
exec 9>&-
if (production_guard_lock); then exit 14; fi
test_case persistent_incident_blocks_retry
# Synthetic cleanup only; not a real incident-clear operation.
rm -- "$INCIDENT_FILE"
INCIDENT_OWNED=0
DOWN_STATUS=0
HTTP_STATUS=503
production_guard_lock
production_guard_begin
production_guard_phase final_health
production_guard_complete
[[ ! -e "$INCIDENT_FILE" && "$INCIDENT_OWNED" = 0 ]]
test_case successful_completion_clears_own_marker
# Legacy entry points exit before touching any host path. No valid production execution is invoked.
for script in deploy.sh rollback.sh; do
    set +e
    output="$(bash "$ROOT/$script" 2>&1)"
    code=$?
    set -e
    [[ "$code" = 78 && "$output" = *BLOCKED* ]]
done
test_case legacy_mutations_blocked
set +e
output="$(bash "$ROOT/rollback-prod.sh" 20261001_120000_abcdef0 --execute 2>&1)"
code=$?
set -e
[[ "$code" != 0 && "$output" = *'Production restore is blocked'* ]]
test_case unqualified_restore_blocked
printf 'RECOVERY_GUARD=PASS\n'
