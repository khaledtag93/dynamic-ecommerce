#!/usr/bin/env python3
"""Pure offline release evidence gate. Never executes SSH or changes a host.
Facts are attestations, not proof or authorization. Even all green is REVIEW_READY_ONLY.
"""
import json,re,sys
def assess(f):
    blockers=[]
    sha=f.get("candidate_sha")
    if not isinstance(sha,str) or not re.fullmatch(r"[0-9a-f]{40}",sha) or any(f.get(k)!=sha for k in ("ci_sha","qas_sha","main_sha")):
        blockers.append("exact_release_lineage")
    recovery=f.get("recovery_sha")
    if not isinstance(recovery,str) or not re.fullmatch(r"[0-9a-f]{40}",recovery) or any(f.get(k)!=recovery for k in ("current_runtime_sha","bundle_sha","tested_recovery_sha")):
        blockers.append("exact_recovery_lineage")
    for k in ("clean_install","sanitized_upgrade","full_ci","qas_acceptance","license_clearance","scope_approved","protected_restore","rpo_rto_agreed","writers_quiesced","pinned_host_identity","worker_scheduler_health","incident_clear","owner_release_approval"):
        if f.get(k) is not True: blockers.append(k)
    if f.get("target")!="production" or f.get("branch")!="main": blockers.append("target_scope")
    return {"status":"BLOCKED" if blockers else "REVIEW_READY_ONLY","blockers":blockers,"execution_authorized":False}
if __name__=="__main__":
    try:
        f=json.load(sys.stdin)
        if not isinstance(f,dict): raise ValueError()
        print(json.dumps(assess(f),sort_keys=True))
    except (ValueError,TypeError): sys.exit(2)
