(function () {
    // a broken loop shouldn't send hundreds
    const LIMIT = 10;
    const sent = [];

    function Send(type, message, stack, source) {
        // not ours, or nothing anyone can do about it
        if (message === "Script error." || message.includes("ResizeObserver loop")) {
            return;
        }
        if (/-extension:\/\//.test(stack + source)) {
            return;
        }
        // scripts an extension or app put in the page, ours always have a url in the stack
        if (/<anonymous>:\d+:\d+/.test(stack) && !stack.includes(location.origin)) {
            return;
        }
        // the request helper already told the visitor, and php reports its own errors
        if (type === "RequestError" || type === "AbortError") {
            return;
        }

        const key = message + source;
        if (sent.length >= LIMIT || sent.includes(key)) {
            return;
        }
        sent.push(key);

        fetch("/api/js_error", {
            method: "POST",
            keepalive: true,
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({
                type: type,
                message: message.slice(0, 1000),
                stack: stack.slice(0, 8000),
                source: source.slice(0, 500),
                path: location.pathname
            })
        }).catch(function () {
        });
    }

    window.addEventListener("error", function (event) {
        let type = "Error";
        let stack = "";
        if (event.error) {
            type = String(event.error.name ?? "Error");
            stack = String(event.error.stack ?? "");
        }
        Send(type, String(event.message), stack, event.filename + ":" + event.lineno + ":" + event.colno);
    });

    window.addEventListener("unhandledrejection", function (event) {
        const reason = event.reason;
        if (reason instanceof Error || reason instanceof DOMException) {
            Send(reason.name, reason.message, String(reason.stack ?? ""), "");
            return;
        }
        Send("Unhandled rejection", String(reason), "", "");
    });
})();
