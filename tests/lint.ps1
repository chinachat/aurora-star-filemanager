# PHP 语法检查：对插件内全部 .php 文件执行 php -l
# 用法（仓库根目录）：powershell -File dsh-file-manager/tests/lint.ps1

$ErrorActionPreference = 'Stop'

$pluginDir = Split-Path -Parent $PSScriptRoot
$php       = Join-Path (Split-Path -Parent $pluginDir) 'tools\php\php.exe'

if (-not (Test-Path $php)) {
    Write-Error "找不到 PHP：$php"
    exit 1
}

$files = Get-ChildItem -Path $pluginDir -Recurse -Filter *.php | Sort-Object FullName
$failed = 0

foreach ($file in $files) {
    $output = & $php -l $file.FullName 2>&1
    if ($LASTEXITCODE -ne 0) {
        $failed++
        Write-Host "FAIL  $($file.FullName)" -ForegroundColor Red
        Write-Host ($output -join "`n")
    }
}

Write-Host ("检查 {0} 个文件，失败 {1} 个" -f $files.Count, $failed)

if ($failed -gt 0) {
    exit 1
}
