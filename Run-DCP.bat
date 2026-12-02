@echo off
setlocal
set "ROOT=%~dp0"
if exist "%ROOT%DCP.exe" (
  start "" "%ROOT%DCP.exe"
) else if exist "%ROOT%dist\windows\DCP.exe" (
  start "" "%ROOT%dist\windows\DCP.exe"
) else (
  echo DCP Windows application is not built yet. Run the Windows build/install package first.
  exit /b 2
)
