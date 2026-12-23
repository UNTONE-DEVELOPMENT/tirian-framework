import { RandomString } from "./random-string.js";

// the client side version of Tirian\Debug\Timings, both show up in the dev menu
export class Timings {
    // php only prints this in dev, without it nothing is kept
    static enabled = document.getElementById("tirian-timings") !== null;
    static counterId = 0;
    static originUnixMs = Date.now() - performance.now();
    static groups = [];

    constructor(name) {
        this.name = name + "_" + RandomString(16);
        this.id = Timings.counterId;
        Timings.counterId++;
        this.start = performance.now();
        this.end = null;
        this.duration = null;
        this.colour = Math.random() * 360;
        this.trace = "";

        if (Timings.enabled) {
            this.trace = Timings.captureTrace();
            Timings.groups.push(this);
        }
    }

    static Start(name) {
        return new Timings(name);
    }

    // like debug_backtrace() on the php side
    static captureTrace() {
        const stack = new Error().stack ?? "";
        return stack
            .split("\n")
            .filter((line) => !line.includes("captureTrace") && !line.trim().startsWith("Error"))
            .map((line) => line.trim())
            .join("\n");
    }

    End() {
        this.end = performance.now();
        this.duration = this.end - this.start;
    }

    static toUnixSeconds(perfNowMs) {
        return (Timings.originUnixMs + perfNowMs) / 1000;
    }

    // the same shape php sends, ones that are still running end at the latest time there is
    static BeStandardized() {
        const timings = [];
        let earliestStart = Infinity;
        let latestTime = 0;

        for (const timing of Timings.groups) {
            const start = Timings.toUnixSeconds(timing.start);
            if (start < earliestStart) earliestStart = start;
            if (start > latestTime) latestTime = start;
            if (timing.end !== null) {
                const finish = Timings.toUnixSeconds(timing.end);
                if (finish > latestTime) latestTime = finish;
            }
        }
        if (earliestStart === Infinity) earliestStart = 0;

        for (const timing of Timings.groups) {
            let finish = latestTime;
            if (timing.end !== null) {
                finish = Timings.toUnixSeconds(timing.end);
            }
            timings.push({
                "name": timing.name,
                "start": Timings.toUnixSeconds(timing.start),
                "finish": finish,
                "id": timing.id,
                "colour": timing.colour,
                "trace": timing.trace,
            });
        }

        return {
            "start": earliestStart,
            "finish": latestTime,
            "timings": timings
        };
    }
}
