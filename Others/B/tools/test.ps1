[CmdletBinding()]
param(
    [string]$Service,
    [switch]$Lint,
    [string]$Report,
    [string]$MysqlBin,
    [string]$ReleaseDir,
    [string]$PdfRuntimeZip,
    [string]$Php = 'php'
)
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$phpCommand = Get-Command $Php -ErrorAction Stop
$arguments = @((Join-Path $PSScriptRoot 'test.php'))
if ($Service) { $arguments += '--service=' + $Service }
if ($Lint) { $arguments += '--lint' }
if ($Report) { $arguments += '--report=' + $Report }
if ($MysqlBin) { $arguments += '--mysql-bin=' + $MysqlBin }
if ($ReleaseDir) { $arguments += '--release-dir=' + $ReleaseDir }
if ($PdfRuntimeZip) { $arguments += '--pdf-runtime-zip=' + $PdfRuntimeZip }
& $phpCommand.Source @arguments
exit $LASTEXITCODE
