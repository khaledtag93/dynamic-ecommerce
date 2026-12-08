#!/usr/bin/env bash
# Sourced by the pinned operator deploy only. Never restore a snapshot automatically.
production_guard_lock() {
    exec 9>"$LOG_DIR/production-operation.lock" || return 1
    flock -n 9 || return 1
    [ ! -e "$INCIDENT_FILE" ]
}
production_guard_begin() {
    (set -o noclobber; printf 'release=%s\nphase=maintenance_requested\n' "$BUILD_ID" > "$INCIDENT_FILE") || return 1
    INCIDENT_OWNED=1
}
production_guard_phase() {
    [ "$INCIDENT_OWNED" = 1 ] || return 1
    printf 'phase=%s\n' "$1" >> "$INCIDENT_FILE"
}
production_guard_fail() {
    local status="$1" phase="$2" http=""
    [ "$INCIDENT_OWNED" = 1 ] || return 0
    if ! printf 'failed_phase=%s\nexit=%s\n' "$phase" "$status" >> "$INCIDENT_FILE"; then
        log "CRITICAL: incident marker update failed."
    fi
    # After reopening, writes may have occurred; workers are not proven quiescent.
    if (cd "$APP_DIR" && "$PHP_BIN" artisan down --retry=60); then
        if http="$(curl -sS -o /dev/null -w '%{http_code}' --max-time 20 "$HEALTHCHECK_URL")" && [ "$http" = 503 ]; then
            log "RECOVERY_REQUIRED: HTTP maintenance verified; no automatic restore or reopen."
            return 0
        fi
    fi
    log "CRITICAL: maintenance not verified; operator must isolate ingress and writers immediately."
    return 1
}
production_guard_complete() {
    [ "$INCIDENT_OWNED" = 1 ] || return 1
    rm -- "$INCIDENT_FILE" || return 1
    INCIDENT_OWNED=0
}
