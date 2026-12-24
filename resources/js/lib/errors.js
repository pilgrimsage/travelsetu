/** A form came back with something to put right. On a long page that place can be out of sight, so bring the first one into view. */
export function showFirstError() {
    // The page has to draw the messages first.
    setTimeout(() => {
        const box = [...document.querySelectorAll('[role=dialog]')].at(-1) ?? document;
        const first = [...box.querySelectorAll('.error, [aria-invalid=true]')].find((spot) => spot.getClientRects().length > 0);
        if (!first) return;
        const { top, bottom } = first.getBoundingClientRect();
        // The bars at the top and at the bottom of the screen cover about this much.
        if (top < 90 || bottom > window.innerHeight - 90) first.scrollIntoView({ block: 'center' });
    }, 60);
}
