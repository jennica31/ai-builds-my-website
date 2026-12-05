<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessFile;
use App\Models\BusinessSource;
use Illuminate\Support\Facades\Storage;

class ThemeGenerationService
{
    /**
     * Build a complete, coherent theme configuration by inspecting:
     * 1) Accessible official website branding colors
     * 2) Uploaded logo dominant color (if a logo image is present)
     * 3) Business category & template identity
     *
     * @return array<string, string>
     */
    public function generateForBusiness(Business $business, string $templateKey = 'general'): array
    {
        $base = $this->paletteForCategory((string) ($business->category ?: ''), $templateKey);

        // 1. Check official website branding metadata
        $websiteSource = $business->sources()
            ->where('source_type', BusinessSource::TYPE_EXISTING_WEBSITE)
            ->where('retrieval_status', BusinessSource::STATUS_SUCCESS)
            ->latest('id')
            ->first();

        $brandColors = data_get($websiteSource?->retrieval_metadata, 'branding_colors', []);
        $webPrimary = $this->sanitizeHex(is_array($brandColors) ? ($brandColors['primary'] ?? $brandColors[0] ?? null) : null);
        $webAccent = $this->sanitizeHex(is_array($brandColors) ? ($brandColors['accent'] ?? $brandColors[1] ?? null) : null);

        if ($webPrimary && $this->hasGoodContrastOnWhite($webPrimary)) {
            $base['primary_color'] = $webPrimary;
            $base['secondary_color'] = $this->darkenHex($webPrimary, 0.22);
            if ($webAccent && $this->hasGoodContrastOnWhite($webAccent)) {
                $base['accent_color'] = $webAccent;
            }
            $base['theme_source'] = 'official_website_branding';

            return $base;
        }

        // 2. Check uploaded logo image for dominant brand hue
        $logoFile = $business->files()
            ->where('approved_for_website', true)
            ->get()
            ->first(function (BusinessFile $file) {
                if (! $file->isImage()) {
                    return false;
                }
                $name = strtolower($file->original_filename);
                $usage = strtolower((string) data_get($file->ai_observations, 'suggested_usage', ''));

                return str_contains($name, 'logo') || $usage === 'logo';
            });

        if ($logoFile) {
            $sampledHex = $this->extractDominantColorFromFile($logoFile);
            if ($sampledHex && $this->hasGoodContrastOnWhite($sampledHex)) {
                $base['primary_color'] = $sampledHex;
                $base['secondary_color'] = $this->darkenHex($sampledHex, 0.2);
                $base['theme_source'] = 'logo_branding';

                return $base;
            }
        }

        return $base;
    }

