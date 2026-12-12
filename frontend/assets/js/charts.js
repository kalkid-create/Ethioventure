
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
                            padding: 20
                        }
                    },

                    tooltip: {
                        enabled: true
                    }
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
                        pointRadius: 4
                    }]
                },

                options: {
                    ...this.getCommonOptions(),

                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0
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
         * Funding distribution doughnut chart.
         *
         * HTML:
         * <canvas id="fundingChart"></canvas>
         */
        fundingDistribution(canvasId, labels, data) {
            const colors = [
                this.colors.green,
                this.colors.yellow,
                this.colors.cyan,
                this.colors.purple,
                this.colors.red,
                this.colors.navy
            ];

            return this.create(canvasId, {
                type: "doughnut",

                data: {
                    labels: labels,

                    datasets: [{
                        data: data,
                        backgroundColor: colors,
                        borderWidth: 2,
                        borderColor: "#ffffff"
                    }]
                },

                options: {
                    ...this.getCommonOptions(),

                    cutout: "65%"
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
                type: "pie",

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
                        borderColor: "#ffffff"
                    }]
                },

                options: this.getCommonOptions()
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

                const data =
                    response?.data || response || {};

                if (data.startupGrowth) {
                    this.startupGrowth(
                        "startupGrowthChart",
                        data.startupGrowth.labels || [],
                        data.startupGrowth.values || []
                    );
                }

                if (data.investmentTrends) {
                    this.investmentTrends(
                        "investmentChart",
                        data.investmentTrends.labels || [],
                        data.investmentTrends.values || []
                    );
                }

                if (data.fundingDistribution) {
                    this.fundingDistribution(
                        "fundingChart",
                        data.fundingDistribution.labels || [],
                        data.fundingDistribution.values || []
                    );
                }

                if (data.industryStatistics) {
                    this.industryStatistics(
                        "industryChart",
                        data.industryStatistics.labels || [],
                        data.industryStatistics.values || []
                    );
                }

            } catch (error) {
                console.error(
                    "Unable to load dashboard charts:",
                    error
                );
            }
        },

        /**
         * Initialize charts.
         */
        init() {
            if (!this.isChartAvailable()) {
                console.warn(
                    "Chart.js is missing. Dashboard charts will not display."
                );
                return;
            }

            this.loadDashboardCharts();

            console.log("Ethio Venture charts initialized.");
        }
    };

    window.EVCharts = EVCharts;

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => {
            EVCharts.init();
        });
    } else {
        EVCharts.init();
    }

})();
