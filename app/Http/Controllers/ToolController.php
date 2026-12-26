<?php

namespace App\Http\Controllers;

use App\Support\SeoStructuredData;
use App\Support\ToolCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ToolController extends Controller
{
    public function show(string $tool): Response
    {
        $view = match ($tool) {
            'index', 'convert' => 'tools.index',
            'pdf-form', 'mayotte-invoicing', 'vat-calculator' => 'tools.'.$tool,
            'e-invoicing' => 'tools.e-invoicing',
            'pdf-editor', 'photo-editor' => 'tools.pdf-editor',
            'pdf-converter' => 'tools.pdf-converter',
            'word-image' => 'tools.word-image',
            default => 'tools.file-processor',
        };
        $meta = ToolCatalog::PAGES[$tool];
        $downloadGate = \App\Services\ToolDownloadAccess::applies($tool);
        if ($downloadGate) {
            \App\Models\ToolDocument::browser(request());
        }
        $items = ToolCatalog::items($tool === 'convert' ? 'convert' : null);
        $response = response()->view($view, [
            'downloadGate' => $downloadGate,
            'toolPremium' => $downloadGate && request()->user()?->hasActiveProSubscription(),
            'tool' => $tool, 'meta' => $meta, 'items' => $items,
            'pkStructuredData' => SeoStructuredData::forTool($tool, $meta, $items),
        ]);

        // Traitement local. Les sauvegardes photo explicites passent par les routes Pro du même domaine.
        if (!app(\Illuminate\Foundation\Vite::class)->isRunningHot()) {
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'", "script-src 'self' 'wasm-unsafe-eval'",
                "style-src 'self' 'unsafe-inline'", "worker-src 'self' blob:",
                "img-src 'self' blob: data:", "font-src 'self' blob: data:",
                "connect-src 'self'", "object-src 'none'", "form-action 'none'", "base-uri 'none'",
            ]));
        }

        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }

    /**
     * Générateur de QR Code
     */
    public function qrGenerator()
    {
        return view('tools.qr-generator');
    }

    /**
     * Générer un QR Code
     */
    public function generateQr(Request $request)
    {
        $request->validate([
            'content' => 'required|string|max:2000',
            'size' => 'nullable|integer|min:100|max:1000',
        ]);

        // Logique de génération QR (à implémenter avec une librairie comme SimpleSoftwareIO/simple-qrcode)
        return back()->with('info', 'Fonctionnalité de génération QR en cours de développement.');
    }
}
