Add-Type -AssemblyName System.Drawing

$dir = 'C:\Users\admin\.cursor\projects\c-xampp-htdocs-Attendance\assets'
$out = 'C:\Users\admin\.cursor\projects\c-xampp-htdocs-Attendance\assets\parts'
New-Item -ItemType Directory -Force -Path $out | Out-Null

$files = @{
    'A' = 'c__Users_admin_AppData_Roaming_Cursor_User_workspaceStorage_ba3be6cdde748f4400a947cd227d7051_images_image-e774943d-9a3f-4ac9-b204-08f41e587d02.png'
    'B' = 'c__Users_admin_AppData_Roaming_Cursor_User_workspaceStorage_ba3be6cdde748f4400a947cd227d7051_images_image-f77a8a1d-f747-4840-b441-18917b5c61d3.png'
    'C' = 'c__Users_admin_AppData_Roaming_Cursor_User_workspaceStorage_ba3be6cdde748f4400a947cd227d7051_images_image-5c5ab931-131a-49b9-b281-1e2df9d3f0fc.png'
}

foreach ($key in $files.Keys) {
    $img = [System.Drawing.Image]::FromFile((Join-Path $dir $files[$key]))
    $w = [int]$img.Width
    $h = [int]$img.Height
    $scale = 3

    # chia 2 cột
    $cw = [int][Math]::Ceiling($w / 2)
    for ($c = 0; $c -lt 2; $c++) {
        $x = $c * $cw
        $cwid = [Math]::Min($cw, $w - $x)
        if ($cwid -le 0) { continue }

        $crop = New-Object System.Drawing.Bitmap($cwid, $h)
        $g = [System.Drawing.Graphics]::FromImage($crop)
        $g.DrawImage($img, (New-Object System.Drawing.Rectangle(0, 0, $cwid, $h)), (New-Object System.Drawing.Rectangle($x, 0, $cwid, $h)), [System.Drawing.GraphicsUnit]::Pixel)
        $g.Dispose()

        $big = New-Object System.Drawing.Bitmap(($cwid * $scale), ($h * $scale))
        $g2 = [System.Drawing.Graphics]::FromImage($big)
        $g2.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
        $g2.DrawImage($crop, 0, 0, ($cwid * $scale), ($h * $scale))
        $big.Save((Join-Path $out "${key}_col$c.png"), [System.Drawing.Imaging.ImageFormat]::Png)
        $g2.Dispose(); $crop.Dispose(); $big.Dispose()
    }
    $img.Dispose()
    Write-Output "$key ok"
}
