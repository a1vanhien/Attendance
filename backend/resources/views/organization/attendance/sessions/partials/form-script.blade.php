{{--
    Script xử lý form phiên điểm danh — dùng chung cho:
      - Trang form riêng (`organization.attendance.sessions.form`)
      - Modal sửa/tạo trong danh sách (`organization.attendance.sessions.partials.form-modal`)

    Yêu cầu biến: $sessionFencesJson, $selectedParticipants
--}}
<script type="module">
    const mapEl = document.getElementById('sap-session-map');
    const latEl = document.getElementById('gps_latitude');
    const lonEl = document.getElementById('gps_longitude');
    const radiusSlider = document.getElementById('sap-session-radius-slider');
    const radiusInput = document.getElementById('gps_radius_m');
    const radiusValue = document.getElementById('sap-session-radius-value');
    const statusEl = document.getElementById('sap-session-map-status');

    // Danh sách vùng điểm danh của tổ chức.
    // PHẢI khai báo ở cấp module: trước đây biến `fences` chỉ nằm trong
    // callback của nút "Dùng vị trí đã cấu hình" nhưng lại được dùng ở
    // các callback khác → `ReferenceError: fences is not defined`.
    const fences = {!! $sessionFencesJson !!};

    function syncRadius(value) {
        radiusInput.value = value;
        radiusValue.textContent = Number(value).toLocaleString('vi-VN') + ' m';
        mapEl?.setPickerRadius?.(Number(value));
    }

    function setStatus(message, tone = 'text-bg-light') {
        statusEl.className = 'badge ' + tone;
        statusEl.textContent = message;
    }

    radiusSlider?.addEventListener('input', (event) => {
        syncRadius(event.target.value);
    });

    // Chọn toạ độ trên bản đồ -> điền vào form.
    mapEl?.addEventListener('sap:map-pick', (event) => {
        const { latitude, longitude } = event.detail;

        latEl.value = Number(latitude).toFixed(7);
        lonEl.value = Number(longitude).toFixed(7);
        setStatus('Đã đặt vị trí', 'text-bg-success');
    });

    // Dùng vị trí GPS hiện tại.
    document.getElementById('sap-session-current')?.addEventListener('click', async (event) => {
        const button = event.currentTarget;

        button.disabled = true;

        try {
            const position = await window.sapGeolocation.getCurrentPosition();

            latEl.value = position.latitude.toFixed(7);
            lonEl.value = position.longitude.toFixed(7);
            mapEl?.setPicker?.(position.latitude, position.longitude, Number(radiusInput.value));
            setStatus('Đã đặt vị trí', 'text-bg-success');

            window.sapToast?.('Đã lấy vị trí hiện tại.', 'success');
        } catch (error) {
            window.sapToast?.(error?.message ?? 'Không lấy được vị trí hiện tại.', 'error');
        } finally {
            button.disabled = false;
        }
    });

    // Dùng vị trí điểm danh đã cấu hình của tổ chức.
    document.getElementById('sap-session-use-fence')?.addEventListener('click', () => {
        const fence = fences.find((f) => f.is_default) ?? fences[0];

        if (! fence) {
            return;
        }

        latEl.value = Number(fence.latitude).toFixed(7);
        lonEl.value = Number(fence.longitude).toFixed(7);
        radiusSlider.value = fence.radius_m;
        syncRadius(fence.radius_m);
        mapEl?.setPicker?.(Number(fence.latitude), Number(fence.longitude), Number(fence.radius_m));
        setStatus('Vị trí: ' + fence.name, 'text-bg-success');
    });

    // Bỏ vị trí (dùng geo fence của tổ chức).
    document.getElementById('sap-session-clear')?.addEventListener('click', () => {
        latEl.value = '';
        lonEl.value = '';
        mapEl?.setFences?.(fences);
        setStatus('Chưa đặt vị trí');
    });

    // Khởi tạo: nếu phiên đã có toạ độ thì đặt marker.
    mapEl?.addEventListener('sap:map-ready', () => {
        const lat = parseFloat(latEl.value);
        const lon = parseFloat(lonEl.value);

        if (Number.isFinite(lat) && Number.isFinite(lon)) {
            mapEl.setPicker?.(lat, lon, Number(radiusInput.value));
            setStatus('Đã đặt vị trí', 'text-bg-success');
        } else {
            mapEl.setFences?.(fences);
        }
    });

    // ------------------------------------------------------------------
    // Roster đa lớp — chọn nhiều lớp, gom sinh viên (dedupe client-side).
    // ------------------------------------------------------------------
    const rosterListEl = document.getElementById('sap-roster-list');
    const rosterInputsEl = document.getElementById('sap-roster-inputs');
    const rosterCountEl = document.getElementById('sap-roster-count');
    const rosterSearchEl = document.getElementById('sap-roster-search');

    // Map = danh sách sinh viên đã chọn, key = member id → chống trùng khi
    // 1 sinh viên học ở nhiều lớp.
    const selectedStudents = new Map();

    function syncRosterInputs() {
        rosterInputsEl.innerHTML = '';

        for (const student of selectedStudents.values()) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'participant_ids[]';
            input.value = student.id;
            rosterInputsEl.appendChild(input);
        }

        rosterCountEl.textContent = 'Đã chọn: ' + selectedStudents.size + ' sinh viên';
    }

    function studentRowHtml(student, classLabel) {
        const checked = selectedStudents.has(student.id) ? ' checked' : '';
        const name = student.full_name + (student.member_code ? ' (' + student.member_code + ')' : '');

        return '<div class="form-check roster-student-item" data-search="' +
            name.toLowerCase() + '" data-class-id="' + (student.class_id ?? '') + '">' +
            '<input class="form-check-input roster-student-checkbox" type="checkbox" value="' +
            student.id + '" id="roster-student-' + student.id + '"' + checked + '>' +
            '<label class="form-check-label small" for="roster-student-' + student.id + '">' +
            student.full_name +
            (student.member_code ? ' <span class="text-muted">(' + student.member_code + ')</span>' : '') +
            (classLabel ? ' <span class="badge text-bg-light border">' + classLabel + '</span>' : '') +
            '</label></div>';
    }

    function renderRoster(payload) {
        if (! rosterListEl) {
            return;
        }

        const classes = payload.classes ?? [];
        const students = payload.students ?? [];

        if (students.length === 0) {
            rosterListEl.innerHTML = '<p class="text-muted small mb-0" id="sap-roster-empty">' +
                'Các lớp đã chọn chưa có sinh viên nào.</p>';
            return;
        }

        // Nhóm sinh viên theo lớp để hiển thị rõ ràng.
        const byClass = new Map();

        for (const classroom of classes) {
            byClass.set(classroom.id, classroom);
        }

        let html = '';

        for (const classroom of classes) {
            const inClass = students.filter((s) => (s.class_id ?? null) === classroom.id);

            if (inClass.length === 0) {
                continue;
            }

            html += '<div class="mb-3"><div class="fw-semibold small mb-1">' +
                classroom.name + '</div>';

            for (const student of inClass) {
                html += studentRowHtml(student, '');
            }

            html += '</div>';
        }

        // Sinh viên không gắn lớp cụ thể (phòng ban) → gom cuối.
        const orphan = students.filter((s) => ! byClass.has(s.class_id ?? null));

        if (orphan.length > 0) {
            html += '<div class="mb-2"><div class="fw-semibold small mb-1">Khác</div>';

            for (const student of orphan) {
                html += studentRowHtml(student, '');
            }

            html += '</div>';
        }

        rosterListEl.innerHTML = html;

        bindRosterCheckboxes();
        applyRosterSearch();
    }

    function bindRosterCheckboxes() {
        rosterListEl?.querySelectorAll('.roster-student-checkbox').forEach((checkbox) => {
            checkbox.addEventListener('change', () => {
                const id = Number(checkbox.value);

                if (checkbox.checked) {
                    const label = checkbox.closest('.form-check')?.querySelector('label');
                    const nameText = label ? label.textContent.trim() : '';

                    selectedStudents.set(id, { id: id, full_name: nameText });
                } else {
                    selectedStudents.delete(id);
                }

                syncRosterInputs();
            });
        });
    }

    function applyRosterSearch() {
        const keyword = (rosterSearchEl?.value ?? '').trim().toLowerCase();

        rosterListEl?.querySelectorAll('.roster-student-item').forEach((item) => {
            const haystack = item.dataset.search ?? '';

            item.hidden = keyword !== '' && ! haystack.includes(keyword);
        });
    }

    let rosterRequest = null;

    async function loadRoster() {
        const classIds = Array.from(
            document.querySelectorAll('.roster-class-checkbox:checked')
        ).map((el) => el.value);

        if (classIds.length === 0) {
            renderRoster({ classes: [], students: [] });
            return;
        }

        const url = new URL(@json(route('organization.attendance.sessions.participants')), window.location.origin);

        classIds.forEach((id) => url.searchParams.append('class_ids[]', id));

        rosterRequest?.abort();
        rosterRequest = new AbortController();

        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: rosterRequest.signal,
            });

            if (! response.ok) {
                throw new Error('Không tải được danh sách sinh viên.');
            }

            renderRoster(await response.json());
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            window.sapToast?.(error.message ?? 'Không tải được danh sách sinh viên.', 'error');
        }
    }

    document.querySelectorAll('.roster-class-checkbox').forEach((checkbox) => {
        checkbox.addEventListener('change', loadRoster);
    });

    rosterSearchEl?.addEventListener('input', applyRosterSearch);

    document.getElementById('sap-roster-select-all')?.addEventListener('click', () => {
        rosterListEl?.querySelectorAll('.roster-student-checkbox').forEach((checkbox) => {
            if (checkbox.hidden) {
                return;
            }

            if (! checkbox.checked) {
                checkbox.checked = true;
                checkbox.dispatchEvent(new Event('change'));
            }
        });
    });

    document.getElementById('sap-roster-clear')?.addEventListener('click', () => {
        selectedStudents.clear();
        syncRosterInputs();

        rosterListEl?.querySelectorAll('.roster-student-checkbox').forEach((checkbox) => {
            checkbox.checked = false;
        });
    });

    // Nạp sẵn các sinh viên đã chọn (khi sửa phiên).
    (() => {
        const preset = @json($selectedParticipants ?? []);

        preset.forEach((id) => {
            selectedStudents.set(Number(id), { id: Number(id), full_name: '' });
        });

        syncRosterInputs();
    })();
</script>
