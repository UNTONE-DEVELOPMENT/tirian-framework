import * as echarts from "echarts/core";
import { BarChart, HeatmapChart, LineChart } from "echarts/charts";
import { BrushComponent, GridComponent, LegendComponent, ToolboxComponent, TooltipComponent, VisualMapContinuousComponent } from "echarts/components";
import { CanvasRenderer } from "echarts/renderers";
import { D2 } from "../d2.js";
import { SiteLocales } from "../utils/locale.js";
import { Duration } from "./shared.js";

echarts.use([BarChart, HeatmapChart, LineChart, BrushComponent, GridComponent, LegendComponent, ToolboxComponent, TooltipComponent, VisualMapContinuousComponent, CanvasRenderer]);

// checked for colour blindness against the panel colour, keep the order
const COLOURS = ["#338ced", "#e76624", "#00a888", "#d28e05", "#e24d8b", "#0aac23", "#9887ef", "#eb6263"];
const WEEKDAYS = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];
const GRID_LINE = "#2c2c30";
const EMPTY_CELL = "#222225";
const DAY = 86400;

export const COUNTS = ["requests", "visitors", "errors"];
export const TIMES = ["median", "slow"];

export function Amount(value) {
    if (value === null) {
        return "–";
    }
    return value.toLocaleString(SiteLocales());
}

export function Milliseconds(value) {
    if (value === null) {
        return "–";
    }
    return Duration(value / 1000);
}

function Format(metric, value) {
    if (TIMES.includes(metric)) {
        return Milliseconds(value);
    }
    return Amount(value);
}

function Theme(el) {
    const style = getComputedStyle(el);
    function Get(name) {
        return style.getPropertyValue(name).trim();
    }
    return { fg: Get("--t-fg"), dim: Get("--t-fg-dim"), panel: Get("--t-bg-2"), font: Get("--t-font"), accent: Get("--t-accent"), bad: Get("--admin-bad") };
}

function Create(el) {
    const chart = echarts.init(el);
    new ResizeObserver(() => chart.resize()).observe(el);
    return chart;
}

function Base(theme) {
    return {
        animation: false,
        textStyle: { fontFamily: theme.font, color: theme.dim },
        grid: { left: 0, right: 0, top: 12, bottom: 0, outerBoundsMode: "same", outerBoundsContain: "axisLabel" },
    };
}

function Tooltip(theme, formatter) {
    return {
        confine: true,
        backgroundColor: "#2a2a2e",
        borderWidth: 0,
        textStyle: { fontFamily: theme.font, color: theme.fg, fontSize: 13 },
        extraCssText: "border-radius: 8px;",
        formatter: formatter,
    };
}

function CategoryAxis(theme, data) {
    return {
        type: "category",
        data: data,
        axisLine: { lineStyle: { color: GRID_LINE } },
        axisTick: { show: false },
        axisLabel: { color: theme.dim, hideOverlap: true },
    };
}

function ValueAxis(theme, metric) {
    const axis = {
        type: "value",
        splitLine: { lineStyle: { color: GRID_LINE } },
        axisLabel: { color: theme.dim, formatter: (value) => Format(metric, value) },
    };
    if (COUNTS.includes(metric)) {
        axis.minInterval = 1;
    }
    return axis;
}

// text only, the names come from visitors and echarts would take a string as html
function Tip(title, rows) {
    return D2.Div("cyclone__tip", () => {
        D2.Text("strong", title);
        for (const row of rows) {
            D2.Div("cyclone__tip-row", () => {
                if (row.colour !== undefined) {
                    D2.Div("cyclone__swatch").style.background = row.colour;
                }
                D2.Text("span", row.name);
                D2.Text("b", row.value);
            });
        }
    });
}

