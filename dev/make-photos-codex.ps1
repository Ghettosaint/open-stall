# Draws the demo shops' photos with the Codex app's image generation, one at a time.
# Reads dev/photos.json and writes demo-shop/agwp-demo-shop/photos/<name>.png.
# A photo that already exists is skipped, so the script can run again after a stop.
#
# Usage: powershell -File dev/make-photos-codex.ps1

$ErrorActionPreference = "Stop"
$root = Split-Path -Parent $PSScriptRoot
$out = Join-Path $root "demo-shop\agwp-demo-shop\photos"
# The command-line codex.exe is in app\resources; app\Codex.exe is the desktop app.
$codex = Join-Path (Get-AppxPackage -Name "OpenAI.Codex").InstallLocation "app\resources\codex.exe"
if (-not (Test-Path $codex)) { throw "codex.exe not found at $codex" }
$photos = Get-Content (Join-Path $PSScriptRoot "photos.json") -Raw -Encoding UTF8 | ConvertFrom-Json

foreach ($photo in $photos) {
    $file = Join-Path $out ($photo.name + ".png")
    if (Test-Path $file) { Write-Output "skip  $($photo.name)"; continue }
    New-Item -ItemType Directory -Force (Split-Path $file) | Out-Null
    $shape = if ($photo.width -gt $photo.height) { "Landscape 16:9" } else { "Portrait 4:5" }
    $prompt = @"
Generate one image with your image generation tool and save it as the file $($photo.name).png in the current folder (create the folder if needed). $shape. Do nothing else and change no other files.

Image: $($photo.prompt)

When done, reply with the file path only.
"@
    $start = Get-Date
    # Codex prints notes such as "Reading additional input from stdin..." on stderr, which
    # Windows PowerShell treats as an error under "Stop". Give it an empty stdin and keep going.
    $ErrorActionPreference = "Continue"
    "" | & $codex exec --ephemeral --skip-git-repo-check -s workspace-write -C $out $prompt *> $null
    $ErrorActionPreference = "Stop"
    $seconds = [int]((Get-Date) - $start).TotalSeconds
    if (Test-Path $file) { Write-Output "made  $($photo.name) in $seconds s" } else { Write-Output "FAIL  $($photo.name) after $seconds s" }
}
