/*
 * A list, such as "Nice to have", grows as it is filled in: the next wish appears after the last filled one, an alternative after the
 * choice before it. The server renders the same state (e.g. templates/side/_wishes.html.twig); without JavaScript every
 * field is visible (app.css).
 */
const hasValue = (field) => field.querySelector('select, input').value.trim() !== '';

function update(list) {
    const show = (element, visible) => {
        // Never hide the field somebody is in.
        element.toggleAttribute('data-later', !visible && !element.contains(document.activeElement));
    };
    const wishes = [...list.querySelectorAll('[data-wish]')].map((wish) => [wish, [...wish.querySelectorAll('[data-option]')]]);
    const lastFilled = wishes.findLastIndex(([, options]) => options.some(hasValue));
    wishes.forEach(([wish, options], number) => {
        show(wish, number <= lastFilled + 1);
        options.forEach((option, i) => show(option, i === 0 || hasValue(option) || hasValue(options[i - 1])));
    });
}

document.querySelectorAll('[data-wishes]').forEach((list) => {
    list.addEventListener('change', () => update(list));
    list.addEventListener('input', () => update(list));
    // The browser may fill the fields in again after "back" or a reload.
    window.addEventListener('pageshow', () => update(list));
});
