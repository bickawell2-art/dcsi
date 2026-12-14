@echo off
chcp 65001 >nul
title Arret des services DCSI

echo Arret d'Apache et MySQL en cours...
taskkill /F /IM httpd.exe >nul 2>&1
taskkill /F /IM mysqld.exe >nul 2>&1
echo [OK] Services Apache et MySQL arretes.
timeout /t 3 >nul

