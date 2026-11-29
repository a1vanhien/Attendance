<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\Organization\MemberImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;

/**
 * Import thành viên hàng loạt từ file CSV / XLSX.
 *
 * Đây là luồng CẤP TÀI KHOẢN TỰ ĐỘNG: tổ chức tải danh sách học sinh /
 * sinh viên / nhân viên lên, hệ thống tạo tài khoản với mật khẩu = ngày sinh.
 */
class MemberImportController extends Controller
{
    public function __construct(
        protected MemberImportService $import,
    ) {}

    public function show(Request $request)
    {
        $organization = $this->organization($request);

        return view('organization.members.import', [
            'organization' => $organization,
            'templateCsv' => MemberImportService::templateCsv($organization->vertical()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:5120'],
        ], [
            'file.mimes' => 'Chỉ chấp nhận file CSV hoặc XLSX (tối đa 5 MB).',
            'file.required' => 'Vui lòng chọn file danh sách cần import.',
        ]);

        $file = $request->file('file');
        $extension = strtolower((string) $file->getClientOriginalExtension());

        $contents = $extension === 'xlsx'
            ? $this->xlsxToCsv((string) $file->getRealPath())
            : (string) file_get_contents($file->getRealPath());

        $result = $this->import->import($organization, $contents);

        if ($result['created'] === 0 && $result['errors'] !== []) {
            return back()
                ->withInput()
                ->with('error', 'Không thêm được thành viên nào. '.$result['errors'][0]);
        }

        $message = 'Đã thêm '.$result['created'].' thành viên';

        if ($result['skipped'] > 0) {
            $message .= ', bỏ qua '.$result['skipped'].' dòng';
        }

        if ($result['errors'] !== []) {
            $message .= '. Có '.count($result['errors']).' dòng bị lỗi.';
        }

        return redirect()
            ->route('organization.members.index')
            ->with('status', $message.'.');
    }

    /**
     * Tải mẫu danh sách (CSV) theo loại tổ chức.
     */
    public function template(Request $request): Response
    {
        $organization = $this->organization($request);

        $csv = MemberImportService::templateCsv($organization->vertical());

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="mau-import-thanh-vien.csv"',
        ]);
    }

    /**
     * Chuyển file XLSX thành nội dung CSV.
     */
    protected function xlsxToCsv(string $path): string
    {
        $spreadsheet = (new XlsxReader)->load($path);

        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);

        $lines = [];

        foreach ($rows as $row) {
            $cells = array_map(
                static fn ($value): string => str_replace('"', '""', (string) $value),
                $row
            );

            $lines[] = '"'.implode('","', $cells).'"';
        }

        $spreadsheet->disconnectWorksheets();

        return implode("\n", $lines);
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
