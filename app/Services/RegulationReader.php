<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use UnexpectedValueException;

/** Restrict requests to configured public documents. Never follow links found in a document. */
final class RegulationReader
{
    public function read(string $topic): array
    {
        $spec = config('regulations')[$topic];
        $response = Http::withoutRedirecting()->connectTimeout(4)->timeout(10)
            ->withUserAgent('Prokejem/1.0 (+https://www.prokejem.fr)')
            ->accept('text/html')->get($spec['url']);
        if (! $response->ok()) {
            throw new UnexpectedValueException('Source indisponible (HTTP '.$response->status().').');
        }
        $html = $response->body();
        if (strlen($html) > 3_000_000 || ! mb_check_encoding($html, 'UTF-8') || trim($html) === '') {
            throw new UnexpectedValueException('Format de la page inattendu.');
        }
        $dom = new DOMDocument;
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        $root = $xpath->query($topic === 'privacy' ? '//main' : '//article')->item(0);
        if (! $root || ! Str::contains($xpath->evaluate('string(//title)'), $spec['title'], true)) {
            throw new UnexpectedValueException('Page officielle non reconnue. Vérifiez la source.');
        }
        if ($topic === 'interest') {
            return $this->rates($xpath);
        }

        // Ignore menus, HTML attributes, tracking IDs and layout changes.
        $blocks = [];
        foreach ($xpath->query('.//p | .//h2 | .//h3 | .//li[not(.//p)] | .//td[not(.//p)] | .//th[not(.//p)]', $root) as $node) {
            $text = Str::squish($node->textContent);
            if ($text !== '') {
                $blocks[hash('sha256', $text)] = $text;
            }
        }
        foreach ($xpath->query('.//a[@href]', $root) as $link) {
            $path = parse_url($link->getAttribute('href'), PHP_URL_PATH);
            if (is_string($path) && preg_match('/\.(pdf|xlsx?|zip|docx?)$/i', $path)) {
                $blocks[hash('sha256', $path)] = 'Document '.basename($path);
            }
        }
        if (count($blocks) < 4 || mb_strlen(implode('', $blocks)) < 300) {
            throw new UnexpectedValueException('Contenu incomplet. Vérifiez la source.');
        }

        return $blocks;
    }

    /** Only the simple rate, in the professional column, as hundredths of one percentage point. */
    private function rates(DOMXPath $xpath): array
    {
        $rates = [];
        foreach ($xpath->query('//article//table') as $table) {
            $caption = str_replace('’', "'", Str::squish($xpath->evaluate('string(./caption)', $table)));
            $header = Str::squish($xpath->evaluate('string(./thead/tr/th[last()])', $table));
            if (! Str::endsWith($caption, "Taux d'intérêt légal simple")
                || ! Str::contains($header, 'Autres cas') || ! Str::contains($header, 'professionnel')) {
                continue;
            }
            foreach ($xpath->query('./tbody/tr', $table) as $row) {
                $cells = $xpath->query('./td', $row);
                if ($cells->length !== 4) {
                    continue;
                }
                $year = trim($cells->item(0)->textContent);
                $term = Str::squish($cells->item(1)->textContent);
                $percent = Str::squish($cells->item(3)->textContent);
                if (! preg_match('/^20\d\d$/D', $year) || ! in_array($term, ['1er semestre', '2e semestre'], true)
                    || ! preg_match('/^(\d{1,2}),(\d\d) ?%$/D', $percent, $parts)) {
                    continue;
                }
                $period = $year.'-S'.$term[0];
                $rate = (int) $parts[1] * 100 + (int) $parts[2];
                if ($rate < 1 || $rate > 3333 || (isset($rates[$period]) && $rates[$period] !== $rate)) {
                    throw new UnexpectedValueException('Taux incohérent. Vérifiez le tableau officiel.');
                }
                $rates[$period] = $rate;
            }
        }
        if (! $rates) {
            throw new UnexpectedValueException('Tableau des taux professionnels non reconnu.');
        }

        return $rates;
    }
}
