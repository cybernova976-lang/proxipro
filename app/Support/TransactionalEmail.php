<?php

namespace App\Support;

use DOMDocument;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Email;

final class TransactionalEmail
{
    public static function prepare(MessageSending $event): void
    {
        $email = $event->message;
        if (! $email instanceof Email || ! is_string($html = $email->getHtmlBody()) || trim($html) === ''
            || $email->getTextBody() !== null || ! class_exists(DOMDocument::class)) {
            return;
        }

        // Keep links usable in text readers. Never fetch images, stylesheets or external entities.
        $dom = new DOMDocument;
        if (! $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return;
        }
        foreach (['head', 'script', 'style', 'noscript'] as $name) {
            foreach (iterator_to_array($dom->getElementsByTagName($name)) as $element) {
                $element->parentNode->removeChild($element);
            }
        }
        foreach ($dom->getElementsByTagName('a') as $link) {
            $href = trim($link->getAttribute('href'));
            if (preg_match('~^https?://~i', $href) && $href !== trim($link->textContent)) {
                $link->appendChild($dom->createTextNode("\n".$href."\n"));
            }
        }
        foreach (['br', 'li', 'p', 'div', 'td', 'tr', 'h1', 'h2', 'h3', 'h4', 'hr'] as $name) {
            foreach ($dom->getElementsByTagName($name) as $block) {
                $block->parentNode->insertBefore($dom->createTextNode("\n"), $block->nextSibling);
            }
        }
        $plain = trim(preg_replace(["/[ \t]+/u", "/ *\R */u", "/\n{3,}/"], [' ', "\n", "\n\n"], $dom->textContent));
        if ($plain === '') {
            return;
        }
        $email->text($plain);

        // Sensitive single-recipient messages use the original URL without HTML click or open tracking.
        $recipients = $email->getTo();
        $subject = (string) $email->getSubject();
        if (count($recipients) === 1 && ! $email->getCc() && ! $email->getBcc() && ! $email->getAttachments()
            && preg_match('/@(outlook|hotmail|live|msn)\.(com|fr|be|de|es|it|co\.uk)$/iD', $recipients[0]->getAddress())
            && ($subject === 'Votre code de vérification Prokejem' || str_starts_with($subject, 'Activez votre espace professionnel privé'))) {
            $email->html(null);
        }
    }
}