function TimeLabel(seconds, step, span) {
    const options = { day: "numeric", month: "short" };
    if (step < DAY) {
        options.hour = "2-digit";
        options.minute = "2-digit";
        if (span <= DAY) {
            delete options.day;
            delete options.month;
        }
    } else if (span > 365 * DAY) {
        options.year = "numeric";
    }
    return new Date(seconds * 1000).toLocaleString(SiteLocales(), options);
}

export function GraphChart(el, onZoom) {
    const chart = Create(el);
    // a finger dragging over it should scroll the page instead
    const canZoom = window.matchMedia("(pointer: fine)").matches;
    let times = [];
    let step = 0;
    let hidden = {};
    let split = "";
    // a series keeps its colour when the others change
    let colours = new Map();

    chart.on("legendselectchanged", (event) => {
        hidden = event.selected;
    });

    chart.on("brushEnd", (event) => {
        if (event.areas.length === 0) {
            return;
        }
        const [first, last] = event.areas[0].coordRange;
        chart.dispatchAction({ type: "brush", areas: [] });
        if (times[first] === undefined || times[last] === undefined) {
            return;
        }
        onZoom(times[first], times[last] + step);
    });

    function Colours(names) {
        const kept = new Map();
        for (const name of names) {
            if (colours.has(name)) {
                kept.set(name, colours.get(name));
            }
        }
        const taken = new Set(kept.values());
        const free = COLOURS.filter((colour) => !taken.has(colour));
        for (const name of names) {
            if (!kept.has(name)) {
                kept.set(name, free.shift());
            }
        }
        colours = kept;
    }

    // settings: metric, metricName, chart (line, bars or areas), split, name(value, label)
    function Draw(graph, settings) {
        const theme = Theme(el);
        const metric = settings.metric;
        const isSplit = settings.split !== "";
        const counts = COUNTS.includes(metric);
        times = graph.times;
        step = graph.step;
        if (split !== settings.split) {
            split = settings.split;
            hidden = {};
            colours = new Map();
        }

        let span = step;
        if (times.length > 0) {
            span = times.at(-1) - times[0] + step;
        }

        // "" isn't a name echarts keeps, so they all get something in front
        const names = new Map();
        for (const series of graph.series) {
            let name = settings.metricName;
            if (isSplit) {
                name = settings.name(series.name, series.label);
            }
            names.set("=" + series.name, name);
        }
        Colours([...names.keys()]);

        const series = [];
        for (const item of graph.series) {
            const id = "=" + item.name;
            let colour = colours.get(id);
            if (!isSplit) {
                colour = theme.accent;
                if (metric === "errors") {
                    colour = theme.bad;
                }
            }

            const line = { name: id, data: item.values, color: colour };
            if (settings.chart === "bars") {
                line.type = "bar";
                line.barMaxWidth = 40;
                line.itemStyle = { borderRadius: [4, 4, 0, 0] };
                if (counts && isSplit) {
                    line.stack = "all";
                    line.itemStyle = {};
                }
            } else {
                line.type = "line";
                // times have gaps, a point on its own wouldn't show without one
                line.showSymbol = !counts || times.length === 1;
                line.symbolSize = 5;
                line.lineStyle = { width: 2 };
                if (settings.chart === "areas" && counts) {
                    line.stack = "all";
                    line.areaStyle = { opacity: 0.6 };
                }
            }
            series.push(line);
        }

        const option = Base(theme);
        option.xAxis = CategoryAxis(theme, times.map((time) => TimeLabel(time, step, span)));
        option.yAxis = ValueAxis(theme, metric);
        option.series = series;

        let pointer = "line";
        if (settings.chart === "bars") {
            pointer = "shadow";
        }
        option.tooltip = Tooltip(theme, (params) => {
            const rows = [];
            for (const param of params) {
                if (param.value === null || param.value === undefined) {
                    continue;
                }
                rows.push({ name: names.get(param.seriesName), value: Format(metric, param.value), colour: param.color });
            }
            return Tip(D2.TimeFull(times[params[0].dataIndex] * 1000, { style: "short", time: "minutes" }), rows);
        });
        option.tooltip.trigger = "axis";
        option.tooltip.axisPointer = { type: pointer };

        if (isSplit) {
            option.grid.top = 40;
            option.legend = {
                type: "scroll",
                top: 0,
                icon: "roundRect",
                selected: hidden,
                textStyle: { color: theme.fg },
                pageTextStyle: { color: theme.dim },
                pageIconColor: theme.fg,
                pageIconInactiveColor: theme.dim,
                formatter: (id) => names.get(id),
            };
        }

        if (canZoom) {
            option.toolbox = { show: false };
            option.brush = {
                xAxisIndex: 0,
                brushType: "lineX",
                brushMode: "single",
                transformable: false,
                toolbox: [],
                brushStyle: { color: "rgba(128, 147, 255, 0.2)", borderWidth: 0 },
                outOfBrush: { colorAlpha: 1 },
            };
        }

        chart.setOption(option, { notMerge: true });
        if (canZoom) {
            chart.dispatchAction({ type: "takeGlobalCursor", key: "brush", brushOption: { brushType: "lineX", brushMode: "single" } });
        }
    }

    return { Draw };
}

