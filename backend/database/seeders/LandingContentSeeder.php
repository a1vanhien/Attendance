<?php

namespace Database\Seeders;

use App\Models\LandingBanner;
use App\Models\LandingPost;
use Illuminate\Database\Seeder;

/**
 * Nội dung mẫu cho trang chủ công khai.
 *
 * Idempotent: chạy lại nhiều lần không tạo trùng (dựa trên `slug` của
 * bài viết và `title` của banner).
 */
class LandingContentSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedBanners();
        $this->seedPosts();
    }

    /**
     * Banner mặc định — dùng ảnh SVG dự phòng đi kèm.
     */
    protected function seedBanners(): void
    {
        $banners = [
            [
                'title' => 'Điểm danh thông minh cho mọi tổ chức',
                'subtitle' => 'Nhận diện khuôn mặt · GPS · Realtime · Báo cáo thời gian thực',
                'fallback_image' => asset('images/landing-banner-fallback.svg'),
                'sort_order' => 0,
                'is_active' => true,
            ],
            [
                'title' => 'Một hệ thống cho đại học, trường học và doanh nghiệp',
                'subtitle' => 'Cơ cấu tổ chức · Phân quyền RBAC · Gói dịch vụ & hạn mức',
                'fallback_image' => asset('images/landing-banner-fallback.svg'),
                'sort_order' => 1,
                'is_active' => true,
            ],
        ];

        foreach ($banners as $banner) {
            LandingBanner::query()->firstOrCreate(
                ['title' => $banner['title']],
                $banner,
            );
        }
    }

    /**
     * Bài viết mẫu.
     */
    protected function seedPosts(): void
    {
        $posts = [
            [
                'title' => 'Hướng dẫn điểm danh bằng nhận diện khuôn mặt',
                'slug' => 'huong-dan-diem-danh-bang-nhan-dien-khuon-mat',
                'excerpt' => 'Cài đặt thử thách liveness, đăng ký khuôn mặt cho thành viên và xử lý các trường hợp nhận diện sai.',
                'body' => "Để bật điểm danh bằng khuôn mặt cho một lớp, quản trị viên cần thực hiện theo 3 bước.\n\n"
                    ."1. Bật phương thức nhận diện khuôn mặt trong cài đặt điểm danh của tổ chức, sau đó mở phiên điểm danh và chọn phương thức \"Khuôn mặt\".\n\n"
                    ."2. Thành viên đăng ký khuôn mặt tại trang hồ sơ cá nhân. Hệ thống yêu cầu quay đầu theo hướng dẫn để chống giả mạo bằng ảnh hoặc video.\n\n"
                    ."3. Kết quả hiển thị ngay trên màn hình giảng viên nhờ kênh realtime. Nếu nhận diện sai, quản trị viên có thể sửa kết quả hoặc chuyển sang điểm danh thủ công kèm lý do.",
                'category' => 'huong-dan',
                'status' => 'published',
                'is_featured' => true,
                'published_at' => now()->subDays(2),
            ],
            [
                'title' => 'Điểm danh GPS với geofence và phát hiện vị trí giả lập',
                'slug' => 'diem-danh-gps-voi-geofence-va-phat-hien-vi-tri-gia-lap',
                'excerpt' => 'Giới hạn bán kính điểm danh, kiểm tra phía máy chủ và cảnh báo khi phát hiện vị trí bị giả lập.',
                'body' => "Geofence cho phép giới hạn khu vực hợp lệ quanh địa điểm học tập. Mỗi phiên điểm danh có thể đặt bán kính cho phép, thường từ 100 đến 300 mét tùy mô hình vận hành.\n\n"
                    ."Khi thành viên gửi vị trí, hệ thống kiểm tra ở phía máy chủ — không tin vào dữ liệu do trình duyệt báo. Các trường hợp bị nghi ngờ giả lập (mô phỏng vị trí, thay đổi vị trí quá nhanh) được đánh dấu để quản trị viên kiểm tra thủ công.",
                'category' => 'huong-dan',
                'status' => 'published',
                'is_featured' => false,
                'published_at' => now()->subDays(6),
            ],
            [
                'title' => 'Cập nhật: thanh toán trực tuyếp qua MoMo và ZaloPay',
                'slug' => 'cap-nhat-thanh-toan-truc-tuyen-qua-momo-va-zalopay',
                'excerpt' => 'Gói dịch vụ giờ có thể thanh toán trực tiếp qua cổng MoMo hoặc ZaloPay, kèm đối soát giao dịch trên trang Super Admin.',
                'body' => "Nền tảng đã tích hợp thanh toán trực tuyếp với hai cổng phổ biến tại Việt Nam: MoMo và ZaloPay.\n\n"
                    ."Super Admin cấu hình thông tin cổng (Partner Code, Access Token, Secret Key / App ID, App Secret) ngay trên giao diện web. Thông tin bí mật được mã hóa khi lưu vào cơ sở dữ liệu.\n\n"
                    ."Tổ chức đang dùng thử có thể nâng cấp hoặc gia hạn gói dịch vụ và thanh toán ngay trên trang quản lý. Toàn bộ giao dịch được theo dõi, đối soát và hoàn tiền trong mục Giao dịch.",
                'category' => 'cap-nhat',
                'status' => 'published',
                'is_featured' => false,
                'published_at' => now()->subDays(11),
            ],
            [
                'title' => 'Báo cáo điểm danh và xuất Excel theo từng đơn vị',
                'slug' => 'bao-cao-diem-danh-va-xuat-excel-theo-tung-don-vi',
                'excerpt' => 'Tổng hợp kết quả theo lớp, khoa hoặc khóa học; so sánh hai kỳ và xuất báo cáo ra Excel.',
                'body' => "Báo cáo điểm danh gồm các chỉ số tổng hợp: tỉ lệ có mặt, vắng mặt, điểm danh muộn và điểm danh bằng phương thức nào.\n\n"
                    ."Báo cáo có thể lọc theo đơn vị, lớp, khóa học và khoảng thời gian. Chức năng so sánh hai kỳ giúp đơn vị thấy ngay xu hướng điểm danh.\n\n"
                    ."Toàn bộ kết quả xuất ra file Excel để gửi hoặc lưu trữ theo quy định của đơn vị.",
                'category' => 'tin-tuc',
                'status' => 'published',
                'is_featured' => false,
                'published_at' => now()->subDays(18),
            ],
            [
                'title' => 'Gói dịch vụ và hạn mức sử dụng cho tổ chức',
                'slug' => 'goi-dich-vu-va-han-muc-su-dung-cho-to-chuc',
                'excerpt' => 'Theo dõi số thành viên, số phiên điểm danh và số lượt nhận diện khuôn mặt theo từng tháng.',
                'body' => "Mỗi tổ chức đăng ký một gói dịch vụ xác định số thành viên tối đa, số phiên điểm danh mỗi tháng, số lượt điểm danh và số lượt nhận diện khuôn mặt mỗi tháng.\n\n"
                    ."Hệ thống cảnh báo trước khi đạt hạn mức và tự khoá khi quá hạn sử dụng hoặc hết thời hạn gói. Quản trị viên tổ chức có thể theo dõi mức sử dụng hiện tại tại trang quản lý thuê bao.",
                'category' => 'giai-phap',
                'status' => 'published',
                'is_featured' => false,
                'published_at' => now()->subDays(25),
            ],
        ];

        foreach ($posts as $post) {
            LandingPost::query()->firstOrCreate(
                ['slug' => $post['slug']],
                $post,
            );
        }
    }
}
