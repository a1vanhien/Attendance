import {
    Chart,
    BarController,
    LineController,
    DoughnutController,
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    BarElement,
    ArcElement,
    Tooltip,
    Legend,
    Filler,
} from 'chart.js';

Chart.register(
    BarController,
    LineController,
    DoughnutController,
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    // `BarElement` là element VẼ thanh cột — thiếu nó thì Chart.js báo
    // `"bar" is not a registered element` và biểu đồ không render.
    BarElement,
    ArcElement,
    Tooltip,
    Legend,
    Filler
);

const PALETTE = {
    navy: '#0f172a',
    blue: '#2563eb',
    blueSoft: '#93c5fd',
    green: '#16a34a',
    amber: '#f59e0b',
    red: '#dc2626',
    slate: '#cbd5e1',
};

// Màu trạng thái điểm danh (đậm) — dùng chung cho lưới + biểu đồ tròn.
const STATUS_COLORS = {
    present: '#15803d',
    late: '#d97706',
    absent: '#b91c1c',
    excused: '#db2777',
    allowed: '#475569',
    pending: '#94a3b8',
};

const defaultOptions = {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index', intersect: false },
    plugins: {
        legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 12 } } },
        tooltip: { padding: 10, cornerRadius: 8 },
    },
    scales: {
        x: { grid: { display: false }, ticks: { font: { size: 11 } } },
        y: { beginAtZero: true, grid: { color: '#e2e8f0' }, ticks: { font: { size: 11 } } },
    },
};

/**
 * Biểu đồ cột: tỷ lệ đúng giờ / muộn / vắng mặt / vắng có phép theo ngày.
 */
export function initAttendanceChart(canvasId, labels = [], datasets = []) {
    const canvas = document.getElementById(canvasId);

    if (!canvas) {
        return null;
    }

    const defaultLabels = labels.length ? labels : ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];

    const defaultDatasets = datasets.length ? datasets : [
        { label: 'Đúng giờ', data: [0, 0, 0, 0, 0, 0, 0], backgroundColor: STATUS_COLORS.present },
        { label: 'Đi muộn', data: [0, 0, 0, 0, 0, 0, 0], backgroundColor: STATUS_COLORS.late },
        { label: 'Vắng không phép', data: [0, 0, 0, 0, 0, 0, 0], backgroundColor: STATUS_COLORS.absent },
        { label: 'Vắng có phép', data: [0, 0, 0, 0, 0, 0, 0], backgroundColor: STATUS_COLORS.excused },
    ];

    return new Chart(canvas, {
        type: 'bar',
        data: { labels: defaultLabels, datasets: defaultDatasets },
        options: defaultOptions,
    });
}

/**
 * Biểu đồ tròn: cơ cấu trạng thái điểm danh.
 */
export function initDoughnutChart(canvasId, labels = [], data = []) {
    const canvas = document.getElementById(canvasId);

    if (!canvas) {
        return null;
    }

    const defaultLabels = ['Đúng giờ', 'Đi muộn', 'Vắng không phép', 'Vắng có phép', 'Chưa điểm danh'];

    const defaultColors = [
        STATUS_COLORS.present,
        STATUS_COLORS.late,
        STATUS_COLORS.absent,
        STATUS_COLORS.excused,
        STATUS_COLORS.pending,
    ];

    return new Chart(canvas, {
        type: 'doughnut',
        data: {
            labels: labels.length ? labels : defaultLabels,
            datasets: [{
                data: data.length ? data : [0, 0, 0, 0],
                backgroundColor: defaultColors,
                borderWidth: 0,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '70%',
            plugins: {
                // Chú giải riêng đã render bằng Blade (`.sap-legend`).
                legend: { display: false },
                tooltip: { padding: 10, cornerRadius: 8 },
            },
        },
    });
}

/**
 * Resize lại biểu đồ khi container chuyển từ `display: none` sang hiển thị
 * (ví dụ khi người dùng chuyển tab). Chart.js không tự resize trong trường hợp này.
 */
export function resizeChart(canvasId) {
    const canvas = document.getElementById(canvasId);

    if (!canvas) {
        return null;
    }

    const chart = Chart.getChart(canvas);

    if (!chart) {
        return null;
    }

    chart.resize();

    return chart;
}

export { PALETTE, STATUS_COLORS };
