Add-Type -AssemblyName System.Drawing

$dir = 'C:\Users\admin\.cursor\projects\c-xampp-htdocs-Attendance\assets'

$files = @{
    'A' = 'c__Users_admin_AppData_Roaming_Cursor_User_workspaceStorage_ba3be6cdde748f4400a947cd227d7051_images_image-e774943d-9a3f-4ac9-b204-08f41e587d02.png'
    'B' = 'c__Users_admin_AppData_Roaming_Cursor_User_workspaceStorage_ba3be6cdde748f4400a947cd227d7051_images_image-f77a8a1d-f747-4840-b441-18917b5c61d3.png'
    'C' = 'c__Users_admin_AppData_Roaming_Cursor_User_workspaceStorage_ba3be6cdde748f4400a947cd227d7051_images_image-5c5ab931-131a-49b9-b281-1e2df9d3f0fc.png'
}

$html = '<html><body style="margin:0;background:#fff;font-family:sans-serif">'

foreach ($key in $files.Keys) {
    $path = Join-Path $dir $files[$key]
    $bytes = [System.IO.File]::ReadAllBytes($path)
    $b64 = [Convert]::ToBase64String($bytes)
    $html += "<div style='padding:8px'><div style='font:bold 18px sans-serif;background:#333;color:#fff;padding:4px'>IMAGE $key</div><img src='data:image/png;base64,$b64' style='width:1400px;display:block;border:2px solid red'></div>"
}

$html += '</body></html>'

$outPath = Join-Path $dir 'gallery.html'
[System.IO.File]::WriteAllText($outPath, $html)
Write-Output $outPath
