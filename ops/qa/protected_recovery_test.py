#!/usr/bin/env python3
import os, tempfile, pathlib, subprocess, sys, json, hashlib
sys.path.insert(0,str(pathlib.Path(__file__).resolve().parents[1]))
from recovery_bundle import seal,verify,restore
from release_review import assess
os.umask(0o077)
SHA="a"*40
def reject(fn):
    try: fn()
    except (OSError,ValueError): return
    raise AssertionError("unsafe operation accepted")
with tempfile.TemporaryDirectory() as tmp:
    p=pathlib.Path(tmp); b=p/"bundle"; b.mkdir()
    for d in ("code","config","media"): (b/d).mkdir()
    (b/"code"/"app.php").write_text("synthetic source")
    (b/"config"/".env").write_text("APP_ENV=testing")
    (b/"media"/"item.bin").write_bytes(b"synthetic media")
    (b/"database.sql").write_text("SELECT 1;")
    expected=seal(b,SHA); assert verify(b,SHA)==expected
    restored=p/"new-restore"; assert restore(b,restored,SHA)==expected
    reject(lambda:restore(b,restored,SHA)); reject(lambda:restore(b,b/"nested",SHA)); reject(lambda:verify(b,"b"*40))
    (b/"media"/"item.bin").write_bytes(b"changed")
    reject(lambda:verify(b,SHA))
    (b/"media"/"item.bin").write_bytes(b"synthetic media")
    (b/"media"/"unexpected").write_text("extra")
    reject(lambda:verify(b,SHA)); (b/"media"/"unexpected").unlink()
    (b/"media"/"link").symlink_to("/etc/passwd")
    reject(lambda:verify(b,SHA)); (b/"media"/"link").unlink()
    (b/"config"/".env").chmod(0o644)
    reject(lambda:verify(b,SHA)); (b/"config"/".env").chmod(0o600)
    assert verify(b,SHA)==expected
    print("BUNDLE_FAULT_TESTS=PASS")
fields=("clean_install","sanitized_upgrade","full_ci","qas_acceptance","license_clearance","scope_approved","protected_restore","rpo_rto_agreed","writers_quiesced","pinned_host_identity","worker_scheduler_health","incident_clear","owner_release_approval")
f={k:True for k in fields}; f.update({k:SHA for k in ("candidate_sha","ci_sha","qas_sha","main_sha")}); f.update({k:"b"*40 for k in ("recovery_sha","current_runtime_sha","bundle_sha","tested_recovery_sha")}); f.update(target="production",branch="main")
assert assess(f)=={"status":"REVIEW_READY_ONLY","blockers":[],"execution_authorized":False}
for k in fields:
    assert assess(dict(f,**{k:False}))["status"]=="BLOCKED"
assert assess(dict(f,qas_sha="b"*40))["status"]=="BLOCKED"
assert assess(dict(f,bundle_sha=SHA))["status"]=="BLOCKED"
assert assess(dict(f,branch="ops-control"))["status"]=="BLOCKED"
assert assess({})["status"]=="BLOCKED"
print("RELEASE_REVIEW_FAULT_TESTS=PASS")
