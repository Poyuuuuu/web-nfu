$ErrorActionPreference = 'Stop'
$destination = 'C:\xampp\htdocs\web-nfu'
New-Item -ItemType Directory -Path $destination -Force | Out-Null
foreach ($item in @('process-optimization.html','index.html','analytics.html','machine-connect.html','production-history.html','precision-tracking.html','assets','api')) {
 Copy-Item -LiteralPath (Join-Path $PSScriptRoot $item) -Destination $destination -Recurse -Force
}
Write-Host 'Website: http://localhost/web-nfu/'
