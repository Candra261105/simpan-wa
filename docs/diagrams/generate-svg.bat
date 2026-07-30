@echo off
REM ===================================================================
REM Script untuk generate gambar SVG dari PlantUML diagrams
REM Memerlukan: Java JRE dan plantuml.jar
REM SVG format lebih baik untuk web dan scalable
REM ===================================================================

echo ========================================
echo  PlantUML SVG Generator
echo  Cortex PST Activity Diagrams
echo ========================================
echo.

REM Cek apakah Java terinstall
java -version >nul 2>&1
if %errorlevel% neq 0 (
    echo [ERROR] Java tidak ditemukan!
    echo Silakan install Java terlebih dahulu.
    echo Download: https://www.java.com/download/
    pause
    exit /b 1
)

echo [INFO] Java ditemukan.
echo.

REM Cek apakah plantuml.jar ada
if not exist "plantuml.jar" (
    echo [INFO] plantuml.jar tidak ditemukan.
    echo [INFO] Downloading plantuml.jar...
    echo.
    
    REM Download plantuml.jar menggunakan PowerShell
    powershell -Command "& {Invoke-WebRequest -Uri 'https://github.com/plantuml/plantuml/releases/download/v1.2024.3/plantuml-1.2024.3.jar' -OutFile 'plantuml.jar'}"
    
    if exist "plantuml.jar" (
        echo [SUCCESS] plantuml.jar berhasil didownload.
    ) else (
        echo [ERROR] Gagal mendownload plantuml.jar
        echo Silakan download manual dari: https://plantuml.com/download
        pause
        exit /b 1
    )
)

echo.
echo [INFO] Generating SVG images...
echo.

REM Generate SVG untuk semua file .puml
for %%f in (*.puml) do (
    echo [PROCESSING] %%f
    java -jar plantuml.jar -tsvg "%%f"
)

echo.
echo ========================================
echo [SUCCESS] Semua diagram berhasil di-generate!
echo ========================================
echo.
echo File SVG tersimpan di folder ini.
echo.

REM Buka folder output
explorer .

pause
