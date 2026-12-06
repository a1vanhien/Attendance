{{--
    Popup "Thêm sinh viên vào khóa học".

    Dùng MODULE DÙNG CHUNG: `<x-student-picker-modal />`
    (resources/views/components/student-picker-modal.blade.php)

    Module chung này cũng được dùng cho "Danh sách tham gia" của phiên điểm
    danh → không lặp lại logic chọn sinh viên.

    Yêu cầu biến: $departments
--}}
<x-student-picker-modal
    id="sap-enroll"
    title="Thêm sinh viên vào khóa học"
    title-prefix="Thêm sinh viên vào khóa học — "
    input-name="member_ids[]"
    submit-label="Thêm vào khóa học"
    disabled-label="Đã có trong khóa"
    :departments="$departments ?? []" />
