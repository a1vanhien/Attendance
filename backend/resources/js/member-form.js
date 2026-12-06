/**
 * Trợ giúp form thành viên:
 *
 *   1. Ô nhập ngày theo định dạng `dd/mm/yyyy` (tự động thêm dấu `/`).
 *   2. Nhãn + ẩn/hiện khối "lớp" theo vai trò đang chọn.
 */

/**
 * Gắt mask dd/mm/yyyy cho một ô nhập.
 */
function bindDateInput(input) {
    if (input.dataset.sapDateBound === '1') {
        return;
    }

    input.dataset.sapDateBound = '1';

    const normalize = () => {
        const digits = input.value.replace(/\D/g, '').slice(0, 8);

        if (digits.length === 0) {
            input.value = '';

            return;
        }

        if (digits.length <= 2) {
            input.value = digits;

            return;
        }

        if (digits.length <= 4) {
            input.value = digits.slice(0, 2) + '/' + digits.slice(2);

            return;
        }

        input.value = digits.slice(0, 2) + '/' + digits.slice(2, 4) + '/' + digits.slice(4);
    };

    input.addEventListener('input', (event) => {
        // Chỉ cho phép nhập số và dấu `/`.
        const cleaned = event.target.value.replace(/[^\d/]/g, '');

        event.target.value = cleaned;
        normalize();
    });

    input.addEventListener('blur', normalize);

    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
        }
    });
}

/**
 * Ẩn / hiện các khối của form theo vai trò.
 *
 * Vai trò luôn CỐ ĐỊNH theo tab (giảng viên / học sinh) — không còn dropdown
 * chọn vai trò. Hàm này chỉ chỉnh nhãn khối "lớp" cho đúng ngữ nghĩa:
 *
 *   - `instructor` → "Lớp phụ trách"  (tuỳ chọn, chọn nhiều)
 *   - `student`    → "Lớp đang học"   (BẮT BUỘC, chọn nhiều)
 *
 * LƯU Ý: vai trò "Trưởng đơn vị / Trưởng khoa" đã được gộp vào `instructor`
 * (xem `PermissionCatalog::ORGANIZATION_ROLES`) → không còn nhánh riêng.
 */
function bindRoleSwitcher(root) {
    const roleSelect = root.querySelector('#mf_role');

    // Không còn dropdown vai trò — dùng hidden input cố định.
    const roleField = root.querySelector('input[name="role"][type="hidden"]');

    if (roleSelect && roleSelect.dataset.sapRoleBound !== '1') {
        roleSelect.dataset.sapRoleBound = '1';

        roleSelect.addEventListener('change', () => applyRole(root, roleSelect.value));
    }

    if (!roleSelect && roleField && roleField.dataset.sapRoleBound !== '1') {
        roleField.dataset.sapRoleBound = '1';

        applyRole(root, roleField.value);
    }
}

/**
 * Áp nhãn + ẩn/hiện khối "lớp" theo vai trò.
 */
function applyRole(root, role) {
    const classesBlock = root.querySelector('[data-sap-role-block="classes"]');
    const classesLabel = root.querySelector('[data-sap-role-label="classes"]');
    const classLabel = classesLabel?.dataset.classLabel || 'Lớp';

    if (!classesBlock) {
        return;
    }

    // Vai trò "Trưởng đơn vị / Trưởng khoa" đã được gộp vào "Giảng viên"
    // → mọi giảng viên đều có khối lớp phụ trách.

    if (!classesLabel) {
        return;
    }

    // Nhãn luôn kèm dấu * cho sinh viên (bắt buộc chọn lớp).
    const requiredMark = role === 'student' ? ' <span class="text-danger">*</span>' : '';

    classesLabel.innerHTML = role === 'student'
        ? `${classLabel} đang học${requiredMark}`
        : `${classLabel} phụ trách`;
}

