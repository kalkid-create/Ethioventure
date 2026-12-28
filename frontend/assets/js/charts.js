
/* =========================================================
   ETHIO VENTURE - CHARTS
   File: frontend/assets/js/charts.js

   Handles:
   - Startup growth chart
   - Investment trends chart
   - Funding distribution chart
   - Industry statistics
   - Chart updates
   ========================================================= */

(function () {
    "use strict";

    const EVCharts = {

        charts: {},
        dashboardInitialized: false,

        colors: {
            navy: "#14213d",
            green: "#079665",
            yellow: "#f5c542",
            cyan: "#20a4c7",
            red: "#e05252",
            purple: "#8064a2",
            gray: "#94a3b8"
        },

        /**
         * Check whether Chart.js is loaded.
         */
        isChartAvailable() {
            return typeof window.Chart !== "undefined";
        },

        /**
         * Create a chart.
         */
        create(canvasId, config) {
            const canvas = document.getElementById(canvasId);

            if (!canvas) return null;

            if (!this.isChartAvailable()) {
                console.error(
                    "Chart.js is not loaded. Include Chart.js before charts.js."
                );
                return null;
            }

            if (this.charts[canvasId]) {
                this.charts[canvasId].destroy();
            }

            this.charts[canvasId] = new Chart(canvas, config);

            return this.charts[canvasId];
        },

        /**
         * Shared chart settings.
         */
        getCommonOptions() {
            return {
                responsive: true,
                maintainAspectRatio: false,

                plugins: {
                    legend: {
                        position: "bottom",
                        labels: {
                            usePointStyle: true,
                            padding: 16,
                            color: "#475569",
                            font: {
                                family: "inherit",
                                size: 12
                            }
                        }
                    },

                    tooltip: {
                        enabled: true,
                        backgroundColor: "#14213d",
                        titleColor: "#ffffff",
                        bodyColor: "#ffffff",
                        padding: 12,
                        cornerRadius: 8,
                        displayColors: true
                    }
                },

                layout: {
                    padding: {
                        top: 8,
                        right: 8,
                        bottom: 4,
                        left: 8
                    }
                },

                animation: {
                    duration: 450
                }
            };
        },

        /**
         * Startup growth line chart.
         *
         * HTML:
         * <canvas id="startupGrowthChart"></canvas>
         */
        startupGrowth(canvasId, labels, data) {
            return this.create(canvasId, {
                type: "line",

                data: {
                    labels: labels,

                    datasets: [{
                        label: "Startups",
                        data: data,
                        borderColor: this.colors.green,
                        backgroundColor: "rgba(7, 150, 101, 0.12)",
                        fill: true,
                        tension: 0.4,
                        borderWidth: 3,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: "#ffffff",
                        pointBorderColor: this.colors.green,
                        pointBorderWidth: 2
                    }]
                },

                options: {
                    ...this.getCommonOptions(),

                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0,
                                color: "#64748b"
                            },
                            grid: {
                                color: "rgba(148, 163, 184, 0.22)"
                            },
                            border: {
                                display: false
                            }
                        },
                        x: {
                            ticks: {
                                color: "#64748b",
                                maxRotation: 0
                            },
                            grid: {
                                display: false
                            },
                            border: {
                                display: false
                            }
                        }
                    }
                }
            });
        },

        /**
         * Investment trends bar chart.
         *
         * HTML:
         * <canvas id="investmentChart"></canvas>
         */
        investmentTrends(canvasId, labels, data) {
            return this.create(canvasId, {
                type: "bar",

                data: {
                    labels: labels,

                    datasets: [{
                        label: "Investment (ETB)",
                        data: data,
                        backgroundColor: this.colors.cyan,
                        borderRadius: 8,
                        maxBarThickness: 45
                    }]
                },

                options: {
                    ...this.getCommonOptions(),

                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    }
                }
            });
        },

        /**
         * Funding distribution horizontal bar chart.
         *
         * HTML:
         * <canvas id="fundingChart"></canvas>
         */
        fundingDistribution(canvasId, labels, data) {
            return this.create(canvasId, {
                type: "bar",

                data: {
                    labels: labels,

                    datasets: [{
                        label: "Funding requested (ETB)",
                        data: data,
                        backgroundColor: this.colors.cyan,
                        borderColor: this.colors.navy,
                        borderWidth: 1,
                        borderRadius: 8,
                        maxBarThickness: 38
                    }]
                },

                options: {
                    ...this.getCommonOptions(),
                    indexAxis: "y",
                    scales: {
                        x: {
                            beginAtZero: true,
                            ticks: {
                                color: "#64748b"
                            },
                            grid: {
                                color: "rgba(148, 163, 184, 0.22)"
                            }
                        },
                        y: {
                            ticks: {
                                color: "#64748b"
                            },
                            grid: {
                                display: false
                            }
                        }
                    }
                }
            });
        },

        /**
         * Industry statistics chart.
         *
         * HTML:
         * <canvas id="industryChart"></canvas>
         */
        industryStatistics(canvasId, labels, data) {
            return this.create(canvasId, {
                type: "doughnut",

                data: {
                    labels: labels,

                    datasets: [{
                        data: data,

                        backgroundColor: [
                            this.colors.green,
                            this.colors.yellow,
                            this.colors.cyan,
                            this.colors.purple,
                            this.colors.red,
                            this.colors.navy
                        ],

                        borderWidth: 2,
                        borderColor: "#ffffff",
                        hoverOffset: 5
                    }]
                },

                options: {
                    ...this.getCommonOptions(),
                    cutout: "62%",
                    plugins: {
                        ...this.getCommonOptions().plugins,
                        tooltip: {
                            ...this.getCommonOptions().plugins.tooltip,
                            callbacks: {
                                label(context) {
                                    const values = context.dataset.data;
                                    const total = values.reduce(
                                        (sum, value) => sum + Number(value || 0),
                                        0
                                    );
                                    const value = Number(context.raw || 0);
                                    const percentage = total > 0
                                        ? (value / total * 100).toFixed(1)
                                        : "0.0";

                                    return `${context.label}: ${value} (${percentage}%)`;
                                }
                            }
                        }
                    }
                }
            });
        },

        /**
         * Horizontal comparison chart.
         *
         * HTML:
         * <canvas id="comparisonChart"></canvas>
         */
        comparison(canvasId, labels, data) {
            return this.create(canvasId, {
                type: "bar",

                data: {
                    labels: labels,

                    datasets: [{
                        label: "Total",
                        data: data,
                        backgroundColor: this.colors.green,
                        borderRadius: 8
                    }]
                },

                options: {
                    ...this.getCommonOptions(),

                    indexAxis: "y",

                    scales: {
                        x: {
                            beginAtZero: true
                        }
                    }
                }
            });
        },

        /**
         * Update an existing chart.
         */
        update(canvasId, labels, data) {
            const chart = this.charts[canvasId];

            if (!chart) return;

            chart.data.labels = labels;

            if (chart.data.datasets.length > 0) {
                chart.data.datasets[0].data = data;
            }

            chart.update();
        },

        /**
         * Destroy a chart.
         */
        destroy(canvasId) {
            const chart = this.charts[canvasId];

            if (!chart) return;

            chart.destroy();

            delete this.charts[canvasId];
        },

        /**
         * Destroy every chart.
         */
        destroyAll() {
            Object.keys(this.charts).forEach((canvasId) => {
                this.destroy(canvasId);
            });
        },

        /**
         * Load chart data from backend.
         *
         * Expected endpoint:
         * GET /analytics/charts
         */
        async loadDashboardCharts() {
            if (!window.EVApi) return;

            try {
                const response = await window.EVApi.get(
                    "/analytics/charts"
                );

                const data = response?.data && typeof response.data === "object"
                    ? (response.data.startupGrowth ? response.data : response)
                    : (response || {});
                const startupGrowth = data.startupGrowth;
                const startupCanvas = document.getElementById("startupGrowthChart");

                if (
                    startupCanvas &&
                    Array.isArray(startupGrowth?.labels) &&
                    Array.isArray(startupGrowth?.values) &&
                    startupGrowth.labels.length > 0 &&
                    startupGrowth.values.length > 0
                ) {
                    this.startupGrowth(
                        "startupGrowthChart",
                        startupGrowth.labels,
                        startupGrowth.values
                    );

                    const state = startupCanvas
                        .closest(".admin-panel")
                        ?.querySelector("[data-chart-state]");
                    if (state) state.textContent = "Chart data loaded.";
                } else if (startupCanvas) {
                    const state = startupCanvas
                        .closest(".admin-panel")
                        ?.querySelector("[data-chart-state]");
                    if (state) state.textContent = "No startup growth data is available.";
                }

                const directIndustryStatistics = data.industryStatistics;
                const nestedIndustryStatistics =
                    data.startupStatistics?.industryStatistics;
                const realIndustryStatistics =
                    Array.isArray(directIndustryStatistics?.labels) &&
                    directIndustryStatistics.labels.length > 0 &&
                    Array.isArray(directIndustryStatistics?.values) &&
                    directIndustryStatistics.values.length > 0
                        ? directIndustryStatistics
                        : nestedIndustryStatistics;
                const industryStatistics = realIndustryStatistics;
                const industryCanvas =
                    document.getElementById("industryChart");
                const industryEmpty =
                    document.querySelector("[data-industry-empty]");
                const industryPanel = industryCanvas?.closest(".admin-panel");
                const industryState = industryPanel?.querySelector(
                    "[data-chart-state]"
                );

                if (
                    industryCanvas &&
                    Array.isArray(industryStatistics?.labels) &&
                    Array.isArray(industryStatistics?.values) &&
                    industryStatistics.labels.length > 0 &&
                    industryStatistics.values.length > 0
                ) {
                    this.industryStatistics(
                        "industryChart",
                        industryStatistics.labels,
                        industryStatistics.values
                    );
                    industryCanvas.hidden = false;
                    if (industryEmpty) industryEmpty.hidden = true;
                    if (industryState) {
                        industryState.hidden = false;
                        industryState.textContent = "Chart data loaded.";
                    }
                } else {
                    if (industryCanvas) {
                        this.destroy("industryChart");
                        industryCanvas.hidden = true;
                    }
                    if (industryEmpty) industryEmpty.hidden = false;
                    if (industryState) industryState.hidden = true;
                }

            } catch (error) {
                console.error(
                    "Unable to load dashboard charts:",
                    error
                );
                document.querySelectorAll("[data-chart-state]").forEach((state) => {
                    state.textContent = "Chart data could not be loaded.";
                });
            }
        },

        /**
         * Initialize charts.
         */
        init() {
            if (this.dashboardInitialized) return;

            if (!this.isChartAvailable()) {
                console.warn(
                    "Chart.js is missing. Dashboard charts will not display."
                );
                return;
            }

            this.dashboardInitialized = true;
            this.loadDashboardCharts();

            console.log("Ethio Venture charts initialized.");
        }
    };

    window.EVCharts = EVCharts;

})();
