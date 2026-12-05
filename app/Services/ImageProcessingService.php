<?php

namespace App\Services;

use App\Models\WebsiteMedia;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageProcessingService
{
    public function defaultAspectRatioForSection(string $sectionType): string
    {
        return match ($sectionType) {
            'hero' => '16:9',
            'about', 'services' => '4:3',
            'menu', 'products', 'team' => '1:1',
            'gallery' => '4:3',
            default => '4:3',
        };
    }

    public function aspectClassFromRatio(?string $ratio, string $sectionType): string
    {
        $effective = $ratio ?: $this->defaultAspectRatioForSection($sectionType);

        return match ($effective) {
            '16:9' => 'aspect-video',
            '1:1' => 'aspect-square',
            '3:2' => 'aspect-[3/2]',
            '4:3' => 'aspect-[4/3]',
            default => 'aspect-[4/3]',
        };
    }

    public function parseRatioValue(?string $ratio): ?float
    {
        return match ($ratio) {
            '16:9' => 16.0 / 9.0,
            '4:3' => 4.0 / 3.0,
            '1:1' => 1.0,
            '3:2' => 3.0 / 2.0,
            default => null,
        };
    }

    /**
     * Normalize & persist non-destructive image edits (crop, zoom, drag offset, focal point, rotate, resize)
     * on the given WebsiteMedia record, rendering a cropped file via PHP GD when backed by a private BusinessFile.
     *
     * @param array<string, mixed> $input
     */
    public function applyEditsToMedia(WebsiteMedia $media, array $input): WebsiteMedia
    {
        $aspectRatio = in_array((string) ($input['aspect_ratio'] ?? ''), ['16:9', '4:3', '1:1', '3:2', 'custom'], true)
            ? (string) $input['aspect_ratio']
            : $this->defaultAspectRatioForSection((string) ($media->section?->section_type ?? 'general'));

        $zoom = max(1.0, min(3.0, round((float) ($input['zoom'] ?? 1.0), 2)));
        $offsetX = max(-1.0, min(1.0, round((float) ($input['offset_x'] ?? 0.0), 4)));
        $offsetY = max(-1.0, min(1.0, round((float) ($input['offset_y'] ?? 0.0), 4)));
        $focalX = max(0, min(100, (int) round((float) ($input['focal_x'] ?? 50))));
        $focalY = max(0, min(100, (int) round((float) ($input['focal_y'] ?? 50))));

        $rotationRaw = ((int) ($input['rotation'] ?? 0)) % 360;
        if ($rotationRaw < 0) {
            $rotationRaw += 360;
        }
        $rotation = in_array($rotationRaw, [0, 90, 180, 270], true) ? $rotationRaw : 0;

        $targetWidth = ! empty($input['target_width'])
            ? max(200, min(2400, (int) $input['target_width']))
            : null;
        $targetHeight = ! empty($input['target_height'])
            ? max(200, min(2400, (int) $input['target_height']))
            : null;

        $settings = [
            'aspect_ratio' => $aspectRatio,
            'zoom' => $zoom,
            'offset_x' => $offsetX,
            'offset_y' => $offsetY,
            'focal_x' => $focalX,
            'focal_y' => $focalY,
            'rotation' => $rotation,
            'target_width' => $targetWidth,
            'target_height' => $targetHeight,
        ];

        $oldEditedPath = $media->edited_file_path;
        $newEditedPath = null;
        $newEditedMime = null;

        if ($media->businessFile && function_exists('imagecreatefromstring')) {
            $rendered = $this->renderAdjustedBusinessFile($media, $settings);
            if ($rendered !== null) {
                $newEditedPath = $rendered['path'];
                $newEditedMime = $rendered['mime'];
            }
        }

        $media->update([
            'edit_settings' => $settings,
            'edited_file_path' => $newEditedPath,
            'edited_mime_type' => $newEditedMime,
        ]);

        if ($oldEditedPath && $oldEditedPath !== $newEditedPath) {
            Storage::disk('local')->delete($oldEditedPath);
        }

        return $media->fresh();
    }

    /**
     * Reset all visual adjustments for this section media assignment without modifying the original uploaded BusinessFile.
     */
    public function resetEditsForMedia(WebsiteMedia $media): WebsiteMedia
    {
        if ($media->edited_file_path) {
            Storage::disk('local')->delete($media->edited_file_path);
        }

        $media->update([
            'edit_settings' => null,
            'edited_file_path' => null,
            'edited_mime_type' => null,
        ]);

        return $media->fresh();
    }

    /**
     * Generate a crisp derived image on private local storage from the untouched original BusinessFile.
     *
     * @param array<string, mixed> $settings
     * @return array{path: string, mime: string}|null
     */
    private function renderAdjustedBusinessFile(WebsiteMedia $media, array $settings): ?array
    {
        $file = $media->businessFile;
        if (! $file) {
            return null;
        }

        $sourceDisk = $file->storage_disk ?: 'local';
        if (! Storage::disk($sourceDisk)->exists($file->stored_path)) {
            return null;
        }

        $rawBytes = Storage::disk($sourceDisk)->get($file->stored_path);
        $src = @imagecreatefromstring($rawBytes);
        if (! $src) {
            return null;
        }

        $rotation = (int) ($settings['rotation'] ?? 0);
        if ($rotation !== 0) {
            // imagerotate takes counter-clockwise degrees
            $rotated = @imagerotate($src, -$rotation, 0);
            if ($rotated) {
                imagedestroy($src);
                $src = $rotated;
            }
        }

        $srcW = max(1, imagesx($src));
        $srcH = max(1, imagesy($src));

        $desiredRatio = $this->parseRatioValue((string) ($settings['aspect_ratio'] ?? '4:3'));
        if ($desiredRatio === null) {
            if (! empty($settings['target_width']) && ! empty($settings['target_height'])) {
                $desiredRatio = ((float) $settings['target_width']) / ((float) $settings['target_height']);
            } else {
                $desiredRatio = $srcW / $srcH;
            }
        }

        // Fit maximal box of desiredRatio inside rotated source dimensions
        if (($srcW / $srcH) > $desiredRatio) {
            $baseCropH = (float) $srcH;
            $baseCropW = $baseCropH * $desiredRatio;
        } else {
            $baseCropW = (float) $srcW;
            $baseCropH = $baseCropW / $desiredRatio;
        }

        $zoom = max(1.0, min(3.0, (float) ($settings['zoom'] ?? 1.0)));
        $cropW = max(20, (int) round($baseCropW / $zoom));
        $cropH = max(20, (int) round($baseCropH / $zoom));
        $cropW = min($srcW, $cropW);
        $cropH = min($srcH, $cropH);

        $maxSlackX = max(0, $srcW - $cropW);
        $maxSlackY = max(0, $srcH - $cropH);

        $offsetX = (float) ($settings['offset_x'] ?? 0.0);
        $offsetY = (float) ($settings['offset_y'] ?? 0.0);
        $focalX = (float) ($settings['focal_x'] ?? 50);
        $focalY = (float) ($settings['focal_y'] ?? 50);

        // Combine focal point anchor (0..100%) and fine drag offset (-1..1) cleanly clamped to source boundaries
        $anchorX = ($focalX / 100.0) - ($offsetX * 0.5);
        $anchorY = ($focalY / 100.0) - ($offsetY * 0.5);
        $anchorX = max(0.0, min(1.0, $anchorX));
        $anchorY = max(0.0, min(1.0, $anchorY));

        $srcX = (int) round($maxSlackX * $anchorX);
        $srcY = (int) round($maxSlackY * $anchorY);
        $srcX = max(0, min($maxSlackX, $srcX));
        $srcY = max(0, min($maxSlackY, $srcY));

        // Determine crisp destination resolution without upscaling excessively or stretching
        $outW = $settings['target_width'] ?? min(1600, $cropW);
        $outH = $settings['target_height'] ?? (int) max(1, round($outW / $desiredRatio));
        if ($settings['target_width'] && ! $settings['target_height']) {
            $outH = (int) max(1, round($outW / $desiredRatio));
        }

        $dst = imagecreatetruecolor($outW, $outH);
        $mime = strtolower((string) $file->mime_type);
        $ext = 'jpg';
        $outMime = 'image/jpeg';

        if ($mime === 'image/png') {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 255, 255, 255, 127);
            imagefilledrectangle($dst, 0, 0, $outW, $outH, $transparent);
            $ext = 'png';
            $outMime = 'image/png';
        } elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $ext = 'webp';
            $outMime = 'image/webp';
        }

        imagecopyresampled($dst, $src, 0, 0, $srcX, $srcY, $outW, $outH, $cropW, $cropH);
        imagedestroy($src);

        ob_start();
        if ($ext === 'png') {
            imagepng($dst, null, 6);
        } elseif ($ext === 'webp') {
            imagewebp($dst, null, 88);
        } else {
            imagejpeg($dst, null, 88);
        }
        $encoded = (string) ob_get_clean();
        imagedestroy($dst);

        if ($encoded === '') {
            return null;
        }

        $editedPath = "private/businesses/{$media->business_id}/edited/media_{$media->id}_" . Str::random(8) . ".{$ext}";
        Storage::disk('local')->put($editedPath, $encoded);

        return [
            'path' => $editedPath,
            'mime' => $outMime,
        ];
    }
}
