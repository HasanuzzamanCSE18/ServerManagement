@echo off
set PHP_EXE=C:\xampp\php\php.exe
set SCRIPT=C:\xampp\htdocs\ServerManagement\cron\backup_database.php
set LOGFILE=C:\xampp\htdocs\ServerManagement\cron\logs\cron.log

"%PHP_EXE%" "C:\xampp\htdocs\ServerManagement\cron\rotate_log.php"

echo. >> "%LOGFILE%"
echo ===== %date% %time% (database backup) ===== >> "%LOGFILE%"
"%PHP_EXE%" "%SCRIPT%" >> "%LOGFILE%" 2>&1
