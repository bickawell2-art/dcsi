$dataDir = "C:\xampp\mysql\data"
$files = Get-ChildItem -Path $dataDir -File | Where-Object {
    $_.Name -like "*relay-bin*" -or $_.Name -like "*relay-log*" -or $_.Name -like "*master*" -or $_.Name -eq "mysqld.dmp"
}

Write-Host "Fichiers corrompus a supprimer : $($files.Count)"
foreach ($f in $files) {
    try {
        Remove-Item -LiteralPath $f.FullName -Force -ErrorAction Stop
        Write-Host "Supprime : $($f.Name)"
    } catch {
        Write-Host "Impossible de supprimer $($f.Name) : $_"
    }
}
Write-Host "Nettoyage termine."
