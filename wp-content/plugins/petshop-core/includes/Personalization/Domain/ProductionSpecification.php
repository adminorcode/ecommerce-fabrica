<?php

declare(strict_types=1);

namespace Petshop\Core\Personalization\Domain;

defined('ABSPATH') || exit;

/**
 * Finished print size plus the bleed that enlarges the production file.
 *
 * Width and height are the cut size. Bleed grows the file on every side.
 * The safety margin is a guide and does not change the file size.
 */
final class ProductionSpecification
{
    public const MAX_BLEED_MM = 25.0;

    public function __construct(
        public readonly float $widthMm,
        public readonly float $heightMm,
        public readonly int $dpi,
        public readonly float $bleedMm = 0.0,
        public readonly float $safeMarginMm = 0.0,
    ) {
        if ($widthMm <= 0 || $heightMm <= 0) {
            throw new \InvalidArgumentException('Dimensões físicas devem ser positivas.');
        }
        if ($dpi < 72 || $dpi > 600) {
            throw new \InvalidArgumentException('DPI fora do intervalo suportado (72–600).');
        }
        if ($bleedMm < 0 || $safeMarginMm < 0) {
            throw new \InvalidArgumentException('Sangria e margem de segurança não podem ser negativas.');
        }
        if ($bleedMm > self::MAX_BLEED_MM) {
            throw new \InvalidArgumentException('A sangria máxima é 25 mm.');
        }
        if ($safeMarginMm * 2 >= min($widthMm, $heightMm)) {
            throw new \InvalidArgumentException('A margem de segurança precisa deixar área interna na peça.');
        }
    }

    public function widthPx(): int
    {
        return self::millimetresToPixels($this->widthMm, $this->dpi);
    }

    public function heightPx(): int
    {
        return self::millimetresToPixels($this->heightMm, $this->dpi);
    }

    public function productionWidthPx(): int
    {
        return self::millimetresToPixels($this->widthMm + (2 * $this->bleedMm), $this->dpi);
    }

    public function productionHeightPx(): int
    {
        return self::millimetresToPixels($this->heightMm + (2 * $this->bleedMm), $this->dpi);
    }

    /**
     * Pixels from the left of the production file to the cut.
     */
    public function bleedInsetX(): int
    {
        return (int) max(0, intdiv($this->productionWidthPx() - $this->widthPx(), 2));
    }

    /**
     * Pixels from the top of the production file to the cut.
     */
    public function bleedInsetY(): int
    {
        return (int) max(0, intdiv($this->productionHeightPx() - $this->heightPx(), 2));
    }

    public function megapixels(): float
    {
        return ($this->productionWidthPx() * $this->productionHeightPx()) / 1_000_000;
    }

    /**
     * @return array{
     *   width_mm: float,
     *   height_mm: float,
     *   dpi: int,
     *   bleed_mm: float,
     *   safe_margin_mm: float,
     *   width_px: int,
     *   height_px: int,
     *   production_width_px: int,
     *   production_height_px: int
     * }
     */
    public function toArray(): array
    {
        return [
            'width_mm' => $this->widthMm,
            'height_mm' => $this->heightMm,
            'dpi' => $this->dpi,
            'bleed_mm' => $this->bleedMm,
            'safe_margin_mm' => $this->safeMarginMm,
            'width_px' => $this->widthPx(),
            'height_px' => $this->heightPx(),
            'production_width_px' => $this->productionWidthPx(),
            'production_height_px' => $this->productionHeightPx(),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (float) ($data['width_mm'] ?? 0),
            (float) ($data['height_mm'] ?? 0),
            (int) ($data['dpi'] ?? 0),
            (float) ($data['bleed_mm'] ?? 0),
            (float) ($data['safe_margin_mm'] ?? 0),
        );
    }

    private static function millimetresToPixels(float $millimetres, int $dpi): int
    {
        return (int) max(1, (int) round($millimetres / 25.4 * $dpi));
    }
}
