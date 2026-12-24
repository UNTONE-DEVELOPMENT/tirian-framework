import "../css/feedback.css";
import { D2 } from "../d2.js";
import { DoRequest, DoRequestWithFile } from "../requests.js";
import { Overlay } from "./overlay.js";
import { LoaderOverlay } from "./loader-overlay.js";
import { PushToast } from "./toasts.js";

const SVG = "http://www.w3.org/2000/svg";

function SvgElement(tag, attributes) {
    const element = document.createElementNS(SVG, tag);
    for (const name in attributes) {
        element.setAttribute(name, attributes[name]);
    }
    return element;
}

function ReadableName(section) {
    const name = section.getAttribute("bug-name");
    if (name) {
        return name;
    }
    const path = section.getAttribute("bug").replaceAll("/", " / ").replaceAll("_", " ");
    // uppercase first letters of each word
    return path.replace(/\w\S*/g, (word) => {
        return word.charAt(0).toUpperCase() + word.slice(1).toLowerCase();
    });
}

function Overlapping(a, b) {
    return b.left < a.left + a.width
        && b.left + b.width > a.left
        && b.top < a.top + a.height
        && b.top + b.height > a.top;
}

export function PickSectionOverlay(texts) {
    return new Promise((resolve) => {
        const boxes = [];
        let selected = null;
        let placer, selectedText, loop;

        const svg = SvgElement("svg", { style: "position:fixed;inset:0;width:100%;height:100%;z-index:9999;pointer-events:none" });
        const defs = SvgElement("defs", {});
        const mask = SvgElement("mask", { id: "bug-report-mask" });
        mask.appendChild(SvgElement("rect", { width: "100%", height: "100%", fill: "white" }));
        defs.appendChild(mask);
        svg.appendChild(defs);
        svg.appendChild(SvgElement("rect", { width: "100%", height: "100%", fill: "rgba(0,0,0,0.7)", mask: "url(#bug-report-mask)" }));

        // cuts the overlapping parts out of each box
        const style = document.createElement("style");

        function Close(result) {
            clearInterval(loop);
            document.removeEventListener("scroll", UpdateBoxes);
            window.removeEventListener("tirian:page-leave", Cancel);
            style.remove();
            overlay.remove();
            resolve(result);
        }

        function Cancel() {
            Close(null);
        }

        function Continue() {
            if (selected === null) {
                // not translated, this is what the report says
                Close({ section: "none", name: "None" });
                return;
            }
            Close({ section: selected.section, name: selected.name });
        }

        const overlay = D2.Div("bug-report-overlay", () => {
            placer = D2.Div("bug-report-overlay-placer");
            D2.Div("bug-report-overlay-inner", () => {
                D2.Text("h1", texts.pickTitle);
                D2.Text("p", texts.pickHelp);
                D2.Div("selected", () => {
                    D2.Text("p", texts.selected);
                    selectedText = D2.Text("h3", texts.none);
                });
                D2.Div("button-row", () => {
                    D2.Button(texts.cancel, "", Cancel);
                    D2.Button(texts.continue, "cta", Continue);
                });
            });
        });

        function Select(item) {
            if (selected !== null) {
                selected.box.classList.remove("active");
            }
            if (selected === item) {
                selected = null;
                selectedText.innerText = texts.none;
                return;
            }
            selected = item;
            selectedText.innerText = item.name;
            item.box.classList.add("active");
        }

        let delay = 0.2;
        for (const element of document.querySelectorAll("[bug]")) {
            const maskRect = SvgElement("rect", { fill: "black" });
            mask.appendChild(maskRect);

            const box = D2.Div("bug-report-overlay-box");
            box.style.setProperty("--border-radius", getComputedStyle(element).borderRadius);
            box.style.setProperty("--offset-x", delay + "s");
            delay += 0.2;
            placer.appendChild(box);

            const item = {
                element,
                section: element.getAttribute("bug"),
                name: ReadableName(element),
                box,
                maskRect,
                unique: Math.random().toString(36).slice(2),
                rect: null,
                z: 0,
            };
            boxes.push(item);
            box.classList.add("bug-report-overlay-box-" + item.unique);
            box.addEventListener("click", () => {
                Select(item);
            });
        }

        function Place(item) {
            if (!item.element.checkVisibility({ opacityProperty: true, visibilityProperty: true })) {
                item.box.style.display = "none";
                item.maskRect.setAttribute("width", "0");
                item.maskRect.setAttribute("height", "0");
                item.rect = null;
                return;
            }
            item.box.style.display = "";

            const bounds = item.element.getBoundingClientRect();
            const rect = { top: bounds.top, left: bounds.left, width: bounds.width, height: bounds.height };
            if (rect.top < 0) {
                rect.height += rect.top;
                rect.top = 0;
            }
            if (rect.height > document.body.clientHeight) {
                rect.height = document.body.clientHeight;
            }

            let z = 0;
            let parent = item.element;
            while (parent && parent !== document.body) {
                const zIndex = parseInt(getComputedStyle(parent).zIndex);
                if (!isNaN(zIndex)) {
                    z = Math.max(z, zIndex);
                }
                parent = parent.parentElement;
            }

            item.rect = rect;
            item.z = z;
            item.box.style.zIndex = z + 1;
            item.box.style.setProperty("--top", rect.top + "px");
            item.box.style.setProperty("--left", rect.left + "px");
            item.box.style.setProperty("--width", rect.width + "px");
            item.box.style.setProperty("--height", rect.height + "px");
            item.maskRect.setAttribute("x", rect.left);
            item.maskRect.setAttribute("y", rect.top);
            item.maskRect.setAttribute("width", rect.width);
            item.maskRect.setAttribute("height", rect.height);
            item.maskRect.setAttribute("rx", getComputedStyle(item.element).borderRadius.replace("px", "") || "16");
        }

        // a box with others on top of it gets holes where they are
        function Cut(item) {
            const rect = item.rect;
            const above = boxes.filter((other) => {
                return other !== item && other.rect !== null && other.z >= item.z && Overlapping(rect, other.rect);
            });
            if (above.length === 0) {
                item.box.style.maskImage = "";
                return;
            }

            // coords relative to the box itself
            const holes = above.map((other) => {
                const x = Math.max(other.rect.left, rect.left) - rect.left;
                const y = Math.max(other.rect.top, rect.top) - rect.top;
                const right = Math.min(other.rect.left + other.rect.width, rect.left + rect.width) - rect.left;
                const bottom = Math.min(other.rect.top + other.rect.height, rect.top + rect.height) - rect.top;
                return `<rect x='${Math.round(x)}' y='${Math.round(y)}' width='${Math.round(right - x)}' height='${Math.round(bottom - y)}' fill='black'/>`;
            }).join("");

            const width = Math.round(rect.width);
            const height = Math.round(rect.height);
            const image = `<svg xmlns='${SVG}' width='${width}' height='${height}' viewBox='0 0 ${width} ${height}'><rect width='${width}' height='${height}' fill='white'/>${holes}</svg>`;
            const url = `url("data:image/svg+xml,${image.replace(/</g, "%3C").replace(/>/g, "%3E").replace(/#/g, "%23")}")`;

            style.textContent += `.bug-report-overlay-box-${item.unique} { mask-image: ${url}; mask-mode: luminance; mask-size: 100% 100%; mask-repeat: no-repeat; mask-position: 0 0; }`;
        }

        function UpdateBoxes() {
            for (const item of boxes) {
                Place(item);
            }
            style.textContent = "";
            for (const item of boxes) {
                if (item.rect !== null) {
                    Cut(item);
                }
            }
        }

        document.head.appendChild(style);
        UpdateBoxes();
        loop = setInterval(UpdateBoxes, 100);
        document.addEventListener("scroll", UpdateBoxes);
        window.addEventListener("tirian:page-leave", Cancel);

        overlay.appendChild(svg);
        document.body.appendChild(overlay);
    });
}

