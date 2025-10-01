// Get time-based greeting based on user's local time
function getTimeBasedGreeting() {
    const hour = new Date().getHours();
    if (hour >= 5 && hour < 12) {
        return 'Good morning';
    } else if (hour >= 12 && hour < 17) {
        return 'Good afternoon';
    } else if (hour >= 17 && hour < 22) {
        return 'Good evening';
    } else {
        return 'Good evening';
    }
}

// Set the greeting when the page loads
document.addEventListener('DOMContentLoaded', function() {
    const greetingElement = document.getElementById('timeBasedGreeting');
    if (greetingElement) {
        greetingElement.textContent = getTimeBasedGreeting();
    }
    
    // Initialize charts
    initCharts();
});

function markWelcomeShown() {
    // The session variable is already set in PHP, this is just for the dismissal animation
    document.querySelector('.alert').addEventListener('closed.bs.alert', function () {
        // You can add any additional client-side logic here if needed
    });
}

// Initialize all charts
function initCharts() {
    // 1. Work Orders Trend Chart
    const workOrdersOptions = {
        series: workOrdersSeries,
        chart: {
            type: 'area',
            height: 280,
            toolbar: {
                show: false
            },
            zoom: {
                enabled: false
            },
            parentHeightOffset: 0
        },
        dataLabels: {
            enabled: false
        },
        stroke: {
            curve: 'smooth',
            width: 2
        },
        colors: ['#5A6268', '#0b5ed7', '#0f6848'], // Darkened colors for better contrast
        fill: {
            type: 'gradient',
            gradient: {
                opacityFrom: 0.6,
                opacityTo: 0.1
            }
        },
        legend: {
            position: 'top',
            horizontalAlign: 'right',
            fontSize: '12px',
            offsetY: -5
        },
        xaxis: {
            categories: workOrdersDates,
            labels: {
                show: true,
                rotate: -45,
                rotateAlways: true,
                hideOverlappingLabels: false,
                trim: false,
                style: {
                    fontSize: '11px',
                    fontWeight: 500
                },
                offsetY: 5
            },
            axisBorder: {
                show: false
            },
            axisTicks: {
                show: false
            }
        },
        yaxis: {
            labels: {
                formatter: function(val) {
                    return Math.round(val);
                },
                style: {
                    fontSize: '11px'
                }
            },
            tickAmount: 5
        },
        grid: {
            borderColor: '#f1f1f1',
            padding: {
                bottom: 15
            }
        },
        tooltip: {
            shared: true,
            intersect: false,
            y: {
                formatter: function (val) {
                    return val.toFixed(0);
                }
            }
        }
    };
    
    const workOrdersChart = new ApexCharts(document.querySelector("#workOrdersChart"), workOrdersOptions);
    workOrdersChart.render();
    
    // 2. Inventory Movement Chart
    const inventoryOptions = {
        series: [
            {
                name: 'Stock In',
                data: inventoryIn
            },
            {
                name: 'Stock Out',
                data: inventoryOut
            }
        ],
        chart: {
            type: 'bar',
            height: 280,
            toolbar: {
                show: false
            },
            zoom: {
                enabled: false
            },
            parentHeightOffset: 0
        },
        plotOptions: {
            bar: {
                horizontal: false,
                columnWidth: '60%',
                borderRadius: 3
            }
        },
        dataLabels: {
            enabled: false
        },
        colors: ['#0f6848', '#c42f3b'], // Darkened colors for better contrast
        xaxis: {
            categories: inventoryDates,
            labels: {
                show: true,
                rotate: -45,
                rotateAlways: true,
                hideOverlappingLabels: false,
                trim: false,
                style: {
                    fontSize: '11px',
                    fontWeight: 500
                },
                offsetY: 5
            },
            axisBorder: {
                show: false
            },
            axisTicks: {
                show: false
            }
        },
        yaxis: {
            labels: {
                formatter: function(val) {
                    return Math.round(val);
                },
                style: {
                    fontSize: '11px'
                }
            },
            tickAmount: 5
        },
        legend: {
            position: 'top',
            horizontalAlign: 'right',
            fontSize: '12px',
            offsetY: -5
        },
        grid: {
            borderColor: '#f1f1f1',
            padding: {
                bottom: 15
            }
        },
        tooltip: {
            shared: true,
            intersect: false,
            y: {
                formatter: function (val) {
                    return val.toFixed(0) + ' units';
                }
            }
        }
    };
    
    const inventoryChart = new ApexCharts(document.querySelector("#inventoryChart"), inventoryOptions);
    inventoryChart.render();
    
    // 3. Mechanic Utilization Chart
    const mechanicOptions = {
        series: [
            {
                name: 'Assignments',
                data: mechanicAssignmentCounts && mechanicAssignmentCounts.length > 0 ? mechanicAssignmentCounts : [0]
            },
            {
                name: 'Completion Rate %',
                data: mechanicCompletionRates && mechanicCompletionRates.length > 0 ? mechanicCompletionRates : [0],
                type: 'line'
            }
        ],
        chart: {
            type: 'bar',
            height: 280,
            toolbar: {
                show: false
            },
            zoom: {
                enabled: false
            },
            parentHeightOffset: 0,
            noData: {
                text: 'No mechanic data available',
                align: 'center',
                verticalAlign: 'middle',
                offsetX: 0,
                offsetY: 0,
                style: {
                    color: '#6c757d',
                    fontSize: '14px',
                    fontFamily: 'Helvetica, Arial, sans-serif'
                }
            }
        },
        plotOptions: {
            bar: {
                borderRadius: 4,
                horizontal: false,
                columnWidth: '60%'
            }
        },
        dataLabels: {
            enabled: false
        },
        stroke: {
            width: [0, 3],
            curve: 'smooth'
        },
        colors: ['#d63384', '#0b5ed7'], // Adjusted for better contrast
        xaxis: {
            categories: mechanicNames && mechanicNames.length > 0 ? mechanicNames : ['No Data'],
            axisBorder: {
                show: false
            },
            axisTicks: {
                show: false
            },
            labels: {
                rotate: -45,
                rotateAlways: true,
                hideOverlappingLabels: false,
                trim: false,
                style: {
                    fontSize: '11px',
                    fontWeight: 500
                },
                offsetY: 5
            }
        },
        yaxis: [
            {
                title: {
                    text: 'Assignments',
                    style: {
                        fontSize: '11px',
                        fontWeight: 500
                    }
                },
                labels: {
                    formatter: function(val) {
                        return Math.round(val);
                    },
                    style: {
                        fontSize: '11px'
                    }
                },
                tickAmount: 5
            },
            {
                opposite: true,
                title: {
                    text: 'Completion Rate',
                    style: {
                        fontSize: '11px',
                        fontWeight: 500
                    }
                },
                labels: {
                    formatter: function(val) {
                        return val.toFixed(0) + '%';
                    },
                    style: {
                        fontSize: '11px'
                    }
                },
                tickAmount: 5
            }
        ],
        legend: {
            position: 'top',
            horizontalAlign: 'right',
            fontSize: '12px',
            offsetY: -5
        },
        grid: {
            borderColor: '#f1f1f1',
            padding: {
                bottom: 15
            }
        },
        tooltip: {
            shared: true,
            intersect: false,
            y: [
                {
                    formatter: function(val) {
                        return val.toFixed(0) + ' tasks';
                    }
                },
                {
                    formatter: function(val) {
                        return val.toFixed(1) + '%';
                    }
                }
            ]
        }
    };
    
    const mechanicChart = new ApexCharts(document.querySelector("#mechanicChart"), mechanicOptions);
    mechanicChart.render();
    
    // 4. Performance Gauge Chart
    const gaugeOptions = {
        series: [garageHealthIndex],
        chart: {
            type: 'radialBar',
            height: 350,
            offsetY: -10
        },
        plotOptions: {
            radialBar: {
                startAngle: -135,
                endAngle: 135,
                hollow: {
                    margin: 0,
                    size: '70%',
                },
                track: {
                    background: '#f2f2f2',
                    strokeWidth: '97%',
                    margin: 5, // margin is in pixels
                    dropShadow: {
                        enabled: true,
                        top: 2,
                        left: 0,
                        color: '#999',
                        opacity: 0.2,
                        blur: 2
                    }
                },
                dataLabels: {
                    name: {
                        offsetY: -10,
                        show: true,
                        color: '#888',
                        fontSize: '14px'
                    },
                    value: {
                        formatter: function(val) {
                            return val;
                        },
                        color: healthColor,
                        fontSize: '36px',
                        fontWeight: 600,
                        show: true,
                    }
                }
            }
        },
        fill: {
            type: 'gradient',
            gradient: {
                shade: 'dark',
                type: 'horizontal',
                shadeIntensity: 0.5,
                gradientToColors: [healthColor],
                inverseColors: false,
                opacityFrom: 1,
                opacityTo: 1,
                stops: [0, 100]
            }
        },
        stroke: {
            lineCap: 'round'
        },
        labels: [healthLevel],
    };

    const gaugeChart = new ApexCharts(document.querySelector("#performanceGauge"), gaugeOptions);
    gaugeChart.render();
    
    // 5. Performance Trend Chart
    const trendOptions = {
        series: [{
            name: 'Performance Index',
            data: healthTrendValues
        }],
        chart: {
            type: 'area',
            height: 120,
            sparkline: {
                enabled: true
            },
            toolbar: {
                show: false
            }
        },
        stroke: {
            curve: 'smooth',
            width: 2
        },
        fill: {
            type: 'gradient',
            gradient: {
                shadeIntensity: 1,
                opacityFrom: 0.7,
                opacityTo: 0.3,
                stops: [0, 100]
            }
        },
        colors: [healthColor],
        xaxis: {
            categories: healthTrendDates,
            type: 'category',
            labels: {
                show: false
            }
        },
        yaxis: {
            min: 0,
            max: 100,
            labels: {
                show: false
            }
        },
        tooltip: {
            fixed: {
                enabled: true,
                position: 'topRight',
                offsetX: -10,
                offsetY: 5,
            },
            x: {
                show: true,
                formatter: function(val, opts) {
                    return healthTrendOriginalDates[opts.dataPointIndex];
                }
            },
            y: {
                formatter: function(val) {
                    return val.toFixed(0);
                }
            },
            marker: {
                show: false
            }
        }
    };
    
    const trendChart = new ApexCharts(document.querySelector("#performanceTrend"), trendOptions);
    trendChart.render();
} 