export function HeatmapGraph(el) {
    const chart = Create(el);

    // cells are [weekday, hour, requests]
    function Draw(cells) {
        const theme = Theme(el);
        const grid = WEEKDAYS.map(() => new Array(24).fill(0));
        let most = 2;
        for (const [weekday, hour, requests] of cells) {
            grid[weekday][hour] = requests;
            most = Math.max(most, requests);
        }

        const data = [];
        const hours = [];
        for (let hour = 0; hour < 24; hour++) {
            hours.push(String(hour).padStart(2, "0"));
            for (let weekday = 0; weekday < WEEKDAYS.length; weekday++) {
                data.push([hour, weekday, grid[weekday][hour]]);
            }
        }

        const option = Base(theme);
        option.xAxis = CategoryAxis(theme, hours);
        option.xAxis.axisLine = { show: false };
        option.yAxis = CategoryAxis(theme, WEEKDAYS);
        option.yAxis.axisLine = { show: false };
        option.yAxis.inverse = true;
        option.visualMap = {
            show: false,
            dimension: 2,
            min: 1,
            max: most,
            inRange: { color: ["#262b4d", "#2f4eff", "#a9b6ff"] },
            outOfRange: { color: [EMPTY_CELL] },
        };
        option.tooltip = Tooltip(theme, (param) => {
            const [hour, weekday, requests] = param.value;
            return Tip(WEEKDAYS[weekday] + " " + hours[hour] + ":00", [{ name: "Requests", value: Amount(requests) }]);
        });
        option.series = [{ type: "heatmap", data: data, itemStyle: { borderWidth: 2, borderColor: theme.panel, borderRadius: 4 } }];
        chart.setOption(option, { notMerge: true });
    }

    return { Draw };
}

export function SpreadGraph(el) {
    const chart = Create(el);

    function Range(row) {
        if (row.to === null) {
            return Milliseconds(row.from) + " and over";
        }
        return Milliseconds(row.from) + " to " + Milliseconds(row.to);
    }

    function Label(row) {
        if (row.to === null) {
            return Milliseconds(row.from) + "+";
        }
        return "<" + Milliseconds(row.to);
    }

    function Draw(rows) {
        const theme = Theme(el);
        const option = Base(theme);
        option.xAxis = CategoryAxis(theme, rows.map(Label));
        option.yAxis = ValueAxis(theme, "requests");
        option.tooltip = Tooltip(theme, (param) => Tip(Range(rows[param.dataIndex]), [{ name: "Requests", value: Amount(param.value) }]));
        option.series = [{ type: "bar", data: rows.map((row) => row.requests), color: theme.accent, barCategoryGap: "10%", itemStyle: { borderRadius: [4, 4, 0, 0] } }];
        chart.setOption(option, { notMerge: true });
    }

    return { Draw };
}
