import { D2 } from "../d2.js";

let toastsEl = null;

function getToastsEl() {
    if (toastsEl === null || toastsEl.isConnected === false) {
        toastsEl = document.createElement("div");
        toastsEl.classList.add("toasts__area");
        document.body.appendChild(toastsEl);
    }
    return toastsEl;
}

// time in seconds, -1 stays until clicked. sites can add their own themes
// icon is a key of TirianIcons
export const ToastThemes = {
    default: { time: 10, icon: "info" },
    error: { time: -1, icon: "error" },
    success: { time: 15, icon: "success" },
    info: { time: 9, icon: "info" },
    warning: { time: 12, icon: "warning" }
};

export function PushToast({ theme = "default", content = "Unknown", time = null, buttons = {} } = {}) {
    if (typeof (ToastThemes[theme]) == "undefined") {
        console.error("Theme " + theme + " does not exist!");
        return;
    }
    const themeData = ToastThemes[theme];
    if (time == null) {
        time = themeData.time;
    }

    var toast = D2.Div("toasts__toast toasts__toast-" + theme);
    var toastInner = D2.Div("toasts__toast-inner");
    var text = Object.assign(document.createElement("p"), { "innerText": content });

    // stays full on ones that don't go away by themselves
    var loader = document.createElement("div");
    loader.className = "toasts__loader";
    toast.appendChild(loader);

    if (time > 0) {
        let startTime = performance.now();
        let duration = time * 1000;

        const animate = () => {
            let elapsed = performance.now() - startTime;
            let progress = Math.min(elapsed / duration, 1);
            loader.style.width = 100 - (progress * 100) + "%";

            if (progress < 1) {
                requestAnimationFrame(animate);
            }
        };

        requestAnimationFrame(animate);
    }

    const hide = (e) => {
        if (e !== null && e.target.closest("button")) {
            return;
        }

        toast.style.height = toast.clientHeight + "px";
        setTimeout(() => {
            toast.classList.add("toasts__toast-hide");
            setTimeout(() => {
                toast.remove();
            }, 500);
        }, 20);
    };

    toast.addEventListener("click", hide);
    getToastsEl().appendChild(toast);
    if (themeData.icon) {
        toastInner.appendChild(D2.TirianIcon(themeData.icon));
    }
    toastInner.appendChild(text);
    if (time > 0) {
        setTimeout(() => {
            hide(null);
        }, time * 1000);
    }

    if (Object.keys(buttons).length > 0) {
        var _buttons = D2.Div("buttons");
        for (var button in buttons) {
            var _button = D2.Button(button, "", buttons[button]);
            _button.type = "button";
            _buttons.appendChild(_button);
        }
        toastInner.appendChild(_buttons);
    }

    toast.appendChild(toastInner);
    return toast;
}
