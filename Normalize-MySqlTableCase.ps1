param(
    [Parameter(Mandatory = $true)]
    [string]$RepoRoot,

    [switch]$Apply
)

$ErrorActionPreference = 'Stop'

$RepoRoot = (Resolve-Path -LiteralPath $RepoRoot).Path

# These are the four schema files currently maintained in this repository.
$SchemaFiles = @(
    'smartERPlims/smarternowerp.sql',
    'blockchain/sql/erplabwo_lims_encrpted.sql',
    'smartcrm/sql/crm_schema.sql',
    'webPayroll/SQL/smarternowpayroll.sql'
)

$TableNames = New-Object 'System.Collections.Generic.HashSet[string]' ([System.StringComparer]::OrdinalIgnoreCase)
$MissingSchemas = @()

$CreateTablePattern = '(?is)\bCREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"]?([A-Za-z_][A-Za-z0-9_$]*)[`"]?'

foreach ($RelativeSchema in $SchemaFiles) {
    $SchemaPath = Join-Path $RepoRoot ($RelativeSchema -replace '/', [IO.Path]::DirectorySeparatorChar)

    if (-not (Test-Path -LiteralPath $SchemaPath -PathType Leaf)) {
        $MissingSchemas += $RelativeSchema
        continue
    }

    $SchemaContent = [IO.File]::ReadAllText($SchemaPath)

    foreach ($Match in [regex]::Matches($SchemaContent, $CreateTablePattern)) {
        [void]$TableNames.Add($Match.Groups[1].Value.ToLowerInvariant())
    }
}

if ($MissingSchemas.Count -gt 0) {
    throw ("Required schema files were not found. No files were changed: " + ($MissingSchemas -join ', '))
}

if ($TableNames.Count -eq 0) {
    throw 'No table names were extracted from the four schema files. No files were changed.'
}

# First-party source and SQL files. Third-party libraries are excluded deliberately.
$Extensions = @('.php', '.inc', '.sql', '.js')
$ExcludedPathPattern = '(?i)([\\/](?:\.git|vendor|node_modules|tcpdf|reportwriter|Mailer|barcodepack|fonts|webfonts|dist)[\\/])|(\.min\.js$)|(\.map$)'

$SqlTableKeywordPattern = '(?i)\b(?:FROM|JOIN|UPDATE|INTO|REFERENCES|USING|TRUNCATE\s+TABLE|ALTER\s+TABLE|CREATE\s+(?:TEMPORARY\s+)?TABLE(?:\s+IF\s+NOT\s+EXISTS)?|DROP\s+TABLE|RENAME\s+TABLE|ANALYZE\s+TABLE|OPTIMIZE\s+TABLE|REPAIR\s+TABLE|LOCK\s+TABLES)\s+'

$Files = Get-ChildItem -LiteralPath $RepoRoot -Recurse -File |
    Where-Object {
        ($Extensions -contains $_.Extension.ToLowerInvariant()) -and
        ($_.FullName -notmatch $ExcludedPathPattern)
    }

$ChangedFiles = New-Object System.Collections.Generic.List[object]
$Unresolved = New-Object System.Collections.Generic.List[object]
$DynamicTableExpressions = New-Object System.Collections.Generic.List[object]
$TotalReplacements = 0

$BackupRoot = Join-Path (Split-Path -Parent $RepoRoot) (
    'LIMS-table-case-backup-' + (Get-Date -Format 'yyyyMMdd-HHmmss')
)

