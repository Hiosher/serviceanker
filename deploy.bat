@echo off
chcp 65001 >nul
title ServiceAnker Deployment
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0deploy.ps1" %*
if %ERRORLEVEL% NEQ 0 (
    echo.
    echo --------------------------------------------------
    echo Deployment fehlgeschlagen oder abgebrochen.
    echo Deployment failed or was aborted.
    echo --------------------------------------------------
    pause
    exit /b %ERRORLEVEL%
)
pause
