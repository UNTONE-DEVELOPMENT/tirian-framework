import "../css/cyclone.css";
import { D2 } from "../d2.js";
import { DoRequest } from "../requests.js";
import { debounce } from "../utils/debounce.js";
import { insertParam } from "../utils/url-query.js";
import { Amount, COUNTS, GraphChart, HeatmapGraph, Milliseconds, SpreadGraph } from "./cyclone-charts.js";

const API = "/api/tirian/cyclone/";
const REFRESH_MS = 60000;
// same as the api
const REQUESTS_PER_PAGE = 50;

const RANGES = {
    "1h": { name: "Last hour", seconds: 3600 },
    "24h": { name: "Last 24 hours", seconds: 86400 },
    "7d": { name: "Last 7 days", seconds: 7 * 86400 },
    "30d": { name: "Last 30 days", seconds: 30 * 86400 },
    "90d": { name: "Last 90 days", seconds: 90 * 86400 },
    "1y": { name: "Last year", seconds: 365 * 86400 },
    "all": { name: "Everything" },
    "custom": { name: "Custom" },
};
const COLUMNS = {
    route: "Route",
    path: "Path",
    type: "Page or API",
    method: "Method",
    host: "Host",
    status: "Status",
    alert: "Alert",
    user: "User",
    visitor: "Visitor",
    browser: "Browser",
    os: "OS",
    device: "Device",
    country: "Country",
    referrer: "Other site",
    source: "Came from page",
};
// only for filtering
const DURATION = { duration: "Response time (ms)" };
const OPS = { is: "is", not: "is not", contains: "contains" };
const DURATION_OPS = { over: "over", under: "under" };
const METRICS = { requests: "Requests", visitors: "Visitors", errors: "Errors", median: "Median time", slow: "Slowest 5%" };
const CHARTS = { line: "Line", bars: "Bars", areas: "Stacked areas" };
const CARDS = {
    requests: { name: "Requests", format: Amount },
    visitors: { name: "Visitors", format: Amount, hint: "Visitors who aren't logged in count again each day" },
    errors: { name: "Errors", format: Amount, moreIsBad: true },
    median: { name: "Median response time", format: Milliseconds, moreIsBad: true },
    slow: { name: "Slowest 5%", format: Milliseconds, moreIsBad: true },
};
// anything that isn't in the url is these
const DEFAULTS = { range: "24h", from: "", to: "", bots: "hide", filters: "[]", metric: "requests", split: "", chart: "line", column: "route", sort: "requests" };
// changing one of these changes every number on the page
const EVERYTHING = ["range", "from", "to", "bots", "filters"];

function ColumnName(column) {
    if (column.startsWith("extra.")) {
        return column.slice(6);
    }
    return COLUMNS[column] ?? DURATION[column];
}

function ValueName(column, value, label) {
    if (label !== undefined && label !== null && label !== "") {
        return String(label);
    }
    if (value !== "" && value !== null) {
        return String(value);
    }
    if (column === "user") {
        return "(logged out)";
    }
    return "(nothing)";
}

function IsColumn(column) {
    if (typeof column !== "string") {
        return false;
    }
    return Object.hasOwn(COLUMNS, column) || /^extra\.[A-Za-z0-9_]{1,64}$/.test(column);
}

function ReadFilters(text) {
    let filters = [];
    try {
        filters = JSON.parse(text);
    } catch (e) {
        return [];
    }
    if (!Array.isArray(filters)) {
        return [];
    }
    return filters.filter((filter) => {
        if (filter === null || typeof filter.value !== "string") {
            return false;
        }
        if (filter.column === "duration") {
            return Object.hasOwn(DURATION_OPS, filter.op);
        }
        return IsColumn(filter.column) && Object.hasOwn(OPS, filter.op);
    });
}

// the url can say anything
function ReadState() {
    const params = new URLSearchParams(location.search);
    const state = {};
    for (const key in DEFAULTS) {
        state[key] = params.get(key) ?? DEFAULTS[key];
    }

    const allowed = { range: RANGES, metric: METRICS, chart: CHARTS, sort: METRICS };
    for (const key in allowed) {
        if (!Object.hasOwn(allowed[key], state[key])) {
            state[key] = DEFAULTS[key];
        }
    }
    if (!IsColumn(state.column)) {
        state.column = DEFAULTS.column;
    }
    if (state.split !== "" && !IsColumn(state.split)) {
        state.split = "";
    }
    state.filters = JSON.stringify(ReadFilters(state.filters));
    if (state.range === "custom" && !(Number(state.to) > Number(state.from))) {
        state.range = DEFAULTS.range;
    }
    return state;
}

