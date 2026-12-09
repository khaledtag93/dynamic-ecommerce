@echo off
setlocal
set "FLOWRA_PACKAGE_ROOT=%~dp0.."
set "FLOWRA_PACKAGE_NAME=%~1"
if not defined FLOWRA_PACKAGE_NAME set "FLOWRA_PACKAGE_NAME=Flowra-dev.zip"
powershell -NoProfile -NonInteractive -Command "$ErrorActionPreference='Stop'; $root=(Resolve-Path -LiteralPath $env:FLOWRA_PACKAGE_ROOT).Path; $name=$env:FLOWRA_PACKAGE_NAME; if ($name -cnotmatch '^[A-Za-z0-9][A-Za-z0-9._-]*\.zip$') { throw 'Use a simple .zip filename.' }; $output=Join-Path $root $name; if (Test-Path -LiteralPath $output) { throw 'Output already exists; choose a new filename.' }; $sha=(& git -C $root rev-parse --verify 'HEAD^{commit}'); if ($LASTEXITCODE -ne 0) { exit 1 }; $tmp=Join-Path $root ('.flowra-source.'+[guid]::NewGuid().ToString()); try { & git -C $root archive --format=zip --prefix=Flowra/ --output=$tmp $sha; if ($LASTEXITCODE -ne 0) { throw 'Git archive failed.' }; [System.IO.File]::Move($tmp,$output); Write-Output ('Created committed source archive: '+$output+' ('+$sha+')'); Write-Output 'Uncommitted and untracked files are excluded. Not a licensed commercial release.' } finally { if (Test-Path -LiteralPath $tmp) { Remove-Item -LiteralPath $tmp -Force } }"
if errorlevel 1 exit /b 1
endlocal
