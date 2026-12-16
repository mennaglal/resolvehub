<?php

use App\Attachments\InterventionThumbnailer;
use App\Attachments\SpatieImageThumbnailer;
use App\Attachments\Thumbnailer;

/** Write a plain JPEG of the given size and return its path. */
function sampleJpeg(int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, imagecolorallocate($image, 200, 30, 30));

    $path = tempnam(sys_get_temp_dir(), 'src').'.jpg';
    imagejpeg($image, $path);

    return $path;
}

dataset('thumbnailers', [
    'spatie/image' => [fn () => app(SpatieImageThumbnailer::class)],
    'intervention/image' => [fn () => app(InterventionThumbnailer::class)],
]);

it('crops a large image to the thumbnail size', function (Thumbnailer $thumbnailer) {
    $target = tempnam(sys_get_temp_dir(), 'out').'.jpg';

    $thumbnailer->make(sampleJpeg(1200, 800), $target);

    expect(getimagesize($target))->toMatchArray([0 => 320, 1 => 320]);
})->with('thumbnailers')->skip(! extension_loaded('gd'), 'The GD extension is needed to make thumbnails.');

it('names its library', function () {
    expect(app(SpatieImageThumbnailer::class)->name())->toBe('spatie/image')
        ->and(app(InterventionThumbnailer::class)->name())->toBe('intervention/image');
});

it('runs the comparison command', function () {
    $this->artisan('attachments:compare', ['--runs' => 1])
        ->expectsOutputToContain('spatie/image')
        ->expectsOutputToContain('intervention/image')
        ->assertSuccessful();
})->skip(! extension_loaded('gd'), 'The GD extension is needed to make thumbnails.');
