<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class SavePhotoProject extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $raw = $this->input('manifest');
        $this->merge(['project' => is_string($raw) && strlen($raw) <= 196608 ? json_decode($raw, true, 10) : null]);
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:100',
            'revision' => 'required|integer|min:0',
            'project' => 'required|array:format,layers',
            'project.format' => 'required|in:1',
            'project.layers' => 'required|array|list|min:1|max:64',
            'project.layers.*' => 'array:id,kind,w,h,matrix,opacity,visible,scale,asset,text,bold,color,align,name,art,group',
            'project.layers.*.group' => 'nullable|integer|between:1,1000000',
            'project.layers.*.id' => 'required|integer|min:0|max:1000000|distinct',
            'project.layers.*.kind' => 'required|in:draw,image,label,annotation',
            'project.layers.*.w' => 'required|numeric|gt:0|max:8192',
            'project.layers.*.h' => 'required|numeric|gt:0|max:8192',
            'project.layers.*.matrix' => 'required|array|list|size:6',
            'project.layers.*.matrix.*' => 'required|numeric|between:-10000000,10000000',
            'project.layers.*.opacity' => 'required|numeric|between:0,1',
            'project.layers.*.scale' => 'required|numeric|between:10,300',
            'project.layers.*.visible' => 'required|boolean',
            'project.layers.*.asset' => 'nullable|string|max:12',
            'project.layers.*.text' => 'nullable|string|max:400',
            'project.layers.*.name' => 'nullable|string|max:100',
            'project.layers.*.color' => ['nullable', 'regex:/^#[0-9a-f]{6}$/iD'],
            'project.layers.*.bold' => 'sometimes|boolean',
            'project.layers.*.align' => 'sometimes|in:left,center',
            'images' => 'required|array|max:17',
            'images.base' => 'required',
            'images.*' => 'required|file|mimetypes:image/png|max:65536|dimensions:max_width=8192,max_height=8192',
            'render' => 'required|file|mimetypes:image/jpeg|max:5120|dimensions:max_width=2400,max_height=2400',
        ];
    }

    public function snapshot(): array
    {
        $data = $this->validated();
        $layers = $data['project']['layers'];
        $assets = [];
        $hasMain = false;
        $regularLayers = 0;
        foreach ($layers as $index => &$layer) {
            $layer['id'] = (int) $layer['id'];
            $layer['visible'] = (bool) $layer['visible'];
            if (isset($layer['group'])) {
                if ($layer['kind'] === 'draw') {
                    $this->invalidProject();
                }
                $layer['group'] = (int) $layer['group'];
            }
            $layer['matrix'] = array_map('floatval', $layer['matrix']);
            foreach (['w', 'h', 'scale', 'opacity'] as $field) {
                $layer[$field] = (float) $layer[$field];
            }
            if ($layer['kind'] === 'annotation') {
                if (isset($layer['asset']) || $layer['id'] === 0) {
                    $this->invalidProject();
                }
                $this->checkAnnotation($layer['art'] ?? null);
                $layer['text'] ??= '';
                continue;
            }
            if (array_key_exists('art', $layer) || ++$regularLayers > 16) {
                $this->invalidProject();
            }
            if ($layer['id'] === 0 && $layer['kind'] === 'draw') {
                $hasMain = true;
            }
            if ($layer['kind'] === 'label') {
                if (! isset($layer['color']) || isset($layer['asset'])) {
                    $this->invalidProject();
                }
                $layer['text'] ??= '';
                $layer['bold'] = (bool) ($layer['bold'] ?? false);
            } elseif (isset($layer['asset']) || $layer['kind'] === 'image') {
                if (($layer['asset'] ?? null) !== 'layer'.$index) {
                    $this->invalidProject();
                }
                $assets[] = $layer['asset'];
            }
        }
        unset($layer);
        $images = $data['images'];
        $required = ['base', ...$assets];
        if (! $hasMain || array_diff($required, array_keys($images)) || array_diff(array_keys($images), $required)) {
            $this->invalidProject();
        }
        $bytes = 0;
        $pixels = 0;
        foreach ($images as $image) {
            [$w, $h] = getimagesize($image->getRealPath());
            $pixels += $w * $h;
            $bytes += $image->getSize();
            if ($w * $h > 16010000 || $pixels > 64000000 || $bytes > 64 * 1024 * 1024) {
                $this->invalidProject('Cette création est trop volumineuse. Réduisez ses dimensions ou le nombre d’images.');
            }
        }
        [$width, $height] = getimagesize($images['base']->getRealPath());
        [$rw, $rh] = getimagesize($data['render']->getRealPath());
        if (abs($width * $rh - $height * $rw) > max($width, $height)) {
            $this->invalidProject();
        }

        return [
            'name' => $data['name'], 'width' => $width, 'height' => $height, 'layer_count' => count($layers),
            'manifest' => ['format' => 1, 'layers' => $layers, 'assets' => $assets],
        ];
    }

    // Objects are structured data, never CSS, SVG markup or arbitrary asset URLs.
    private function checkAnnotation(mixed $art): void
    {
        if (! is_array($art)) {
            $this->invalidProject();
        }
        $variants = [
            'arrow' => ['taper', 'fade', 'solid', 'open', 'double', 'curve', 'dash'],
            'rect' => ['plain', 'round', 'dash'],
            'bubble' => ['round', 'plain', 'outline', 'label'],
            'step' => ['round', 'plain', 'pin'],
            'lens' => ['round', 'plain'],
            'brace' => ['plain', 'right', 'up', 'down'],
        ];
        $tool = $art['tool'] ?? null;
        $fields = ['tool', 'variant', 'color', 'ink', 'glowColor', 'font', 'align', 'points'];
        $ranges = ['size' => [1, 400], 'number' => [1, 999], 'fontSize' => [6, 480],
            'zoom' => [1.25, 8], 'shadow' => [0, 100], 'glow' => [0, 60]];
        $flags = ['fill', 'bold', 'italic', 'underline'];
        // Optional additions keep previously saved annotations readable.
        if ($tool === 'arrow' && array_key_exists('pattern', $art)) {
            $fields[] = 'pattern';
            if (! in_array($art['pattern'], ['solid', 'dash', 'dot'], true)) {
                $this->invalidProject();
            }
        }
        if ($tool === 'bubble' && array_key_exists('fillOpacity', $art)) {
            $ranges['fillOpacity'] = [0, 100];
        }
        if (in_array($tool, ['bubble', 'step'], true) && array_key_exists('halo', $art)) {
            $ranges['halo'] = [0, 20];
        }
        if (array_key_exists('focus', $art)) {
            $ranges['focus'] = [0, 90];
        }
        if (array_key_exists('gradient', $art) || array_key_exists('endColor', $art)) {
            $flags[] = 'gradient';
            $fields[] = 'endColor';
            if (! is_string($art['endColor'] ?? null) || ! preg_match('/^#[a-f0-9]{6}$/iD', $art['endColor'])) {
                $this->invalidProject();
            }
        }
        if (! in_array($tool, [...array_keys($variants), 'highlight', 'line', 'triangle', 'polygon', 'ellipse'], true)
            || ! in_array($art['variant'] ?? null, $variants[$tool] ?? ['plain', 'dash'], true)
            || ! in_array($art['font'] ?? null, ['sans', 'serif', 'round', 'mono', 'script'], true)
            || ! in_array($art['align'] ?? null, ['left', 'center', 'right'], true)
            || array_diff(array_keys($art), [...$fields, ...array_keys($ranges), ...$flags])) {
            $this->invalidProject();
        }
        foreach ($ranges as $key => [$min, $max]) {
            $value = $art[$key] ?? null;
            if ((! is_int($value) && ! is_float($value)) || ! is_finite($value) || $value < $min || $value > $max) {
                $this->invalidProject();
            }
        }
        if (! is_int($art['number'])) {
            $this->invalidProject();
        }
        foreach ($flags as $key) {
            if (! is_bool($art[$key] ?? null)) {
                $this->invalidProject();
            }
        }
        foreach (['color', 'ink', 'glowColor'] as $key) {
            if (! is_string($art[$key] ?? null) || ! preg_match('/^#[a-f0-9]{6}$/iD', $art[$key])) {
                $this->invalidProject();
            }
        }
        $points = $art['points'] ?? null;
        $expected = match ($tool) {
            'line', 'arrow' => 2,
            'bubble', 'lens' => 1,
            'polygon' => null,
            default => 0,
        };
        if (! is_array($points) || ! array_is_list($points)
            || ($expected === null ? count($points) < 3 || count($points) > 48 : count($points) !== $expected)) {
            $this->invalidProject();
        }
        foreach ($points as $point) {
            if (! is_array($point) || count($point) !== 2) {
                $this->invalidProject();
            }
            foreach (['x', 'y'] as $key) {
                $value = $point[$key] ?? null;
                if ((! is_float($value) && ! is_int($value)) || ! is_finite($value) || abs($value) > 10000000) {
                    $this->invalidProject();
                }
            }
        }
    }

    private function invalidProject(string $message = 'Les données des calques sont incomplètes ou invalides.'): never
    {
        throw ValidationException::withMessages(['manifest' => $message]);
    }
}