function Options(names) {
    const options = [];
    for (const value in names) {
        options.push({ name: names[value], value: value });
    }
    return options;
}

function RangeOptions() {
    const options = [];
    for (const value in RANGES) {
        options.push({ name: RANGES[value].name, value: value });
    }
    return options;
}

// what datetime-local wants
function InputTime(seconds) {
    const date = new Date(seconds * 1000);
    const two = (number) => String(number).padStart(2, "0");
    return date.getFullYear() + "-" + two(date.getMonth() + 1) + "-" + two(date.getDate()) + "T" + two(date.getHours()) + ":" + two(date.getMinutes());
}

// a section only ever wants the answer to what it asked last
function Section(className, children) {
    const section = { panel: null, message: null, controller: null };
    section.panel = D2.Div("cyclone__section " + className, () => {
        if (children !== undefined) {
            children(section);
        }
        section.message = D2.Text("p", "", "cyclone__message admin__dim");
    });
    Blank(section, "Loading...");
    return section;
}

function Blank(section, message) {
    section.message.innerText = message;
    section.panel.classList.toggle("cyclone__blank", message !== "");
}

function Abort(section) {
    if (section.controller !== null) {
        section.controller.abort();
    }
    section.controller = new AbortController();
    return section.controller.signal;
}

// null when something newer was asked in the meantime
async function Ask(section, name, data, quiet) {
    const signal = Abort(section);
    let response = null;
    try {
        response = await DoRequest("POST", API + name, data, { signal: signal, toast: !quiet });
    } catch (e) {
        if (signal.aborted) {
            return null;
        }
        return { failed: true };
    }
    if (signal.aborted) {
        return null;
    }
    if (response.success !== true) {
        return { failed: true };
    }
    return { failed: false, content: response.content };
}

