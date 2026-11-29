<?php

use App\Http\Controllers\Web\Organization\AttendanceLiveController;
use App\Http\Controllers\Web\Organization\AttendanceMethodController;
use App\Http\Controllers\Web\Organization\AttendanceRecordController;
use App\Http\Controllers\Web\Organization\AttendanceSessionController;
use App\Http\Controllers\Web\Organization\BrandingController;
use App\Http\Controllers\Web\Organization\ClassRoomController;
use App\Http\Controllers\Web\Organization\CourseController;
use App\Http\Controllers\Web\Organization\DepartmentController;
use App\Http\Controllers\Web\Organization\GeoFenceController;
use App\Http\Controllers\Web\Organization\MemberCheckInController;
use App\Http\Controllers\Web\Organization\MemberFaceController;
use App\Http\Controllers\Web\Organization\MemberGpsController;
use App\Http\Controllers\Web\Organization\MemberImportController;
use App\Http\Controllers\Web\Organization\MemberSessionCheckInController;
use App\Http\Controllers\Web\Organization\OrganizationMemberController;
use App\Http\Controllers\Web\Organization\OrganizationProfileController;
use App\Http\Controllers\Web\Organization\OrganizationSecurityController;
use App\Http\Controllers\Web\Organization\OrganizationSettingsController;
use App\Http\Controllers\Web\Organization\OrganizationSubscriptionController;
use App\Http\Controllers\Web\Organization\TeachingCourseController;
use App\Http\Controllers\Web\Organization\TeachingController;
use App\Models\ClassRoom;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Gán rõ ràng model cho route binding
|--------------------------------------------------------------------------
|
| Model `ClassRoom` dùng bảng `classes` — cần khai báo rõ ràng để Laravel
| bind tham số `{classroom}`.
|
*/

Route::model('classroom', ClassRoom::class);

/*
|--------------------------------------------------------------------------
| Khu vực tổ chức (tenant) — phần quản trị
|--------------------------------------------------------------------------
|
| Mọi route ở đây chạy trong ngữ cảnh tenant: middleware `tenant` xác định
| tổ chức, middleware `permission` kiểm tra quyền cụ thể.
|
*/

