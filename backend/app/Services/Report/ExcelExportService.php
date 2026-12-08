<?php

namespace App\Services\Report;

use App\Models\AttendanceRecord;
use App\Models\Organization;
use App\Support\ReportFilter;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Sinh file Excel từ báo cáo điểm danh (GĐ7 — hạng mục 7.4).
 *
 * Dùng PhpSpreadsheet (không dùng maatwebsite/excel) để:
 *  - Không phụ thuộc thêm package trung gian.
 *  - Dễ kiểm soát luồng dữ liệu (streaming từng dòng).
 *
 * File được ghi vào disk `local` (private) — người dùng chỉ tải được qua
 * route có kiểm tra quyền sở hữu export.
 */
class ExcelExportService
{
    public function __construct(
        protected ReportService $reports,
    ) {}

    /**
     * Tạo file Excel báo cáo điểm danh theo bộ lọc.
     *
     * @param  string  $reportType  loại báo cáo (dùng làm tiền tố tên file)
     * @return array{path: string, filename: string, rows: int}
     */
    public function generate(Organization $organization, ReportFilter $filter, string $reportType = 'attendance'): array
    {
        $records = $this->reports->records($organization, $filter);

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()
            ->setTitle('Báo cáo điểm danh — '.$organization->name)
            ->setCreator(config('app.name'));

        $this->writeSummarySheet($spreadsheet, $organization, $filter);
        $this->writeDetailSheet($spreadsheet, $records);
        $this->writeBreakdownSheet($spreadsheet, $organization, $filter);

        $filename = $this->filename($organization, $filter, $reportType);

        $directory = storage_path('app/exports/'.$organization->getKey());

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $path = $directory.'/'.$filename;

        $writer = new Xlsx($spreadsheet);
        $writer->save($path);

        $spreadsheet->disconnectWorksheets();

        return [
            'path' => $path,
            'filename' => $filename,
            'rows' => $records->count(),
        ];
    }

    /**
     * Sheet 1 — tổng quan.
     */
    protected function writeSummarySheet(Spreadsheet $spreadsheet, Organization $organization, ReportFilter $filter): void
    {
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Tổng quan');

        $overview = $this->reports->overview($organization, $filter);

        $sheet->setCellValue('A1', 'BÁO CÁO ĐIỂM DANH');
        $sheet->setCellValue('A2', 'Tổ chức: '.$organization->name);
        $sheet->setCellValue('A3', 'Khoảng thời gian: '.($filter->from?->format('d/m/Y') ?? '—').' — '.($filter->to?->format('d/m/Y') ?? '—'));
        $sheet->setCellValue('A4', 'Xuất lúc: '.now()->format('d/m/Y H:i'));

        $rows = [
            ['Tổng số phiên', $overview['total_sessions']],
            ['Tổng số bản ghi', $overview['total_records']],
            ['Chuyên cần', $overview['present']],
            ['Đi muộn', $overview['late']],
            ['Vắng mặt', $overview['absent']],
            ['Được miễn', $overview['excused']],
            ['Chưa điểm danh', $overview['pending']],
            ['Tỷ lệ chuyên cần (%)', $overview['attendance_rate']],
            ['Số thành viên', $overview['total_members']],
        ];

        $sheet->setCellValue('A6', 'Chỉ tiêu');
        $sheet->setCellValue('B6', 'Giá trị');

        $row = 7;
        foreach ($rows as [$label, $value]) {
            $sheet->setCellValue('A'.$row, $label);
            $sheet->setCellValue('B'.$row, $value);
            $row++;
        }

        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A6:B6')->getFont()->setBold(true);
        $this->applyHeaderFill($sheet, 'A6:B6');
        $this->setColumnWidths($sheet, ['A' => 30, 'B' => 18]);
    }

