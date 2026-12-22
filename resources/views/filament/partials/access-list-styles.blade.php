<style>
    .ya-list { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .ya-list th { text-align: left; padding: .5rem .5rem .5rem 0; font-weight: 600; }
    .ya-list td { padding: .625rem .5rem .625rem 0; border-top: 1px solid rgb(229 231 235 / .6); vertical-align: top; }
    .ya-actions { display: flex; gap: .5rem; justify-content: flex-end; flex-wrap: wrap; }
    .ya-muted { color: rgb(107 114 128); }
    .ya-name { font-weight: 600; }
    .ya-name a:hover { text-decoration: underline; }
    .ya-line { overflow-wrap: anywhere; }
    @media (max-width: 767px) {
        .ya-list thead { display: none; }
        .ya-list tr { display: block; border-top: 1px solid rgb(229 231 235 / .6); padding: .5rem 0; }
        .ya-list td { display: block; border: 0; padding: .25rem 0; }
        .ya-list td[data-label]::before { content: attr(data-label) ': '; font-weight: 600; }
        .ya-actions { justify-content: flex-start; }
    }
</style>
