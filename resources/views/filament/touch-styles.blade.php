{{-- The admin panel has its own stylesheet, so the two rules of the app are repeated here: fields with
     at least 16 px on touch screens (Safari on the iPhone zooms the page otherwise; Filament covers
     only its standard fields) and the current menu entry in bold, not only in another colour. --}}
<style>
    @media (max-width: 639px), (pointer: coarse) {
        .fi-body :is(input:not([type='checkbox'], [type='radio'], [type='range'], [type='color'], [type='file']), select, textarea) { font-size: 1rem; }
    }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn > .fi-sidebar-item-label { font-weight: 700; }
</style>
