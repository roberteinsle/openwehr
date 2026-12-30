{{-- The admin panel has its own stylesheet, so the rules of the app are repeated here: fields with
     at least 16 px on touch screens (Safari on the iPhone zooms the page otherwise; Filament covers
     only its standard fields) and the current menu entry in bold, not only in another colour. --}}
<style>
    @media (max-width: 639px), (pointer: coarse) {
        /* A tapped tooltip stays open and would lie over the window the tap opened */
        body:has(.fi-modal.fi-modal-open) [data-tippy-root] { display: none; }
        .fi-body :is(input:not([type='checkbox'], [type='radio'], [type='range'], [type='color'], [type='file']), select, textarea) { font-size: 1rem; }
    }
    /* Kameraden on the phone (UserResource, stackedOnMobile): name first, details in one line each, then
       the actions as buttons with their names, because icons alone explain nothing without a mouse */
    @media (max-width: 639px) {
        .ow-members .fi-ta-row { display: flex !important; flex-direction: column; gap: .25rem; padding-block: .75rem; }
        .ow-members .fi-ta-cell:has(> .fi-ta-actions) { order: 1; padding-top: .5rem; }
        .ow-members .fi-ta-selection-cell { top: .75rem !important; }
        .ow-members .fi-ta-cell-name { padding-inline-end: 3.5rem !important; }
        .ow-members .fi-ta-cell-name .fi-ta-text-item { font-size: 1rem; font-weight: 600; }
        .ow-members :is(.fi-ta-cell-name, .fi-ta-cell-email) > .fi-ta-cell-label { display: none; }
        .ow-members :is(.fi-ta-cell-groups\.name, .fi-ta-cell-status, .fi-ta-cell-last-login-at) { display: flex !important; align-items: center; gap: .5rem; }
        .ow-members .fi-ta-cell-label { padding: 0; }
        .ow-members .fi-ta-cell-content { margin: 0; }
        .ow-members .fi-ta-cell-content > .fi-ta-col > * { padding-block: 0; }
        .ow-members .fi-ta-cell > .fi-ta-actions { display: grid; grid-template-columns: repeat(auto-fit, minmax(7rem, 1fr)); gap: .5rem; width: 100%; padding: 0; }
        .ow-members .fi-ta-actions > .fi-icon-btn { width: 100%; height: auto; min-height: 2.75rem; margin: 0; gap: .375rem; padding: .25rem .5rem; border: 1px solid rgb(128 128 128 / .35); border-radius: .5rem; }
        .ow-members .fi-ta-actions > .fi-icon-btn:not(.fi-color) { color: var(--gray-700); }
        .dark .ow-members .fi-ta-actions > .fi-icon-btn:not(.fi-color) { color: var(--gray-200); }
        .ow-members .fi-ta-actions > .fi-icon-btn::after { content: attr(aria-label); position: static; font-size: .8125rem; font-weight: 600; line-height: 1.2; white-space: normal; }
        .ow-members .fi-ta-actions > .fi-icon-btn > .fi-icon { flex-shrink: 0; }
    }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn > .fi-sidebar-item-label { font-weight: 700; }
</style>