    /**
     * Tô nền tiêu đề (màu xám xanh) cho một vùng ô.
     */
    protected function applyHeaderFill(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)
            ->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()
            ->setARGB('FFE2E8F0');
    }

    /**
     * Đặt độ rộng cột.
     *
     * PhpSpreadsheet 3.x đã bỏ `Worksheet::setColumnWidth()`; phải dùng
     * `getColumnDimension($column)->setWidth($width)`.
     *
     * @param  array<string, float>  $widths  map cột => độ rộng
     */
    protected function setColumnWidths(Worksheet $sheet, array $widths): void
    {
        foreach ($widths as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
    }

    /**
     * Sheet 2 — chi tiết từng bản ghi.
     *
     * @param  Collection<int, AttendanceRecord>  $records
     */
    protected function writeDetailSheet(Spreadsheet $spreadsheet, Collection $records): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Chi tiết');

        $headers = [
            'Ngày',
            'Mã phiên',
            'Tiêu đề phiên',
            'Lớp',
            'Khóa học',
            'Mã thành viên',
            'Họ tên',
            'Trạng thái',
            'Phương thức',
            'Nguồn',
            'Thời điểm điểm danh',
            'Ghi chú',
        ];

        $sheet->fromArray($headers, null, 'A1');

        $row = 2;

        foreach ($records as $record) {
            $session = $record->session;
            $member = $record->member;

            $sheet->fromArray([
                $session?->session_date?->format('d/m/Y') ?? '',
                $session?->session_code ?? '',
                $session?->title ?? '',
                // Phiên KHÔNG gắn lớp (danh sách sinh viên chọn thủ công) →
                // lấy lớp của chính sinh viên trong bảng trung gian `class_members`.
                $member?->classes?->first()?->name ?? '',
                $session?->teachingCourse?->name ?? '',
                $member?->member_code ?? '',
                $member?->full_name ?? '',
                $this->statusLabel($record->status),
                $this->methodLabel($record->method),
                $this->sourceLabel($record->source),
                $record->checked_in_at?->format('d/m/Y H:i') ?? '',
                $record->note ?? '',
            ], null, 'A'.$row);

            $row++;
        }

        $sheet->getStyle('A1:L1')->getFont()->setBold(true);
        $this->applyHeaderFill($sheet, 'A1:L1');
        $sheet->freezePane('A2');

        $this->setColumnWidths($sheet, [
            'A' => 14, 'B' => 12, 'C' => 30, 'D' => 24, 'E' => 26,
            'F' => 16, 'G' => 24, 'H' => 14, 'I' => 14, 'J' => 14, 'K' => 20, 'L' => 30,
        ]);
    }

    /**
     * Sheet 3 — tổng hợp theo đơn vị & lớp.
     */
    protected function writeBreakdownSheet(Spreadsheet $spreadsheet, Organization $organization, ReportFilter $filter): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Tổng hợp');

        $sheet->setCellValue('A1', 'Theo đơn vị');
        $sheet->fromArray(['Đơn vị', 'Mã', 'Tổng', 'Chuyên cần', 'Đi muộn', 'Vắng mặt', 'Tỷ lệ (%)'], null, 'A2');

        $row = 3;
        foreach ($this->reports->byDepartment($organization, $filter) as $item) {
            $sheet->fromArray([
                $item['name'],
                $item['code'],
                $item['total'],
                $item['present'],
                $item['late'],
                $item['absent'],
                $item['attendance_rate'],
            ], null, 'A'.$row);
            $row++;
        }

        $row += 1;
        $sheet->setCellValue('A'.$row, 'Theo lớp');
        $row++;
        $sheet->fromArray(['Lớp', 'Mã', 'Tổng', 'Chuyên cần', 'Đi muộn', 'Vắng mặt', 'Tỷ lệ (%)'], null, 'A'.$row);
        $row++;

        foreach ($this->reports->byClass($organization, $filter) as $item) {
            $sheet->fromArray([
                $item['name'],
                $item['code'],
                $item['total'],
                $item['present'],
                $item['late'],
                $item['absent'],
                $item['attendance_rate'],
            ], null, 'A'.$row);
            $row++;
        }

        $row += 1;
        $sheet->setCellValue('A'.$row, 'Theo khóa học');
        $row++;
        $sheet->fromArray(['Khóa học', 'Mã', 'Giảng viên', 'Tổng', 'Chuyên cần', 'Đi muộn', 'Vắng mặt', 'Tỷ lệ (%)'], null, 'A'.$row);
        $row++;

        foreach ($this->reports->byTeachingCourse($organization, $filter) as $item) {
            $sheet->fromArray([
                $item['name'],
                $item['code'],
                $item['teacher'] ?? '—',
                $item['total'],
                $item['present'],
                $item['late'],
                $item['absent'],
                $item['attendance_rate'],
            ], null, 'A'.$row);
            $row++;
        }

        $row += 1;
        $sheet->setCellValue('A'.$row, 'Theo giảng viên');
        $row++;
        $sheet->fromArray(['Giảng viên', 'Mã', 'Số khóa học', 'Tổng', 'Chuyên cần', 'Đi muộn', 'Vắng mặt', 'Tỷ lệ (%)'], null, 'A'.$row);
        $row++;

        foreach ($this->reports->byTeacher($organization, $filter) as $item) {
            $sheet->fromArray([
                $item['name'],
                $item['code'],
                $item['courses'],
                $item['total'],
                $item['present'],
                $item['late'],
                $item['absent'],
                $item['attendance_rate'],
            ], null, 'A'.$row);
            $row++;
        }

        $sheet->getStyle('A1:G1')->getFont()->setBold(true);
        $sheet->getStyle('A2:G2')->getFont()->setBold(true);
        $this->setColumnWidths($sheet, ['A' => 32, 'B' => 14, 'C' => 24]);
    }

    /**
     * Tên file chuẩn hoá, không chứa ký tự lạ.
     */
    protected function filename(Organization $organization, ReportFilter $filter, string $reportType): string
    {
        $slug = Str::slug($organization->name) ?: 'organization';
        $from = $filter->from?->format('Ymd') ?? 'all';
        $to = $filter->to?->format('Ymd') ?? 'all';

        return sprintf('bao-cao-%s-%s_%s_%s.xlsx', $reportType, $slug, $from, $to);
    }

    protected function statusLabel(?string $status): string
    {
        return match ($status) {
            'present' => 'Chuyên cần',
            'late' => 'Đi muộn',
            'absent' => 'Vắng mặt',
            'excused' => 'Được miễn',
            'pending' => 'Chưa điểm danh',
            default => '—',
        };
    }

    protected function methodLabel(?string $method): string
    {
        return match ($method) {
            'qr' => 'QR',
            'face' => 'Khuôn mặt',
            'gps' => 'GPS',
            'manual' => 'Thủ công',
            default => '—',
        };
    }

    protected function sourceLabel(?string $source): string
    {
        return match ($source) {
            'self' => 'Tự điểm danh',
            'instructor' => 'Giảng viên',
            'auto' => 'Tự động',
            'adjustment' => 'Điều chỉnh',
            default => '—',
        };
    }

    /**
     * Đường dẫn tương đối của file export (lưu trong `export_jobs.file_path`).
     */
    public static function relativePath(Organization $organization, string $filename): string
    {
        return sprintf('exports/%d/%s', $organization->getKey(), $filename);
    }

    /**
     * Đường dẫn tuyệt đối trên disk.
     */
    public static function absolutePath(Organization $organization, string $relativePath): string
    {
        return storage_path('app/'.$relativePath);
    }

    /**
     * Khoảng thời gian mặc định (30 ngày gần nhất) dùng cho form export.
     */
    public function defaultRange(): array
    {
        $to = now()->endOfDay();
        $from = $to->copy()->subDays(29)->startOfDay();

        return ['from' => $from, 'to' => $to];
    }
}
