#Requires -Version 5.1
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)][string]$VaultPath,
    [Parameter(Mandatory = $true)][string]$NoteId,
    [Parameter(Mandatory = $true)][string]$Title,
    [string[]]$Tags = @(),
    [string]$Summary = '',
    [string]$Source = '',
    [string]$Evidence = '',
    [string]$Body = '',
    [string]$BodyFile = '',
    [string]$Cluster = 'Cluster Project state',
    [string]$Updated = '',
    [switch]$Force,
    [switch]$DryRun
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

$projectFolderName = 'PHP Papyrus'

function Get-TextFile {
    param([string]$Path)
    $bytes = [System.IO.File]::ReadAllBytes($Path)
    $text = [System.Text.Encoding]::UTF8.GetString($bytes)
    if ($text.Length -gt 0 -and $text[0] -eq [char]0xFEFF) {
        $text = $text.Substring(1)
    }
    return $text
}

function ConvertTo-Lf {
    param([string]$Text)
    return ($Text.Replace("`r`n", "`n").Replace("`r", "`n"))
}

function Get-NewlineStyle {
    param([string]$Text)
    if ($Text.Contains("`r`n")) { return "`r`n" }
    return "`n"
}

function Write-TextFile {
    param([string]$Path, [string]$Text, [string]$Newline)
    $out = $Text.Replace("`n", $Newline)
    if (-not $out.EndsWith($Newline)) {
        $out = $out + $Newline
    }
    $utf8 = New-Object System.Text.UTF8Encoding($false)
    [System.IO.File]::WriteAllText($Path, $out, $utf8)
}

function Get-PropertyValue {
    param($Object, [string]$Name)
    if ($null -eq $Object) { return '' }
    $property = $Object.PSObject.Properties[$Name]
    if ($null -eq $property) { return '' }
    if ($null -eq $property.Value) { return '' }
    return [string]$property.Value
}

function Get-IndexEntries {
    param([string]$Json)
    $parsed = ConvertFrom-Json -InputObject $Json -ErrorAction Stop
    if ($null -eq $parsed) { return }
    if ($parsed -is [System.Array]) {
        foreach ($item in $parsed) { $item }
    }
    else {
        $parsed
    }
}

