<?php

// The image starts the Laravel scheduler as an s6 service. s6-overlay only starts services listed in the
// "user" bundle (user-bundles.d/user/contents.d since 3.2.3.2); a file directly in user-bundles.d starts nothing.
test('the docker image registers the scheduler in the s6 user bundle', function () {
    $dockerfile = file_get_contents(base_path('Dockerfile'));

    expect($dockerfile)->toContain('/etc/s6-overlay/user-bundles.d/user/contents.d/laravel-scheduler')
        ->and($dockerfile)->not->toMatch('#user-bundles\.d/laravel-scheduler#')
        ->and(file_get_contents(base_path('docker/s6-rc.d/laravel-scheduler/type')))->toBe("longrun\n")
        ->and(file_get_contents(base_path('docker/s6-rc.d/laravel-scheduler/run')))->toContain('schedule:work');
});
