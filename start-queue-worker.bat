
@echo off
cd /d C:\laragon\www\EWebsite

:restart
C:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe artisan queue:work database --sleep=3 --tries=1 --timeout=60

timeout /t 5 /nobreak >nul
goto restart
