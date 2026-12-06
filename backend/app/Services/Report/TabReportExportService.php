<?php

namespace App\Services\Report;

use App\Models\Organization;
use App\Support\ReportFilter;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Xuất báo cáo điểm danh — Excel & PDF.
 *
 * Trang Thống kê là **1 trang duy nhất**: người dùng chọn TIÊU CHÍ thống kê
 * (khoa / lớp / khóa / phiên học) qua bộ lọc, và danh sách hiển thị được
 * xuất ra file theo đúng bộ lọc đó.
 *
 * File xuất chứa ĐÚNG danh sách đang hiển thị trên màn hình, không xuất bản
 * ghi chi tiết.
 *
 * PDF sinh server-side bằng dompdf (không phụ thuộc trình duyệt) → người dùng
 * bấm 1 lần là có file.
 */
class TabReportExportService
{
    /**
     * Cấu hình cột theo TIÊU CHÍ thống kê.
     *
     * Mỗi cột: [key dữ liệu, tiêu đề hiển thị, định dạng].
     *
     * @var array<string, array{title: string, sheet: string, columns: array<int, array{0: string, 1: string, 2?: string}>}>
     */
    public const TABS = [
        'class' => [
            'title' => 'Báo cáo điểm danh theo lớp',
            'sheet' => 'Theo lớp',
            'columns' => [
                ['name', 'Lớp', 'text'],
                ['code', 'Mã', 'text'],
                ['total', 'Tổng', 'number'],
                ['present', 'Đúng giờ', 'number'],
                ['late', 'Đi muộn', 'number'],
                ['absent_without_permission', 'Vắng không phép', 'number'],
                ['excused', 'Vắng có phép', 'number'],
                ['attendance_rate', 'Tỷ lệ (%)', 'number'],
            ],
        ],
        'member' => [
            'title' => 'Báo cáo điểm danh theo sinh viên',
            'sheet' => 'Theo sinh viên',
            'columns' => [
                ['name', 'Sinh viên', 'text'],
                ['code', 'Mã', 'text'],
                ['department', 'Khoa', 'text'],
                ['total', 'Tổng', 'number'],
                ['present', 'Đúng giờ', 'number'],
                ['late', 'Đi muộn', 'number'],
                ['absent_without_permission', 'Vắng không phép', 'number'],
                ['excused', 'Vắng có phép', 'number'],
                ['attendance_rate', 'Tỷ lệ (%)', 'number'],
            ],
        ],
    ];

    /**
     * Tiêu chí thống kê → khóa cấu hình tương ứng.
     */
    public const GROUP_BY_MAP = [
        'class' => 'class',
        'member' => 'member',
    ];

    /**
     * Chuẩn hoá tiêu chí thống kê.
     */
    public static function normalizeGroupBy(?string $groupBy): string
    {
        return isset(self::GROUP_BY_MAP[$groupBy]) ? $groupBy : 'class';
    }

    /**
     * Danh sách dữ liệu theo tiêu chí (đã đúng phạm vi bộ lọc).
     *
     * @return array<int, array<string, mixed>>
     */
    public function rows(string $groupBy, Organization $organization, ReportFilter $filter): array
    {
        $service = app(ReportService::class);

        return match (self::normalizeGroupBy($groupBy)) {
            'member' => $service->byMember($organization, $filter),
            default => $service->byClass($organization, $filter),
        };
    }

    /* -------------------------------------------------------------------
     | Excel
     * -------------------------------------------------------------------*/

    /**
     * Sinh file Excel cho một tiêu chí thống kê.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{path: string, filename: string, rows: int}
     */
    public function generateExcel(string $groupBy, Organization $organization, ReportFilter $filter, array $rows): array
    {
        $groupBy = self::normalizeGroupBy($groupBy);
        $config = self::TABS[$groupBy];

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()
            ->setTitle($config['title'].' — '.$organization->name)
            ->setCreator(config('app.name'));

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($config['sheet']);

        $lastColumn = $this->columnLetter(count($config['columns']));

        // Tiêu đề báo cáo.
        $sheet->setCellValue('A1', $config['title']);
        $sheet->setCellValue('A2', 'Tổ chức: '.$organization->name);
        $sheet->setCellValue('A3', 'Khoảng thời gian: '.($filter->from?->format('d/m/Y') ?? '—').' — '.($filter->to?->format('d/m/Y') ?? '—'));
        $sheet->setCellValue('A4', 'Xuất lúc: '.now()->format('d/m/Y H:i'));

        // Header.
        $headerRow = 6;
        $sheet->fromArray(array_column($config['columns'], 1), null, 'A'.$headerRow);

        // Dữ liệu.
        $row = $headerRow + 1;

        foreach ($rows as $item) {
            $values = [];

            foreach ($config['columns'] as [$key, , $type]) {
                $value = $item[$key] ?? null;

                $values[] = $type === 'number'
                    ? ($value === null ? 0 : (float) $value)
                    : ($value === null ? '—' : (string) $value);
            }

            $sheet->fromArray($values, null, 'A'.$row);
            $row++;
        }

        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A'.$headerRow.':'.$lastColumn.$headerRow)->getFont()->setBold(true);
        $sheet->getStyle('A'.$headerRow.':'.$lastColumn.$headerRow)
            ->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()
            ->setARGB('FFE2E8F0');

        $sheet->freezePane('A'.($headerRow + 1));

        foreach ($config['columns'] as $index => [, $label]) {
            $sheet->getColumnDimension($this->columnLetter($index + 1))->setWidth(
                match ($index) {
                    0 => 32,
                    1 => 14,
                    3 => 16,
                    6 => 16,
                    default => 14,
                }
            );
        }

        $filename = $this->filename($organization, $filter, $groupBy, 'xlsx');
        $directory = storage_path('app/exports/'.$organization->getKey());

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $path = $directory.'/'.$filename;

        (new Xlsx($spreadsheet))->save($path);

        $spreadsheet->disconnectWorksheets();

        return ['path' => $path, 'filename' => $filename, 'rows' => count($rows)];
    }

