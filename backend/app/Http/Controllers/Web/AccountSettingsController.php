<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Services\Organization\AvatarService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Hồ sơ cá nhân — mọi vai trò đều dùng được (quản trị tổ chức, giảng viên,
 * sinh viên, Super Admin).
 *
 * 3 khu vực:
 *  1. Ảnh đại diện (upload thủ công hoặc dùng ảnh khuôn mặt đã đăng ký).
 *  2. Thông tin cá nhân (họ tên, số điện thoại).
 *  3. Bảo mật (đổi mật khẩu tự do, 2FA).
 *
 * Route này KHÔNG yêu cầu permission riêng — chỉ cần đã đăng nhập.
 */
class AccountSettingsController extends Controller
{
    public function __construct(
        protected AvatarService $avatars,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        abort_if($user === null, 401);

        $member = $this->member($request);

        return view('account.settings', [
            'user' => $user,
            'member' => $member,
            'hasFaceTemplate' => $member !== null
                && $member->faceTemplates()->where('is_active', true)->exists(),
        ]);
    }

    /**
     * Cập nhật thông tin cá nhân.
     */
    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();

        abort_if($user === null, 401);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
        ], [
            'name.required' => 'Vui lòng nhập họ tên.',
        ]);

        $user->forceFill([
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
        ])->save();

        // Đồng bộ tên hiển thị với hồ sơ thành viên (nếu có).
        $member = $this->member($request);

        if ($member !== null && $member->full_name !== $data['name']) {
            $member->forceFill(['full_name' => $data['name']])->save();
        }

        return back()->with('status', 'Đã cập nhật thông tin cá nhân.');
    }

    /**
     * Đổi mật khẩu tự do (không phải luồng bắt buộc).
     *
     * Luồng bắt buộc (`must_change_password = true`) vẫn nằm ở
     * `PasswordChangeController` — middleware `EnsurePasswordChanged` chuyển
     * hướng người dùng tới đó.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();

        abort_if($user === null, 401);

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ], [
            'current_password.required' => 'Vui lòng nhập mật khẩu hiện tại.',
            'password.min' => 'Mật khẩu mới phải có ít nhất 8 ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Mật khẩu hiện tại không đúng.',
            ]);
        }

        if (Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'password' => 'Mật khẩu mới phải khác mật khẩu hiện tại.',
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ])->save();

        return back()->with('status', 'Đã đổi mật khẩu thành công.');
    }

    /**
     * Upload ảnh đại diện.
     *
     * Nhận EITHER file upload thông thường, EITHER chuỗi base64 đã crop ở
     * client (canvas 256x256) — ưu tiên base64 để ảnh luôn vuông.
     */
    public function updateAvatar(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        abort_if($user === null, 401);

        $member = $this->member($request);

        if ($request->filled('image_base64')) {
            $relative = $member !== null
                ? $this->avatars->storeBase64($member, (string) $request->input('image_base64'))
                : $this->avatars->storeForUser($user, (string) $request->input('image_base64'));

            if ($relative === null) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Ảnh không hợp lệ. Vui lòng chọn ảnh JPG hoặc PNG.',
                    ], 422);
                }

                return back()->with('error', 'Ảnh không hợp lệ.');
            }
        } else {
            $request->validate([
                'avatar' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.AvatarService::MAX_UPLOAD_KB],
            ], [
                'avatar.image' => 'Ảnh đại diện phải là tệp ảnh.',
                'avatar.max' => 'Kích thước ảnh tối đa 2 MB.',
            ]);

            if ($member !== null) {
                $this->avatars->storeUpload($member, $request->file('avatar'));
            } else {
                $this->avatars->storeUploadForUser($user, $request->file('avatar'));
            }
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Đã cập nhật ảnh đại diện.',
                'avatar_url' => route('account.avatar'),
            ]);
        }

        return back()->with('status', 'Đã cập nhật ảnh đại diện.');
    }

    /**
     * Xoá ảnh đại diện.
     */
    public function destroyAvatar(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        abort_if($user === null, 401);

        $member = $this->member($request);

        if ($member !== null) {
            $this->avatars->remove($member);
        } else {
            $this->avatars->removeForUser($user);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Đã xoá ảnh đại diện.',
            ]);
        }

        return back()->with('status', 'Đã xoá ảnh đại diện.');
    }

    /**
     * Hồ sơ thành viên ứng với tài khoản đang đăng nhập (nếu có).
     */
    protected function member(Request $request): ?OrganizationMember
    {
        $user = $request->user();

        if ($user === null) {
            return null;
        }

        $organization = $request->attributes->get('organization')
            ?? $user->organization;

        $query = OrganizationMember::query()
            ->where('user_id', $user->getKey());

        if ($organization !== null) {
            $query->where('organization_id', $organization->getKey());
        }

        return $query->first();
    }
}
