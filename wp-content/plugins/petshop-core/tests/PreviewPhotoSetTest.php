<?php

declare(strict_types=1);

namespace Petshop\Core\Tests;

use Petshop\Core\Personalization\Domain\PreviewPhotoSet;
use PHPUnit\Framework\TestCase;

final class PreviewPhotoSetTest extends TestCase
{
    private const POINTS = [[10.0, 20.0], [90.0, 20.0], [50.0, 80.0]];

    /** @var array<int, array{mime: string, width: int, height: int, hasAlpha: bool}> */
    private array $attachments = [
        1 => ['mime' => 'image/jpeg', 'width' => 800, 'height' => 600, 'hasAlpha' => false],
        2 => ['mime' => 'image/png', 'width' => 800, 'height' => 600, 'hasAlpha' => true],
        3 => ['mime' => 'image/png', 'width' => 800, 'height' => 600, 'hasAlpha' => false],
        4 => ['mime' => 'image/jpeg', 'width' => 800, 'height' => 600, 'hasAlpha' => false],
        5 => ['mime' => 'image/png', 'width' => 640, 'height' => 480, 'hasAlpha' => true],
    ];

    public function testValidPhotoAndCutoutHaveNoIssues(): void
    {
        self::assertSame([], $this->issues(1, 2, self::POINTS));
    }

    public function testMissingCutoutIsReported(): void
    {
        self::assertSame([PreviewPhotoSet::ISSUE_MISSING_CUTOUT], $this->issues(1, 0, self::POINTS));
        self::assertSame([PreviewPhotoSet::ISSUE_MISSING_CUTOUT], $this->issues(1, 99, self::POINTS));
    }

    public function testMissingPhotoIsReported(): void
    {
        self::assertSame([PreviewPhotoSet::ISSUE_MISSING_PHOTO], $this->issues(0, 2, self::POINTS));
    }

    public function testCutoutWithoutTransparencyIsReported(): void
    {
        self::assertSame([PreviewPhotoSet::ISSUE_CUTOUT_NOT_TRANSPARENT_PNG], $this->issues(1, 3, self::POINTS));
        self::assertSame([PreviewPhotoSet::ISSUE_CUTOUT_NOT_TRANSPARENT_PNG], $this->issues(1, 4, self::POINTS));
    }

    public function testDifferentSizesAreReported(): void
    {
        self::assertSame([PreviewPhotoSet::ISSUE_SIZE_MISMATCH], $this->issues(1, 5, self::POINTS));
    }

    public function testMissingPointsAreReported(): void
    {
        self::assertSame([PreviewPhotoSet::ISSUE_MISSING_POINTS], $this->issues(1, 2, [[10.0, 20.0], [90.0, 20.0]]));
    }

    public function testCollinearPointsAreReported(): void
    {
        self::assertSame([PreviewPhotoSet::ISSUE_COLLINEAR_POINTS], $this->issues(1, 2, [[10.0, 50.0], [50.0, 50.0], [90.0, 50.01]]));
    }

    public function testSanitizeKeepsOrderClampsAndRoundsToTwoDecimals(): void
    {
        $items = PreviewPhotoSet::sanitize(json_encode([
            ['photoId' => '7', 'cutoutId' => 8, 'points' => [[12.3456, -5], [101, 20.001], [50, 80], [1, 1]]],
            ['photoId' => 0, 'cutoutId' => 0, 'points' => []],
            ['photoId' => 3, 'cutoutId' => 'x', 'points' => 'bad'],
        ]));

        self::assertSame([
            ['photoId' => 7, 'cutoutId' => 8, 'points' => [[12.35, 0.0], [100.0, 20.0], [50.0, 80.0]]],
            ['photoId' => 3, 'cutoutId' => 0, 'points' => []],
        ], $items);
    }

    public function testSanitizeKeepsAtMostSixItems(): void
    {
        $raw = array_fill(0, 9, ['photoId' => 1, 'cutoutId' => 2, 'points' => self::POINTS]);

        self::assertCount(PreviewPhotoSet::MAX_ITEMS, PreviewPhotoSet::sanitize($raw));
        self::assertSame([], PreviewPhotoSet::sanitize('not json'));
    }

    public function testPngAlphaDetection(): void
    {
        self::assertTrue(PreviewPhotoSet::pngHasAlpha($this->png(6)));
        self::assertTrue(PreviewPhotoSet::pngHasAlpha($this->png(4)));
        self::assertFalse(PreviewPhotoSet::pngHasAlpha($this->png(2)));
        self::assertTrue(PreviewPhotoSet::pngHasAlpha($this->png(2, true)));
        self::assertFalse(PreviewPhotoSet::pngHasAlpha("\xFF\xD8\xFF\xE0" . str_repeat("\0", 40)));
    }

    /**
     * @param list<array{0: float, 1: float}> $points
     * @return list<string>
     */
    private function issues(int $photoId, int $cutoutId, array $points): array
    {
        return PreviewPhotoSet::issues(
            ['photoId' => $photoId, 'cutoutId' => $cutoutId, 'points' => $points],
            fn (int $id): ?array => $this->attachments[$id] ?? null
        );
    }

    private function png(int $colorType, bool $transparencyChunk = false): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        $png = "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', 1, 1, 8, $colorType, 0, 0, 0));
        if ($transparencyChunk) {
            $png .= $chunk('tRNS', "\0\0\0\0\0\0");
        }

        return $png . $chunk('IDAT', (string) gzcompress("\0\0\0\0\0")) . $chunk('IEND', '');
    }
}
