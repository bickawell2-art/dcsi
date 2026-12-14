@echo off
chcp 65001 >nul
title Lancement de l'application DCSI

echo ========================================================
echo           LANCEMENT DE L'APPLICATION DCSI
echo ========================================================
echo.

:: 1. Vérifier et démarrer Apache
tasklist /FI "IMAGENAME eq httpd.exe" 2>NUL | find /I /N "httpd.exe">NUL
if "%ERRORLEVEL%"=="0" (
    echo [OK] Serveur Apache deja en cours d'execution.
) else (
    echo [..] Demarrage du serveur Apache...
    start "" /B "C:\xampp\apache\bin\httpd.exe"
)

:: 2. Vérifier et démarrer MySQL
tasklist /FI "IMAGENAME eq mysqld.exe" 2>NUL | find /I /N "mysqld.exe">NUL
if "%ERRORLEVEL%"=="0" (
    echo [OK] Base de donnees MySQL deja en cours d'execution.
) else (
    echo [..] Demarrage de MySQL / MariaDB...
    start "" /B "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini" --standalone
)

echo.
echo [..] Initialisation des services (2 secondes)...
timeout /t 2 /nobreak >nul

echo [..] Ouverture de l'application dans votre navigateur...
start http://localhost/dcsi/login.php

echo.
echo ========================================================
echo  L'application DCSI est prete dans votre navigateur !
echo   - Connexion : http://localhost/dcsi/login.php
echo   - Portail usager : http://localhost/dcsi/demande.php
echo ========================================================
echo.
timeout /t 4 >nul

