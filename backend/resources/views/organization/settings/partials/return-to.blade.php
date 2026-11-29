{{--
    Field ẩn `_return_to`.

    Các form cấu hình tổ chức được dùng chung giữa **trang đầy đủ** và **hub
    "Cài đặt tổ chức"**. Khi submit từ hub, field này giúp controller quay lại
    đúng tab đang làm việc thay vì đẩy người dùng sang trang cũ.

    Biến `$hubReturn` do `OrganizationSettingsController` truyền vào —
    rỗng khi partial được include từ trang đầy đủ.
--}}
@if (! empty($hubReturn))
    <input type="hidden" name="_return_to" value="{{ $hubReturn }}">
@endif