    /* -------------------------------------------------------------------
     | PDF
     * -------------------------------------------------------------------*/

    /**
     * Sinh file PDF cho một tiêu chí thống kê.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{path: string, filename: string, rows: int}
     */
    public function generatePdf(string $groupBy, Organization $organization, ReportFilter $filter, array $rows): array
    {
        $groupBy = self::normalizeGroupBy($groupBy);
        $config = self::TABS[$groupBy];

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->pdfHtml($groupBy, $organization, $filter, $rows));
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $filename = $this->filename($organization, $filter, $groupBy, 'pdf');
        $directory = storage_path('app/exports/'.$organization->getKey());

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $path = $directory.'/'.$filename;

        file_put_contents($path, $dompdf->output());

        return ['path' => $path, 'filename' => $filename, 'rows' => count($rows)];
    }

    /**
     * HTML cho file PDF (chỉ bảng dữ liệu đang hiển thị).
     */
    protected function pdfHtml(string $groupBy, Organization $organization, ReportFilter $filter, array $rows): string
    {
        $config = self::TABS[self::normalizeGroupBy($groupBy)];

        $head = '';
        $body = '';

        foreach ($config['columns'] as [, $label]) {
            $head .= '<th>'.e($label).'</th>';
        }

        foreach ($rows as $item) {
            $body .= '<tr>';

            foreach ($config['columns'] as [$key, , $type]) {
                $value = $item[$key] ?? null;

                $text = $type === 'number'
                    ? ($value === null ? '0' : number_format((float) $value, $key === 'attendance_rate' ? 1 : 0))
                    : ($value === null ? '—' : (string) $value);

                $body .= '<td>'.e($text).'</td>';
            }

            $body .= '</tr>';
        }

        if ($rows === []) {
            $body = '<tr><td colspan="'.count($config['columns']).'" style="text-align:center;color:#64748b;padding:16px">'
                .'Không có dữ liệu.</td></tr>';
        }

        $period = ($filter->from?->format('d/m/Y') ?? '—').' — '.($filter->to?->format('d/m/Y') ?? '—');

        $title = e($config['title']);
        $orgName = e($organization->name);
        $exportedAt = now()->format('d/m/Y H:i');

        return <<<HTML
        <!DOCTYPE html>
        <html lang="vi">
        <head>
            <meta charset="UTF-8">
            <style>
                @page { margin: 24px 20px; }
                body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #0f172a; }
                h1 { font-size: 16px; margin: 0 0 4px; }
                .meta { color: #475569; font-size: 10px; margin-bottom: 10px; }
                .meta div { margin-bottom: 2px; }
                table { width: 100%; border-collapse: collapse; }
                th { background: #e2e8f0; border: 1px solid #cbd5e1; padding: 5px 7px; text-align: left; }
                td { border: 1px solid #e2e8f0; padding: 4px 7px; }
                tbody tr:nth-child(even) { background: #f8fafc; }
            </style>
        </head>
        <body>
            <h1>{$title}</h1>
            <div class="meta">
                <div><strong>Tổ chức:</strong> {$orgName}</div>
                <div><strong>Khoảng thời gian:</strong> {$period}</div>
                <div><strong>Xuất lúc:</strong> {$exportedAt}</div>
            </div>
            <table>
                <thead><tr>{$head}</tr></thead>
                <tbody>{$body}</tbody>
            </table>
        </body>
        </html>
        HTML;
    }

    /* -------------------------------------------------------------------
     | Helpers
     * -------------------------------------------------------------------*/

    /**
     * Tên file chuẩn hoá.
     */
    protected function filename(Organization $organization, ReportFilter $filter, string $groupBy, string $extension): string
    {
        $slug = Str::slug($organization->name) ?: 'organization';
        $from = $filter->from?->format('Ymd') ?? 'all';
        $to = $filter->to?->format('Ymd') ?? 'all';

        return sprintf('thong-ke-%s-%s_%s_%s.%s', $groupBy, $slug, $from, $to, $extension);
    }

    /**
     * Chuyển số thứ tự cột sang ký tự (1 → A, 27 → AA).
     */
    protected function columnLetter(int $index): string
    {
        $letters = '';

        while ($index > 0) {
            $index--;
            $letters = chr(65 + ($index % 26)).$letters;
            $index = intdiv($index, 26);
        }

        return $letters;
    }
}
