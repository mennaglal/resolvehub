<?php

namespace App\Console\Commands;

use App\Attachments\InterventionThumbnailer;
use App\Attachments\SpatieImageThumbnailer;
use App\Attachments\Thumbnailer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('attachments:compare {image? : Path of an image to use (default: a generated 3000x2000 JPEG)} {--runs=10 : How many times each library repeats the job}')]
#[Description('Make the same thumbnail with spatie/image and intervention/image and compare time and output')]
class CompareThumbnailers extends Command
{
    public function handle(): int
    {
        $source = $this->argument('image') ?? $this->generateSample();

        if (! is_file($source)) {
            $this->error("File not found: {$source}");

            return self::FAILURE;
        }

        [$width, $height] = getimagesize($source);
        $this->info(sprintf(
            'Source: %s (%dx%d, %s)',
            basename($source), $width, $height, number_format(filesize($source) / 1024).' KB'
        ));
        $this->line(sprintf('Target: %dx%d crop, quality %d, %d runs each', ...[
            config('attachments.thumbnail.width'),
            config('attachments.thumbnail.height'),
            config('attachments.thumbnail.quality'),
            (int) $this->option('runs'),
        ]));

        $rows = collect([app(SpatieImageThumbnailer::class), app(InterventionThumbnailer::class)])
            ->map(fn (Thumbnailer $thumbnailer) => $this->measure($thumbnailer, $source))
            ->all();

        $this->newLine();
        $this->table(['Library', 'Avg time', 'Output size', 'Output dimensions'], $rows);

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function measure(Thumbnailer $thumbnailer, string $source): array
    {
        $target = tempnam(sys_get_temp_dir(), 'thumb').'.jpg';
        $runs = max(1, (int) $this->option('runs'));

        $thumbnailer->make($source, $target); // warm-up: autoload + driver init are not what we measure

        // Memory is deliberately not measured: GD keeps pixel buffers outside PHP's
        // heap, so memory_get_peak_usage() would report a misleadingly small number.
        $start = hrtime(true);
        for ($i = 0; $i < $runs; $i++) {
            $thumbnailer->make($source, $target);
        }
        $avgMs = (hrtime(true) - $start) / 1e6 / $runs;

        [$w, $h] = getimagesize($target);
        $bytes = filesize($target);
        unlink($target);

        return [
            $thumbnailer->name(),
            number_format($avgMs, 1).' ms',
            number_format($bytes / 1024, 1).' KB',
            "{$w}x{$h}",
        ];
    }

    /** A 3000x2000 JPEG with some detail in it, so the resize has real work to do. */
    private function generateSample(): string
    {
        $image = imagecreatetruecolor(3000, 2000);

        for ($i = 0; $i < 400; $i++) {
            $color = imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255));
            imagefilledellipse($image, random_int(0, 3000), random_int(0, 2000), random_int(20, 300), random_int(20, 300), $color);
        }

        $path = tempnam(sys_get_temp_dir(), 'sample').'.jpg';
        imagejpeg($image, $path, 90);

        return $path;
    }
}
