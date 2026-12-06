<?php

namespace App\Services\Organization;

use App\Models\Department;
use App\Models\Organization;
use Illuminate\Support\Collection;

/**
 * Xây dựng và thao tác cây đơn vị tổ chức (khoa / phòng ban / bộ môn).
 *
 * Cây có chiều sâu không giới hạn; dữ liệu lưu dạng phân cấp (parent_id).
*/
class DepartmentService
{
    /**
     * Lấy toàn bộ đơn vị của tổ chức dưới dạng cây.
     *
     * Mỗi node có khoá `children` (Collection) — node lá có `children` rỗng.
     *
     * @return Collection<int, array<string, mixed>>
    */
    public function tree(Organization $organization): Collection
    {
        $departments = Department::query()
            ->where('organization_id', $organization->getKey())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return $this->buildTree($departments);
    }

    /**
     * @param  Collection<int, Department>  $departments
     * @return Collection<int, array<string, mixed>>
    */
    protected function buildTree(Collection $departments): Collection
    {
        /** @var Collection<int, array<string, mixed>> $nodes */
        $nodes = $departments->mapWithKeys(function (Department $department): array {
            return [$department->getKey() => [
                'model' => $department,
                'depth' => 0,
                'children' => new Collection,
            ]];
        });
        // Đính node vào cha. Node có parent không tồn tại (hoặc thuộc tổ chức khác)
        // được coi là node gốc để không bị "mất" khỏi cây.
        $roots = new Collection;

        foreach ($nodes as $id => $node) {
            /** @var Department $department */
            $department = $node['model'];
            $parentId = $department->parent_id;

            if ($parentId !== null && $nodes->has($parentId) && $parentId !== $id) {
                $nodes[$parentId]['children']->push($node);
            } else {
                $roots->push($node);
            }
        }

        // Tính chiều sâu + sắp xếp đệ quy.
        $flatten = function (Collection $items, int $depth) use (&$flatten): Collection {
            /** @var Collection<int, array<string, mixed>> $mapped */
            $mapped = $items->map(function (array $node) use ($depth, &$flatten): array {
                $node['depth'] = $depth;
                $node['children'] = $flatten($node['children'], $depth + 1);

                return $node;
            });

            return $mapped->sortBy([
                fn (array $a, array $b): int => $a['model']->sort_order <=> $b['model']->sort_order
                    ?: strcmp($a['model']->name, $b['model']->name),
            ])->values();
        };

        return $flatten($roots, 0);
    }

    /**
     * Danh sách đơn vị dạng phẳng kèm chiều sâu, để hiển thị dạng cây thụt lề.
     *
     * @return Collection<int, array{model: Department, depth: int}>
    */
    public function flatTree(Organization $organization): Collection
    {
        $result = collect();
        $tree = $this->tree($organization);

        $walk = function (Collection $nodes, int $depth) use (&$walk, &$result): void {
            foreach ($nodes as $node) {
                $result->push([
                    'model' => $node['model'],
                    'depth' => $node['depth'],
                ]);

                $walk($node['children'], $depth + 1);
            }
        };

        $walk($tree, 0);

        return $result;
    }

    /**
     * Danh sách đơn vị dạng phẳng (đã tính đường dẫn cha — con).
     *
     * Dùng cho select "đơn vị cha" trong form.
     *
     * @return Collection<int, array{id: int, name: string, code: string}>
    */
    public function flatOptions(Organization $organization, ?Department $except = null): Collection
    {
        $excluded = $except !== null ? $this->descendantIds($except) : collect();

        return Department::query()
            ->where('organization_id', $organization->getKey())
            ->whereNotIn('id', $excluded)
            ->orderBy('name')
            ->get()
            ->map(fn (Department $department): array => [
                'id' => (int) $department->getKey(),
                'name' => (string) $department->name,
                'code' => (string) $department->code,
            ]);
    }

    /**
     * Danh sách đơn vị CÓ THỂ làm cha cho một loại đơn vị.
     *
     * Cấu trúc 3 tầng của trường đại học:
     * - Khoa   → không có cha.
     * - Ngành  → cha bắt buộc là 1 Khoa.
     * - Lớp    → cha bắt buộc là 1 Ngành.
     *
     * @param  string|null  $type  Loại đơn vị đang tạo/sửa.
     * @return Collection<int, array{id: int, name: string, code: string}>
    */
    public function parentOptions(Organization $organization, ?string $type, ?Department $except = null): Collection
    {
        $allowedTypes = Department::allowedParentTypes($type);

        // Không ràng buộc loại cha (hoặc loại cha bắt buộc rỗng) -> không có
        // danh sách gợi ý, nhưng vẫn cho phép chọn bất kỳ đơn vị nào.
        if ($allowedTypes === []) {
            return $this->flatOptions($organization, $except);
        }

        $excluded = $except !== null ? $this->descendantIds($except) : collect();

        return Department::query()
            ->where('organization_id', $organization->getKey())
            ->whereIn('type', $allowedTypes)
            ->whereNotIn('id', $excluded)
            ->orderBy('name')
            ->get()
            ->map(fn (Department $department): array => [
                'id' => (int) $department->getKey(),
                'name' => (string) $department->name,
                'code' => (string) $department->code,
            ]);
    }

    /**
     * Đơn vị cha HỢP LỆ của một loại đơn vị (dùng để kiểm tra khi lưu).
     *
     * @return Collection<int, int>
    */
    public function validParentIds(Organization $organization, ?string $type): Collection
    {
        $allowedTypes = Department::allowedParentTypes($type);

        if ($allowedTypes === []) {
            return collect();
        }

        return Department::query()
            ->where('organization_id', $organization->getKey())
            ->whereIn('type', $allowedTypes)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id);
    }

    /**
     * Id của toàn bộ hậu duệ của một đơn vị (dùng để chặn tạo vòng lặp).
     *
     * @return Collection<int, int>
    */
    public function descendantIds(Department $department): Collection
    {
        $all = Department::query()
            ->where('organization_id', $department->organization_id)
            ->get(['id', 'parent_id']);

        $result = collect();
        $queue = collect([$department->getKey()]);

        while ($queue->isNotEmpty()) {
            $current = $queue->shift();

            // `parent_id` không có cast → so sánh lỏng để không lệch kiểu
            // (string trong DB vs int từ queue).
            $children = $all->filter(
                fn ($unit): bool => (int) $unit->parent_id === (int) $current
            )->pluck('id');

            foreach ($children as $childId) {
                if (! $result->contains($childId)) {
                    $result->push($childId);
                    $queue->push($childId);
                }
            }
        }

        return $result;
    }

    /**
     * Đường dẫn hiển thị của một đơn vị: "Khoa Công nghệ / Bộ môn CNTT".
    */
    public function path(Department $department): string
    {
        $segments = [$department->name];
        $parentId = $department->parent_id;
        $visited = [$department->getKey() => true];

        while ($parentId !== null && ! isset($visited[$parentId])) {
            $visited[$parentId] = true;
            $parent = Department::query()->find($parentId);

            if ($parent === null) {
                break;
            }

            array_unshift($segments, $parent->name);
            $parentId = $parent->parent_id;
        }

        return implode(' / ', $segments);
    }
}