function BrowserInfo() {
    return {
        userAgent: navigator.userAgent,
        url: window.location.href,
        referrer: document.referrer,
        viewport: `${window.innerWidth}x${window.innerHeight}`,
        screen: `${screen.width}x${screen.height}`,
        devicePixelRatio: window.devicePixelRatio,
        colorDepth: screen.colorDepth,
        language: navigator.language,
        timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
        memory: navigator.deviceMemory ?? null,
        cores: navigator.hardwareConcurrency ?? null,
        online: navigator.onLine,
    };
}

function Field(className, label, input) {
    return D2.Div(className, () => {
        D2.Text("p", label);
        input();
    });
}

function PriorityPicker(name, idPrefix, texts) {
    return D2.Fieldset("priority-selector", () => {
        for (const [value, icon, label] of [
            ["low", "arrow-down", texts.low],
            ["medium", "minus", texts.medium],
            ["high", "arrow-up", texts.high],
            ["critical", "circle-alert", texts.critical],
        ]) {
            const id = idPrefix + value;
            D2.Div("", () => {
                const input = D2.CustomPlus("input", "", { type: "radio", name, value, id });
                input.checked = value === "medium";
                D2.Label(id, () => {
                    D2.LucideIcon(icon);
                    D2.Text("span", label);
                });
            });
        }
    });
}

