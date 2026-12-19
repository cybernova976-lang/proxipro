<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class SavePhotoProject extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $raw = $this->input('manifest');
        $this->merge(['project' => is_string($raw) && strlen($raw) <= 65536 ? json_decode($raw, true, 10) : null]);
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:100',
            'revision' => 'required|integer|min:0',
            'project' => 'required|array:format,layers',
            'project.format' => 'required|in:1',
            'project.layers' => 'required|array|list|min:1|max:16',
            'project.layers.*' => 'array:id,kind,w,h,matrix,opacity,visible,scale,asset,text,bold,color,align,name',
            'project.layers.*.id' => 'required|integer|min:0|max:1000000|distinct',
            'project.layers.*.kind' => 'required|in:draw,image,label',
            'project.layers.*.w' => 'required|numeric|gt:0|max:5400',
            'project.layers.*.h' => 'required|numeric|gt:0|max:5400',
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
            'images.*' => 'required|file|mimetypes:image/png|max:43008|dimensions:max_width=5400,max_height=5400',
            'render' => 'required|file|mimetypes:image/jpeg|max:5120|dimensions:max_width=2400,max_height=2400',
        ];
    }

    public function snapshot(): array
    {
        $data = $this->validated();
        $layers = $data['project']['layers'];
        $assets = [];
        $hasMain = false;
        foreach ($layers as $index => &$layer) {
            $layer['id'] = (int) $layer['id'];
            $layer['visible'] = (bool) $layer['visible'];
            $layer['matrix'] = array_map('floatval', $layer['matrix']);
            foreach (['w', 'h', 'scale', 'opacity'] as $field) {
                $layer[$field] = (float) $layer[$field];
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
            if ($w * $h > 10010000 || $pixels > 64000000 || $bytes > 64 * 1024 * 1024) {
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

    private function invalidProject(string $message = 'Les données des calques sont incomplètes ou invalides.'): never
    {
        throw ValidationException::withMessages(['manifest' => $message]);
    }
}
