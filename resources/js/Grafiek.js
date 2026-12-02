const { AgCharts } = agCharts;

const options = {
container: document.getElementById("myChart"),

data:[
    { Source: "FromBuffer(s)",Amount: 20 },
    { Source: "ToBuffer(s)",Amount: 20 },
    { Source: "Peak(boiler)",Amount: 20 },
    { Source: "Geothermal",Amount: 20 },
    { Source: "ING",Amount: 20 },
    { Source: "HL",Amount: 20 },
    { Source: "NorthC",Amount: 20 },

],

series: [{ type: "pie", angleKey: "Amount", outerRadiusRatio: 0.65, calloutLabelKey: "Source",calloutLabel: {avoidCollisions: false, minAngle: 0,},},],};
AgCharts.create(options);
