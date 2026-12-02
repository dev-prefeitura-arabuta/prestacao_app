<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use GdImage;
use Throwable;

/**
 * Carimba data/hora e localização GPS na própria foto (faixa escura no rodapé),
 * como fazem os apps de "câmera com carimbo". Usado nas fotos tiradas pela câmera do app.
 */
final class PhotoStamp
{
    /** Fuso usado quando o aparelho não informa a hora da captura. */
    public const DEFAULT_TIMEZONE = 'America/Sao_Paulo';

    /** Tolerância para relógio do celular adiantado. */
    private const MAX_FUTURE_SECONDS = 600;

    private const MAX_ADDRESS_LENGTH = 200;

    private const FONT = 'fonts/DejaVuSans-Bold.ttf';

    /**
     * Hora da captura enviada pelo app (ISO 8601 com o fuso do aparelho). Mantém o fuso
     * informado, para o carimbo mostrar a hora local de quem fotografou. Se vier vazia,
     * inválida ou no futuro, usa a hora do servidor.
     */
    public static function parseCapturedAt(mixed $value): CarbonImmutable
    {
        $now = CarbonImmutable::now(self::DEFAULT_TIMEZONE);
        $raw = trim((string) $value);
        if ($raw === '') {
            return $now;
        }

        try {
            $at = CarbonImmutable::parse($raw);
        } catch (Throwable) {
            return $now;
        }

        return $at->getTimestamp() > $now->getTimestamp() + self::MAX_FUTURE_SECONDS ? $now : $at;
    }

    /** Endereço aproximado vindo do app (geocodificação reversa do aparelho), em uma linha. */
    public static function parseAddress(mixed $value): ?string
    {
        $text = trim((string) preg_replace('/[\x00-\x1F\x7F]+|\s+/u', ' ', (string) $value));
        if ($text === '') {
            return null;
        }

        return mb_substr($text, 0, self::MAX_ADDRESS_LENGTH);
    }

    /**
     * Grava o carimbo sobre a imagem (JPG, PNG ou WEBP), sobrescrevendo o arquivo.
     * Também aplica a rotação EXIF, já que a imagem regravada perde esses metadados.
     *
     * @param array{latitude: float, longitude: float, accuracy: ?int} $location
     * @return bool false se o servidor não conseguir processar a imagem (o arquivo fica como estava)
     */
    public static function apply(string $path, string $ext, array $location, CarbonImmutable $capturedAt, ?string $address = null): bool
    {
        if (! function_exists('imagecreatefromjpeg') || ! function_exists('imagettftext')) {
            return false;
        }

        self::raiseMemoryLimit();

        $ext = strtolower($ext);
        $img = match ($ext) {
            'jpg', 'jpeg' => @imagecreatefromjpeg($path),
            'png'         => @imagecreatefrompng($path),
            'webp'        => @imagecreatefromwebp($path),
            default       => false,
        };
        if (! $img instanceof GdImage) {
            return false;
        }

        if (in_array($ext, ['jpg', 'jpeg'], true)) {
            $img = self::applyExifOrientation($img, $path);
        }

        self::drawStamp($img, self::lines($location, $capturedAt, $address));

        $ok = match ($ext) {
            'png'   => imagepng($img, $path, 6),
            'webp'  => imagewebp($img, $path, 85),
            default => imagejpeg($img, $path, 85),
        };
        clearstatcache(true, $path);

        return $ok;
    }

    /**
     * Linhas do carimbo, de cima para baixo.
     *
     * @return list<string>
     */
    public static function lines(array $location, CarbonImmutable $capturedAt, ?string $address = null): array
    {
        $lines = [$capturedAt->format('d/m/Y H:i:s') . ' (UTC' . $capturedAt->format('P') . ')'];
        if ($address !== null && $address !== '') {
            $lines[] = $address;
        }

        $coords = sprintf('Lat %.6f  Long %.6f', $location['latitude'], $location['longitude']);
        if (($location['accuracy'] ?? null) !== null) {
            $coords .= '  ±' . $location['accuracy'] . ' m';
        }
        $lines[] = $coords;

        return $lines;
    }