export function ShowCyclone(el) {
    let state = ReadState();
    let span = null;
    let timer = null;
    let loadedAt = 0;
    let loading = false;
    let extra = [];
    let graph = null;
    let pages = 1;
    let olderShown = false;
    const userNames = new Map();
    const controls = {};

    function TimeSpan() {
        const now = Math.floor(Date.now() / 1000);
        if (state.range === "custom") {
            const from = Number(state.from);
            const to = Number(state.to);
            return { from: from, to: to, live: to >= now - 60 };
        }
        if (state.range === "all") {
            return { from: 0, to: now + 1, live: true };
        }
        return { from: now - RANGES[state.range].seconds, to: now + 1, live: true };
    }

    function Query(more = {}) {
        return {
            from: span.from,
            to: span.to,
            filters: state.filters,
            hideBots: Number(state.bots === "hide"),
            offset: new Date().getTimezoneOffset() * -60,
            ...more,
        };
    }

    function Change(changes) {
        const previous = { ...state };
        let push = true;
        for (const key in changes) {
            if (changes[key] === state[key]) {
                continue;
            }
            state[key] = changes[key];
            let value = changes[key];
            if (value === DEFAULTS[key]) {
                value = null;
            }
            // one history entry for all of them
            insertParam(key, value, push);
            push = false;
        }
        Apply(previous);
    }

    // loads whatever is different now
    function Apply(previous) {
        SyncControls();
        if (EVERYTHING.some((key) => previous[key] !== state[key])) {
            LoadAll(false);
            return;
        }
        if (previous.metric !== state.metric || previous.split !== state.split) {
            LoadGraph(false);
        } else if (previous.chart !== state.chart) {
            DrawGraph();
        }
        if (previous.column !== state.column || previous.sort !== state.sort) {
            pages = 1;
            LoadBreakdown(false);
        }
    }

    function AddFilter(column, op, value) {
        const filters = ReadFilters(state.filters);
        if (filters.some((filter) => filter.column === column && filter.op === op && filter.value === value)) {
            return;
        }
        filters.push({ column: column, op: op, value: value });
        Change({ filters: JSON.stringify(filters) });
    }

    function RemoveFilter(index) {
        const filters = ReadFilters(state.filters);
        filters.splice(index, 1);
        Change({ filters: JSON.stringify(filters) });
    }

    function FilterValueName(filter) {
        if (filter.column === "duration") {
            return filter.value + " ms";
        }
        let label = "";
        if (filter.column === "user") {
            label = userNames.get(filter.value);
        }
        return ValueName(filter.column, filter.value, label);
    }

    function DrawChips() {
        const chips = [];
        for (const [index, filter] of ReadFilters(state.filters).entries()) {
            const op = OPS[filter.op] ?? DURATION_OPS[filter.op];
            const chip = D2.CustomPlus("button", "cyclone__chip", { type: "button", "aria-label": "Remove filter" }, () => {
                D2.Text("span", ColumnName(filter.column) + " " + op + " " + FilterValueName(filter));
                D2.TirianIcon("close");
            });
            chip.addEventListener("click", () => RemoveFilter(index));
            chips.push(chip);
        }
        controls.chips.replaceChildren(...chips);
    }

    // the built in columns and whatever the site sends, keeping one the url asks for
    function ColumnOptions(selected) {
        const options = Options(COLUMNS);
        const names = extra.map((name) => "extra." + name);
        if (selected.startsWith("extra.") && !names.includes(selected)) {
            names.push(selected);
        }
        for (const column of names) {
            options.push({ name: ColumnName(column), value: column });
        }
        return options;
    }

    function SyncControls() {
        controls.range.value = state.range;
        controls.custom.classList.toggle("cyclone__hidden", state.range !== "custom");
        if (state.range === "custom") {
            controls.from.value = InputTime(Number(state.from));
            controls.to.value = InputTime(Number(state.to));
        }
        controls.bots.input.checked = state.bots === "hide";

        controls.split.setItems([{ name: "No split", value: "" }, ...ColumnOptions(state.split)]);
        controls.column.setItems(ColumnOptions(state.column));
        controls.filterColumn.setItems([...ColumnOptions(controls.filterColumn.value), ...Options(DURATION)]);
        controls.metric.value = state.metric;
        controls.split.value = state.split;
        controls.column.value = state.column;

        const charts = { ...CHARTS };
        if (!COUNTS.includes(state.metric)) {
            delete charts.areas;
        }
        controls.chart.setItems(Options(charts));
        controls.chart.value = state.chart;
        if (!Object.hasOwn(charts, state.chart)) {
            controls.chart.value = "line";
        }
        DrawChips();
    }

    function SyncFilterInputs() {
        let ops = OPS;
        let placeholder = "Value";
        if (controls.filterColumn.value === "duration") {
            ops = DURATION_OPS;
            placeholder = "Milliseconds";
        }
        const op = controls.filterOp.value;
        controls.filterOp.setItems(Options(ops));
        controls.filterOp.value = op;
        if (!Object.hasOwn(ops, op)) {
            controls.filterOp.value = Object.keys(ops)[0];
        }
        controls.filterValue.placeholder = placeholder;
    }

    const suggest = { controller: null };
    async function Suggest() {
        const column = controls.filterColumn.value;
        const typed = controls.filterValue.value;
        if (column === "duration") {
            controls.suggestions.replaceChildren();
            return;
        }
        // filters on the same column would only leave what's already picked
        const filters = ReadFilters(state.filters).filter((filter) => filter.column !== column);
        if (typed !== "") {
            filters.push({ column: column, op: "contains", value: typed });
        }
        const data = Query({ filters: JSON.stringify(filters), column: column, sort: "requests", page: 0 });
        const answer = await Ask(suggest, "breakdown", data, true);
        if (answer === null || answer.failed) {
            return;
        }

        const options = [];
        for (const row of answer.content.rows) {
            const value = String(row.value);
            if (value === "") {
                continue;
            }
            const option = D2.CustomPlus("option", "", { value: value });
            if (String(row.label) !== value) {
                option.label = row.label;
                if (column === "user") {
                    userNames.set(value, row.label);
                }
            }
            options.push(option);
        }
        controls.suggestions.replaceChildren(...options);
    }

    function SubmitFilter() {
        const column = controls.filterColumn.value;
        const op = controls.filterOp.value;
        const value = controls.filterValue.value;
        // "is nothing" means something, "contains nothing" doesn't
        if (value === "" && op !== "is" && op !== "not") {
            return;
        }
        if (column === "duration" && isNaN(Number(value))) {
            return;
        }
        controls.filterValue.value = "";
        AddFilter(column, op, value);
    }

    function ApplyCustom() {
        const from = Math.floor(new Date(controls.from.value).getTime() / 1000);
        const to = Math.floor(new Date(controls.to.value).getTime() / 1000);
        if (isNaN(from) || isNaN(to) || to <= from) {
            return;
        }
        Change({ range: "custom", from: String(from), to: String(to) });
    }

    function PickRange(range) {
        if (range !== "custom") {
            Change({ range: range, from: "", to: "" });
            return;
        }
        // starts out as what was being looked at
        let from = span.from;
        if (from === 0) {
            from = span.to - RANGES["30d"].seconds;
        }
        Change({ range: range, from: String(from), to: String(span.to) });
    }

    const filterBar = D2.Div("admin__panel cyclone__filters", () => {
        D2.Div("cyclone__controls", () => {
            controls.range = D2.Dropdown(RangeOptions(), state.range, false, PickRange);
            controls.custom = D2.Div("cyclone__controls", () => {
                controls.from = D2.Input("", "datetime-local");
                D2.Text("span", "to", "admin__dim");
                controls.to = D2.Input("", "datetime-local");
                D2.Button("Apply", "", ApplyCustom);
            });
            controls.bots = D2.Checkbox("Hide bots", state.bots === "hide", "admin__hide-bots", (checked) => {
                let bots = "show";
                if (checked) {
                    bots = "hide";
                }
                Change({ bots: bots });
            });
        });
        const form = D2.Custom("form", "cyclone__controls", () => {
            controls.filterColumn = D2.Dropdown([...ColumnOptions(""), ...Options(DURATION)], "route", false, () => {
                controls.filterValue.value = "";
                SyncFilterInputs();
                Suggest();
            });
            controls.filterOp = D2.Dropdown(Options(OPS), "is");
            controls.filterValue = D2.Input("Value", "text");
            controls.filterValue.setAttribute("list", "cyclone-suggestions");
            controls.filterValue.autocomplete = "off";
            controls.filterValue.addEventListener("focus", Suggest);
            controls.filterValue.addEventListener("input", debounce(Suggest, 250));
            controls.suggestions = D2.CustomPlus("datalist", "", { id: "cyclone-suggestions" });
            D2.Button("Add filter", "");
        });
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            SubmitFilter();
        });
        controls.chips = D2.Div("cyclone__chips");
    });

    const cards = {};
    const summary = Section("cyclone__summary", () => {
        D2.Div("admin__cards", () => {
            for (const name in CARDS) {
                const card = D2.Div("admin__card", () => {
                    D2.Text("span", CARDS[name].name, "admin__dim");
                    cards[name] = { value: D2.Text("strong", "–"), change: D2.Text("span", "", "cyclone__change admin__dim") };
                });
                if (CARDS[name].hint !== undefined) {
                    card.setAttribute("tooltip", CARDS[name].hint);
                }
            }
        });
    });

    let graphArea = null;
    const graphSection = Section("admin__panel", () => {
        D2.Div("cyclone__head", () => {
            D2.Text("h2", "Over time");
            controls.metric = D2.Dropdown(Options(METRICS), state.metric, false, (metric) => Change({ metric: metric }));
            controls.split = D2.Dropdown([{ name: "No split", value: "" }, ...ColumnOptions(state.split)], state.split, false, (split) => Change({ split: split }));
            controls.chart = D2.Dropdown(Options(CHARTS), state.chart, false, (chart) => Change({ chart: chart }));
        });
        graphArea = D2.Div("cyclone__graph");
        if (window.matchMedia("(pointer: fine)").matches) {
            D2.Text("p", "Drag across it to zoom in", "admin__dim");
        }
    });

    let heatmapArea = null;
    let spreadArea = null;
    let heatmapSection = null;
    let spreadSection = null;
    const pair = D2.Div("cyclone__pair", () => {
        heatmapSection = Section("admin__panel", () => {
            D2.Text("h2", "Busiest times");
            heatmapArea = D2.Div("cyclone__small-graph");
        });
        spreadSection = Section("admin__panel", () => {
            D2.Text("h2", "Response times");
            spreadArea = D2.Div("cyclone__small-graph");
        });
    });

    let table = null;
    let more = null;
    const breakdown = Section("admin__panel", () => {
        D2.Div("cyclone__head", () => {
            D2.Text("h2", "Breakdown");
            controls.column = D2.Dropdown(ColumnOptions(state.column), state.column, false, (column) => Change({ column: column }));
        });
        table = D2.Div("cyclone__table");
        more = D2.Button("Show more", "cyclone__hidden", () => {
            pages++;
            LoadBreakdown(false);
        });
    });

    let list = null;
    let older = null;
    let newest = null;
    const requests = Section("admin__panel", () => {
        D2.Div("cyclone__head", () => {
            D2.Text("h2", "Requests");
            newest = D2.Button("Show newest", "cyclone__hidden", () => LoadRequests(false));
        });
        list = D2.Div("cyclone__requests");
        older = D2.Button("Show older", "cyclone__hidden", LoadOlder);
    });

    const root = D2.Div("cyclone", [filterBar, summary.panel, graphSection.panel, pair, breakdown.panel, requests.panel]);
    el.replaceChildren(root);

    const graphChart = GraphChart(graphArea, (from, to) => {
        // the last bucket usually isn't over yet
        const end = Math.min(to, Math.floor(Date.now() / 1000) + 1);
        Change({ range: "custom", from: String(from), to: String(end) });
    });
    const heatmapChart = HeatmapGraph(heatmapArea);
    const spreadChart = SpreadGraph(spreadArea);

    // a quiet load is a refresh, what's on the page stays until the answer is there
    async function Load(section, name, data, quiet, show) {
        if (!quiet) {
            section.panel.classList.add("cyclone__loading");
            if (section.panel.classList.contains("cyclone__blank")) {
                Blank(section, "Loading...");
            }
        }
        const answer = await Ask(section, name, data, quiet);
        if (answer === null) {
            return;
        }
        section.panel.classList.remove("cyclone__loading");
        if (answer.failed) {
            if (!quiet) {
                Blank(section, "Couldn't load this");
            }
            return;
        }
        Blank(section, "");
        show(answer.content);
    }

    function ShowChange(element, card, now, before) {
        element.className = "cyclone__change admin__dim";
        element.innerText = "";
        if (state.range === "all" || now === null || before === null) {
            return;
        }
        if (before === 0 && now !== 0) {
            element.innerText = "None the period before";
        } else {
            let percent = 0;
            if (before !== 0) {
                percent = Math.round((now - before) / before * 100);
            }
            let sign = "";
            if (percent > 0) {
                sign = "+";
            }
            element.innerText = sign + percent + "% on the period before";
        }
        if (card.moreIsBad !== true || now === before) {
            return;
        }
        if (now > before) {
            element.classList.add("cyclone__worse");
        } else {
            element.classList.add("cyclone__better");
        }
    }

    function LoadSummary(quiet) {
        return Load(summary, "summary", Query(), quiet, (content) => {
            for (const name in CARDS) {
                const card = CARDS[name];
                const now = content.current[name];
                let text = card.format(now);
                if (name === "errors" && content.current.requests > 0) {
                    const percent = now / content.current.requests * 100;
                    text += " (" + percent.toFixed(1) + "%)";
                }
                cards[name].value.innerText = text;
                ShowChange(cards[name].change, card, now, content.previous[name]);
            }
        });
    }

    function DrawGraph() {
        if (graph === null) {
            return;
        }
        graphChart.Draw(graph.data, {
            metric: graph.metric,
            metricName: METRICS[graph.metric],
            split: graph.split,
            chart: state.chart,
            name: (value, label) => ValueName(graph.split, value, label),
        });
    }

    function LoadGraph(quiet) {
        const metric = state.metric;
        const split = state.split;
        if (!quiet) {
            graph = null;
        }
        return Load(graphSection, "graph", Query({ metric: metric, split: split }), quiet, (content) => {
            graph = { data: content, metric: metric, split: split };
            const some = content.series.some((series) => series.values.some((value) => value !== null && value !== 0));
            if (!some) {
                Blank(graphSection, "Nothing here");
            }
            DrawGraph();
        });
    }

    function LoadHeatmap(quiet) {
        return Load(heatmapSection, "heatmap", Query(), quiet, (cells) => {
            if (cells.every((cell) => cell[2] === 0)) {
                Blank(heatmapSection, "Nothing here");
            }
            heatmapChart.Draw(cells);
        });
    }

    function LoadSpread(quiet) {
        return Load(spreadSection, "spread", Query(), quiet, (rows) => {
            if (rows.every((row) => row.requests === 0)) {
                Blank(spreadSection, "Nothing here");
            }
            spreadChart.Draw(rows);
        });
    }

    function BreakdownRow(column, row) {
        const value = String(row.value);
        const name = ValueName(column, value, row.label);
        if (column === "user" && value !== "") {
            userNames.set(value, name);
        }
        const button = D2.CustomPlus("button", "cyclone__row", { type: "button", title: "Filter by " + name }, () => {
            D2.Text("span", name, "cyclone__value");
            for (const metric in METRICS) {
                let text = Amount(row[metric]);
                if (!COUNTS.includes(metric)) {
                    text = Milliseconds(row[metric]);
                }
                D2.Text("span", text);
            }
        });
        button.addEventListener("click", () => AddFilter(column, "is", value));
        return button;
    }

    // every page that was opened, so a refresh doesn't close them
    async function LoadBreakdown(quiet) {
        const column = state.column;
        const sort = state.sort;
        const signal = Abort(breakdown);
        const rows = [];
        let hasMore = false;
        if (!quiet) {
            breakdown.panel.classList.add("cyclone__loading");
        }

        try {
            for (let page = 0; page < pages; page++) {
                const data = Query({ column: column, sort: sort, page: page });
                const response = await DoRequest("POST", API + "breakdown", data, { signal: signal, toast: !quiet });
                if (signal.aborted) {
                    return;
                }
                if (response.success !== true) {
                    throw new Error("breakdown failed");
                }
                rows.push(...response.content.rows);
                hasMore = response.content.more;
                if (!hasMore) {
                    break;
                }
            }
        } catch (e) {
            if (signal.aborted) {
                return;
            }
            breakdown.panel.classList.remove("cyclone__loading");
            if (!quiet) {
                Blank(breakdown, "Couldn't load this");
            }
            return;
        }

        breakdown.panel.classList.remove("cyclone__loading");
        Blank(breakdown, "");
        if (rows.length === 0) {
            Blank(breakdown, "Nothing here");
        }

        const head = D2.Div("cyclone__row cyclone__row-head", () => {
            D2.Text("span", ColumnName(column), "cyclone__value");
            for (const metric in METRICS) {
                const button = D2.Button(METRICS[metric], "cyclone__sort", () => Change({ sort: metric }));
                button.classList.toggle("cyclone__sorted", metric === sort);
            }
        });
        table.replaceChildren(head, ...rows.map((row) => BreakdownRow(column, row)));
        more.classList.toggle("cyclone__hidden", !hasMore);
        DrawChips();
    }

    // extra is json in the database
    function ExtraOf(request) {
        if (typeof request.extra !== "string") {
            return request.extra ?? {};
        }
        try {
            return JSON.parse(request.extra) ?? {};
        } catch (e) {
            return {};
        }
    }

    function RequestRow(request) {
        let user = "";
        if (request.user !== "" && request.user !== null) {
            user = String(request.user);
            if (request.userName !== "" && request.userName !== null && request.userName !== user) {
                userNames.set(user, request.userName);
                user = request.userName + " (" + user + ")";
            }
        }
        let bot = "";
        if (Number(request.bot) === 1) {
            bot = "Yes";
        }
        const fields = {
            "Time": D2.TimeFull(request.time * 1000, { time: "seconds" }),
            "Route": request.route,
            "Path": request.path,
            "Type": request.type,
            "Host": request.host,
            "Status": request.status,
            "Alert": request.alert,
            "Response time": Milliseconds(request.duration),
            "User": user,
            "Visitor": request.visitor,
            "Browser": (request.browser + " " + request.version).trim(),
            "OS": request.os,
            "Device": request.device,
            "Bot": bot,
            "Country": request.country,
            "Other site": request.referrer,
            "Came from page": request.source,
        };

        const row = D2.Custom("details", "cyclone__request", () => {
            D2.Custom("summary", "", () => {
                // not "a minute ago", a row can sit here for ages
                D2.Text("span", D2.TimeFull(request.time * 1000, { style: "short", time: "seconds" }), "admin__dim");
                D2.Text("span", request.method + " " + request.path, "cyclone__value");
                const status = D2.Text("span", request.status);
                if (request.status >= 500 || request.alert === "system_error") {
                    status.className = "cyclone__worse";
                }
                D2.Text("span", Milliseconds(request.duration), "admin__dim");
            });
            D2.Div("cyclone__fields", () => {
                for (const name in fields) {
                    if (fields[name] === "" || fields[name] === null) {
                        continue;
                    }
                    D2.Text("span", name, "admin__dim");
                    D2.Text("span", fields[name]);
                }
                for (const [name, value] of Object.entries(ExtraOf(request))) {
                    D2.Text("span", name, "admin__dim");
                    D2.Text("span", String(value));
                }
            });
        });
        row.setAttribute("request-id", request.id);
        return row;
    }

    function LoadRequests(quiet) {
        if (!quiet) {
            olderShown = false;
            newest.classList.add("cyclone__hidden");
        }
        return Load(requests, "requests", Query({ before: 0 }), quiet, (rows) => {
            if (rows.length === 0) {
                Blank(requests, "Nothing here");
            }
            // keeps opened and older ones, new ones go on top
            const keep = quiet && (olderShown || list.querySelector("details[open]") !== null);
            if (keep) {
                const top = Number(list.firstElementChild?.getAttribute("request-id") ?? 0);
                const fresh = rows.filter((row) => row.id > top);
                if (fresh.length === REQUESTS_PER_PAGE) {
                    // too many to join up with what's there
                    newest.classList.remove("cyclone__hidden");
                    return;
                }
                list.prepend(...fresh.map(RequestRow));
                return;
            }
            list.replaceChildren(...rows.map(RequestRow));
            older.classList.toggle("cyclone__hidden", rows.length < REQUESTS_PER_PAGE);
            DrawChips();
        });
    }

    const olderRequests = { controller: null };
    async function LoadOlder() {
        const before = Number(list.lastElementChild?.getAttribute("request-id") ?? 0);
        older.disabled = true;
        const answer = await Ask(olderRequests, "requests", Query({ before: before }), false);
        older.disabled = false;
        if (answer === null || answer.failed) {
            return;
        }
        olderShown = true;
        list.append(...answer.content.map(RequestRow));
        older.classList.toggle("cyclone__hidden", answer.content.length < REQUESTS_PER_PAGE);
    }

    const columns = { controller: null };
    async function LoadColumns() {
        const answer = await Ask(columns, "columns", Query(), true);
        if (answer === null || answer.failed) {
            return;
        }
        extra = answer.content.extra;
        SyncControls();
    }

    function Schedule() {
        clearTimeout(timer);
        timer = setTimeout(Refresh, REFRESH_MS);
    }

    function Refresh() {
        if (document.hidden || loading || !TimeSpan().live) {
            Schedule();
            return;
        }
        LoadAll(true);
    }

    let load = 0;
    async function LoadAll(quiet) {
        clearTimeout(timer);
        const mine = ++load;
        loading = true;
        span = TimeSpan();
        loadedAt = Date.now();
        if (!quiet) {
            pages = 1;
            // it's for the old filters
            Abort(olderRequests);
            older.disabled = false;
        }

        await Promise.all([
            LoadColumns(),
            LoadSummary(quiet),
            LoadGraph(quiet),
            LoadHeatmap(quiet),
            LoadSpread(quiet),
            LoadBreakdown(quiet),
            LoadRequests(quiet),
        ]);
        if (mine !== load) {
            return;
        }
        loading = false;
        Schedule();
    }

    window.addEventListener("popstate", () => {
        const previous = state;
        state = ReadState();
        Apply(previous);
    });
    document.addEventListener("visibilitychange", () => {
        if (document.hidden === false && Date.now() - loadedAt >= REFRESH_MS) {
            Refresh();
        }
    });

    SyncControls();
    SyncFilterInputs();
    LoadAll(false);
}
