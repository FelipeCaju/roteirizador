@echo off
REM Inicia os processos do XAMPP sem manter uma janela de terminal aberta.
start "XAMPP 8.2 Apache" /min "C:\xampp82\apache\bin\httpd.exe" -d "C:\xampp82\apache" -f "C:\xampp82\apache\conf\httpd.conf"
start "XAMPP 8.2 MySQL" /min "C:\xampp82\mysql\bin\mysqld.exe" --defaults-file="C:\xampp82\mysql\bin\my.ini" --standalone