// every label is half a star, in reverse so css can fill everything before the checked one
function StarRating() {
    const stars = D2.Div("tirian-stars", () => {
        for (let half = 10; half >= 1; half--) {
            const value = half / 2;
            const id = "tirian-star-" + half;
            D2.CustomPlus("input", "", { type: "radio", name: "tirian-stars", value, id });
            const label = D2.Label(id);
            label.title = value;
            let viewBox = "12 0 12 24";
            if (half % 2 === 1) {
                viewBox = "0 0 12 24";
            }
            const svg = SvgElement("svg", { viewBox });
            svg.appendChild(SvgElement("path", { d: "M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" }));
            label.appendChild(svg);
        }
    });
    return stars;
}

// the picture beside the form, and the checkbox that leaves it out
function Screenshot(form, file, texts) {
    const picked = { file };
    if (file === null) {
        return picked;
    }

    const image = D2.Image("bugreport-screenshot", URL.createObjectURL(file));
    form.overlay.overlay.appendChild(image);
    form.overlay.onremove = () => {
        URL.revokeObjectURL(image.src);
    };

    form.inner.appendChild(Field("input-with-text", texts.screenshot, () => {
        D2.Checkbox(texts.sendScreenshot, true, "", (checked) => {
            if (checked) {
                image.style.opacity = 1;
                picked.file = file;
                return;
            }
            image.style.opacity = 0.4;
            picked.file = null;
        });
    }));
    return picked;
}

async function TakeScreenshot(options) {
    if (!options.screenshot) {
        return null;
    }
    return await options.screenshot();
}

function OpenForm(options) {
    const inner = D2.Div("basic-modal bug-report-modal");
    const overlay = new Overlay(inner);
    if (options.allowClickOff === false) {
        overlay.allowclickoff = false;
    }
    return { inner, overlay };
}

// false when it didn't get there
async function Send(endpoint, data, file, sendingText) {
    const loader = new LoaderOverlay(sendingText);
    try {
        let response;
        if (file === null) {
            response = await DoRequest("POST", endpoint, data);
        } else {
            // a form turns null into "null"
            const fields = Object.fromEntries(Object.entries(data).filter(([, value]) => value !== null));
            response = await DoRequestWithFile("POST", endpoint, { ...fields, screenshot: file });
        }
        return response?.success === true;
    } catch (error) {
        console.error(error);
        return false;
    } finally {
        loader.remove();
    }
}

function Finish(form, title, text, closeText) {
    form.inner.replaceChildren(
        D2.Text("h1", title),
        D2.Text("p", text),
        D2.Button(closeText, "cta", () => {
            form.overlay.remove();
        }),
    );
    // the screenshot goes with the form it belonged to
    form.overlay.overlay.querySelector(".bugreport-screenshot")?.remove();
}

function ShowInfo(info, texts) {
    const container = D2.Div("basic-modal report-info-modal");
    const overlay = new Overlay(container);
    container.append(
        D2.Text("h1", texts.infoTitle),
        D2.Text("h3", texts.infoIntro),
        D2.Text("p", texts.infoList),
        D2.Div("info-items", () => {
            for (const [key, value] of Object.entries(info)) {
                D2.Text("p", `${key}: ${value}`);
            }
        }),
        D2.Text("p", texts.infoUser),
        D2.Button(texts.ok, "cta", () => {
            overlay.remove();
        }),
    );
}

