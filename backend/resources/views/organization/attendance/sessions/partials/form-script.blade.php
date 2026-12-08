{{--
    Script xử lý form phiên điểm danh — dùng chung cho cả chế độ tạo và sửa
    (tab "Tạo phiên" và form sửa mở từ danh sách).

    Yêu cầu biến: $selectedParticipants
--}}
<script type="module">
    const mapEl = document.getElementById('sap-session-map');
    const latEl = document.getElementById('gps_latitude');
    const lonEl = document.getElementById('gps_longitude');
    const radiusSlider = document.getElementById('sap-session-radius-slider');
    const radiusInput = document.getElementById('gps_radius_m');
    const radiusValue = document.getElementById('sap-session-radius-value');
    const statusEl = document.getElementById('sap-session-map-status');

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
        window.dispatchEvent(new CustomEvent('sap:gps-location-changed'));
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
            window.dispatchEvent(new CustomEvent('sap:gps-location-changed'));

            window.sapToast?.('Đã lấy vị trí hiện tại.', 'success');
        } catch (error) {
            window.sapToast?.(error?.message ?? 'Không lấy được vị trí hiện tại.', 'error');
        } finally {
            button.disabled = false;
        }
    });

    // Bỏ vị trí (không đặt vị trí cho phiên).
    document.getElementById('sap-session-clear')?.addEventListener('click', () => {
        latEl.value = '';
        lonEl.value = '';
        setStatus('Chưa đặt vị trí');
        window.dispatchEvent(new CustomEvent('sap:gps-location-changed'));
    });

    // Khởi tạo: nếu phiên đã có toạ độ thì đặt marker.
    mapEl?.addEventListener('sap:map-ready', () => {
        const lat = parseFloat(latEl.value);
        const lon = parseFloat(lonEl.value);

        if (Number.isFinite(lat) && Number.isFinite(lon)) {
            mapEl.setPicker?.(lat, lon, Number(radiusInput.value));
            setStatus('Đã đặt vị trí', 'text-bg-success');
        }
    });

    // ------------------------------------------------------------------
    // Bắt buộc chọn ít nhất 1 phương thức điểm danh
    // + ẩn/hiện khối "Vị trí điểm danh" theo ô GPS.
    // ------------------------------------------------------------------
    const methodForm = document.getElementById('sap-session-form') ?? document.querySelector('form');
    const methodCheckboxes = Array.from(
        document.querySelectorAll('#sap-method-options input[name="allowed_methods[]"]')
    );
    const methodError = document.getElementById('sap-method-error');
    const gpsBlock = document.getElementById('sap-gps-block');
    const gpsError = document.getElementById('sap-gps-error');
    const latInput = document.getElementById('gps_latitude');
    const lonInput = document.getElementById('gps_longitude');
    const qrTtlBlock = document.getElementById('sap-qr-ttl-block');
    const qrTtlSlider = document.getElementById('sap-qr-ttl-slider');
    const qrTtlInput = document.getElementById('qr_ttl_seconds');
    const qrTtlValue = document.getElementById('sap-qr-ttl-value');

    function selectedMethods() {
        return methodCheckboxes.filter((checkbox) => checkbox.checked);
    }

    function hasGpsLocation() {
        return latInput?.value !== '' && latInput?.value != null
            && lonInput?.value !== '' && lonInput?.value != null;
    }

    function syncMethodState() {
        const count = selectedMethods().length;

        if (methodError) {
            methodError.classList.toggle('d-none', count > 0);
        }

        methodCheckboxes.forEach((checkbox) => {
            checkbox.setCustomValidity(count > 0 ? '' : 'Phải chọn ít nhất một phương thức điểm danh.');
        });

        // Chỉ hiện bản đồ / vùng điểm danh khi phương thức GPS được bật.
        if (gpsBlock) {
            const gpsOn = methodCheckboxes.some(
                (checkbox) => checkbox.checked && checkbox.dataset.method === 'gps'
            );

            const wasHidden = gpsBlock.classList.contains('d-none');

            gpsBlock.classList.toggle('d-none', ! gpsOn);

            // Vừa hiện khối GPS ra → báo lại kích thước cho Leaflet
            // (bản đồ nằm trong khối ẩn sẽ bị vẽ sai kích thước).
            if (! gpsOn && wasHidden) {
                requestAnimationFrame(() => mapEl?.refreshSize?.());
            }
        }

        // Bật GPS → BẮT BUỘC phải có vị trí (toạ độ).
        const gpsOn = methodCheckboxes.some(
            (checkbox) => checkbox.checked && checkbox.dataset.method === 'gps'
        );

        if (gpsError) {
            gpsError.classList.toggle('d-none', ! gpsOn || hasGpsLocation());
        }

        if (gpsOn) {
            latInput?.setCustomValidity(
                hasGpsLocation() ? '' : 'Phương thức điểm danh GPS yêu cầu phải chọn vị trí điểm danh.'
            );
        } else {
            latInput?.setCustomValidity('');
        }

        // Chỉ hiện tuỳ chỉnh TTL mã QR khi phương thức QR được bật.
        if (qrTtlBlock) {
            const qrOn = methodCheckboxes.some(
                (checkbox) => checkbox.checked && checkbox.dataset.method === 'qr'
            );

            qrTtlBlock.classList.toggle('d-none', ! qrOn);
        }
    }

    methodCheckboxes.forEach((checkbox) => {
        checkbox.addEventListener('change', syncMethodState);
    });

    // Kéo thanh TTL → cập nhật giá trị hiển thị + input ẩn gửi lên server.
    qrTtlSlider?.addEventListener('input', () => {
        const seconds = qrTtlSlider.value;

        if (qrTtlInput) {
            qrTtlInput.value = seconds;
        }

        if (qrTtlValue) {
            qrTtlValue.textContent = seconds + 's';
        }
    });

    // Vị trí GPS thay đổi (bấm trên bản đồ / nút vị trí hiện tại / nhập tay)
    // → kiểm tra lại yêu cầu "GPS bắt buộc có vị trí".
    window.addEventListener('sap:gps-location-changed', syncMethodState);
    latInput?.addEventListener('input', syncMethodState);
    lonInput?.addEventListener('input', syncMethodState);

    syncMethodState();

    // ------------------------------------------------------------------
    // Danh sách tham gia — dùng MODULE DÙNG CHUNG (popup chọn sinh viên).
    // ------------------------------------------------------------------
    const rosterListEl = document.getElementById('sap-roster-list');
    const rosterInputsEl = document.getElementById('sap-roster-inputs');
    const rosterCountEl = document.getElementById('sap-roster-count');
    const rosterEmptyEl = document.getElementById('sap-roster-empty');

    // member id -> { id, full_name }
    const selectedStudents = new Map();

    function syncRosterInputs() {
        if (rosterInputsEl) rosterInputsEl.innerHTML = '';

        for (const student of selectedStudents.values()) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'participant_ids[]';
            input.value = student.id;
            rosterInputsEl?.appendChild(input);
        }

        if (rosterCountEl) {
            rosterCountEl.textContent = String(selectedStudents.size);
        }

        // Nút "Bỏ chọn" chỉ hữu ích khi đã có danh sách.
        document.getElementById('sap-roster-clear')?.classList.toggle('d-none', selectedStudents.size === 0);
    }

    function renderRoster() {
        if (! rosterListEl) {
            return;
        }

        if (selectedStudents.size === 0) {
            rosterListEl.innerHTML = '<p class="text-muted small mb-0" id="sap-roster-empty">'
                + 'Chưa chọn sinh viên nào.</p>';

            return;
        }

        const rows = Array.from(selectedStudents.values())
            .sort((a, b) => String(a.full_name ?? '').localeCompare(String(b.full_name ?? ''), 'vi'));

        rosterListEl.innerHTML = rows.map((student) => {
            const name = student.full_name || ('#' + student.id);

            return '<div class="form-check roster-student-item">'
                + '<input class="form-check-input roster-student-checkbox" type="checkbox" value="'
                + student.id + '" id="roster-student-' + student.id + '" checked>'
                + '<label class="form-check-label small" for="roster-student-' + student.id + '">'
                + name + '</label>'
                + '</div>';
        }).join('');

        bindRosterCheckboxes();
    }

    function bindRosterCheckboxes() {
        rosterListEl?.querySelectorAll('.roster-student-checkbox').forEach((checkbox) => {
            checkbox.addEventListener('change', () => {
                const id = Number(checkbox.value);

                if (checkbox.checked) {
                    const name = checkbox.closest('.form-check')?.querySelector('label')?.textContent.trim() ?? '';
                    selectedStudents.set(id, { id, full_name: name });
                } else {
                    selectedStudents.delete(id);
                }

                syncRosterInputs();
                renderRoster();
            });
        });
    }

    // Nhận sinh viên từ popup chọn sinh viên (module dùng chung).
    window.addEventListener('sap:students-selected', (event) => {
        const students = event.detail?.students ?? [];

        for (const student of students) {
            selectedStudents.set(Number(student.id), {
                id: Number(student.id),
                full_name: student.full_name ?? '',
            });
        }

        syncRosterInputs();
        renderRoster();
    });

    document.getElementById('sap-roster-clear')?.addEventListener('click', () => {
        selectedStudents.clear();
        syncRosterInputs();
        renderRoster();
    });

    // Nạp sẵn các sinh viên đã chọn (khi sửa phiên).
    // `JSON_UNESCAPED_UNICODE` để họ tên tiếng Việt hiển thị đúng dạng
    // chữ thường trong mã nguồn HTML (dễ đọc, dễ test).
    (() => {
        const preset = @json($selectedParticipants ?? [], JSON_UNESCAPED_UNICODE);

        for (const item of preset) {
            // Có thể là mảng id đơn giản hoặc object { id, full_name }.
            const id = Number(typeof item === 'object' ? item.id : item);

            if (! Number.isFinite(id) || id <= 0) {
                continue;
            }

            selectedStudents.set(id, {
                id,
                full_name: typeof item === 'object' ? (item.full_name ?? '') : '',
            });
        }

        syncRosterInputs();
        renderRoster();
    })();
</script>
