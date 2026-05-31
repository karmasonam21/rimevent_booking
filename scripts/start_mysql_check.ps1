$names = @('MySQL','mysql','mysql80','MariaDB','mariadb')
foreach($n in $names){
    $s = Get-Service -Name $n -ErrorAction SilentlyContinue
    if($s){
        Write-Output "Found service: $($s.Name) - $($s.Status)"
        if($s.Status -ne 'Running'){
            try{
                Start-Service -Name $s.Name -ErrorAction Stop
                $s2 = Get-Service -Name $s.Name -ErrorAction SilentlyContinue
                Write-Output "Now: $($s2.Name) - $($s2.Status)"
            } catch {
                Write-Output "Failed to start service: $($s.Name) - $_"
            }
        }
    }
}
Get-Service -Name $names -ErrorAction SilentlyContinue | Format-Table -AutoSize

Write-Output "\nNetstat results for port 3306:"
netstat -ano | findstr :3306
Write-Output "\nNetstat results for port 3307:"
netstat -ano | findstr :3307