function ConvertTo-JsonString {
    param([string]$Value)
    $builder = New-Object System.Text.StringBuilder
    [void]$builder.Append('"')
    foreach ($character in $Value.ToCharArray()) {
        if ($character -eq '"') { [void]$builder.Append('\"') }
        elseif ($character -eq '\') { [void]$builder.Append('\\') }
        elseif ($character -eq "`b") { [void]$builder.Append('\b') }
        elseif ($character -eq "`f") { [void]$builder.Append('\f') }
        elseif ($character -eq "`n") { [void]$builder.Append('\n') }
        elseif ($character -eq "`r") { [void]$builder.Append('\r') }
        elseif ($character -eq "`t") { [void]$builder.Append('\t') }
        elseif ([int]$character -lt 32) {
            [void]$builder.Append(('\u{0:x4}' -f [int]$character))
        }
        else { [void]$builder.Append($character) }
    }
    [void]$builder.Append('"')
    return $builder.ToString()
}

function ConvertTo-IndexJson {
    param([object[]]$Entries, [string]$Newline)
    $lines = New-Object 'System.Collections.Generic.List[string]'
    $lines.Add('[')
    for ($i = 0; $i -lt $Entries.Count; $i++) {
        $entry = $Entries[$i]
        $lines.Add('  {')
        $lines.Add('    "id": ' + (ConvertTo-JsonString (Get-PropertyValue $entry 'id')) + ',')
        $lines.Add('    "title": ' + (ConvertTo-JsonString (Get-PropertyValue $entry 'title')) + ',')
        $lines.Add('    "path": ' + (ConvertTo-JsonString (Get-PropertyValue $entry 'path')) + ',')
        $tagsProperty = $entry.PSObject.Properties['tags']
        if ($null -eq $tagsProperty -or $null -eq $tagsProperty.Value) {
            $tagsValue = @()
        }
        else {
            $tagsValue = @($tagsProperty.Value)
        }
        if ($tagsValue.Count -eq 0 -or [string]::IsNullOrEmpty([string]$tagsValue[0])) {
            $lines.Add('    "tags": [],')
        }
        else {
            $lines.Add('    "tags": [')
            for ($t = 0; $t -lt $tagsValue.Count; $t++) {
                $comma = ''
                if ($t -lt $tagsValue.Count - 1) { $comma = ',' }
                $lines.Add('      ' + (ConvertTo-JsonString ([string]$tagsValue[$t])) + $comma)
            }
            $lines.Add('    ],')
        }
        $lines.Add('    "summary": ' + (ConvertTo-JsonString (Get-PropertyValue $entry 'summary')) + ',')
        $lines.Add('    "source": ' + (ConvertTo-JsonString (Get-PropertyValue $entry 'source')) + ',')
        $lines.Add('    "updated": ' + (ConvertTo-JsonString (Get-PropertyValue $entry 'updated')))
        if ($i -lt $Entries.Count - 1) { $lines.Add('  },') } else { $lines.Add('  }') }
    }
    $lines.Add(']')
    return ([string]::Join("`n", $lines) + "`n")
}

function ConvertTo-YamlDouble {
    param([string]$Value)
    $escaped = $Value.Replace('\', '\\').Replace('"', '\"')
    return '"' + $escaped + '"'
}

function Get-NoteFileName {
    param([string]$NoteTitle)
    $invalid = '[<>:"/\\|?*'
    $clean = ''
    foreach ($character in $NoteTitle.ToCharArray()) {
        if ([int]$character -lt 32 -or $invalid.Contains([string]$character)) {
            $clean = $clean + ' '
        }
        else { $clean = $clean + $character }
    }
    $clean = ($clean -replace '\s+', ' ').Trim().TrimEnd('.')
    if ([string]::IsNullOrWhiteSpace($clean)) {
        throw 'Title does not produce a valid note filename.'
    }
    if ($clean -match '[\[\]|#]') {
        throw 'Title cannot contain [, ], | or # because it is a wiki link target.'
    }
    return $clean + '.md'
}

function Test-OneLine {
    param([string]$Value, [string]$Name)
    if ($Value.Contains("`n") -or $Value.Contains("`r")) {
        throw "$Name must be a single line."
    }
}

function Test-WikiLinks {
    param(
        [string]$ProjectFolder,
        [string[]]$Texts,
        [string[]]$ExtraNames,
        [string]$Newline
    )
    $names = New-Object 'System.Collections.Generic.HashSet[string]' ([System.StringComparer]::OrdinalIgnoreCase)
    foreach ($file in Get-ChildItem -LiteralPath $ProjectFolder -File -Filter '*.md') {
        [void]$names.Add($file.BaseName)
    }
    foreach ($extra in $ExtraNames) {
        if (-not [string]::IsNullOrWhiteSpace($extra)) { [void]$names.Add($extra) }
    }
    $broken = New-Object 'System.Collections.Generic.List[string]'
    $checked = 0
    foreach ($item in $Texts) {
        $content = ConvertTo-Lf $item
        foreach ($match in [regex]::Matches($content, '\[\[([^\[\]]+)\]\]')) {
            $checked++
            $target = $match.Groups[1].Value
            $target = ($target -split '\|')[0]
            $target = ($target -split '#')[0]
            $target = $target.Trim()
            if ([string]::IsNullOrEmpty($target) -or -not $names.Contains($target)) {
                $broken.Add($target)
            }
        }
    }
    if ($broken.Count -gt 0) {
        $unique = @($broken | Select-Object -Unique)
        throw ('Broken wiki links: ' + ($unique -join ', '))
    }
    return $checked
}

# Input validation.
if ($VaultPath -notmatch '[\w]') { throw 'VaultPath is empty.' }
if ($NoteId -notmatch '^[a-z0-9][a-z0-9-]*$') {
    throw 'NoteId must be lowercase kebab case, for example obsidian-memory-integration.'
}
if ([string]::IsNullOrWhiteSpace($Title)) { throw 'Title is required.' }
if ($Body -ne '' -and $BodyFile -ne '') {
    throw 'Use either Body or BodyFile, not both.'
}
Test-OneLine $Summary 'Summary'
Test-OneLine $Source 'Source'
Test-OneLine $Evidence 'Evidence'
Test-OneLine $Title 'Title'
if ($Cluster -match '[\[\]|#]') {
    throw 'Cluster cannot contain [, ], | or #.'
}

$cleanTags = New-Object 'System.Collections.Generic.List[string]'
$seenTags = New-Object 'System.Collections.Generic.HashSet[string]' ([System.StringComparer]::OrdinalIgnoreCase)
foreach ($tagItem in @($Tags)) {
    foreach ($part in ([string]$tagItem -split ',')) {
        $tag = $part.Trim()
        if ($tag -eq '') { continue }
        if ($tag -match '[\[\],|#]') {
            throw 'Tags cannot contain [, ], comma, | or #.'
        }
        if ($seenTags.Add($tag)) { $cleanTags.Add($tag) }
    }
}
$tags = $cleanTags.ToArray()

$projectFolder = Join-Path $VaultPath $projectFolderName
$indexPath = Join-Path $projectFolder 'index.json'
$hubPath = Join-Path $projectFolder '00 Index.md'
if (-not (Test-Path -LiteralPath $projectFolder -PathType Container)) {
    throw "$projectFolderName folder not found under $VaultPath"
}
if (-not (Test-Path -LiteralPath $indexPath -PathType Leaf)) {
    throw "index.json not found under $projectFolder"
}
if (-not (Test-Path -LiteralPath $hubPath -PathType Leaf)) {
    throw "00 Index.md not found under $projectFolder"
}

$noteFileName = Get-NoteFileName $Title
$noteName = [System.IO.Path]::GetFileNameWithoutExtension($noteFileName)
$relativePath = $projectFolderName + '/' + $noteFileName
$notePath = Join-Path $projectFolder $noteFileName

$indexRaw = Get-TextFile $indexPath
$entries = @(Get-IndexEntries -Json (ConvertTo-Lf $indexRaw))
$indexNewline = Get-NewlineStyle $indexRaw

$hubRaw = Get-TextFile $hubPath
$hubNewline = Get-NewlineStyle $hubRaw
$hubLines = @((ConvertTo-Lf $hubRaw) -split "`n")

# Reuse the recorded date on an existing note so repeated runs are byte identical.
$updatedDate = $Updated
if ($updatedDate -eq '' -and (Test-Path -LiteralPath $notePath -PathType Leaf)) {
    $existingNote = ConvertTo-Lf (Get-TextFile $notePath)
    $dateMatch = [regex]::Match($existingNote, '(?m)^updated:\s*(\d{4}-\d{2}-\d{2})\s*$')
    if ($dateMatch.Success) { $updatedDate = $dateMatch.Groups[1].Value }
}
if ($updatedDate -eq '') {
    $updatedDate = (Get-Date).ToString('yyyy-MM-dd', [System.Globalization.CultureInfo]::InvariantCulture)
}
if ($updatedDate -notmatch '^\d{4}-\d{2}-\d{2}$') {
    throw 'Updated must be in YYYY-MM-DD form.'
}

$bodyText = $Body
if ($BodyFile -ne '') {
    if (-not (Test-Path -LiteralPath $BodyFile -PathType Leaf)) {
        throw "BodyFile not found: $BodyFile"
    }
    $bodyText = ConvertTo-Lf (Get-TextFile $BodyFile)
}
$bodyText = $bodyText.Trim()

# Build the note content deterministically.
$noteLines = New-Object 'System.Collections.Generic.List[string]'
$noteLines.Add('---')
$noteLines.Add('id: ' + $NoteId)
$noteLines.Add('title: ' + $Title)
$noteLines.Add('tags: [' + ($tags -join ', ') + ']')
$noteLines.Add('summary: ' + (ConvertTo-YamlDouble $Summary))
$noteLines.Add('source: ' + (ConvertTo-YamlDouble $Source))
$noteLines.Add('evidence: ' + (ConvertTo-YamlDouble $Evidence))
$noteLines.Add('updated: ' + $updatedDate)
$noteLines.Add('---')
$noteLines.Add('')
if ($bodyText -ne '') {
    $noteLines.Add($bodyText)
    $noteLines.Add('')
}
$noteLines.Add('Back to [[00 Index]].')
$noteLines.Add('')
$noteLines.Add('Cluster: [[' + $Cluster + ']].')
$noteContent = [string]::Join("`n", $noteLines) + "`n"

# Add or update the single index entry.
$matchedIndex = -1
for ($i = 0; $i -lt $entries.Count; $i++) {
    $entryId = Get-PropertyValue $entries[$i] 'id'
    $entryPath = Get-PropertyValue $entries[$i] 'path'
    if ($entryId -ieq $NoteId -or $entryPath -ieq $relativePath) {
        $matchedIndex = $i
        break
    }
}
$newEntry = [pscustomobject][ordered]@{
    id      = $NoteId
    title   = $Title
    path    = $relativePath
    tags    = @($tags)
    summary = $Summary
    source  = $Source
    updated = $updatedDate
}
if ($matchedIndex -ge 0) {
    $entries[$matchedIndex] = $newEntry
    $indexAction = 'updated entry ' + $NoteId
}
else {
    $entries += $newEntry
    $indexAction = 'added entry ' + $NoteId
}
$newIndexJson = ConvertTo-IndexJson -Entries ([object[]]$entries) -Newline $indexNewline
$roundTrip = ConvertTo-IndexJson -Entries ([object[]]@(Get-IndexEntries -Json $newIndexJson)) -Newline $indexNewline
if ($roundTrip -cne $newIndexJson) {
    throw 'index.json round trip validation failed.'
}
$parsedIndex = @(Get-IndexEntries -Json $newIndexJson)
$idCount = @($parsedIndex | Where-Object { (Get-PropertyValue $_ 'id') -ieq $NoteId }).Count
if ($idCount -ne 1) {
    throw "index.json must contain exactly one entry with id $NoteId, found $idCount."
}

# Add or update the single hub row.
$summaryCell = $Summary.Replace('|', '\|')
$hubRow = '| [[' + $Title + ']] | `' + $projectFolderName + '/' + $noteFileName + '` | ' + $summaryCell + ' |'
$titlePattern = '^\|\s*\[\[' + [regex]::Escape($Title) + '\]\]\s*\|'
$rowFound = $false
$lastTopicRow = -1
for ($i = 0; $i -lt $hubLines.Count; $i++) {
    $line = [string]$hubLines[$i]
    if ($line -match '^\|\s*\[\[') { $lastTopicRow = $i }
    if ($line -match ('(?i)' + $titlePattern) -or
        $line.IndexOf($projectFolderName + '/' + $noteFileName, [System.StringComparison]::OrdinalIgnoreCase) -ge 0) {
        $hubLines[$i] = $hubRow
        $rowFound = $true
    }
}
if ($rowFound) {
    $hubAction = 'updated hub row ' + $Title
}
else {
    if ($lastTopicRow -lt 0) {
        throw 'Topic map rows not found in 00 Index.md.'
    }
    $newHubLines = New-Object 'System.Collections.Generic.List[string]'
    for ($i = 0; $i -le $lastTopicRow; $i++) { $newHubLines.Add([string]$hubLines[$i]) }
    $newHubLines.Add($hubRow)
    for ($i = $lastTopicRow + 1; $i -lt $hubLines.Count; $i++) { $newHubLines.Add([string]$hubLines[$i]) }
    $hubLines = $newHubLines.ToArray()
    $hubAction = 'added hub row ' + $Title
}
$newHubContent = ([string]::Join("`n", $hubLines)).TrimEnd("`n") + "`n"

# Validate all wiki links in the managed folder, including the prospective note and hub.
$texts = New-Object 'System.Collections.Generic.List[string]'
foreach ($file in Get-ChildItem -LiteralPath $projectFolder -File -Filter '*.md') {
    if ($file.Name -ieq '00 Index.md' -or $file.Name -ieq $noteFileName) { continue }
    $texts.Add((ConvertTo-Lf (Get-TextFile $file.FullName)))
}
$texts.Add($newHubContent)
$texts.Add($noteContent)
$linkCount = Test-WikiLinks -ProjectFolder $projectFolder -Texts $texts.ToArray() -ExtraNames @($noteName) -Newline "`n"

$noteExists = Test-Path -LiteralPath $notePath -PathType Leaf
$noteAction = 'created note ' + $relativePath
if ($noteExists) {
    $existingContent = ConvertTo-Lf (Get-TextFile $notePath)
    if ($existingContent -cne $noteContent) {
        if (-not $Force) {
            throw "Note already exists with different content: $notePath. Use -Force to overwrite."
        }
        $noteAction = 'overwrote note ' + $relativePath + ' with -Force'
    }
    else {
        $noteAction = 'note unchanged ' + $relativePath
    }
}

if ($DryRun) {
    Write-Output 'DRY RUN: no files were written.'
    Write-Output ('vault: ' + $VaultPath)
    Write-Output ('note: ' + $noteAction)
    Write-Output ('index: ' + $indexAction)
    Write-Output ('hub: ' + $hubAction)
    Write-Output ('wiki links checked: ' + $linkCount)
    Write-Output 'index.json parse: ok'
    return
}

if ($noteAction -like 'created note*' -or $noteAction -like 'overwrote note*') {
    Write-TextFile -Path $notePath -Text $noteContent -Newline $hubNewline
}
if ($newIndexJson -cne (ConvertTo-Lf $indexRaw)) {
    Write-TextFile -Path $indexPath -Text $newIndexJson -Newline $indexNewline
}
if ($newHubContent -cne (ConvertTo-Lf $hubRaw)) {
    Write-TextFile -Path $hubPath -Text $newHubContent -Newline $hubNewline
}
Write-Output ('note: ' + $noteAction)
Write-Output ('index: ' + $indexAction)
Write-Output ('hub: ' + $hubAction)
Write-Output ('wiki links checked: ' + $linkCount)
Write-Output 'index.json parse: ok'
