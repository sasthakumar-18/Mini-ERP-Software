import Chart from 'chart.js/auto';

function formatPaise(paise) {
    const amount = Number.parseInt(paise, 10) || 0;
    const sign = amount < 0 ? '-' : '';
    const absolute = Math.abs(amount);
    const rupees = Math.floor(absolute / 100);
    const remainder = String(absolute % 100).padStart(2, '0');

    return `${sign}₹${rupees.toLocaleString('en-IN')}.${remainder}`;
}

function rupeesFromPaise(paise) {
    return (Number.parseInt(paise, 10) || 0) / 100;
}

function setStatus(selector, message) {
    $(selector).text(message);
}

export function initDashboard() {
    const $page = $('#dashboard-page');

    if (! $page.length) {
        return;
    }

    $.getJSON($page.data('sales-chart-url'))
        .done((payload) => {
            const canvas = document.getElementById('sales-chart');

            if (! canvas) {
                return;
            }

            new Chart(canvas, {
                type: 'line',
                data: {
                    labels: payload.labels,
                    datasets: [{
                        label: 'Sales',
                        data: payload.totals_paise.map(rupeesFromPaise),
                        borderColor: '#0f766e',
                        backgroundColor: 'rgba(15, 118, 110, 0.15)',
                        fill: true,
                        tension: 0.3,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label(context) {
                                    return formatPaise(payload.totals_paise[context.dataIndex]);
                                },
                            },
                        },
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback(value) {
                                    return `₹${Number(value).toLocaleString('en-IN')}`;
                                },
                            },
                        },
                    },
                },
            });

            setStatus('#sales-chart-status', '');
        })
        .fail(() => {
            setStatus('#sales-chart-status', 'Unable to load sales chart.');
        });

    $.getJSON($page.data('top-products-chart-url'))
        .done((payload) => {
            const canvas = document.getElementById('top-products-chart');

            if (! canvas) {
                return;
            }

            if (! payload.labels.length) {
                setStatus('#top-products-chart-status', 'No posted sales this month.');
                return;
            }

            new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: payload.labels,
                    datasets: [{
                        label: 'Quantity sold',
                        data: payload.quantities,
                        backgroundColor: '#0f766e',
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                afterLabel(context) {
                                    return formatPaise(payload.revenues_paise[context.dataIndex]);
                                },
                            },
                        },
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0,
                            },
                        },
                    },
                },
            });

            setStatus('#top-products-chart-status', '');
        })
        .fail(() => {
            setStatus('#top-products-chart-status', 'Unable to load top products chart.');
        });
}
