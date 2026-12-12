<?php

declare(strict_types=1);

namespace Petshop\Core\Personalization\Domain;

defined('ABSPATH') || exit;

/**
 * Ordered list of product photos used to preview the buyer's art at review time.
 *
 * Each item pairs a photo with a same-sized transparent PNG of the printed piece
 * and three points (percent of the photo) that receive the art's top-left,
 * top-right and bottom-center corners.
 */
final class PreviewPhotoSet
{
    public const MAX_ITEMS = 6;

    public const ISSUE_MISSING_PHOTO = 'missing_photo';
    public const ISSUE_MISSING_CUTOUT = 'missing_cutout';
    public const ISSUE_CUTOUT_NOT_TRANSPARENT_PNG = 'cutout_not_transparent_png';
    public const ISSUE_SIZE_MISMATCH = 'size_mismatch';
    public const ISSUE_MISSING_POINTS = 'missing_points';
    public const ISSUE_COLLINEAR_POINTS = 'collinear_points';

    /** Twice the triangle area, in percent², below which the points count as one line. */
    private const MIN_DOUBLE_AREA = 1.0;

    /**
     * Normalizes stored or posted data: at most 6 items, attachment ids, and up to 3 points clamped to 0–100 with 2 decimals.
     *
     * @return list<array{photoId: int, cutoutId: int, points: list<array{0: float, 1: float}>}>
     */
    public static function sanitize(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) {
            return [];
        }

        $items = [];
        foreach ($raw as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $photoId = self::positiveInt($entry['photoId'] ?? 0);
            $cutoutId = self::positiveInt($entry['cutoutId'] ?? 0);
            if ($photoId === 0 && $cutoutId === 0) {
                continue;
            }
            $points = [];
            foreach (is_array($entry['points'] ?? null) ? $entry['points'] : [] as $point) {
                if (!is_array($point) || !isset($point[0], $point[1]) || !is_numeric($point[0]) || !is_numeric($point[1])) {
                    continue;
                }
                $points[] = [self::percent((float) $point[0]), self::percent((float) $point[1])];
                if (count($points) === 3) {
                    break;
                }
            }
            $items[] = ['photoId' => $photoId, 'cutoutId' => $cutoutId, 'points' => $points];
            if (count($items) === self::MAX_ITEMS) {
                break;
            }
        }

        return $items;
    }

    /**
     * Issues of one item; an empty list means the item enters the carousel.
     *
     * @param array{photoId: int, cutoutId: int, points: list<array{0: float, 1: float}>} $item
     * @param callable(int): ?array{mime: string, width: int, height: int, hasAlpha: bool} $describe Attachment facts, null when missing.
     * @return list<string>
     */
    public static function issues(array $item, callable $describe): array
    {
        $issues = [];
        $photo = $item['photoId'] > 0 ? $describe($item['photoId']) : null;
        $cutout = $item['cutoutId'] > 0 ? $describe($item['cutoutId']) : null;

        if ($photo === null) {
            $issues[] = self::ISSUE_MISSING_PHOTO;
        }
        if ($cutout === null) {
            $issues[] = self::ISSUE_MISSING_CUTOUT;
        } elseif ($cutout['mime'] !== 'image/png' || !$cutout['hasAlpha']) {
            $issues[] = self::ISSUE_CUTOUT_NOT_TRANSPARENT_PNG;
        }
        if ($photo !== null && $cutout !== null && ($photo['width'] !== $cutout['width'] || $photo['height'] !== $cutout['height'])) {
            $issues[] = self::ISSUE_SIZE_MISMATCH;
        }
        if (count($item['points']) < 3) {
            $issues[] = self::ISSUE_MISSING_POINTS;
        } elseif (self::doubleArea($item['points']) < self::MIN_DOUBLE_AREA) {
            $issues[] = self::ISSUE_COLLINEAR_POINTS;
        }

        return $issues;
    }

    /** True when the PNG bytes carry an alpha channel or a tRNS transparency chunk. */
    public static function pngHasAlpha(string $bytes): bool
    {
        if (strlen($bytes) < 33 || substr($bytes, 0, 8) !== "\x89PNG\r\n\x1a\n" || substr($bytes, 12, 4) !== 'IHDR') {
            return false;
        }
        $colorType = ord($bytes[25]);
        if ($colorType === 4 || $colorType === 6) {
            return true;
        }

        $offset = 8;
        $length = strlen($bytes);
        while ($offset + 8 <= $length) {
            $size = unpack('N', substr($bytes, $offset, 4));
            $type = substr($bytes, $offset + 4, 4);
            if ($type === 'tRNS') {
                return true;
            }
            if ($type === 'IDAT' || $type === 'IEND' || !is_array($size)) {
                return false;
            }
            $offset += 12 + (int) $size[1];
        }

        return false;
    }

    /** @param list<array{0: float, 1: float}> $points */
    private static function doubleArea(array $points): float
    {
        [$a, $b, $c] = $points;

        return abs(($b[0] - $a[0]) * ($c[1] - $a[1]) - ($c[0] - $a[0]) * ($b[1] - $a[1]));
    }

    private static function percent(float $value): float
    {
        if (!is_finite($value)) {
            return 0.0;
        }

        return round(max(0.0, min(100.0, $value)), 2);
    }

    private static function positiveInt(mixed $value): int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : 0;
    }
}
