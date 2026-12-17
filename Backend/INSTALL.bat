@echo off
title MU Dorm - Install
echo MU Dorm - installing on this computer (WampServer must be running, green icon).
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0install.ps1" %*
echo.
pause