export async function BugOverlay(options, texts) {
    // before the form is there, so it isn't in the picture
    const file = await TakeScreenshot(options);
    const info = BrowserInfo();
    const form = OpenForm(options);
    let describe, reproduce, expected, screenshot;

    async function Submit() {
        if (describe.value.trim() === "") {
            PushToast({ theme: "error", content: texts.problemEmpty });
            describe.focus();
            return;
        }

        const priority = form.inner.querySelector('input[name="bug-priority"]:checked')?.value ?? "medium";
        const sent = await Send(options.endpoint, {
            problem: describe.value,
            reproduce: reproduce.value,
            expected: expected.value,
            priority,
            type: options.section,
            readableType: options.name,
            timestamp: new Date().toISOString(),
            ...info,
        }, screenshot.file, texts.bugSending);

        if (!sent) {
            Finish(form, texts.bugErrorTitle, texts.bugError, texts.close);
            return;
        }
        Finish(form, texts.bugSent, texts.thanks, texts.close);
    }

    form.inner.append(
        D2.Text("h1", texts.bugTitle(options.name)),
        D2.Text("h2", texts.bugIntro),
        Field("input-with-text slide", texts.problem, () => {
            describe = D2.TextArea("");
        }),
        Field("input-with-text slide", texts.reproduce, () => {
            reproduce = D2.TextArea("");
        }),
        Field("input-with-text slide", texts.expected, () => {
            expected = D2.TextArea("");
        }),
    );
    screenshot = Screenshot(form, file, texts);
    form.inner.appendChild(Field("input-with-text", texts.priority, () => {
        PriorityPicker("bug-priority", "priority-", texts);
    }));

    const notice = D2.Text("p", texts.info, "info-text");
    const view = D2.Text("span", texts.viewInfo);
    view.addEventListener("click", () => {
        ShowInfo(info, texts);
    });
    notice.appendChild(view);

    form.inner.append(
        notice,
        D2.Div("button-row", () => {
            D2.Button(texts.submit, "cta", Submit);
            D2.Button(texts.cancel, "", () => {
                form.overlay.remove();
            });
        }),
        D2.Text("p", texts.bugContact, "contact-text"),
    );
}

export async function FeedbackOverlay(options, texts) {
    const file = await TakeScreenshot(options);
    const form = OpenForm(options);
    let feedback, stars, screenshot;

    async function Submit() {
        const rating = Number(stars.querySelector("input:checked")?.value ?? 0);
        if (feedback.value.trim() === "" && rating === 0) {
            PushToast({ theme: "error", content: texts.feedbackEmpty });
            feedback.focus();
            return;
        }

        const priority = form.inner.querySelector('input[name="feedback-priority"]:checked')?.value ?? "medium";
        const sent = await Send(options.endpoint, {
            feedback: feedback.value,
            rating,
            priority,
            type: options.section,
            readableType: options.name,
            timestamp: new Date().toISOString(),
        }, screenshot.file, texts.feedbackSending);

        // the form stays, with what they wrote. the request helper has said why
        if (!sent) {
            return;
        }
        Finish(form, texts.feedbackSent, texts.thanks, texts.close);
    }

    form.inner.append(
        D2.Text("h1", texts.feedbackTitle(options.name)),
        D2.Text("h2", texts.feedbackIntro),
        Field("input-with-text", texts.experience(options.name), () => {
            stars = StarRating();
        }),
        Field("input-with-text", texts.suggestion, () => {
            feedback = D2.TextArea(texts.placeholder);
        }),
        Field("input-with-text", texts.importance, () => {
            PriorityPicker("feedback-priority", "feedback-priority-", texts);
        }),
    );
    screenshot = Screenshot(form, file, texts);
    form.inner.append(
        D2.Div("button-row", () => {
            D2.Button(texts.submit, "cta", Submit);
            D2.Button(texts.cancel, "", () => {
                form.overlay.remove();
            });
        }),
        D2.Text("p", texts.feedbackContact, "contact-text"),
    );
}
