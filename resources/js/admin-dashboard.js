import { Chart } from 'chart.js/auto';

document.addEventListener('DOMContentLoaded', () => {
    const canvas = document.getElementById('revenueChart');

    if (!canvas) {
        return;
    }

    const labels = JSON.parse(canvas.dataset.labels);
    const values = JSON.parse(canvas.dataset.values);

    new Chart(canvas, {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                label: 'Doanh thu (đ)',
                data: values,
                backgroundColor: 'rgba(11, 65, 116, 0.7)',
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            // Ticks and tooltips as 600.000, like every other price in the app.
            locale: 'vi-VN',
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true } },
        },
    });
});
