<?php

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

// The pad runs in the browser, so this drives resources/js/signature-pad.js in Node with a minimal canvas.
test('a signature pad that starts in a collapsed area can be signed once it is open', function () {
    $node = (new ExecutableFinder)->find('node');
    if ($node === null) {
        $this->markTestSkipped('Node is not installed.');
    }

    $script = <<<'JS'
        let factory;
        const sizes = [];
        const canvas = {
            offsetWidth: 0, offsetHeight: 0, width: 300, height: 150,
            getContext: () => ({ scale() {}, beginPath() {}, moveTo() {}, lineTo() {}, clearRect() {}, stroke: () => sizes.push([canvas.width, canvas.height]) }),
            getBoundingClientRect: () => ({ left: 0, top: 0 }),
            setPointerCapture() {},
            toDataURL: () => `png:${canvas.width}x${canvas.height}`,
        };
        globalThis.window = { devicePixelRatio: 2, Alpine: { data: (name, make) => { factory = make; } } };
        globalThis.document = { addEventListener: (name, run) => run() };
        await import(process.argv[1]);

        const saved = {};
        const pad = Object.assign(factory('signature'), { $refs: { canvas }, $wire: { $set: (key, value) => { saved[key] = value; } } });
        const pointer = { preventDefault() {}, pointerId: 1, clientX: 10, clientY: 10 };
        pad.init();
        const hidden = [canvas.width, canvas.height];

        // Opened: the canvas gets its size, the first stroke has to land on it
        canvas.offsetWidth = 294;
        canvas.offsetHeight = 160;
        pad.start(pointer); pad.move(pointer); pad.end();
        const signature = saved.signature;

        // A second stroke must not wipe the first one, even if the layout changed in between
        canvas.offsetWidth = 600;
        pad.start(pointer); pad.end();
        console.log(JSON.stringify({ hidden, first: sizes[0], signature, second: saved.signature }));
        JS;

    $process = new Process([$node, '--input-type=module', '-e', $script, dirname(__DIR__, 2).'/resources/js/signature-pad.js']);
    $process->mustRun();

    expect(json_decode($process->getOutput(), true))->toBe([
        'hidden' => [0, 0],
        'first' => [588, 320],
        'signature' => 'png:588x320',
        'second' => 'png:588x320',
    ]);
});
