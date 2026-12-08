#!/usr/bin/env python3
"""Offline staged recovery bundle. Never connects to a database or deploys to a host.
Input must be a trusted, quiesced, private directory prepared by an authorized operator.
No symlink dereference, no overwrite, no source collection, no secret output.
"""
import argparse, hashlib, json, os, re, shutil, stat, sys
from pathlib import Path
MANIFEST = "manifest.json"
REQUIRED_DIRS = ("code", "config", "media")
def private_root(path):
    if path.is_symlink() or not path.is_dir() or path.resolve() != path.absolute():
        raise ValueError("root must be a real canonical directory")
    if path.stat().st_mode & 0o077:
        raise ValueError("root must be private (0700)")
def digest(path):
    h=hashlib.sha256()
    with path.open("rb") as f:
        for chunk in iter(lambda:f.read(1024*1024),b""): h.update(chunk)
    return h.hexdigest()
def inventory(root):
    private_root(root)
    for d in REQUIRED_DIRS:
        if not (root/d).is_dir() or (root/d).is_symlink():
            raise ValueError("required recovery section missing")
    sql=root/"database.sql"
    if sql.is_symlink() or not sql.is_file() or sql.stat().st_size==0:
        raise ValueError("nonempty database.sql required")
    result={}
    for parent, dirs, files in os.walk(root,followlinks=False):
        for name in sorted(dirs+files):
            p=Path(parent)/name
            rel=p.relative_to(root).as_posix()
            if rel==MANIFEST: continue
            st=p.lstat()
            if stat.S_ISLNK(st.st_mode) or not (stat.S_ISREG(st.st_mode) or stat.S_ISDIR(st.st_mode)):
                raise ValueError("unsupported recovery entry")
            if stat.S_ISREG(st.st_mode) and st.st_nlink!=1:
                raise ValueError("hard-linked recovery file rejected")
            if st.st_mode & 0o077:
                raise ValueError("recovery entry must be private")
            result[rel]={"kind":"dir" if stat.S_ISDIR(st.st_mode) else "file","mode":stat.S_IMODE(st.st_mode)}
            if stat.S_ISREG(st.st_mode):
                result[rel].update(size=st.st_size,sha256=digest(p))
    if not any(k.startswith("code/") and v["kind"]=="file" for k,v in result.items()):
        raise ValueError("code payload missing")
    if not any(k.startswith("config/") and v["kind"]=="file" for k,v in result.items()):
        raise ValueError("config payload missing")
    return result
def seal(root, sha):
    if not re.fullmatch(r"[0-9a-f]{40}",sha): raise ValueError("exact SHA required")
    entries=inventory(root)
    with (root/MANIFEST).open("x",encoding="utf-8") as f:
        json.dump({"version":1,"source_sha":sha,"entries":entries},f,sort_keys=True,separators=(",",":"))
    return verify(root,sha)
def verify(root,sha):
    private_root(root)
    p=root/MANIFEST
    if p.is_symlink() or not p.is_file() or p.stat().st_mode & 0o077 or p.stat().st_nlink!=1:
        raise ValueError("manifest absent or not private")
    m=json.loads(p.read_text(encoding="utf-8"))
    if not isinstance(m,dict) or m.get("version")!=1 or not re.fullmatch(r"[0-9a-f]{40}",sha) or m.get("source_sha")!=sha or m.get("entries")!=inventory(root):
        raise ValueError("bundle identity or inventory mismatch")
    return m
def restore(root,target,sha):
    expected=verify(root,sha)
    private_root(target.parent)
    if root.resolve()==target.resolve() or root.resolve() in target.resolve().parents or target.resolve() in root.resolve().parents:
        raise ValueError("overlapping recovery paths")
    # Exclusive new directory, never overlay an existing/live path.
    target.mkdir(mode=0o700)
    for child in root.iterdir():
        dst=target/child.name
        if child.is_dir(): shutil.copytree(child,dst,symlinks=True)
        else: shutil.copy2(child,dst,follow_symlinks=False)
    if verify(target,sha)!=expected: raise ValueError("restored bundle mismatch")
    return expected
def main():
    os.umask(0o077)
    p=argparse.ArgumentParser()
    p.add_argument("action",choices=["seal","verify","restore"])
    p.add_argument("root",type=Path)
    p.add_argument("sha")
    p.add_argument("--target",type=Path)
    a=p.parse_args()
    try:
        if a.action=="seal": m=seal(a.root,a.sha)
        elif a.action=="verify": m=verify(a.root,a.sha)
        else:
            if a.target is None: raise ValueError("new target required")
            m=restore(a.root,a.target,a.sha)
        print("BUNDLE_"+a.action.upper()+"=PASS entries="+str(len(m["entries"])))
    except (OSError,ValueError,TypeError,KeyError):
        print("BUNDLE_REJECTED: identity, privacy, integrity or destination precondition failed",file=sys.stderr)
        return 1
    return 0
if __name__=="__main__": sys.exit(main())
