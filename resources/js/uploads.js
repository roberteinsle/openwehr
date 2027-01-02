/**
 * How far an upload is: behind the "Wird hochgeladen …" of its field (wire:loading wire:target="photo"), which every
 * file input of the app has (tests/Unit/FormFieldsTest.php). A photo over a weak network takes a while.
 */
const hints = new WeakMap();

const mark = (input, text) => (hints.get(input) ?? []).forEach((hint) => {
    if (text) {
        hint.dataset.progress = text;
    } else {
        delete hint.dataset.progress;
    }
});

document.addEventListener('livewire-upload-start', ({ target, detail }) => {
    const root = target.closest('[wire\\:id]') ?? document;
    hints.set(target, [...root.querySelectorAll('[wire\\:loading][wire\\:target]')].filter((hint) =>
        !hint.matches('button') && hint.getAttribute('wire:target').split(',').some((name) => name.trim() === detail.property)));
});
document.addEventListener('livewire-upload-progress', ({ target, detail }) => mark(target, `${detail.progress} %`));
['finish', 'error', 'cancel'].forEach((end) => document.addEventListener(`livewire-upload-${end}`, ({ target }) => mark(target, null)));
