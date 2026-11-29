Add-Type -AssemblyName System.Drawing

$dir = 'C:\Users\admin\.cursor\projects\c-xampp-htdocs-Attendance\assets'
$out = 'c:\xampp\htdocs\Attendance\backend\public'

$files = @{
    'A' = 'c__Users_admin_AppData_Roaming_Cursor_User_workspaceStorage_ba3be6cdde748f4400a947cd227d7051_images_image-e774943d-9a3f-4ac9-b204-08f41e587d02.png'
    'B' = 'c__Users_admin_AppData_Roaming_Cursor_User_workspaceStorage_ba3be6cdde748f4400a947cd227d7051_images_image-f77a8a1d-f747-4840-b441-18917b5c61d3.png'
    'C' = 'c__Users_admin_AppData_Roaming_Cursor_User_workspaceStorage_ba3be6cdde748f4400a947cd227d7051_images_image-5c5ab931-131a-49b9-b281-1e2df9d3f0fc.png'
}

foreach ($key in $files.Keys) {
    $src = Join-Path $dir $files[$key]
    $bytes = [System.IO.File]::ReadAllBytes($src)
    $b64 = [Convert]::ToBase64String($bytes)
    $html = "<html><body style='margin:0;background:#222'><img src='data:image/png;base64,$b64' style='width:2000px;display:block'></body></html>"
    [System.IO.File]::WriteAllText((Join-Path $out "g_$key.html"), $html)
    Write-Output "g_$key.html"
}
