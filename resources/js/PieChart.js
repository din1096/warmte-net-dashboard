const { AgCharts } = agCharts;

const options = {
container: document.getElementById("PieChart"),

data:[
    { Source: "FromBuffer(s)", Amount: 110 },
    { Source: "HL", Amount: 35 },
    { Source: "Peak(boiler)", Amount: 40 },
    { Source: "Geothermal", Amount: 20 },
    { Source: "NorthC", Amount: 25 },
    { Source: "ING", Amount: 55},,
    { Source: "ToBuffer(s)", Amount: 50 },
],
         
series: [{
    type: "pie",
    angleKey: "Amount",
    outerRadiusRatio: 0.65,
    calloutLabelKey: "Source",
    calloutLabel: {
        avoidCollisions: false,
        minAngle: 0,
        fontSize: 8,
        formatter: ({ datum }) => {
            const total = options.data.reduce((sum, item) => sum + item.Amount, 0);
            return `${datum.Source} ${((datum.Amount / total) * 100).toFixed(1)}%`;
        },     
    },
}],
};

AgCharts.create(options);