/**
 * Bộ chọn lớp dạng dropdown — cập nhật nhãn trên nút theo lựa chọn.
 *
 * Giới hạn số lớp:
 *   - Sinh viên (`student`)  → chỉ được thuộc **1 lớp**; tick lớp khác sẽ bỏ
 *     tick lớp trước (dùng nhiều học phần, nhưng chỉ 1 lớp).
 *   - Giảng viên (`instructor`) → tối đa `maxClassesPerTeacher` lớp (cấu hình
 *     của tổ chức, mặc định 1). Đọc từ `data-sap-class-max` trên nút.
 */
function bindClassPicker(picker) {
    if (picker.dataset.sapClassPickerBound === '1') {
        return;
    }

    picker.dataset.sapClassPickerBound = '1';

    const label = picker.querySelector('[data-sap-class-picker-label]');
    const options = Array.from(picker.querySelectorAll('[data-sap-class-option]'));
    const role = picker.dataset.sapClassRole || 'instructor';
    const max = role === 'student'
        ? 1
        : parseInt(picker.dataset.sapClassMax || '1', 10);

    // Thứ tự người dùng đã tick — dùng để biết lớp nào "cũ nhất" khi vượt hạn mức.
    let pickedOrder = options.filter((option) => option.checked).map((option) => option.value);

    const selected = () => options.filter((option) => option.checked);

    const updateLabel = () => {
        if (!label) {
            return;
        }

        const names = selected().map((option) => option.dataset.label || option.value);

        label.textContent = names.length > 0
            ? names.join(', ')
            : label.dataset.emptyLabel || label.textContent;
    };

    picker.addEventListener('change', (event) => {
        const option = event.target;

        if (! option.matches('[data-sap-class-option]')) {
            return;
        }

        if (option.checked) {
            // Ghi nhận lớp vừa tick vào cuối danh sách thứ tự.
            pickedOrder = pickedOrder.filter((value) => value !== option.value);
            pickedOrder.push(option.value);

            if (pickedOrder.length > max) {
                // Vượt giới hạn → bỏ tick lớp CŨ NHẤT, giữ lại `max` lớp mới nhất.
                const dropped = pickedOrder.splice(0, pickedOrder.length - max);

                dropped.forEach((value) => {
                    const item = options.find((opt) => opt.value === value);

                    if (item) {
                        item.checked = false;
                    }
                });

                notifyLimit();
            }
        } else {
            pickedOrder = pickedOrder.filter((value) => value !== option.value);
        }

        updateLabel();
    });

    function notifyLimit() {
        const message = role === 'student'
            ? 'Mỗi sinh viên chỉ được thuộc 1 lớp. Bạn có thể đăng ký nhiều học phần trong lớp đó.'
            : `Mỗi giảng viên chỉ được phụ trách tối đa ${max} lớp.`;

        if (typeof window.sapToast === 'function') {
            window.sapToast(message, 'warning');

            return;
        }

        window.alert(message);
    }

    updateLabel();

    // ---------------------------------------------------------------
    // Lọc lớp theo KHOA / NGÀNH — bắt buộc chọn khoa trước, sau đó mới
    // hiện các lớp thuộc khoa đó (mỗi lớp luôn thuộc đúng 1 ngành).
    // ---------------------------------------------------------------
    if (picker.dataset.sapClassFilterDepartment === '1') {
        const root = picker.closest('form') || document;
        const departmentSelect = root.querySelector('[data-sap-department-select]');
        const majorSelect = root.querySelector('[data-sap-major-select]');
        const items = Array.from(picker.querySelectorAll('[data-sap-class-item]'));

        if (departmentSelect && items.length > 0) {
            const emptyHint = document.createElement('span');
            emptyHint.className = 'dropdown-item-text text-muted small px-3 py-2 d-none';
            emptyHint.dataset.sapClassEmptyHint = '1';
            emptyHint.textContent = 'Khoa đã chọn chưa có lớp nào.';

            const menu = picker.querySelector('.dropdown-menu');

            if (menu) {
                menu.appendChild(emptyHint);
            }

            const applyFilter = () => {
                const majorId = String(majorSelect?.value || '').trim();
                let visible = 0;

                items.forEach((item) => {
                    const itemDepartment = String(item.dataset.departmentId || '').trim();
                    const input = item.querySelector('[data-sap-class-option]');

                    // Chưa chọn NGÀNH → ẩn lớp CHƯA được gán, nhưng giữ lại các
                    // lớp đang phụ trách (để không mất phân công khi sửa hồ sơ).
                    let matches;

                    if (majorId === '') {
                        matches = Boolean(input && input.checked);
                    } else {
                        // Đã chọn ngành → chỉ lớp của ngành đó.
                        matches = itemDepartment === majorId;
                    }

                    item.classList.toggle('d-none', !matches);

                    if (!matches) {
                        // Bỏ tick lớp không còn thuộc khoa/ngành đang chọn.
                        if (input && input.checked) {
                            input.checked = false;
                            pickedOrder = pickedOrder.filter((value) => value !== input.value);
                        }
                    } else {
                        visible += 1;
                    }
                });

                emptyHint.classList.toggle('d-none', visible > 0);

                updateLabel();
            };

            departmentSelect.addEventListener('change', applyFilter);
            majorSelect?.addEventListener('change', applyFilter);

            // Áp lọc ngay khi mở form (khôi phục dữ liệu khi validate lỗi).
            applyFilter();
        }
    }
}