    /** @param list<string> $lines */
    private static function drawStamp(GdImage $img, array $lines): void
    {
        $font = resource_path(self::FONT);
        $w    = imagesx($img);
        $h    = imagesy($img);

        // Tamanho proporcional à foto, legível tanto em fotos em pé quanto deitadas
        $size     = max(10, (int) round(min($w, $h) / 42));
        $pad      = (int) round($size * 0.8);
        $lineGap  = (int) round($size * 0.55);
        $maxWidth = $w - 2 * $pad;

        $wrapped = [];
        foreach ($lines as $line) {
            foreach (self::wrap($line, $font, $size, $maxWidth) as $part) {
                $wrapped[] = $part;
            }
        }

        $lineHeight = self::textHeight($font, $size);
        $bandHeight = 2 * $pad + count($wrapped) * $lineHeight + (count($wrapped) - 1) * $lineGap;

        imagealphablending($img, true);
        $band = imagecolorallocatealpha($img, 0, 0, 0, 50);
        imagefilledrectangle($img, 0, $h - $bandHeight, $w, $h, $band);

        $white  = imagecolorallocate($img, 255, 255, 255);
        $shadow = imagecolorallocatealpha($img, 0, 0, 0, 40);
        $y      = $h - $bandHeight + $pad;
        foreach ($wrapped as $text) {
            $baseline = $y + $lineHeight - (int) round($lineHeight * 0.22);
            $off      = max(1, (int) round($size / 14));
            imagettftext($img, $size, 0, $pad + $off, $baseline + $off, $shadow, $font, $text);
            imagettftext($img, $size, 0, $pad, $baseline, $white, $font, $text);
            $y += $lineHeight + $lineGap;
        }
    }

    /**
     * Quebra a linha em palavras para caber na largura da foto.
     *
     * @return list<string>
     */
    private static function wrap(string $text, string $font, int $size, int $maxWidth): array
    {
        if (self::textWidth($font, $size, $text) <= $maxWidth) {
            return [$text];
        }

        $out     = [];
        $current = '';
        foreach (preg_split('/\s+/u', $text) ?: [] as $word) {
            $try = $current === '' ? $word : $current . ' ' . $word;
            if ($current !== '' && self::textWidth($font, $size, $try) > $maxWidth) {
                $out[]   = $current;
                $current = $word;
            } else {
                $current = $try;
            }
        }
        if ($current !== '') {
            $out[] = $current;
        }

        return $out;
    }

    private static function textWidth(string $font, int $size, string $text): int
    {
        $box = imagettfbbox($size, 0, $font, $text);

        return $box === false ? 0 : abs($box[2] - $box[0]);
    }

    /** Altura de uma linha (maiúsculas + descendentes), igual para todas as linhas. */
    private static function textHeight(string $font, int $size): int
    {
        $box = imagettfbbox($size, 0, $font, 'ÁÉgjpqy');

        return $box === false ? $size : abs($box[1] - $box[7]);
    }

    /** Fotos de celular costumam vir "deitadas" com a rotação só no EXIF. */
    private static function applyExifOrientation(GdImage $img, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $img;
        }

        $exif        = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $angle = match ($orientation) {
            3, 4    => 180,
            5, 6    => -90,
            7, 8    => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $rotated = imagerotate($img, $angle, 0);
            if ($rotated instanceof GdImage) {
                $img = $rotated;
            }
        }
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($img, IMG_FLIP_HORIZONTAL);
        }

        return $img;
    }

    /** Uma foto de 12 MP ocupa ~50 MB descompactada no GD (o dobro durante a rotação). */
    private static function raiseMemoryLimit(): void
    {
        $limit = (string) ini_get('memory_limit');
        if ($limit === '-1') {
            return;
        }
        $bytes = (int) $limit;
        $unit  = strtolower(substr($limit, -1));
        $bytes *= match ($unit) {
            'g'     => 1024 ** 3,
            'm'     => 1024 ** 2,
            'k'     => 1024,
            default => 1,
        };
        if ($bytes < 512 * 1024 * 1024) {
            @ini_set('memory_limit', '512M');
        }
    }
}
