<?php

namespace App\Support\Moodboard;

use GdImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class StudioImages
{
    public function read(string $disk, string $path): string
    {
        $files = Storage::disk($disk);
        if (! $files->exists($path) || $files->size($path) > 25 * 1024 * 1024) {
            throw new InvalidArgumentException('La foto non è disponibile o supera 25 MB.');
        }

        return $files->get($path);
    }

    public function normalize(string $bytes, int $maxEdge = 1800): string
    {
        $image = $this->decode($bytes);
        $scale = min(1, $maxEdge / max(imagesx($image), imagesy($image)));
        $canvas = imagecreatetruecolor(max(1, (int) round(imagesx($image) * $scale)), max(1, (int) round(imagesy($image) * $scale)));
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 253, 250, 244));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, imagesx($canvas), imagesy($canvas), imagesx($image), imagesy($image));

        return $this->jpeg($canvas);
    }

    public function rotate(string $bytes): string
    {
        return $this->jpeg(imagerotate($this->decode($bytes), 270, 0));
    }

    public function collage(array $references, array $palette): string
    {
        $canvas = imagecreatetruecolor(1500, 1000);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 249, 246, 239));
        $frames = match (count($references)) {
            1 => [[36, 36, 1428, 820]],
            2 => [[36, 36, 900, 820], [954, 36, 510, 820]],
            3 => [[36, 36, 900, 820], [954, 36, 510, 401], [954, 455, 510, 401]],
            default => [[36, 36, 706, 401], [758, 36, 706, 401], [36, 455, 706, 401], [758, 455, 706, 401]],
        };

        foreach ($references as $index => $reference) {
            $photo = $this->decode($this->read($reference['disk'], $reference['path']));
            [$x, $y, $width, $height] = $frames[$index];
            $ratio = min(imagesx($photo) / $width, imagesy($photo) / $height);
            $cropWidth = max(1, (int) round($width * $ratio));
            $cropHeight = max(1, (int) round($height * $ratio));
            imagecopyresampled($canvas, $photo, $x, $y, intdiv(imagesx($photo) - $cropWidth, 2),
                intdiv(imagesy($photo) - $cropHeight, 2), $width, $height, $cropWidth, $cropHeight);
        }

        $width = intdiv(1428, count($palette));
        foreach ($palette as $index => $hex) {
            $color = (int) hexdec(ltrim($hex, '#'));
            imagefilledrectangle($canvas, 36 + $index * $width, 884, 35 + ($index + 1) * $width, 963, $color);
        }

        return $this->jpeg($canvas);
    }

    public function store(string $directory, string $bytes): string
    {
        $path = $directory.'/'.Str::uuid().'.jpg';
        if (! Storage::disk('local')->put($path, $bytes)) {
            throw new RuntimeException('Impossibile salvare il visual.');
        }

        return $path;
    }

    private function decode(string $bytes): GdImage
    {
        $info = @getimagesizefromstring($bytes);
        if (! $info || $info[0] * $info[1] > 45_000_000
            || ! in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)
            || ! ($image = @imagecreatefromstring($bytes))) {
            throw new InvalidArgumentException('Scegli una foto JPG, PNG o WebP fino a 45 megapixel.');
        }

        return $image;
    }

    private function jpeg(GdImage $image): string
    {
        ob_start();
        try {
            imagejpeg($image, null, 90);

            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
