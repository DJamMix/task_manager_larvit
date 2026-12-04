$ErrorActionPreference = "Stop"
$ScriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$OutDir = Join-Path $ScriptDir "build\bin"
New-Item -ItemType Directory -Force -Path $OutDir | Out-Null

Push-Location (Join-Path $ScriptDir "frontend")
npm run build
if ($LASTEXITCODE -ne 0) { Pop-Location; exit $LASTEXITCODE }
Pop-Location

docker buildx build `
  --file (Join-Path $ScriptDir "Dockerfile.linux") `
  --target export `
  --output "type=local,dest=$OutDir" `
  $ScriptDir

if ($LASTEXITCODE -ne 0) {
  Write-Error "Docker build failed with exit code $LASTEXITCODE"
  exit $LASTEXITCODE
}

Write-Host "Linux binary built at: $OutDir\CrewDevTaskManager-linux-amd64"
