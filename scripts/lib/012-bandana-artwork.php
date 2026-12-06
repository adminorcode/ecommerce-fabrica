<?php

declare(strict_types=1);
defined('ABSPATH') || exit;

// Pure fixture renderer. Both the public sample and QA use the same physical
// layout as the editor; each receives media prepared for its own bleed.
return static function (float $widthMm, float $heightMm, float $bleed): array {
    $productionWidth = 720 * .76; $productionHeight = $productionWidth * ($heightMm + 2 * $bleed) / ($widthMm + 2 * $bleed);
    $cutWidth = $productionWidth * $widthMm / ($widthMm + 2 * $bleed);
    $cutHeight = $productionHeight * $heightMm / ($heightMm + 2 * $bleed);
    $left = (int) round((720 - $cutWidth) / 2); $right = 720 - $left;
    $top = (int) round((720 - $cutHeight) / 2); $bottom = 720 - $top;
    $mockup = imagecreatetruecolor(720, 720); imagefill($mockup, 0, 0, imagecolorallocate($mockup, 250, 250, 248)); imageantialias($mockup, true);
    imagefilledpolygon($mockup, [$left + 4, $top + 6, $right + 4, $top + 6, 364, $bottom + 6], imagecolorallocate($mockup, 217, 222, 220));
    imagefilledpolygon($mockup, [$left, $top, $right, $top, 360, $bottom], imagecolorallocate($mockup, 252, 252, 250));
    imagepolygon($mockup, [$left + 12, $top + 6, $right - 12, $top + 6, 360, $bottom - 12], imagecolorallocate($mockup, 201, 209, 207));
    $maskHeight = (int) round(720 * $heightMm / $widthMm); $mask = imagecreatetruecolor(720, $maskHeight);
    imagealphablending($mask, false); imagesavealpha($mask, true); imagefill($mask, 0, 0, imagecolorallocatealpha($mask, 0, 0, 0, 127));
    imagefilledpolygon($mask, [0, 0, 719, 0, 360, $maskHeight - 1], imagecolorallocatealpha($mask, 255, 255, 255, 0));
    return ['mockup' => $mockup, 'mask' => $mask];
};
