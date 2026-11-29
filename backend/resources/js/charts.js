import {
    Chart,
    BarController,
    LineController,
    DoughnutController,
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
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
 * Biểu đồ cột: tỷ lệ chuyên cần / muộn / vắng theo ngày.
 */
export function initAttendanceChart(canvasId, labels = [], datasets = []) {
    const canvas = document.getElementById(canvasId);

    if (!canvas) {
        return null;
    }

    const defaultLabels = labels.length ? labels : ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];

    const defaultDatasets = datasets.length ? datasets : [
        { label: 'Chuyên cần', data: [0, 0, 0, 0, 0, 0, 0], backgroundColor: PALETTE.blue },
        { label: 'Đi muộn', data: [0, 0, 0, 0, 0, 0, 0], backgroundColor: PALETTE.amber },
        { label: 'Vắng mặt', data: [0, 0, 0, 0, 0, 0, 0], backgroundColor: PALETTE.red },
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

    return new Chart(canvas, {
        type: 'doughnut',
        data: {
            labels: labels.length ? labels : ['Chuyên cần', 'Đi muộn', 'Vắng mặt', 'Miễn'],
            datasets: [{
                data: data.length ? data : [0, 0, 0, 0],
                backgroundColor: [PALETTE.green, PALETTE.amber, PALETTE.red, PALETTE.slate],
                borderWidth: 0,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '62%',
            plugins: { legend: { position: 'bottom' } },
        },
    });
}

export { PALETTE };