foreach ($File in $Files) {
    $Original = [IO.File]::ReadAllText($File.FullName)
    $Updated = $Original
    $FileChanges = New-Object System.Collections.Generic.List[object]

    # Only identifiers immediately following SQL table-reference/DDL keywords
    # are considered. Column names and aliases are not transformed.
    foreach ($TableName in ($TableNames | Sort-Object { $_.Length } -Descending)) {
        $EscapedName = [regex]::Escape($TableName)

        $Pattern = '(?i)(?<prefix>\b(?:FROM|JOIN|UPDATE|INTO|REFERENCES|USING|TRUNCATE\s+TABLE|ALTER\s+TABLE|CREATE\s+(?:TEMPORARY\s+)?TABLE(?:\s+IF\s+NOT\s+EXISTS)?|DROP\s+TABLE|RENAME\s+TABLE|ANALYZE\s+TABLE|OPTIMIZE\s+TABLE|REPAIR\s+TABLE|LOCK\s+TABLES)\s+)(?<qualifier>(?:[`"]?[A-Za-z_][A-Za-z0-9_$]*[`"]?\s*\.\s*)?)(?<open>[`"]?)(?<name>' +
            $EscapedName +
            ')(?<close>[`"]?)(?=\s|[,;)]|$)'

        $Evaluator = [System.Text.RegularExpressions.MatchEvaluator]{
            param($Match)

            $FoundName = $Match.Groups['name'].Value
            $LowerName = $FoundName.ToLowerInvariant()

            if ($FoundName -ceq $LowerName) {
                return $Match.Value
            }

            $Prefix = $Match.Groups['prefix'].Value
            $Qualifier = $Match.Groups['qualifier'].Value
            $OpenQuote = $Match.Groups['open'].Value
            $CloseQuote = $Match.Groups['close'].Value

            [void]$FileChanges.Add([pscustomobject]@{
                TableWas = $FoundName
                TableNow = $LowerName
                SqlKeyword = ([regex]::Match($Prefix, '(?i)(FROM|JOIN|UPDATE|INTO|REFERENCES|USING|TRUNCATE\s+TABLE|ALTER\s+TABLE|CREATE\s+(?:TEMPORARY\s+)?TABLE|DROP\s+TABLE|RENAME\s+TABLE|ANALYZE\s+TABLE|OPTIMIZE\s+TABLE|REPAIR\s+TABLE|LOCK\s+TABLES)$')).Value.ToUpperInvariant()
            })

            return $Prefix + $Qualifier + $OpenQuote + $LowerName + $CloseQuote
        }

        $Updated = [regex]::Replace($Updated, $Pattern, $Evaluator)
    }

    if ($Updated -cne $Original) {
        $RelativePath = $File.FullName.Substring($RepoRoot.Length).TrimStart([char[]]@('\', '/'))
        $TotalReplacements += $FileChanges.Count

        $ChangedFiles.Add([pscustomobject]@{
            Path = $RelativePath
            Replacements = $FileChanges.Count
            Tables = (($FileChanges | ForEach-Object { $_.TableWas + ' -> ' + $_.TableNow } | Sort-Object -Unique) -join '; ')
        })

        if ($Apply) {
            $BackupPath = Join-Path $BackupRoot $RelativePath
            $BackupDirectory = Split-Path -Parent $BackupPath

            if (-not (Test-Path -LiteralPath $BackupDirectory)) {
                New-Item -ItemType Directory -Path $BackupDirectory -Force | Out-Null
            }

            Copy-Item -LiteralPath $File.FullName -Destination $BackupPath -Force

            # Preserve a UTF-8 BOM if the original file had one.
            $OriginalBytes = [IO.File]::ReadAllBytes($File.FullName)
            $HadUtf8Bom = (
                $OriginalBytes.Length -ge 3 -and
                $OriginalBytes[0] -eq 0xEF -and
                $OriginalBytes[1] -eq 0xBB -and
                $OriginalBytes[2] -eq 0xBF
            )

            $Utf8 = [System.Text.UTF8Encoding]::new($HadUtf8Bom)
            [IO.File]::WriteAllText($File.FullName, $Updated, $Utf8)
        }
    }

    # Report possible mixed-case table identifiers not represented in the
    # four schema files. These are NOT changed automatically.
    foreach ($Match in [regex]::Matches($Updated, $SqlTableKeywordPattern + '(?:[`"]?[A-Za-z_][A-Za-z0-9_$]*[`"]?\s*\.\s*)?[`"]?([A-Za-z_][A-Za-z0-9_$]*)[`"]?')) {
        $Candidate = $Match.Groups[1].Value
        if ($Candidate -cne $Candidate.ToLowerInvariant() -and -not $TableNames.Contains($Candidate)) {
            $Unresolved.Add([pscustomobject]@{
                File = $File.FullName.Substring($RepoRoot.Length).TrimStart([char[]]@('\', '/'))
                Candidate = $Candidate
                Context = $Updated.Substring(
                    [Math]::Max(0, $Match.Index - 70),
                    [Math]::Min(180, $Updated.Length - [Math]::Max(0, $Match.Index - 70))
                ).Replace("`r", ' ').Replace("`n", ' ')
            })
        }
    }

    # Dynamic PHP table names cannot be safely rewritten from schema data.
    # Record common concatenation/interpolation forms for manual review.
    $DynamicPattern = '(?i)\b(?:FROM|JOIN|UPDATE|INTO|REFERENCES|USING)\s*(?:[`"]?\s*\.\s*)?(?:\$[A-Za-z_][A-Za-z0-9_]*|\{\$[A-Za-z_][A-Za-z0-9_]*\})'
    foreach ($DynamicMatch in [regex]::Matches($Updated, $DynamicPattern)) {
        $DynamicTableExpressions.Add([pscustomobject]@{
            File = $File.FullName.Substring($RepoRoot.Length).TrimStart([char[]]@('\', '/'))
            Context = $Updated.Substring(
                [Math]::Max(0, $DynamicMatch.Index - 70),
                [Math]::Min(180, $Updated.Length - [Math]::Max(0, $DynamicMatch.Index - 70))
            ).Replace("`r", ' ').Replace("`n", ' ')
        })
    }
}

$Report = [pscustomobject]@{
    Repository = $RepoRoot
    Mode = $(if ($Apply) { 'APPLIED' } else { 'REPORT ONLY - no files changed' })
    SchemaFilesUsed = $SchemaFiles
    SchemaTableNamesFound = $TableNames.Count
    SourceFilesScanned = $Files.Count
    FilesWithChanges = $ChangedFiles.Count
    TableNameReplacements = $TotalReplacements
    UnresolvedMixedCaseCandidates = $Unresolved.Count
    DynamicTableExpressions = $DynamicTableExpressions.Count
    ChangedFiles = $ChangedFiles
    UnresolvedCandidates = $Unresolved
    DynamicTableReferences = $DynamicTableExpressions
    BackupDirectory = $(if ($Apply) { $BackupRoot } else { $null })
}

$ReportPath = Join-Path (Split-Path -Parent $RepoRoot) 'mysql-table-case-audit.json'
$Report | ConvertTo-Json -Depth 8 | Set-Content -LiteralPath $ReportPath -Encoding UTF8

Write-Host ''
Write-Host 'MySQL table-name case audit'
Write-Host '---------------------------'
Write-Host ("Mode:                    " + $Report.Mode)
Write-Host ("Schema table names:      " + $TableNames.Count)
Write-Host ("Source files scanned:    " + $Files.Count)
Write-Host ("Files with changes:      " + $ChangedFiles.Count)
Write-Host ("Table-name replacements: " + $TotalReplacements)
Write-Host ("Unresolved candidates:   " + $Unresolved.Count)
Write-Host ("Dynamic table expressions: " + $DynamicTableExpressions.Count)
Write-Host ("Audit report:            " + $ReportPath)

if ($Apply) {
    Write-Host ("Original-file backups:   " + $BackupRoot)
}

if ($ChangedFiles.Count -gt 0) {
    Write-Host ''
    Write-Host 'Files containing table-name changes:'
    $ChangedFiles | Sort-Object Path | Format-Table Path, Replacements, Tables -AutoSize
}

if ($Unresolved.Count -gt 0) {
    Write-Warning 'Some mixed-case SQL identifiers were not in the four schema files. Review UnresolvedCandidates in mysql-table-case-audit.json before deployment.'
}
