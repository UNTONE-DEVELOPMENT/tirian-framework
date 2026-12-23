// images that are on the first screen of an element, hidden pages count as if they're at the top
export function ImagesOnScreen(page, selector = "img") {
    const top = page.getBoundingClientRect().top;
    const found = [];
    for (const img of page.querySelectorAll(selector)) {
        // display: none
        if (img.getClientRects().length === 0) continue;

        const rect = img.getBoundingClientRect();
        if (rect.bottom < top || rect.top > top + window.innerHeight) continue;
        found.push(img);
    }
    return found;
}