/**
 * Lọc danh sách NGÀNH theo KHOA đã chọn + đồng bộ LỚP theo ngành.
 */
function bindDepartmentMajorLink(root) {
    const departmentSelect = root.querySelector('[data-sap-department-select]');
    const majorSelect = root.querySelector('[data-sap-major-select]');

    if (!departmentSelect || !majorSelect) {
        return;
    }

    const majorOptions = Array.from(majorSelect.querySelectorAll('option[data-parent-id]'));
    const majorPlaceholder = majorSelect.querySelector('option[value=""]');

    const applyMajorFilter = () => {
        const departmentId = String(departmentSelect.value || '').trim();
        let visible = 0;

        // Chưa chọn khoa → khóa ô ngành, chỉ hiện dòng "— Chọn khoa trước —".
        if (majorPlaceholder) {
            majorPlaceholder.textContent = departmentId === ''
                ? '— Chọn khoa trước —'
                : '— Chọn ngành —';
        }

        majorSelect.disabled = departmentId === '';

        majorOptions.forEach((option) => {
            const parentId = String(option.dataset.parentId || '').trim();

            // Chưa chọn KHOA → ẩn hết ngành (chỉ hiện dòng "— Chọn khoa trước —").
            // Đã chọn khoa → chỉ hiện ngành thuộc khoa đó.
            const matches = departmentId !== '' && parentId === departmentId;

            option.classList.toggle('d-none', !matches);
            option.disabled = !matches;

            if (!matches && option.selected) {
                option.selected = false;
                majorSelect.value = '';
            }

            if (matches) {
                visible += 1;
            }
        });

        // Đã chọn khoa nhưng chưa chọn ngành → chọn ngành đầu tiên của khoa.
        if (majorSelect.value === '' && visible > 0) {
            const first = majorOptions.find((option) => !option.disabled);

            if (first) {
                first.selected = true;
                majorSelect.value = first.value;
            }
        }
    };

    departmentSelect.addEventListener('change', applyMajorFilter);

    // Áp lọc ngay khi mở form.
    applyMajorFilter();
}

export function initMemberForm(root = document) {
    root.querySelectorAll('[data-sap-date]').forEach(bindDateInput);
    root.querySelectorAll('[data-sap-class-picker]').forEach(bindClassPicker);
    bindRoleSwitcher(root);
    bindDepartmentMajorLink(root);
}

document.addEventListener('DOMContentLoaded', () => {
    initMemberForm();
});
