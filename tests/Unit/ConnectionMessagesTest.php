<?php

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

// resources/js/connection.js runs in the browser, so this drives it in Node with requests that fail.
test('a failed request says so, frees the form and stays quiet for polls and the Atemschutz board', function () {
    $node = (new ExecutableFinder)->find('node');
    if ($node === null) {
        $this->markTestSkipped('Node is not installed.');
    }

    $files = new Filesystem;
    $directory = sys_get_temp_dir().'/openwehr-connection-'.bin2hex(random_bytes(6));
    $files->makeDirectory($directory);
    $script = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/connection.js');
    $files->put($directory.'/connection.mjs', str_replace(["'./flash'", "'./waiting'"], ["'./flash.mjs'", "'./waiting.mjs'"], $script));
    $files->put($directory.'/flash.mjs', 'export const show = (text) => { globalThis.shown.push(text); return () => {}; };');
    $files->put($directory.'/waiting.mjs', 'export const leaving = () => {};');
    $files->put($directory.'/run.mjs', <<<'JS'
        globalThis.shown = [];
        const cancelled = [];
        let intercept, submit;
        globalThis.CustomEvent = class { constructor(type, init) { Object.assign(this, { type }, init); } };
        globalThis.window = {
            addEventListener: (name, run) => { if (name === 'submit') submit = run; },
            dispatchEvent: (event) => cancelled.push([event.type, event.detail.property]),
            Livewire: { interceptRequest: (run) => { intercept = run; } },
        };
        globalThis.document = { addEventListener: (name, run) => run() };
        Object.defineProperty(globalThis, 'navigator', { value: { onLine: true }, configurable: true });
        await import('./connection.mjs');

        const button = { disabled: false };
        const form = { isConnected: true, querySelectorAll: () => [button] };
        const send = async ({ name = 'save', type = null, own = false, online = true, status = null }) => {
            shown.length = 0;
            submit({ target: form });
            button.disabled = true;
            const on = {};
            const component = { id: 'a', el: { hasAttribute: () => own, contains: (el) => el === form }, $wire: { $cancelUpload: (property) => cancelled.push(property) } };
            intercept({
                request: { messages: new Set([{ component, actions: new Set([{ name, params: ['photo'], metadata: { type } }]) }]) },
                ...Object.fromEntries(['onSend', 'onSuccess', 'onError', 'onFailure', 'onRedirect'].map((hook) => [hook, (run) => { on[hook] = run; }])),
            });
            navigator.onLine = online;
            on.onSend?.();
            let prevented = false;
            status ? on.onError?.({ response: { status, ok: false }, body: 'x', preventDefault: () => { prevented = true; } }) : on.onFailure?.();
            await new Promise((done) => setTimeout(done, 260));
            const free = !button.disabled;
            button.disabled = false;
            return [shown[0]?.split(/[:.]/)[0] ?? null, free, prevented];
        };

        console.log(JSON.stringify({
            offline: await send({ online: false }),
            unanswered: await send({}),
            filter: await send({ name: '$commit' }),
            upload: await send({ name: '_startUpload' }),
            cancelled: [...cancelled],
            expired: await send({ status: 419 }),
            update: await send({ status: 503 }),
            bug: await send({ status: 500 }),
            poll: (await send({ name: '$refresh', type: 'poll' }))[0],
            board: (await send({ own: true }))[0],
        }));
        JS);

    try {
        $process = new Process([$node, $directory.'/run.mjs']);
        $process->mustRun();
    } finally {
        $files->deleteDirectory($directory);
    }

    expect(json_decode($process->getOutput(), true))->toBe([
        'offline' => ['Kein Netz', true, false],
        'unanswered' => ['Keine Antwort vom Server', true, false],
        'filter' => ['Keine Verbindung', true, false],
        'upload' => ['Keine Verbindung', true, false],
        'cancelled' => ['photo', ['livewire-upload-error', 'photo']],
        'expired' => ['Diese Seite war zu lange offen', true, true],
        'update' => ['openwehr ist gerade nicht erreichbar, vielleicht läuft ein Update', true, true],
        'bug' => [null, true, false],
        'poll' => null,
        'board' => null,
    ]);
    // Its own warning covers the board
    expect(file_get_contents(dirname(__DIR__, 2).'/modules/Atemschutz/resources/views/livewire/board.blade.php'))->toContain('data-own-connection');
});
