<?php

declare(strict_types=1);

namespace Petshop\Core\Tests;

use Petshop\Core\Personalization\Domain\ProductionSpecification;
use PHPUnit\Framework\TestCase;

final class ProductionSpecificationTest extends TestCase
{
    public function testFinishedSizeWithoutBleedMatchesTheCurrentFile(): void
    {
        $bandana = new ProductionSpecification(280.0, 280.0, 150);

        self::assertSame(1654, $bandana->widthPx());
        self::assertSame(1654, $bandana->heightPx());
        self::assertSame(1654, $bandana->productionWidthPx());
        self::assertSame(1654, $bandana->productionHeightPx());
        self::assertSame(0, $bandana->bleedInsetX());
        self::assertSame(0, $bandana->bleedInsetY());
    }

    public function testBandanaBleedExampleUsesOneRounding(): void
    {
        $bandana = new ProductionSpecification(280.0, 280.0, 150, 3.0, 5.0);

        self::assertSame(1654, $bandana->widthPx());
        self::assertSame(1689, $bandana->productionWidthPx());
        self::assertSame(1689, $bandana->productionHeightPx());
        self::assertSame(17, $bandana->bleedInsetX());
        self::assertSame(5.0, $bandana->toArray()['safe_margin_mm']);
        self::assertSame(1689, $bandana->toArray()['production_width_px']);
    }

    public function testReferenceProductsKeepTheirFinishedPixels(): void
    {
        $bow = new ProductionSpecification(80.0, 50.0, 150);
        $sticker = new ProductionSpecification(100.0, 100.0, 300);

        self::assertSame(472, $bow->widthPx());
        self::assertSame(295, $bow->heightPx());
        self::assertSame(1181, $sticker->widthPx());
        self::assertSame(1181, $sticker->heightPx());
    }

    public function testBleedAboveTwentyFiveMillimetresIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ProductionSpecification(280.0, 280.0, 150, 26.0, 0.0);
    }

    public function testSafetyMarginThatConsumesThePieceIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ProductionSpecification(280.0, 280.0, 150, 0.0, 140.0);
    }

    public function testStoredSnapshotWithoutBleedStillLoads(): void
    {
        $spec = ProductionSpecification::fromArray([
            'width_mm' => 100,
            'height_mm' => 100,
            'dpi' => 300,
        ]);

        self::assertSame(0.0, $spec->bleedMm);
        self::assertSame(0.0, $spec->safeMarginMm);
        self::assertSame(1181, $spec->productionWidthPx());
    }
}
