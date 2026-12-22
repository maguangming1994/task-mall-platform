@echo off
chcp 65001 >nul
cd /d "%~dp0.."
python scripts\switch-wechat-mini-web.py %*
if errorlevel 1 pause
