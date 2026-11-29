<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\GeoFence;
use App\Models\Organization;
use App\Services\Attendance\GeoFenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Quản lý vị trí điểm danh (geo fence) của tổ chức (GĐ5 — hạng mục 5.1).
 *
 * Mỗi vị trí gồm toạ độ trung tâm, bán kính cho phép và ngưỡng độ chính
 * xác GPS tối đa. Tổ chức có thể cấu hình nhiều vị trí (mỗi khoa một vị trí).
 */
class GeoFenceController extends Controller
{
    public function __construct(
        protected GeoFenceService $geoFences,
    ) {}

    /**
     * Danh sách vị trí.
     */
    public function index(Request $request)
    {
        $organization = $this->organization($request);

        $fences = GeoFence::query()
            ->where('organization_id', $organization->getKey())
            ->with('department')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return view('organization.attendance.geo-fences', [
            'organization' => $organization,
            'fences' => $fences,
            'departments' => Department::query()
                ->where('organization_id', $organization->getKey())
                ->orderBy('name')
                ->get(),
        ]);
    }

    /**
     * Tạo vị trí mới.
     */
    public function store(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $this->validatePayload($request);

        DB::transaction(function () use ($organization, $data): void {
            if ($data['is_default'] ?? false) {
                GeoFence::query()
                    ->where('organization_id', $organization->getKey())
                    ->update(['is_default' => false]);
            }

            GeoFence::query()->create([
                'organization_id' => $organization->getKey(),
                'department_id' => $data['department_id'] ?? null,
                'name' => $data['name'],
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'radius_m' => $data['radius_m'],
                'max_accuracy_m' => $data['max_accuracy_m'] ?? null,
                'is_default' => (bool) ($data['is_default'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'address' => $data['address'] ?? null,
            ]);
        });

        return back()->with('success', 'Đã thêm vị trí điểm danh.');
    }

    /**
     * Cập nhật vị trí.
     */
    public function update(Request $request, GeoFence $geoFence): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_if((int) $geoFence->organization_id !== (int) $organization->getKey(), 404);

        $data = $this->validatePayload($request, $geoFence);

        DB::transaction(function () use ($organization, $geoFence, $data): void {
            if ($data['is_default'] ?? false) {
                GeoFence::query()
                    ->where('organization_id', $organization->getKey())
                    ->where('id', '!=', $geoFence->getKey())
                    ->update(['is_default' => false]);
            }

            $geoFence->fill([
                'department_id' => $data['department_id'] ?? null,
                'name' => $data['name'],
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'radius_m' => $data['radius_m'],
                'max_accuracy_m' => $data['max_accuracy_m'] ?? null,
                'is_default' => (bool) ($data['is_default'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'address' => $data['address'] ?? null,
            ])->save();
        });

        return back()->with('success', 'Đã cập nhật vị trí điểm danh.');
    }

    /**
     * Xoá vị trí (soft delete).
     */
    public function destroy(Request $request, GeoFence $geoFence): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_if((int) $geoFence->organization_id !== (int) $organization->getKey(), 404);

        $geoFence->delete();

        return back()->with('success', 'Đã xoá vị trí điểm danh.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validatePayload(Request $request, ?GeoFence $fence = null): array
    {
        $defaultRadius = (int) config('attendance.geofence.default_radius_m', 150);
        $maxAccuracy = (int) config('attendance.geofence.max_accuracy_m', 50);

        return $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'department_id' => ['nullable', 'integer'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_m' => ['required', 'integer', 'min:20', 'max:5000'],
            'max_accuracy_m' => ['nullable', 'integer', 'min:5', 'max:500'],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'address' => ['nullable', 'string', 'max:255'],
        ], [
            'name.required' => 'Vui lòng nhập tên vị trí.',
            'latitude.required' => 'Vui lòng nhập vĩ độ.',
            'longitude.required' => 'Vui lòng nhập kinh độ.',
            'radius_m.min' => 'Bán kính tối thiểu là 20 mét.',
            'radius_m.max' => 'Bán kính tối đa là 5000 mét.',
        ]);
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
