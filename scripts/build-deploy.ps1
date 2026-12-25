<#
    AI LAB HUB - build the publish archive.

    Produces a zip of the files that go to the server, with forward-slash
    entry names so it unpacks correctly on Linux.

    RUN (from anywhere):
        powershell -ExecutionPolicy Bypass -File scripts/build-deploy.ps1
        powershell -ExecutionPolicy Bypass -File scripts/build-deploy.ps1 -Output deploy5.zip
        powershell -ExecutionPolicy Bypass -File scripts/build-deploy.ps1 -IncludeMarketplace -Output deploy-mp.zip

    INCLUDED (discovered dynamically, so new files are picked up automatically
    without editing this script):
      - app/*.php
      - lang/*.php (interface texts UA / EN)
      - database/schema.sql, database/seed.sql, database/migration-*.sql
      - every public/*.php (top-level only)
      - public/manifest.json, public/sw.js, public/logo.png, public/favicon.ico
      - content/blog/**.md (blog article content, read by app/blog.php)
      - public/icons/** (PWA icons)
      - public/assets/css/**, public/assets/js/**, public/assets/videos/**
      - public/assets/images/** (except the deliberate exclusions below)

    SAFETY CHECK (runs first): the build STOPS without creating an archive if the current branch
    is not main or if 'git status' shows uncommitted changes in public/ or app/.

    DELIBERATELY EXCLUDED:
      - config/            Real config with secrets is set up on the server
                           (templates in the repo: config/database.example.php,
                           config/ai-assistant.example.php)
                           EXCEPTION: config/languages.php IS included below —
                           it holds no secret (just the active-language list) and
                           the site fatal-errors without it on the server.
      - database/export_live.sql, database/export_live_full.sql   live data dumps, not code
      - database/increment_latest.sql   applied by hand via phpMyAdmin (see HOW_TO_SYNC.md), not part of a code deploy
      - database/fix-*.sql   one-off hosting patches, not standard migrations
      - public/assets/images/task-category-page.txt   working note
      - public/assets/images/logos/   user uploads from the CRM
      - public/assets/images/ads/uploads/   ad banners uploaded via the ads CRM
      - public/assets/images/marketplace/covers/   Marketplace cover images uploaded via the CRM
      - public/uploads/   legacy folder; classified-board photos now live OUTSIDE the webroot (config 'photo_dir', served by public/mp-photo.php)
      - .git/, .gitignore, README.md, deploy*.zip, scripts/
      - MARKETPLACE (until the first Marketplace release) - left out unless -IncludeMarketplace is passed:
          public/mp-*.php (CRM, author cabinet, contact/report/favorite handlers, photo delivery mp-photo.php, cron script),
          public/marketplace*.php (board, offer page, posting form, my listings, favorites, rules, solutions, category),
          public/offer.php (301 stub), public/get.php (public part),
          app/marketplace-board.php, app/marketplace-email.php, app/mpb-*.php (classified board code),
          docs/marketplace_rules_uk.md (text of the listing rules, rendered by marketplace-rules.php), docs/.htaccess (no web access),
        Staged launch: with 'posting_enabled' => false in config/marketplace.php (ships as marketplace.dist.php) the build
        passes with a WARNING that the rules are not finalized and submission must stay closed. With 'posting_enabled' => true
        the build STOPS if the rules file still has [placeholders], the word DRAFT (in Ukrainian) or the line
        'Edition from: [date]', or if 'rules_version' is empty / not YYYY-MM-DD.
          public/assets/css/mp-*.css,
          database/migration-*-marketplace-*.sql (applied by hand via phpMyAdmin),
          config/marketplace.php.
        Shared code that the switch keeps dormant (public_enabled = false by default) IS always
        shipped: app/marketplace.php, app/mp-section-nav.php, app/mp-legacy-redirect.php, app/site-header.php, app/footer.php,
        public/index.php, app/translations.php.
        config/marketplace.php is NEVER put in the archive under its own name - even with the flag -
        so a deploy can not overwrite the server's real settings (storage path, public_enabled).
        With -IncludeMarketplace it goes in as config/marketplace.dist.php (a template to copy by hand,
        see database/MARKETPLACE_HOSTING.md).
#>

param(
    [string] $Output = 'deploy5.zip',

    # Explicit opt-in: add the Marketplace files (see the EXCLUDED list above) to the archive.
    [switch] $IncludeMarketplace,

    # Files checked by the draft guard (parameters exist so the guard can be tested without touching real files).
    [string] $RulesFile = 'docs/marketplace_rules_uk.md',
    [string] $ConfigFile = 'config/marketplace.php'
)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

$root = Split-Path $PSScriptRoot -Parent

# Clean-tree guard. The archive is built from files on disk, so uncommitted edits in public/ or app/
# would reach the server without being in git - and the next build from a clean copy silently reverts
# them. Likewise, building from a stale git worktree on another branch ships old file versions
# (e.g. an old app/footer.php with an unpinned footer). So:
#   - build only from the main branch;
#   - if git status shows changes in public/ or app/ - STOP and build nothing.
$prevEap = $ErrorActionPreference
$ErrorActionPreference = 'Continue'
$branch = (& git -C $root rev-parse --abbrev-ref HEAD 2>$null | Out-String).Trim()
$gitExit = $LASTEXITCODE
$dirty = @(& git -C $root status --porcelain -- public app lang 2>$null | Where-Object { $_ -ne '' })
$statusExit = $LASTEXITCODE
$ErrorActionPreference = $prevEap
if ($gitExit -ne 0 -or $statusExit -ne 0) {
    Write-Host "STOPPED: could not run git in $root - archive NOT built." -ForegroundColor Red
    exit 1
}
if ($branch -ne 'main') {
    Write-Host "STOPPED: building from branch '$branch' ($root), not main - archive NOT built." -ForegroundColor Red
    Write-Host "Run the script from the main working copy on branch main." -ForegroundColor Red
    exit 1
}
if ($dirty.Count -gt 0) {
    Write-Host "STOPPED: uncommitted changes in public/ or app/ - archive NOT built:" -ForegroundColor Red
    $dirty | ForEach-Object { Write-Host "  $_" -ForegroundColor Red }
    Write-Host "Commit (or revert) these changes and run the build again." -ForegroundColor Red
    exit 1
}
Write-Host "git: branch main, no uncommitted changes in public/ or app/."

if ([System.IO.Path]::IsPathRooted($Output)) {
    $outPath = $Output
} else {
    $outPath = Join-Path $root $Output
}

function Get-RelativeFiles {
    param(
        [string] $Dir,
        [string] $Filter,
        [switch] $Recurse
    )

    $full = Join-Path $root $Dir
    if (-not (Test-Path $full)) { return @() }

    $items = Get-ChildItem -Path $full -Filter $Filter -File -Recurse:$Recurse
    return $items | ForEach-Object {
        $rel = $_.FullName.Substring($root.Length + 1) -replace '\\', '/'
        $rel
    }
}

# File list for the archive (paths relative to repo root, forward slashes).
$files = New-Object System.Collections.Generic.List[string]

$files.AddRange([string[]](Get-RelativeFiles -Dir 'app' -Filter '*.php'))

# config/ is excluded (real secrets live on the server) EXCEPT this one file —
# no secret in it, and app/translation-cache.php requires it at runtime.
$files.Add('config/languages.php')

# Interface texts (UA / EN), read by app/translations.php.
$files.AddRange([string[]](Get-RelativeFiles -Dir 'lang' -Filter '*.php'))

$files.Add('database/schema.sql')
$files.Add('database/seed.sql')
$files.AddRange([string[]](Get-RelativeFiles -Dir 'database' -Filter 'migration-*.sql'))

$files.AddRange([string[]](Get-RelativeFiles -Dir 'public' -Filter '*.php'))
$files.Add('public/manifest.json')
$files.Add('public/sw.js')
$files.Add('public/logo.png')
$files.Add('public/favicon.ico')

$files.AddRange([string[]](Get-RelativeFiles -Dir 'content/blog' -Filter '*.md' -Recurse))

# "How we use AI" page (public/ai-statement.php) reads docs/ai_statement_uk.md (single source, outside webroot,
# docs/.htaccess denies web access). While the file still has [PIDTVERDYTY] markers the page is 404 for the public
# and has no footer link -> the build PASSES with a WARNING listing the markers.
$files.Add('docs/ai_statement_uk.md')
$files.Add('docs/.htaccess')
$aiStatementPath = Join-Path $root 'docs\ai_statement_uk.md'
if (Test-Path $aiStatementPath) {
    $aiText = [System.IO.File]::ReadAllText($aiStatementPath, [System.Text.Encoding]::UTF8)
    $aiMarker = '[' + [regex]::Unescape('\u041F\u0406\u0414\u0422\u0412\u0415\u0420\u0414\u0418\u0422\u0418')   # "[PIDTVERDYTY" (Ukrainian "CONFIRM")
    $aiCount = ([regex]::Matches($aiText, [regex]::Escape($aiMarker))).Count
    if ($aiCount -gt 0) {
        Write-Warning ("docs/ai_statement_uk.md still has $aiCount confirmation marker(s): the 'How we use AI' page stays 404 for the public and is not linked in the footer until the owner confirms the facts and removes the markers.")
    }
}

$files.AddRange([string[]](Get-RelativeFiles -Dir 'public/icons' -Filter '*' -Recurse))
$files.AddRange([string[]](Get-RelativeFiles -Dir 'public/assets/css' -Filter '*' -Recurse))
$files.AddRange([string[]](Get-RelativeFiles -Dir 'public/assets/js' -Filter '*' -Recurse))
$files.AddRange([string[]](Get-RelativeFiles -Dir 'public/assets/videos' -Filter '*' -Recurse))

# Images: everything under public/assets/images except the deliberate exclusions.
$imageExcludes = @(
    'public/assets/images/task-category-page.txt'
)
$images = Get-RelativeFiles -Dir 'public/assets/images' -Filter '*' -Recurse |
    Where-Object { $_ -notin $imageExcludes -and $_ -notmatch '^public/assets/images/logos/' -and $_ -notmatch '^public/assets/images/ads/uploads/' -and $_ -notmatch '^public/assets/images/marketplace/covers/' }
$files.AddRange([string[]] $images)

# One-off diagnostics public/_*.php (e.g. _session-check.php, _check-env.php) never ship: they were run once on the
# server and deleted there; a full build must not put them back.
$files = @($files | Where-Object { $_ -notmatch '^public/_[^/]+\.php$' })

# Marketplace: explicit exclusion unless -IncludeMarketplace (files stay on disk, only kept out of the zip).
$marketplacePatterns = @(
    '^public/mp-[^/]+\.php$',
    '^public/(marketplace(-[a-z]+)?|offer|get)\.php$',
    '^app/(marketplace-board|marketplace-email|mpb-[^/]+)\.php$',
    '^public/assets/css/mp-[^/]+\.css$',
    '^database/migration-[^/]*-marketplace-[^/]*\.sql$',
    '^config/marketplace(\.[a-z]+)?\.php$'
)
$marketplaceFiles = @($files | Where-Object { $f = $_; $marketplacePatterns | Where-Object { $f -match $_ } })
$files = @($files | Where-Object { $_ -notin $marketplaceFiles })

# Archive entry name per file (default: same as the path). config/marketplace.php only as a .dist template.
$entryNames = @{}
if ($IncludeMarketplace) {
    $files += @($marketplaceFiles | Where-Object { $_ -notmatch '^config/' })
    $files += 'docs/marketplace_rules_uk.md'
    $files += 'docs/marketplace_rules_en.md'
    $files += 'docs/.htaccess'
    $files += 'config/marketplace.php'
    $entryNames['config/marketplace.php'] = 'config/marketplace.dist.php'
}

# Release guard (only with -IncludeMarketplace).
#  * 'posting_enabled' => true  in config/marketplace.php (ships as marketplace.dist.php): user submission is OPEN, so the
#    listing rules MUST be final -> the build STOPS while the rules file has [placeholders], the draft notice, the
#    "Edition from: [date]" line, or rules_version is empty / not YYYY-MM-DD.
#  * 'posting_enabled' => false: submission is closed to regular users (staged launch) -> the build PASSES, but prints a
#    clear warning that the rules are not finalized and submission must stay closed (and lists what is still open).
#  * Always required: the rules file and the config file exist and 'posting_enabled' is present in the config.
if ($IncludeMarketplace) {
    $draftWord = [regex]::Unescape('\u0427\u0415\u0420\u041D\u0415\u0422\u041A\u0410')                 # Ukrainian "DRAFT"
    $editionRx = [regex]::Unescape('\u0420\u0435\u0434\u0430\u043A\u0446\u0456\u044F \u0432\u0456\u0434:') + '\s*\['   # "Edition from:" + "[" (date placeholder)
    $problems = @()      # always fatal
    $rulesIssues = @()   # fatal only when posting_enabled is true
    $postingOpen = $null

    $cfgPath = if ([System.IO.Path]::IsPathRooted($ConfigFile)) { $ConfigFile } else { Join-Path $root ($ConfigFile -replace '/', '\') }
    if (-not (Test-Path $cfgPath)) {
        $problems += "config file not found: $ConfigFile"
    } else {
        $cfgText = [System.IO.File]::ReadAllText($cfgPath, [System.Text.Encoding]::UTF8)
        if ($cfgText -match "'posting_enabled'\s*=>\s*(true|false)") {
            $postingOpen = ($Matches[1] -eq 'true')
        } else {
            $problems += "'posting_enabled' not found (or not true/false) in $ConfigFile (ships as config/marketplace.dist.php)"
        }
        if ($cfgText -notmatch "'rules_version'\s*=>\s*'\d{4}-\d{2}-\d{2}'" -and $cfgText -notmatch "define\('MP_RULES_VERSION',\s*'\d{4}-\d{2}-\d{2}'\)") {
            $rulesIssues += "'rules_version' in $ConfigFile is empty or not YYYY-MM-DD"
        }
    }

    $rulesPath = if ([System.IO.Path]::IsPathRooted($RulesFile)) { $RulesFile } else { Join-Path $root ($RulesFile -replace '/', '\') }
    if (-not (Test-Path $rulesPath)) {
        $problems += "rules file not found: $RulesFile"
    } else {
        $rulesText = [System.IO.File]::ReadAllText($rulesPath, [System.Text.Encoding]::UTF8)
        # [text](url) is a normal markdown link, not a placeholder: only brackets NOT followed by "(" count as markers.
        # [MP_XXX] are not markers either: marketplace-rules.php substitutes them from the MP_* constants (config/marketplace.php).
        $markers = @([regex]::Matches($rulesText, '\[(?!MP_[A-Z_]+\])[^\]\r\n]*\](?!\()') | ForEach-Object { $_.Value } | Select-Object -Unique)
        if ($markers.Count -gt 0) { $rulesIssues += ("$RulesFile still has $($markers.Count) [placeholder] marker(s): " + ($markers -join ' ')) }
        if ($rulesText -match $draftWord) { $rulesIssues += "$RulesFile still contains the word $draftWord (draft notice)" }
        if ($rulesText -match $editionRx) { $rulesIssues += "$RulesFile still has the line 'Edition from: [date]' (date placeholder)" }
    }

    if ($postingOpen -eq $true) { $problems += $rulesIssues }

    if ($problems.Count -gt 0) {
        Write-Error ("MARKETPLACE BUILD STOPPED - do not release a draft:`n  - " + ($problems -join "`n  - ") + "`nFix the listed items and run the build again. No archive was written.")
    }
    if ($postingOpen -eq $false) {
        $uaWarn = [regex]::Unescape('\u041F\u0440\u0430\u0432\u0438\u043B\u0430 \u043D\u0435 \u0444\u0456\u043D\u0430\u043B\u0456\u0437\u043E\u0432\u0430\u043D\u0456, \u043F\u043E\u0434\u0430\u0447\u0430 \u043E\u0433\u043E\u043B\u043E\u0448\u0435\u043D\u044C \u043C\u0430\u0454 \u043B\u0438\u0448\u0430\u0442\u0438\u0441\u044F \u0437\u0430\u043A\u0440\u0438\u0442\u043E\u044E')
        Write-Warning ("RULES ARE NOT FINALIZED: listing submission must stay CLOSED ('posting_enabled' => false in marketplace.dist.php). / " + $uaWarn + ".")
        if ($rulesIssues.Count -gt 0) {
            Write-Warning ("Still open in the rules (would BLOCK the build if posting_enabled were true):`n  - " + ($rulesIssues -join "`n  - "))
        } else {
            Write-Warning "The rules file/config look clean, but posting_enabled stays false until the lawyer review is done."
        }
    }
}

$files = $files | Select-Object -Unique | Sort-Object

# Donations guard: settings live ONLY in the site_settings table (entered in Cabinet -> Donations), never in a release.
#  * no config/ file except config/languages.php (e.g. a config/donate.php must never ship);
#  * no shipped file may contain a real monobank jar link or write donate_* keys / wipe site_settings via SQL.
# A release therefore can never overwrite or blank the donation link.
$donateProblems = @()
# A real-looking card number (16 digits, optionally grouped by 4, valid Luhn, not all zeros) must never ship.
function Test-CardLike([string]$text) {
    foreach ($m in [regex]::Matches($text, '(?<![\d])\d{4}([ -]?)\d{4}\1\d{4}\1\d{4}(?![\d])')) {
        $d = ($m.Value -replace '\D', '')
        if ($d -match '^0+$') { continue }
        $sum = 0; $dbl = $false
        for ($i = $d.Length - 1; $i -ge 0; $i--) {
            $n = [int][string]$d[$i]
            if ($dbl) { $n *= 2; if ($n -gt 9) { $n -= 9 } }
            $sum += $n; $dbl = -not $dbl
        }
        if ($sum % 10 -eq 0) { return $true }
    }
    return $false
}
foreach ($rel in $files) {
    if ($rel -match '^config/' -and $rel -ne 'config/languages.php' -and -not ($IncludeMarketplace -and $rel -eq 'config/marketplace.php')) {
        $donateProblems += "config file in archive: $rel"
        continue
    }
    if ($rel -notmatch '\.(php|sql|md|js|json|html)$') { continue }
    $full = Join-Path $root ($rel -replace '/', '\')
    if (-not (Test-Path $full)) { continue }
    $text = [System.IO.File]::ReadAllText($full, [System.Text.Encoding]::UTF8)
    if ($text -match 'https://(send\.)?monobank\.ua/jar/[A-Za-z0-9]{6,}') {
        $donateProblems += "real monobank jar link in: $rel"
    }
    if ($rel -notmatch '/vendor/' -and (Test-CardLike $text)) {
        $donateProblems += "card-like number (16 digits, valid Luhn) in: $rel"
    }
    if ($rel -match '\.sql$' -and ($text -match "(?is)(INSERT|REPLACE|UPDATE)[^;]*site_settings[^;]*'donate_" -or $text -match '(?is)(DROP\s+TABLE|TRUNCATE|DELETE\s+FROM|REPLACE\s+INTO)[^;]*site_settings')) {
        $donateProblems += "SQL may overwrite donation settings: $rel"
    }
}
if ($donateProblems.Count -gt 0) {
    Write-Host "STOPPED: donation settings guard - archive NOT built:" -ForegroundColor Red
    $donateProblems | ForEach-Object { Write-Host "  $_" -ForegroundColor Red }
    exit 1
}

# Make sure every listed file exists.
$missing = @()
foreach ($rel in $files) {
    $full = Join-Path $root ($rel -replace '/', '\')
    if (-not (Test-Path $full)) { $missing += $rel }
}
if ($missing.Count -gt 0) {
    Write-Error ("Missing files: " + ($missing -join ', '))
}

# Rebuild the archive.
if (Test-Path $outPath) { [System.IO.File]::Delete($outPath) }
$fs = [System.IO.File]::Open($outPath, [System.IO.FileMode]::CreateNew)
$zip = New-Object System.IO.Compression.ZipArchive($fs, [System.IO.Compression.ZipArchiveMode]::Create)
try {
    foreach ($rel in $files) {
        $full = Join-Path $root ($rel -replace '/', '\')
        $entry = $rel
        if ($entryNames.ContainsKey($rel)) { $entry = $entryNames[$rel] }
        [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
            $zip, $full, $entry, [System.IO.Compression.CompressionLevel]::Optimal
        ) | Out-Null
    }
}
finally {
    $zip.Dispose()
    $fs.Dispose()
}

$size = (Get-Item $outPath).Length
Write-Output ("Done: {0}" -f $outPath)
Write-Output ("Size: {0:N0} bytes, files: {1}" -f $size, $files.Count)
if ($IncludeMarketplace) {
    Write-Output "Marketplace files INCLUDED (-IncludeMarketplace): config/marketplace.php shipped as config/marketplace.dist.php"
} else {
    Write-Output ("Marketplace files excluded: {0} (pass -IncludeMarketplace for the release)" -f $marketplaceFiles.Count)
}
