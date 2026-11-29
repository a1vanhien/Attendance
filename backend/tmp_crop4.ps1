Add-Type -AssemblyName System.Drawing

$dir = 'C:\Users\admin\.cursor\projects\c-xampp-htdocs-Attendance\assets'
$out = 'C:\Users\admin\.cursor\projects\c-xampp-htdocs-Attendance\assets\parts'

$files = @{
    'B' = 'c__Users_admin_AppData_Roaming_Cursor_User_workspaceStorage_ba3be6cdde748f4400a947cd227d7051_images_image-f77a8a1d-f747-4840-b441-18917b5c61d3.png'
    'C' = 'c__Users_admin_AppData_Roaming_Cursor_User_workspaceStorage_ba3be6cdde748f4400a947cd227d7051_images_image-5c5ab931-131a-49b9-b281-1e2df9d3f0fc.png'
}

foreach ($key in $files.Keys) {
    $img = [System.Drawing.Image]::FromFile((Join-Path $dir $files[$key]))
    $w = [int]$img.Width
    $h = [int]$img.Height
    $scale = 3
    $rows = 4
    $rh = [int][Math]::Ceiling($h / $rows)

    for ($r = 0; $r -lt $rows; $r++) {
        $y = $r * $rh
        $rhh = [Math]::Min($rh, $h - $y)
        if ($rhh -le 0) { continue }

        $crop = New-Object System.Drawing.Bitmap($w, $rhh)
        $g = [System.Drawing.Graphics]::FromImage($crop)
        $g.DrawImage($img, (New-Object System.Drawing.Rectangle(0, 0, $w, $rhh)), (New-Object System.Drawing.Rectangle(0, $y, $w, $rhh)), [System.Drawing.GraphicsUnit]::Pixel)
        $g.Dispose()

        $big = New-Object System.Drawing.Bitmap(($w * $scale), ($rhh * $scale))
        $g2 = [System.Drawing.Graphics]::FromImage($big)
        $g2.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
        $g2.DrawImage($crop, 0, 0, ($w * $scale), ($rhh * $scale))
        $big.Save((Join-Path $out "${key}_row$r.png"), [System.Drawing.Imaging.ImageFormat]::Png)
        $g2.Dispose(); $crop.Dispose(); $big.Dispose()
    }
    $img.Dispose()
    Write-Output "$key ok"
}
