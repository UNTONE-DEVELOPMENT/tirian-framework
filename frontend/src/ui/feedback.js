// the bug and feedback reporter

// default texts, pass your own as options.texts to change them
export const FeedbackStrings = {
    // the section picker
    pickTitle: "Report a bug",
    pickHelp: "Please select a section of the page. If you can't, just continue with 'None' and try to explain.",
    selected: "Currently Selected",
    none: "None",
    continue: "Continue",

    // both forms
    priority: "Priority",
    low: "Low",
    medium: "Medium",
    high: "High",
    critical: "Critical",
    screenshot: "Do you want to share a screenshot? This will help us debug and fix the bug faster.",
    sendScreenshot: "Send screenshot?",
    submit: "Submit",
    cancel: "Cancel",
    close: "Close",
    thanks: "Thank you for your feedback!",

    // bug form
    bugTitle: (name) => "Report a bug with " + name,
    bugIntro: "Please describe the bug in as much detail as possible",
    problem: "What's the problem?",
    problemEmpty: "Please describe the problem first",
    reproduce: "What steps can you take to reproduce the bug? (Optional)",
    expected: "What do you expect to happen? (Optional)",
    info: "Sending this report will include information about your browser, OS, and device.",
    viewInfo: "Click here to view what information is sent.",
    infoTitle: "Information sent with bug reports",
    infoIntro: "This information is sent to help us debug and fix bugs. It does not include any personal information.",
    infoList: "The following information is sent:",
    infoUser: "We also record which user reported the bug.",
    ok: "OK",
    bugContact: "We might try get in contact through Discord, e-mail, or other methods if we need more information or have updates for this issue!",
    bugSending: "Sending bug report",
    bugSent: "Bug report sent!",
    bugErrorTitle: "Error sending bug report",
    bugError: "There was an error sending your bug report. Please try again later.",

    // feedback form
    feedbackTitle: (name) => "Give feedback about " + name,
    feedbackIntro: "Got ideas for a feature that could go here, a way to improve the ui, or just want to say hi? We'd love to hear from you!",
    experience: (name) => "How was your experience using " + name + "?",
    suggestion: "Suggestion / Feedback",
    placeholder: "What's your idea?",
    feedbackEmpty: "Please leave a rating or write something first",
    importance: "How important is this to you?",
    feedbackContact: "We might try get in contact through Discord, e-mail, or other methods if we need more information or have updates for this!",
    feedbackSending: "Sending feedback",
    feedbackSent: "Feedback sent!",
};

// the forms are only downloaded once someone opens one
function Load() {
    return import("./feedback-overlay.js");
}

// lets the visitor pick one of the elements with a bug="..." attribute
// gives { section, name }, or null when cancelled
export async function PickSection(options = {}) {
    const { PickSectionOverlay } = await Load();
    return PickSectionOverlay({ ...FeedbackStrings, ...options.texts });
}

// options: endpoint, section, name, texts, screenshot, allowClickOff
export async function ReportBug(options) {
    const { BugOverlay } = await Load();
    await BugOverlay(options, { ...FeedbackStrings, ...options.texts });
}

export async function GiveFeedback(options) {
    const { FeedbackOverlay } = await Load();
    await FeedbackOverlay(options, { ...FeedbackStrings, ...options.texts });
}
