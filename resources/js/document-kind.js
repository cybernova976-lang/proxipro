// An optional hint for the user, never proof of identity. Work on existing
// text near the heading. A lone keyword in a list of attachments is weak.
const headings = [
    ['Carte d’identité', /\bcarte (?:nationale )?d identite\b|\bidentity card\b/, /\bnationalite\b|\bnom\b|\bsurname\b|\bnaissance\b/],
    ['Passeport', /\bpasseport\b|\bpassport\b/, /\bsurname\b|\bnationalite\b|\bnationality\b|\bprenom|\bautorites\b.{0,32}\bdelivrer\b.{0,20}\bpasseport\b.*\belectronique\b/],
    ['Permis de conduire', /\bpermis de conduire\b|\bdriving licen[cs]e\b/, /\brepublique\b|\bnom\b|\bpermis de conduire driving\b/],
    ['Titre de séjour', /\btitre de sejour\b|\bcarte de sejour\b/, /\bnationalite\b|\bnom\b|\bnaissance\b/],
    ['Acte de naissance', /\bacte de naissance\b/, /\betat civil\b|\bne e\b|\bfils\b|\bfille\b|\bprenom/],
    ['Contrat de travail', /\bcontrat de travail\b/, /\bduree\b|\bsalarie\b|\bemployeur\b/],
    ['Contrat d’engagement', /\bcontrat d engagement\b/, /\bprincipes de la republique\b|\bje m engage\b/],
    ['Attestation de droits', /\battestation de droits\b/, /\bassurance maladie\b|\bsecurite sociale\b/],
    ['Quittance de loyer', /\bquittance de loyer\b/, /\blocataire\b|\bbailleur\b|\bloyer principal\b/],
    ['Relevé d’identité bancaire', /\breleve d identite bancaire\b/, /\biban\b|\bbic\b/],
    ['Bulletin de paie', /\bbulletin (?:de )?(?:salaire|paie|paye)\b/, /\bcotisations?\b|\bnet\b|\bbrut\b/],
    // OCR sometimes reads a large, separate year marker between the two heading lines.
    ['Déclaration de revenus', /\bdeclaration (?:pre ?remplie (?:[a-z0-9]{1,3} )?|des |de )?revenus\b/, /\b20\d\d\b|\bfiscal\b|\bdeclarant/],
    ['Avis d’impôt', /\bavis d (?:impot|imposition)\b/, /\brevenus?\b|\bfiscal\b/],
    ['Devis', /\bdevis\b/, /\btotal\b|\bttc\b|\bvalidite\b/],
    ['Facture', /\bfacture\b|\binvoice\b/, /\btotal\b|\bttc\b|\bfacturation\b|\bmontant\b/],
    ['Bon de commande', /\bbon de commande\b/, /\barticle\b|\bquantite\b|\btotal\b/],
    ['Bon de livraison', /\bbon de livraison\b/, /\barticle\b|\bquantite\b|\bdestinataire\b/],
    ['Fiche de procédure', /\bprocedure\b.{0,36}\b(?:service|intervention|urgence|securite)\b/, /\b(?:vigilance|prevention|consignes?|protection|securite)\b/],
    ['Formulaire Cerfa', /\bcerfa\b/, /\b\d{5}\b/],
];

export function documentKind(text) {
    // Keep headings near the top. Totals and other corroborating fields can
    // be on the last line of a long invoice or estimate.
    const body = text.length>4000 ? text.slice(0,3200)+' '+text.slice(-800) : text;
    const start = body.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase()
        .replace(/[^a-z0-9]+/g,' ').trim();
    const header = start.slice(0,470);
    const matches = headings.filter(([,title,clue])=>title.test(header) && clue.test(start));
    const specific = matches.filter(([label])=>label!=='Formulaire Cerfa');
    if (specific.length>1) return null;
    return matches[0]?.[0] || null;
}
