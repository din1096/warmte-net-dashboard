const { AgCharts } = agCharts;

document.addEventListener("DOMContentLoaded", () => {
    const container = document.getElementById("BarChart");
    if (!container) return;

    const options = {
        container,
        data: [
            { Source: "FromBuffer(s)", Amount: 110 },
            { Source: "HL", Amount: 35 },
            { Source: "Peak(boiler)", Amount: 40 },
            { Source: "Geothermal", Amount: 20 },
            { Source: "NorthC", Amount: 25 },
            { Source: "ING", Amount: 55 },
            { Source: "ToBuffer(s)", Amount: 50 },
        ],
        series: [
            {
                type: "bar",
                xKey: "Source",
                yKey: "Amount",
            },
        ],
    };

    AgCharts.create(options);
});
