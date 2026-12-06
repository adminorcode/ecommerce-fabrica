<?php

declare(strict_types=1);

namespace Petshop\Core\Personalization\Domain;

use Petshop\Core\Personalization\Infrastructure\EditorFonts;
use Petshop\Core\Personalization\Infrastructure\RetentionPolicy;

defined('ABSPATH') || exit;

/** Canonical v2 document. Array order is print order; geometry is relative to the finished area. */
final class DesignDocument
{
    /** @param array<string, mixed> $design @return array<string, mixed> */
    public static function validate(array $design, bool $allowText, bool $allowImage): array
    {
        if (($design['schema'] ?? null) !== 2 || !isset($design['objects']) || !is_array($design['objects']) || !array_is_list($design['objects']) || $design['objects'] === []) {
            throw new \InvalidArgumentException('Documento de arte inválido.');
        }
        $json = wp_json_encode($design);
        if (!is_string($json) || strlen($json) > RetentionPolicy::maxDesignBytes()) {
            throw new \InvalidArgumentException('Arte excede o limite técnico de JSON.');
        }
        $objects = [];
        $ids = [];
        foreach ($design['objects'] as $raw) {
            if (!is_array($raw) || !self::validId($raw['id'] ?? null) || isset($ids[$raw['id']])) {
                throw new \InvalidArgumentException('Identificação de camada inválida ou repetida.');
            }
            $ids[$raw['id']] = true;
            $type = $raw['type'] ?? '';
            if (!(($type === 'text' && $allowText) || ($type === 'image' && $allowImage))) {
                throw new \InvalidArgumentException('Tipo de camada não permitido.');
            }
            if (!isset($raw['locked']) || !is_bool($raw['locked'])) {
                throw new \InvalidArgumentException('Bloqueio de camada inválido.');
            }
            $object = [
                'id' => $raw['id'], 'type' => $type,
                'left' => self::number($raw, 'left', -10, 10),
                'top' => self::number($raw, 'top', -10, 10),
                'width' => self::number($raw, 'width', 0.00001, 20),
                'height' => self::number($raw, 'height', 0.00001, 20),
                'angle' => self::number($raw, 'angle', -360, 360),
                'locked' => $raw['locked'],
            ];
            if ($type === 'text') {
                $value = $raw['text'] ?? null;
                $font = $raw['font'] ?? null;
                $color = $raw['color'] ?? null;
                if (!is_string($value) || trim($value) === '' || sanitize_textarea_field($value) !== $value || !is_string($font) || !in_array($font, EditorFonts::names(), true) || !is_string($color) || preg_match('/^#[0-9a-fA-F]{6}$/D', $color) !== 1) {
                    throw new \InvalidArgumentException('Texto, fonte ou cor inválidos.');
                }
                if (!in_array($raw['align'] ?? null, ['left', 'center', 'right'], true) || !is_bool($raw['bold'] ?? null) || !is_bool($raw['italic'] ?? null)) {
                    throw new \InvalidArgumentException('Estilo de texto inválido.');
                }
                $object += [
                    'text' => $value, 'font' => $font, 'color' => $color,
                    'fontSize' => self::number($raw, 'fontSize', 0.00001, 10),
                    'align' => $raw['align'], 'bold' => $raw['bold'], 'italic' => $raw['italic'],
                ];
            } else {
                if (!self::validId($raw['assetId'] ?? null)) {
                    throw new \InvalidArgumentException('Referência de imagem inválida.');
                }
                $object['assetId'] = $raw['assetId'];
            }
            $objects[] = $object;
        }
        return ['schema' => 2, 'objects' => $objects];
    }

    public static function validId(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-z0-9_-]{1,64}$/D', $value) === 1;
    }

    /** @param array<string, mixed> $object */
    private static function number(array $object, string $key, float $min, float $max): float
    {
        $value = $object[$key] ?? null;
        if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value) || $value < $min || $value > $max) {
            throw new \InvalidArgumentException('Geometria inválida: ' . $key);
        }
        return (float) $value;
    }
}
