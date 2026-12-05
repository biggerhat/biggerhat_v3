<?php

use Illuminate\Support\Facades\Storage;

/** A noisy JPEG, so it is big enough for a WebP copy to be smaller. */
function webpTestJpeg(string $path, int $w = 220, int $h = 380): void
{
    $image = imagecreatetruecolor($w, $h);
    mt_srand(7);
    for ($i = 0; $i < 1500; $i++) {
        imagefilledrectangle($image, mt_rand(0, $w), mt_rand(0, $h), mt_rand(0, $w), mt_rand(0, $h), imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
    }
    @mkdir(dirname($path), 0777, true);
    imagejpeg($image, $path, 92);
    imagedestroy($image);
}

beforeEach(function () {
    Storage::fake('public');
    $this->root = Storage::disk('public')->path('');
});

it('writes a smaller WebP copy beside a card image and leaves the original alone', function () {
    webpTestJpeg($this->root.'characters/1/front.jpg');
    $before = md5_file($this->root.'characters/1/front.jpg');

    $this->artisan('images:webp')->assertSuccessful();

    $copy = $this->root.'characters/1/front.jpg.webp';
    expect(is_file($copy))->toBeTrue()
        ->and(filesize($copy))->toBeLessThan(filesize($this->root.'characters/1/front.jpg'))
        ->and(md5_file($this->root.'characters/1/front.jpg'))->toBe($before)
        ->and(@getimagesize($copy)[2])->toBe(IMAGETYPE_WEBP);
});

it('does the card folders only, and only what is new', function () {
    webpTestJpeg($this->root.'characters/1/front.jpg');
    webpTestJpeg($this->root.'avatars/me.jpg');

    $this->artisan('images:webp')->assertSuccessful();
    expect(is_file($this->root.'avatars/me.jpg.webp'))->toBeFalse();

    $first = filemtime($this->root.'characters/1/front.jpg.webp');
    touch($this->root.'characters/1/front.jpg.webp', $first + 100);
    $this->artisan('images:webp')->expectsOutputToContain('Up to date: 1')->assertSuccessful();
    expect(filemtime($this->root.'characters/1/front.jpg.webp'))->toBe($first + 100);
});

it('makes the copy again when the original changes, or with --force', function () {
    webpTestJpeg($this->root.'upgrades/a/front.jpg');
    $this->artisan('images:webp')->assertSuccessful();
    $copy = $this->root.'upgrades/a/front.jpg.webp';
    touch($copy, time() - 1000);

    $this->artisan('images:webp')->assertSuccessful(); // the original is newer than the copy
    expect(filemtime($copy))->toBeGreaterThan(time() - 100);

    touch($copy, time() + 1000);
    $this->artisan('images:webp', ['--force' => true])->assertSuccessful();
    expect(filemtime($copy))->toBeLessThan(time() + 500);
});

it('keeps no copy that is not smaller, and writes nothing on a dry run', function () {
    // a one-pixel checkerboard: a few bytes as a PNG, many more as a lossy WebP
    $flat = $this->root.'characters/2/flat.png';
    @mkdir(dirname($flat), 0777, true);
    $image = imagecreate(64, 64);
    imagecolorallocate($image, 0, 0, 0);
    $white = imagecolorallocate($image, 255, 255, 255);
    for ($x = 0; $x < 64; $x++) {
        for ($y = 0; $y < 64; $y++) {
            if (($x + $y) % 2) {
                imagesetpixel($image, $x, $y, $white);
            }
        }
    }
    imagepng($image, $flat, 9);
    file_put_contents($flat.'.webp', 'an old copy');

    $this->artisan('images:webp', ['--force' => true])->expectsOutputToContain('Not smaller, left out: 1')->assertSuccessful();

    expect(is_file($flat.'.webp'))->toBeFalse(); // no copy kept, so the original is what is served

    webpTestJpeg($this->root.'characters/3/front.jpg');
    $this->artisan('images:webp', ['--dry-run' => true, '--dir' => ['characters/3']])->expectsOutputToContain('Would make 1')->assertSuccessful();
    expect(is_file($this->root.'characters/3/front.jpg.webp'))->toBeFalse();
});

it('keeps the transparency of a PNG and takes a quality', function () {
    $png = $this->root.'upgrades/p/front.png';
    @mkdir(dirname($png), 0777, true);
    $image = imagecreatetruecolor(300, 300);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagefilledellipse($image, 150, 150, 200, 200, imagecolorallocatealpha($image, 200, 30, 30, 0));
    imagepng($image, $png, 0);

    $this->artisan('images:webp', ['--quality' => 60])->assertSuccessful();

    $copy = imagecreatefromwebp($png.'.webp');
    expect((imagecolorat($copy, 2, 2) >> 24) & 0x7F)->toBe(127); // the corner is still see-through
});
