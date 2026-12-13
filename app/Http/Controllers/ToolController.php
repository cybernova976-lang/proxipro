<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ToolController extends Controller
{
    public function pdfEditor(): Response
    {
        return $this->pdfTool('tools.pdf-editor');
    }

    public function pdfConverter(): Response
    {
        return $this->pdfTool('tools.pdf-converter');
    }

    private function pdfTool(string $view): Response
    {
        $response = response()->view($view);

        // Page autonome sans mesure d'audience, script tiers ni envoi de formulaire.
        if (!app(\Illuminate\Foundation\Vite::class)->isRunningHot()) {
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'", "script-src 'self' 'wasm-unsafe-eval'",
                "style-src 'self' 'unsafe-inline'", "worker-src 'self' blob:",
                "img-src 'self' blob: data:", "font-src 'self' blob: data:",
                "connect-src 'self'", "object-src 'none'", "form-action 'none'", "base-uri 'none'",
            ]));
        }

        return $response;
    }

    /**
     * Compresseur d'images
     */
    public function imageCompressor()
    {
        return view('tools.image-compressor');
    }

    /**
     * Générateur de QR Code
     */
    public function qrGenerator()
    {
        return view('tools.qr-generator');
    }

    /**
     * Traiter la compression d'image
     */
    public function compressImage(Request $request)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,gif|max:10240',
            'quality' => 'required|integer|min:10|max:100',
        ]);

        // Logique de compression (à implémenter)
        return back()->with('info', 'Fonctionnalité de compression en cours de développement.');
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
