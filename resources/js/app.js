import Chart from 'chart.js/auto';

window.Chart = Chart;

document.addEventListener('alpine:init', () => {
    Alpine.data('chartCanvas', (config = {}) => ({
        chart: null,

        init() {
            this.chart = new Chart(this.$refs.canvas, {
                type: config.type ?? 'line',
                data: config.data ?? { labels: [], datasets: [] },
                options: Object.assign(
                    {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                labels: {
                                    boxWidth: 10,
                                    boxHeight: 10,
                                    usePointStyle: true,
                                    color: '#71717a',
                                },
                            },
                        },
                        scales: config.type === 'doughnut' ? undefined : {
                            x: {
                                grid: { display: false },
                                ticks: { color: '#a1a1aa' },
                            },
                            y: {
                                beginAtZero: true,
                                grid: { color: 'rgba(161, 161, 170, 0.15)' },
                                ticks: { color: '#a1a1aa' },
                            },
                        },
                    },
                    config.options ?? {},
                ),
            });
        },

        destroy() {
            this.chart?.destroy();
        },
    }));
});
