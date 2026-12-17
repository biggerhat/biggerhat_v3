<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Finder\Finder;

/**
 * Writes a smaller WebP copy next to each card image (`front.jpg` gets `front.jpg.webp`), for nginx to serve at the same URL to browsers that
 * accept WebP (docs/performance.md). The original is never touched or replaced: a copy that is not smaller is not kept, and anything
 * missing a copy is served as the original. Safe to run again: it only does files that are new or changed. Runs nightly (routes/console.php).
 */
class MakeWebpCopies extends Command
{
    protected $signature = 'images:webp
        {--quality=75 : WebP quality, 1 to 100}
        {--dir=* : Folders of the public disk to do (default: the card folders)}
        {--force : Make the copies again even where one is up to date}
        {--dry-run : Say what would be done, write nothing}';

    protected $description = 'Make a WebP copy beside each card image, for browsers that accept it';

    /** Where cards live on the public disk. User uploads (avatars, blog, tournaments) are left alone. */
    public const DEFAULT_DIRS = ['characters', 'upgrades', 'schemes', 'strategies'];

    public function handle(): int
    {
        if (! function_exists('imagewebp')) {
            $this->error('PHP GD has no WebP support here.');

            return self::FAILURE;
        }

        $quality = max(1, min(100, (int) $this->option('quality')));
        $root = Storage::disk('public')->path('');
        $dirs = $this->option('dir') ?: self::DEFAULT_DIRS;

        $made = $skipped = $kept = $failed = 0;
        $before = $after = 0;

        foreach ($dirs as $dir) {
            $path = rtrim($root, '/').'/'.trim($dir, '/');
            if (! is_dir($path)) {
                continue;
            }
            $files = Finder::create()->files()->in($path)->name('/\.(jpe?g|png)$/i');
            foreach ($files as $file) {
                $source = $file->getRealPath();
                $target = $source.'.webp';

                if (! $this->option('force') && is_file($target) && filemtime($target) >= filemtime($source)) {
                    $skipped++;

                    continue;
                }
                if ($this->option('dry-run')) {
                    $made++;

                    continue;
                }

                $size = $this->convert($source, $target, $quality);
                if ($size === null) {
                    $failed++;
                } elseif ($size === 0) {
                    $kept++; // not smaller: the original is served
                } else {
                    $made++;
                    $before += filesize($source);
                    $after += $size;
                }
            }
        }

        $saved = $before > 0 ? round(100 - 100 * $after / $before) : 0;
        $this->info(($this->option('dry-run') ? 'Would make' : 'Made')." {$made} WebP copies".($made && ! $this->option('dry-run') ? ", {$saved}% smaller than the originals" : '')
            .". Up to date: {$skipped}. Not smaller, left out: {$kept}. Failed: {$failed}.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return int|null the size of the copy; 0 when it was not smaller and was not kept; null when the file could not be read or written
     */
    private function convert(string $source, string $target, int $quality): ?int
    {
        $info = @getimagesize($source);
        $image = match ($info[2] ?? null) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
            IMAGETYPE_PNG => @imagecreatefrompng($source),
            default => false,
        };
        if (! $image) {
            return null;
        }
        if (($info[2] ?? null) === IMAGETYPE_PNG) {
            imagepalettetotruecolor($image);
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        // written beside the target and moved into place, so a request never meets a half-written file
        $temporary = $target.'.tmp'.getmypid();
        $ok = imagewebp($image, $temporary, $quality);
        imagedestroy($image);
        if (! $ok) {
            @unlink($temporary);

            return null;
        }

        $size = (int) filesize($temporary);
        if ($size >= (int) filesize($source)) {
            @unlink($temporary);
            @unlink($target);

            return 0;
        }

        return rename($temporary, $target) ? $size : null;
    }
}
