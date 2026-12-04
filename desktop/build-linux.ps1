$ErrorActionPreference = "Stop"
$ScriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$OutDir = Join-Path $ScriptDir "build\bin"
New-Item -ItemType Directory -Force -Path $OutDir | Out-Null

docker buildx build `
  --file (Join-Path $ScriptDir "Dockerfile.linux") `
  --target export `
  --output "type=local,dest=$OutDir" `
  $ScriptDir

Write-Host "Linux binary built at: $OutDir\CrewDevTaskManager-linux-amd64"