Route::middleware(['auth', 'tenant', 'activity', 'mfa'])
    ->prefix('organization')
    ->name('organization.')
    ->group(function (): void {
        // "Lớp của tôi" — màn hình dành cho giáo viên (mô hình trường học)
        Route::get('/teaching', [TeachingController::class, 'index'])
            ->middleware('permission:attendance.sessions.view')
            ->name('teaching.index');

        // Hub "Cài đặt tổ chức" — gom các trang cấu hình vào 1 trang có tab.
        Route::get('/settings', [OrganizationSettingsController::class, 'index'])
            ->middleware('permission:organization.profile.view')
            ->name('settings.index');
        Route::put('/settings/avatar-policy', [OrganizationSettingsController::class, 'updateAvatarPolicy'])
            ->middleware('permission:organization.security.manage')
            ->name('settings.avatar-policy');
        // Giới hạn số lớp phụ trách cho mỗi giảng viên.
        Route::put('/settings/class-limit', [OrganizationSettingsController::class, 'updateClassLimit'])
            ->middleware('permission:organization.settings.manage')
            ->name('settings.class-limit');
        // Giới hạn số giảng viên chủ nhiệm / phụ trách tối đa cho mỗi lớp.
        Route::put('/settings/teacher-limit', [OrganizationSettingsController::class, 'updateTeacherLimit'])
            ->middleware('permission:organization.settings.manage')
            ->name('settings.teacher-limit');

        // Hồ sơ tổ chức
        Route::get('/profile', [OrganizationProfileController::class, 'edit'])
            ->middleware('permission:organization.profile.update')
            ->name('profile.edit');
        Route::put('/profile', [OrganizationProfileController::class, 'update'])
            ->middleware('permission:organization.profile.update')
            ->name('profile.update');

        // Gói dịch vụ & hạn mức của tổ chức (GĐ8 — hạng mục 8.3)
        Route::get('/subscription', [OrganizationSubscriptionController::class, 'index'])
            ->middleware('permission:organization.subscription.view')
            ->name('subscription.index');
        Route::post('/subscription/request', [OrganizationSubscriptionController::class, 'request'])
            ->middleware('permission:organization.subscription.request')
            ->name('subscription.request');

        // Cấu hình bảo mật (GĐ8 — hạng mục 8.5)
        Route::get('/security', [OrganizationSecurityController::class, 'edit'])
            ->middleware('permission:organization.security.manage')
            ->name('security.edit');
        Route::put('/security', [OrganizationSecurityController::class, 'update'])
            ->middleware('permission:organization.security.manage')
            ->name('security.update');

        // Thương hiệu tổ chức (GĐ8 — hạng mục 8.6)
        Route::get('/branding', [BrandingController::class, 'edit'])
            ->middleware('permission:organization.branding.manage')
            ->name('branding.edit');
        Route::put('/branding', [BrandingController::class, 'update'])
            ->middleware('permission:organization.branding.manage')
            ->name('branding.update');
        Route::post('/branding/logo', [BrandingController::class, 'uploadLogo'])
            ->middleware('permission:organization.branding.manage')
            ->name('branding.logo.store');
        Route::delete('/branding/logo', [BrandingController::class, 'removeLogo'])
            ->middleware('permission:organization.branding.manage')
            ->name('branding.logo.destroy');
        Route::get('/branding/logo', [BrandingController::class, 'logo'])
            ->middleware('permission:organization.branding.manage')
            ->name('branding.logo');

        // Cơ cấu tổ chức (khoa / phòng ban)
        Route::get('/departments', [DepartmentController::class, 'index'])
            ->middleware('permission:organization.departments.view')
            ->name('departments.index');
        Route::get('/departments/create', [DepartmentController::class, 'create'])
            ->middleware('permission:organization.departments.manage')
            ->name('departments.create');
        Route::post('/departments', [DepartmentController::class, 'store'])
            ->middleware('permission:organization.departments.manage')
            ->name('departments.store');
        Route::get('/departments/{department}/edit', [DepartmentController::class, 'edit'])
            ->middleware('permission:organization.departments.manage')
            ->name('departments.edit');
        Route::put('/departments/{department}', [DepartmentController::class, 'update'])
            ->middleware('permission:organization.departments.manage')
            ->name('departments.update');
        Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])
            ->middleware('permission:organization.departments.manage')
            ->name('departments.destroy');

        // Thành viên — hub "Tài khoản" (gộp giáo viên / sinh viên / tài khoản quản trị).
        Route::get('/members', [OrganizationMemberController::class, 'index'])
            ->middleware('permission:organization.members.view')
            ->name('members.index');
        Route::get('/members/create', [OrganizationMemberController::class, 'create'])
            ->middleware('permission.any:organization.members.manage,organization.teachers.manage,organization.students.manage')
            ->name('members.create');
        Route::post('/members', [OrganizationMemberController::class, 'store'])
            ->middleware('permission.any:organization.members.manage,organization.teachers.manage,organization.students.manage')
            ->name('members.store');
        // Tài khoản QUẢN TRỊ VIÊN (User-only) — tab "Tài khoản quản trị".
        // CHỈ CHỦ TỔ CHỨC được thêm/sửa/xoá (`organization.accounts.manage`).
        Route::post('/members/accounts', [OrganizationMemberController::class, 'storeAccount'])
            ->middleware('permission:organization.accounts.manage')
            ->name('members.accounts.store');
        Route::put('/members/accounts/{user}', [OrganizationMemberController::class, 'updateAccount'])
            ->middleware('permission:organization.accounts.manage')
            ->name('members.accounts.update');
        Route::delete('/members/accounts/{user}', [OrganizationMemberController::class, 'destroyAccount'])
            ->middleware('permission:organization.accounts.manage')
            ->name('members.accounts.destroy');
        Route::get('/members/import', [MemberImportController::class, 'show'])
            ->middleware('permission.any:organization.members.import,organization.students.manage,organization.teachers.manage')
            ->name('members.import');
        Route::post('/members/import', [MemberImportController::class, 'store'])
            ->middleware('permission.any:organization.members.import,organization.students.manage,organization.teachers.manage')
            ->name('members.import.store');
        Route::get('/members/import/template', [MemberImportController::class, 'template'])
            ->middleware('permission.any:organization.members.import,organization.students.manage,organization.teachers.manage')
            ->name('members.import.template');
        Route::get('/members/{member}/avatar', [\App\Http\Controllers\Web\AvatarController::class, 'member'])
            ->middleware('permission:organization.members.view')
            ->name('members.avatar');
        Route::get('/members/{member}/edit', [OrganizationMemberController::class, 'edit'])
            ->middleware('permission.any:organization.members.manage,organization.teachers.manage,organization.students.manage')
            ->name('members.edit');
        Route::put('/members/{member}', [OrganizationMemberController::class, 'update'])
            ->middleware('permission.any:organization.members.manage,organization.teachers.manage,organization.students.manage')
            ->name('members.update');
        Route::post('/members/{member}/resign', [OrganizationMemberController::class, 'resign'])
            ->middleware('permission.any:organization.members.manage,organization.teachers.manage,organization.students.manage')
            ->name('members.resign');
        Route::delete('/members/{member}', [OrganizationMemberController::class, 'destroy'])
            ->middleware('permission.any:organization.members.manage,organization.teachers.manage,organization.students.manage')
            ->name('members.destroy');

        // Phân công lớp phụ trách cho giáo viên (nguồn sự thật `teaching_assignments`).
        Route::put('/members/{member}/classes', [OrganizationMemberController::class, 'syncClasses'])
            ->middleware('permission.any:organization.teachers.manage,organization.teachers.assign')
            ->name('members.classes.sync');

        // Đặt lại mật khẩu thành viên theo ngày sinh (ddmmyyyy).
        Route::post('/members/{member}/reset-password', [OrganizationMemberController::class, 'resetPassword'])
            ->middleware('permission.any:organization.members.manage,organization.teachers.manage,organization.students.manage')
            ->name('members.reset-password');

        // Tài khoản quản trị — gửi link đặt lại / đặt lại mật khẩu trực tiếp.
        Route::post('/members/{user}/reset-link', [OrganizationMemberController::class, 'sendResetLink'])
            ->middleware('permission.any:organization.accounts.reset-password,organization.accounts.manage')
            ->name('members.reset-link');
        Route::post('/members/{user}/reset-password-direct', [OrganizationMemberController::class, 'resetPasswordDirect'])
            ->middleware('permission.any:organization.accounts.reset-password,organization.accounts.manage')
            ->name('members.reset-password-direct');

        // Khóa học / Môn học
        Route::get('/courses', [CourseController::class, 'index'])
            ->middleware('permission:organization.classes.view')
            ->name('courses.index');
        Route::get('/courses/create', [CourseController::class, 'create'])
            ->middleware('permission:organization.courses.manage')
            ->name('courses.create');
        Route::post('/courses', [CourseController::class, 'store'])
            ->middleware('permission:organization.courses.manage')
            ->name('courses.store');
        Route::get('/courses/{course}/edit', [CourseController::class, 'edit'])
            ->middleware('permission:organization.courses.manage')
            ->name('courses.edit');
        Route::put('/courses/{course}', [CourseController::class, 'update'])
            ->middleware('permission:organization.courses.manage')
            ->name('courses.update');
        Route::delete('/courses/{course}', [CourseController::class, 'destroy'])
            ->middleware('permission:organization.courses.manage')
            ->name('courses.destroy');

        // Lớp học
        Route::get('/classes', [ClassRoomController::class, 'index'])
            ->middleware('permission:organization.classes.view')
            ->name('classes.index');
        Route::get('/classes/create', [ClassRoomController::class, 'create'])
            ->middleware('permission:organization.classes.manage')
            ->name('classes.create');
        Route::post('/classes', [ClassRoomController::class, 'store'])
            ->middleware('permission:organization.classes.manage')
            ->name('classes.store');
        Route::get('/classes/{classroom}/edit', [ClassRoomController::class, 'edit'])
            ->middleware('permission:organization.classes.manage')
            ->name('classes.edit');
        Route::put('/classes/{classroom}', [ClassRoomController::class, 'update'])
            ->middleware('permission:organization.classes.manage')
            ->name('classes.update');
        Route::delete('/classes/{classroom}', [ClassRoomController::class, 'destroy'])
            ->middleware('permission:organization.classes.manage')
            ->name('classes.destroy');
        Route::get('/classes/{classroom}/members', [ClassRoomController::class, 'members'])
            ->middleware('permission:organization.classes.view')
            ->name('classes.members');
        // Dữ liệu thành viên lớp (JSON) — cho modal "Thành viên lớp" trong
        // danh sách, không cần rời trang.
        Route::get('/classes/{classroom}/members-data', [ClassRoomController::class, 'membersData'])
            ->middleware('permission:organization.classes.view')
            ->name('classes.members.data');
        Route::post('/classes/{classroom}/members', [ClassRoomController::class, 'addMember'])
            ->middleware('permission:organization.classes.manage')
            ->name('classes.members.add');
        // Phân công giảng viên phụ trách lớp (nút "Thêm giảng viên" ở khối
        // "Giảng viên phụ trách" trong popup "Thành viên lớp").
        Route::post('/classes/{classroom}/teachers', [ClassRoomController::class, 'assignTeacher'])
            ->middleware('permission:organization.classes.manage')
            ->name('classes.teachers.assign');
        // Tạo sinh viên MỚI + ghi danh vào lớp — từ popup "Thêm sinh viên".
        Route::post('/classes/{classroom}/students', [ClassRoomController::class, 'addStudent'])
            ->middleware('permission:organization.classes.manage')
            ->name('classes.students.add');
        Route::delete('/classes/{classroom}/members/{member}', [ClassRoomController::class, 'removeMember'])
            ->middleware('permission:organization.classes.manage')
            ->name('classes.members.remove');

        // Mở nhanh phiên điểm danh ngay từ trang Quản lý lớp học
        Route::post('/classes/{classroom}/attendance-session', [ClassRoomController::class, 'openSession'])
            ->middleware('permission:attendance.sessions.create')
            ->name('classes.attendance.open');
        Route::get('/classes/{classroom}/attendance-session/create', [ClassRoomController::class, 'createSessionForm'])
            ->middleware('permission:attendance.sessions.create')
            ->name('classes.attendance.create');

        // Cấu hình phương thức điểm danh (hạng mục 3.9)
        Route::get('/attendance-methods', [AttendanceMethodController::class, 'edit'])
            ->middleware('permission:organization.settings.manage')
            ->name('methods.edit');
        Route::put('/attendance-methods', [AttendanceMethodController::class, 'update'])
            ->middleware('permission:organization.settings.manage')
            ->name('methods.update');

        // Khóa học của giảng viên.
        Route::get('/teaching-courses', [TeachingCourseController::class, 'index'])
            ->middleware('permission:organization.teaching_courses.view')
            ->name('teaching-courses.index');
        Route::get('/teaching-courses/create', [TeachingCourseController::class, 'create'])
            ->middleware('permission:organization.teaching_courses.manage')
            ->name('teaching-courses.create');
        Route::post('/teaching-courses', [TeachingCourseController::class, 'store'])
            ->middleware('permission:organization.teaching_courses.manage')
            ->name('teaching-courses.store');
        Route::get('/teaching-courses/{course}', [TeachingCourseController::class, 'show'])
            ->middleware('permission:organization.teaching_courses.view')
            ->name('teaching-courses.show');
        Route::get('/teaching-courses/{course}/edit', [TeachingCourseController::class, 'edit'])
            ->middleware('permission:organization.teaching_courses.manage')
            ->name('teaching-courses.edit');
        Route::put('/teaching-courses/{course}', [TeachingCourseController::class, 'update'])
            ->middleware('permission:organization.teaching_courses.manage')
            ->name('teaching-courses.update');
        Route::delete('/teaching-courses/{course}', [TeachingCourseController::class, 'destroy'])
            ->middleware('permission:organization.teaching_courses.manage')
            ->name('teaching-courses.destroy');
        Route::post('/teaching-courses/{course}/members', [TeachingCourseController::class, 'enrollMembers'])
            ->middleware('permission:organization.teaching_courses.manage')
            ->name('teaching-courses.members.store');
        Route::delete('/teaching-courses/{course}/members/{member}', [TeachingCourseController::class, 'removeMember'])
            ->middleware('permission:organization.teaching_courses.manage')
            ->name('teaching-courses.members.destroy');
        Route::post('/teaching-courses/{course}/sessions', [TeachingCourseController::class, 'openSession'])
            ->middleware('permission:organization.teaching_courses.manage')
            ->name('teaching-courses.sessions.store');

        // Phiên điểm danh (hạng mục 3.2)
        // Danh sách sinh viên tham gia phiên (gom từ NHIỀU lớp).
        Route::get('/attendance/sessions/participants', [AttendanceSessionController::class, 'participants'])
            ->middleware('permission:attendance.sessions.create')
            ->name('attendance.sessions.participants');

        Route::get('/attendance/sessions', [AttendanceSessionController::class, 'index'])
            ->middleware('permission:attendance.sessions.view')
            ->name('attendance.sessions.index');
        Route::get('/attendance/sessions/create', [AttendanceSessionController::class, 'create'])
            ->middleware('permission:attendance.sessions.create')
            ->name('attendance.sessions.create');
        Route::post('/attendance/sessions', [AttendanceSessionController::class, 'store'])
            ->middleware('permission:attendance.sessions.create')
            ->name('attendance.sessions.store');
        Route::get('/attendance/sessions/{session}', [AttendanceSessionController::class, 'show'])
            ->middleware('permission:attendance.sessions.view')
            ->name('attendance.sessions.show');
        Route::get('/attendance/sessions/{session}/edit', [AttendanceSessionController::class, 'edit'])
            ->middleware('permission:attendance.sessions.update')
            ->name('attendance.sessions.edit');
        Route::put('/attendance/sessions/{session}', [AttendanceSessionController::class, 'update'])
            ->middleware('permission:attendance.sessions.update')
            ->name('attendance.sessions.update');
        Route::delete('/attendance/sessions/{session}', [AttendanceSessionController::class, 'destroy'])
            ->middleware('permission:attendance.sessions.cancel')
            ->name('attendance.sessions.destroy');
        Route::post('/attendance/sessions/{session}/open', [AttendanceSessionController::class, 'open'])
            ->middleware('permission:attendance.sessions.update')
            ->name('attendance.sessions.open');
        Route::post('/attendance/sessions/{session}/close', [AttendanceSessionController::class, 'close'])
            ->middleware('permission:attendance.sessions.close')
            ->name('attendance.sessions.close');
        Route::post('/attendance/sessions/{session}/cancel', [AttendanceSessionController::class, 'cancel'])
            ->middleware('permission:attendance.sessions.cancel')
            ->name('attendance.sessions.cancel');

        // Màn hình QR động (hạng mục 3.5)
        Route::get('/attendance/live/{session}', [AttendanceLiveController::class, 'show'])
            ->middleware('permission:attendance.sessions.view')
            ->name('attendance.live.index');
        Route::get('/attendance/live/{session}/qr', [AttendanceLiveController::class, 'qr'])
            ->middleware('permission:attendance.qr.issue')
            ->name('attendance.live.qr');

        // Kết quả điểm danh & điểm danh thủ công (hạng mục 3.7)
        // Ghi điểm danh thủ công nằm ngay trong trang chi tiết phiên.
        Route::get('/attendance/sessions/{session}/records', [AttendanceRecordController::class, 'index'])
            ->middleware('permission:attendance.records.view')
            ->name('attendance.records.index');
        Route::post('/attendance/sessions/{session}/records/manual', [AttendanceRecordController::class, 'markManually'])
            ->middleware('permission:attendance.manual.mark')
            ->name('attendance.records.manual');
        Route::put('/attendance/sessions/{session}/records/{record}', [AttendanceRecordController::class, 'override'])
            ->middleware('permission:attendance.records.override')
            ->name('attendance.records.override');
        Route::post('/attendance/sessions/{session}/check-in', [AttendanceRecordController::class, 'checkInByCode'])
            ->middleware('permission:attendance.manual.mark')
            ->name('attendance.checkin.code');

        // Endpoint polling fallback cho realtime (hạng mục 5.7)
        Route::get('/attendance/sessions/{session}/records/recent', [AttendanceRecordController::class, 'recent'])
            ->middleware('permission:attendance.records.view')
            ->name('attendance.records.recent');

        // Cổng quét QR của thành viên (hạng mục 3.6)
        Route::get('/attendance/check-in', [MemberCheckInController::class, 'index'])
            ->middleware('permission:member.portal.access')
            ->name('attendance.member.checkin.index');
        Route::post('/attendance/check-in', [MemberCheckInController::class, 'store'])
            ->middleware('permission:member.portal.access')
            ->name('attendance.member.checkin.store');

        // ---- Cổng điểm danh hợp nhất theo phiên (GĐ5) ----
        // Mã QR của giảng viên dẫn tới đây. Trang này tự dựng bước kiểm tra
        // theo yêu cầu của phiên (GPS / khuôn mặt / QR).
        Route::get('/attendance/check-in/{session}', [MemberSessionCheckInController::class, 'show'])
            ->middleware('permission:member.portal.access')
            ->name('attendance.member.checkin.session');
        Route::post('/attendance/check-in/{session}', [MemberSessionCheckInController::class, 'store'])
            ->middleware('permission:member.portal.access')
            ->name('attendance.member.checkin.session.store');
        Route::post('/attendance/check-in/{session}/verify-position', [MemberSessionCheckInController::class, 'verifyPosition'])
            ->middleware('permission:member.portal.access')
            ->name('attendance.member.checkin.session.verify');

        // GPS & realtime (GĐ5)
        Route::get('/attendance/gps', [MemberGpsController::class, 'index'])
            ->middleware('permission:member.portal.access')
            ->name('attendance.member.gps.index');
        Route::post('/attendance/gps/verify', [MemberGpsController::class, 'verify'])
            ->middleware('permission:member.portal.access')
            ->name('attendance.member.gps.verify');
        Route::post('/attendance/gps/check-in', [MemberGpsController::class, 'store'])
            ->middleware('permission:member.portal.access')
            ->name('attendance.member.gps.checkin');

        // Quản lý vị trí điểm danh (geo fence)
        Route::get('/attendance/geo-fences', [GeoFenceController::class, 'index'])
            ->middleware('permission:attendance.gps.manage')
            ->name('attendance.geo-fences.index');
        Route::post('/attendance/geo-fences', [GeoFenceController::class, 'store'])
            ->middleware('permission:attendance.gps.manage')
            ->name('attendance.geo-fences.store');
        Route::put('/attendance/geo-fences/{geoFence}', [GeoFenceController::class, 'update'])
            ->middleware('permission:attendance.gps.manage')
            ->name('attendance.geo-fences.update');
        Route::delete('/attendance/geo-fences/{geoFence}', [GeoFenceController::class, 'destroy'])
            ->middleware('permission:attendance.gps.manage')
            ->name('attendance.geo-fences.destroy');

        // Sinh trắc học — đăng ký & điểm danh bằng khuôn mặt (hạng mục 4.7 & 4.8)
        Route::get('/biometric/face', [MemberFaceController::class, 'index'])
            ->middleware('permission:biometric.face.enroll')
            ->name('biometric.face.index');
        Route::post('/biometric/face', [MemberFaceController::class, 'enroll'])
            ->middleware('permission:biometric.face.enroll')
            ->name('biometric.face.enroll');
        Route::delete('/biometric/face', [MemberFaceController::class, 'destroy'])
            ->middleware('permission:biometric.face.enroll')
            ->name('biometric.face.destroy');
        Route::get('/attendance/face-check-in', [MemberFaceController::class, 'checkInPage'])
            ->middleware('permission:member.portal.access')
            ->name('biometric.face.checkin.page');
        Route::post('/attendance/face-check-in', [MemberFaceController::class, 'checkIn'])
            ->middleware('permission:member.portal.access')
            ->name('biometric.face.checkin');
        Route::post('/attendance/face-verify', [MemberFaceController::class, 'verify'])
            ->middleware('permission:member.portal.access')
            ->name('biometric.face.verify');
    });
