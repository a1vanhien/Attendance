<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\OrganizationMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    public function profile(Request $request): JsonResponse
    {
        $organization = $request->attributes->get('organization');

        if ($organization === null) {
            return response()->json([
                'success' => false,
                'message' => 'Không xác định được tổ chức.',
                'code' => 'TENANT_NOT_FOUND',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'type' => $organization->type,
                'status' => $organization->status,
                'timezone' => $organization->timezone,
                'contact_email' => $organization->contact_email,
            ],
        ]);
    }

    public function members(Request $request): JsonResponse
    {
        $members = OrganizationMember::query()
            ->with(['user', 'role'])
            ->when($request->string('search')->isNotEmpty(), function ($query) use ($request) {
                $search = '%'.$request->string('search')->trim().'%';

                $query->where(function ($q) use ($search) {
                    // GĐ9 (C-01): `full_name` / `email` đã bị xoá khỏi bảng
                    // `organization_members` → lọc trong `users` (nguồn duy nhất).
                    $q->where('member_code', 'like', $search)
                        ->orWhereHas('user', fn ($u) => $u
                            ->where('name', 'like', $search)
                            ->orWhere('email', 'like', $search));
                });
            })
            ->when($request->filled('role'), fn ($query) => $query->whereHas('role', fn ($q) => $q->where('slug', $request->string('role'))))
            ->when($request->filled('kind'), fn ($query) => $query->whereHas('role', fn ($q) => $q->where('member_kind', $request->string('kind'))))
            ->paginate(min((int) $request->integer('per_page', 20), 100));

        return response()->json([
            'success' => true,
            'data' => $members->items(),
            'meta' => [
                'page' => $members->currentPage(),
                'per_page' => $members->perPage(),
                'total' => $members->total(),
                'last_page' => $members->lastPage(),
            ],
        ]);
    }

    public function departments(Request $request): JsonResponse
    {
        $departments = Department::query()
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->string('type')))
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'type', 'parent_id', 'status']);

        return response()->json([
            'success' => true,
            'data' => $departments,
        ]);
    }
}