    /**
     * Normalize partial or legacy theme_config arrays so every rendered section shares full tokens.
     *
     * @param array<string, mixed> $theme
     * @return array<string, string>
     */
    public function normalizeTheme(array $theme, string $templateKey = 'general', ?string $category = null): array
    {
        $defaults = $this->paletteForCategory((string) ($category ?? ''), $templateKey);

        $surfaceStyle = (string) ($theme['surface_style'] ?? $defaults['surface_style']);
        $defaultBg = match ($surfaceStyle) {
            'warm' => $defaults['background_color'] !== '#F8FAFC' ? $defaults['background_color'] : '#FAF8F5',
            'slate' => '#F1F5F9',
            default => '#FFFFFF',
        };

        $fontFamily = (string) ($theme['font_family'] ?? $defaults['font_family']);

        return [
            'primary_color' => $this->sanitizeHex($theme['primary_color'] ?? null) ?? $defaults['primary_color'],
            'secondary_color' => $this->sanitizeHex($theme['secondary_color'] ?? null) ?? $defaults['secondary_color'],
            'accent_color' => $this->sanitizeHex($theme['accent_color'] ?? null) ?? $defaults['accent_color'],
            'background_color' => $this->sanitizeHex($theme['background_color'] ?? null) ?? $defaultBg,
            'surface_color' => $this->sanitizeHex($theme['surface_color'] ?? null) ?? $defaults['surface_color'],
            'text_color' => $this->sanitizeHex($theme['text_color'] ?? null) ?? $defaults['text_color'],
            'muted_text_color' => $this->sanitizeHex($theme['muted_text_color'] ?? null) ?? $defaults['muted_text_color'],
            'heading_font' => in_array($theme['heading_font'] ?? null, ['sans', 'serif'], true) ? $theme['heading_font'] : $fontFamily,
            'body_font' => in_array($theme['body_font'] ?? null, ['sans', 'serif'], true) ? $theme['body_font'] : 'sans',
            'border_radius' => in_array($theme['border_radius'] ?? null, ['rounded-lg', 'rounded-xl', 'rounded-2xl'], true) ? $theme['border_radius'] : $defaults['border_radius'],
            'button_style' => in_array($theme['button_style'] ?? null, ['solid', 'pill', 'outline'], true) ? $theme['button_style'] : $defaults['button_style'],
            'card_style' => in_array($theme['card_style'] ?? null, ['elevated', 'bordered', 'soft'], true) ? $theme['card_style'] : $defaults['card_style'],
            'layout_preference' => (string) ($theme['layout_preference'] ?? $defaults['layout_preference']),
            'surface_style' => in_array($surfaceStyle, ['light', 'warm', 'slate'], true) ? $surfaceStyle : 'light',
            'font_family' => in_array($fontFamily, ['sans', 'serif'], true) ? $fontFamily : 'sans',
            'theme_source' => (string) ($theme['theme_source'] ?? $defaults['theme_source']),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function paletteForCategory(string $category, string $templateKey = 'general'): array
    {
        $cat = strtolower(trim($category));

        if (str_contains($cat, 'cafe') || str_contains($cat, 'coffee') || str_contains($cat, 'bakery')) {
            return [
                'primary_color' => '#78350F',
                'secondary_color' => '#451A03',
                'accent_color' => '#C2410C',
                'background_color' => '#FDF8F3',
                'surface_color' => '#FFFFFF',
                'text_color' => '#1C1917',
                'muted_text_color' => '#57534E',
                'heading_font' => 'serif',
                'body_font' => 'sans',
                'border_radius' => 'rounded-2xl',
                'button_style' => 'solid',
                'card_style' => 'elevated',
                'layout_preference' => 'editorial',
                'surface_style' => 'warm',
                'font_family' => 'serif',
                'theme_source' => 'category_palette',
            ];
        }

        if ($templateKey === 'restaurant' || str_contains($cat, 'restaurant') || str_contains($cat, 'bistro') || str_contains($cat, 'dining')) {
            return [
                'primary_color' => '#9A3412',
                'secondary_color' => '#7C2D12',
                'accent_color' => '#D97706',
                'background_color' => '#FAF8F5',
                'surface_color' => '#FFFFFF',
                'text_color' => '#1C1917',
                'muted_text_color' => '#57534E',
                'heading_font' => 'serif',
                'body_font' => 'sans',
                'border_radius' => 'rounded-2xl',
                'button_style' => 'solid',
                'card_style' => 'elevated',
                'layout_preference' => 'editorial',
                'surface_style' => 'warm',
                'font_family' => 'serif',
                'theme_source' => 'category_palette',
            ];
        }

        if ($templateKey === 'it_company' || str_contains($cat, 'tech') || str_contains($cat, 'software') || str_contains($cat, 'it')) {
            return [
                'primary_color' => '#1E3A8A',
                'secondary_color' => '#0F172A',
                'accent_color' => '#0284C7',
                'background_color' => '#F8FAFC',
                'surface_color' => '#FFFFFF',
                'text_color' => '#0F172A',
                'muted_text_color' => '#475569',
                'heading_font' => 'sans',
                'body_font' => 'sans',
                'border_radius' => 'rounded-xl',
                'button_style' => 'solid',
                'card_style' => 'bordered',
                'layout_preference' => 'modern_grid',
                'surface_style' => 'slate',
                'font_family' => 'sans',
                'theme_source' => 'category_palette',
            ];
        }

        if ($templateKey === 'salon' || str_contains($cat, 'salon') || str_contains($cat, 'spa') || str_contains($cat, 'beauty')) {
            return [
                'primary_color' => '#831843',
                'secondary_color' => '#500724',
                'accent_color' => '#BE185D',
                'background_color' => '#FFFDFC',
                'surface_color' => '#FFFFFF',
                'text_color' => '#1F2937',
                'muted_text_color' => '#6B7280',
                'heading_font' => 'serif',
                'body_font' => 'sans',
                'border_radius' => 'rounded-2xl',
                'button_style' => 'pill',
                'card_style' => 'soft',
                'layout_preference' => 'editorial',
                'surface_style' => 'warm',
                'font_family' => 'serif',
                'theme_source' => 'category_palette',
            ];
        }

        if (str_contains($cat, 'cloth') || str_contains($cat, 'fashion') || str_contains($cat, 'apparel') || str_contains($cat, 'boutique')) {
            return [
                'primary_color' => '#27272A',
                'secondary_color' => '#18181B',
                'accent_color' => '#B45309',
                'background_color' => '#FAF9F6',
                'surface_color' => '#FFFFFF',
                'text_color' => '#18181B',
                'muted_text_color' => '#52525B',
                'heading_font' => 'serif',
                'body_font' => 'sans',
                'border_radius' => 'rounded-xl',
                'button_style' => 'solid',
                'card_style' => 'bordered',
                'layout_preference' => 'editorial',
                'surface_style' => 'warm',
                'font_family' => 'serif',
                'theme_source' => 'category_palette',
            ];
        }

        if (str_contains($cat, 'gym') || str_contains($cat, 'fitness') || str_contains($cat, 'sport')) {
            return [
                'primary_color' => '#111827',
                'secondary_color' => '#1F2937',
                'accent_color' => '#EA580C',
                'background_color' => '#F9FAFB',
                'surface_color' => '#FFFFFF',
                'text_color' => '#111827',
                'muted_text_color' => '#4B5563',
                'heading_font' => 'sans',
                'body_font' => 'sans',
                'border_radius' => 'rounded-xl',
                'button_style' => 'solid',
                'card_style' => 'elevated',
                'layout_preference' => 'modern_grid',
                'surface_style' => 'slate',
                'font_family' => 'sans',
                'theme_source' => 'category_palette',
            ];
        }

        if (str_contains($cat, 'hotel') || str_contains($cat, 'resort') || str_contains($cat, 'hospitality')) {
            return [
                'primary_color' => '#1E293B',
                'secondary_color' => '#0F172A',
                'accent_color' => '#B45309',
                'background_color' => '#FBFBF9',
                'surface_color' => '#FFFFFF',
                'text_color' => '#1E293B',
                'muted_text_color' => '#475569',
                'heading_font' => 'serif',
                'body_font' => 'sans',
                'border_radius' => 'rounded-2xl',
                'button_style' => 'solid',
                'card_style' => 'elevated',
                'layout_preference' => 'editorial',
                'surface_style' => 'warm',
                'font_family' => 'serif',
                'theme_source' => 'category_palette',
            ];
        }

        if ($templateKey === 'coaching_centre' || str_contains($cat, 'coach') || str_contains($cat, 'academy') || str_contains($cat, 'education')) {
            return [
                'primary_color' => '#3730A3',
                'secondary_color' => '#1E1B4B',
                'accent_color' => '#0284C7',
                'background_color' => '#F8FAFC',
                'surface_color' => '#FFFFFF',
                'text_color' => '#0F172A',
                'muted_text_color' => '#475569',
                'heading_font' => 'sans',
                'body_font' => 'sans',
                'border_radius' => 'rounded-xl',
                'button_style' => 'solid',
                'card_style' => 'bordered',
                'layout_preference' => 'modern_grid',
                'surface_style' => 'light',
                'font_family' => 'sans',
                'theme_source' => 'category_palette',
            ];
        }

        return [
            'primary_color' => '#4F46E5',
            'secondary_color' => '#1E293B',
            'accent_color' => '#0EA5E9',
            'background_color' => '#F8FAFC',
            'surface_color' => '#FFFFFF',
            'text_color' => '#0F172A',
            'muted_text_color' => '#475569',
            'heading_font' => 'sans',
            'body_font' => 'sans',
            'border_radius' => 'rounded-2xl',
            'button_style' => 'solid',
            'card_style' => 'elevated',
            'layout_preference' => 'modern_grid',
            'surface_style' => 'light',
            'font_family' => 'sans',
            'theme_source' => 'category_palette',
        ];
    }

    private function extractDominantColorFromFile(BusinessFile $file): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $disk = $file->storage_disk ?: 'local';
        if (! Storage::disk($disk)->exists($file->stored_path)) {
            return null;
        }

        $bytes = Storage::disk($disk)->get($file->stored_path);
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return null;
        }

        $thumb = imagecreatetruecolor(16, 16);
        imagecopyresampled($thumb, $img, 0, 0, 0, 0, 16, 16, imagesx($img), imagesy($img));

        $buckets = [];
        for ($x = 0; $x < 16; $x++) {
            for ($y = 0; $y < 16; $y++) {
                $rgb = imagecolorat($thumb, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;

                // Ignore near-white and near-black background pixels
                if (($r > 235 && $g > 235 && $b > 235) || ($r < 20 && $g < 20 && $b < 20)) {
                    continue;
                }

                $key = sprintf('#%02X%02X%02X', (int) ($r / 16) * 16, (int) ($g / 16) * 16, (int) ($b / 16) * 16);
                $buckets[$key] = ($buckets[$key] ?? 0) + 1;
            }
        }

        imagedestroy($thumb);
        imagedestroy($img);

        if ($buckets === []) {
            return null;
        }

        arsort($buckets);

        return (string) array_key_first($buckets);
    }

    private function sanitizeHex(mixed $hex): ?string
    {
        if (! is_string($hex)) {
            return null;
        }
        $trimmed = trim($hex);
        if (preg_match('/^#[0-9A-Fa-f]{6}$/', $trimmed)) {
            return strtoupper($trimmed);
        }

        return null;
    }

    private function hasGoodContrastOnWhite(string $hex): bool
    {
        $r = hexdec(substr($hex, 1, 2)) / 255;
        $g = hexdec(substr($hex, 3, 2)) / 255;
        $b = hexdec(substr($hex, 5, 2)) / 255;
        $luminance = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;

        // Avoid ultra-pale colors on white buttons/headings
        return $luminance <= 0.55;
    }

    private function darkenHex(string $hex, float $factor): string
    {
        $r = max(0, (int) round(hexdec(substr($hex, 1, 2)) * (1 - $factor)));
        $g = max(0, (int) round(hexdec(substr($hex, 3, 2)) * (1 - $factor)));
        $b = max(0, (int) round(hexdec(substr($hex, 5, 2)) * (1 - $factor)));

        return sprintf('#%02X%02X%02X', $r, $g, $b);
    }
}
