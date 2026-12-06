<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\CheckInReview;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Giảng viên xác nhận các yêu cầu điểm danh thủ công.
 *
 * Yêu cầu phát sinh khi:
 *  - Thành viên ở ngoài vùng / GPS không đủ chính xác nhưng vẫn muốn điểm danh.
 *  - Khuôn mặt không khớp quá N lần -> thành viên gửi ảnh để giảng viên xem.
 *
 * Giảng viên xem ảnh khuôn mặt (nếu có) và 2 điểm vị trí (vị trí thành viên
 * + tâm vùng điểm danh) rồi bấm Duyệt hoặc Từ chối.
 */
class CheckInReviewController extends Controller
{
    public function __construct(
        protected \App\Services\Attendance\CheckInReviewService $reviews,
    ) {}

    /**
     * Danh sách yêu cầu đang chờ của một phiên.
     */
    public function index(Request $request, AttendanceSession $session): JsonResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $reviews = $this->reviews->pendingForSession($session);

        return response()->json([
            'success' => true,
            'data' => $reviews->map(fn (CheckInReview $review): array => [
                'id' => $review->getKey(),
                'member_id' => $review->member_id,
                'member_name' => $review->member?->full_name,
                'reason_type' => $review->reason_type,
                'reason_label' => CheckInReview::reasonLabel($review->reason_type),
                'gps_code' => $review->gps_code,
                'latitude' => $review->latitude !== null ? (float) $review->latitude : null,
                'longitude' => $review->longitude !== null ? (float) $review->longitude : null,
                'accuracy_m' => $review->accuracy_m,
                'distance_m' => $review->distance_m,
                'face_similarity' => $review->face_similarity !== null ? (float) $review->face_similarity : null,
                'face_attempts' => $review->face_attempts,
                'has_face_image' => $review->hasFaceImage(),
                'face_image_url' => $review->hasFaceImage()
                    ? route('organization.attendance.review.face-image', $review)
                    : null,
                'note' => $review->note,
                'created_at' => $review->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    /**
     * Ảnh chụp khuôn mặt của yêu cầu (chỉ giảng viên/admin được xem).
     */
    public function faceImage(Request $request, CheckInReview $review): Response
    {
        $organization = $this->organization($request);

        abort_unless((int) $review->organization_id === (int) $organization->getKey(), 404);
        abort_unless($review->hasFaceImage(), 404);

        abort_unless(
            \Illuminate\Support\Facades\Storage::disk('local')->exists($review->face_image_path),
            404
        );

        $binary = \Illuminate\Support\Facades\Storage::disk('local')->get($review->face_image_path);

        return response($binary, 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /**
     * Giảng viên duyệt / từ chối yêu cầu.
     */
    public function review(Request $request): JsonResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'review_id' => ['required', 'integer'],
            'approve' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $review = CheckInReview::query()
            ->where('organization_id', $organization->getKey())
            ->findOrFail((int) $data['review_id']);

        $result = $this->reviews->review(
            $organization,
            $review,
            $request->user(),
            (bool) $data['approve'],
            $data['note'] ?? null,
        );

        return response()->json([
            'success' => $result['ok'],
            'message' => $result['message'],
            'code' => $result['code'],
            'data' => [
                'status' => $result['review']?->status,
                'record_id' => $result['review']?->record_id,
            ],
        ], $result['ok'] ? 200 : 422);
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
