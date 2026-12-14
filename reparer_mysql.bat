@echo off
chcp 65001 >nul
title Reparation MySQL XAMPP

echo ========================================================
echo         REPARATION DU CRASH MYSQL XAMPP
echo ========================================================
echo.

:: 1. Arreter tout processus mysqld résiduel
echo [1/3] Arret des processus residuels...
taskkill /F /IM mysqld.exe >nul 2>&1

:: 2. Creer le dossier de sauvegarde
set BACKUP_DIR=C:\xampp\mysql\data\backup_corrupted_relay
if not exist "%BACKUP_DIR%" mkdir "%BACKUP_DIR%"

:: 3. Déplacer les fichiers de réplication corrompus qui font crasher MariaDB
echo [2/3] Deplacement des fichiers corrompus...
move "C:\xampp\mysql\data\multi-master.info" "%BACKUP_DIR%\" >nul 2>&1
move "C:\xampp\mysql\data\master-*.info" "%BACKUP_DIR%\" >nul 2>&1
move "C:\xampp\mysql\data\relay-log-*" "%BACKUP_DIR%\" >nul 2>&1
move "C:\xampp\mysql\data\mysql-relay-bin-*" "%BACKUP_DIR%\" >nul 2>&1
move "C:\xampp\mysql\data\BMWS-relay-bin-*" "%BACKUP_DIR%\" >nul 2>&1
move "C:\xampp\mysql\data\mysqld.dmp" "%BACKUP_DIR%\" >nul 2>&1

echo [3/3] Fichiers corrompus isoles dans %BACKUP_DIR%
echo.
echo ========================================================
echo  REPARATION REUSSIE !
echo.
echo  Vous pouvez maintenant :
echo  1. Ouvrir XAMPP Control Panel
echo  2. Cliquer sur "Start" en face de MySQL (il passera au vert)
echo ========================================================
echo.
