import { unzipSync } from 'fflate';

const summary = 'price_breakdown.csv';
const limit = 2 * 1024 * 1024;

// Only the aggregate CSV may be decompressed. The invoice and identity logs stay on the device.
export function readSummary(bytes) {
    if (bytes.length > 4 * limit) throw new Error('archive too large');
    let expected = 0;
    let entries = 0;
    const files = unzipSync(bytes, {
        filter(entry) {
            if (++entries > 100) throw new Error('too many files');
            if (entry.name !== summary) return false;
            if (expected || entry.originalSize < 1 || entry.originalSize > limit || entry.size > 4 * limit) {
                throw new Error('invalid summary');
            }
            expected = entry.originalSize;
            return true;
        },
    });
    if (!expected || files[summary]?.length !== expected) throw new Error('missing summary');
    return files[summary];
}

export function prepareStatement(form) {
    const field = form.querySelector('input[type="file"]');
    const status = form.querySelector('[role="status"]');
    const submit = form.querySelector('button');
    if (!window.FormDataEvent || !window.File?.prototype.arrayBuffer) return;

    form.querySelector('[data-statement-format]').textContent = 'CSV ou ZIP · 8 Mo maximum pour le ZIP';
    field.accept = '.csv,.zip';
    field.removeAttribute('name');
    let selected = null;
    let version = 0;

    // Unnamed file input: even a premature submit cannot upload the whole ZIP.
    form.addEventListener('formdata', event => {
        if (selected) event.formData.set('statement', selected, summary);
    });
    field.addEventListener('change', async () => {
        const current = ++version;
        const file = field.files[0];
        selected = null;
        submit.disabled = true;
        field.setCustomValidity('');
        status.textContent = '';
        if (!file) return;
        try {
            field.setCustomValidity('Lecture du relevé en cours.');
            if (file.size > 4 * limit) throw new Error('too large');
            const bytes = new Uint8Array(await file.arrayBuffer());
            if (current !== version) return;
            const archive = bytes[0] === 0x50 && bytes[1] === 0x4b;
            const data = archive ? readSummary(bytes) : bytes;
            const header = new TextDecoder().decode(data.subarray(0, 112)).split(/\r?\n/)[0];
            if (data.length > limit || header !== 'company_id,company_number,formal_name,invoice_count,kyb_count') {
                throw new Error('invalid format');
            }
            selected = new File([data], summary, { type: 'text/csv' });
            status.textContent = archive
                ? 'Récapitulatif extrait sur cet appareil. Seul price_breakdown.csv sera transmis à Prokejem.'
                : 'Récapitulatif reconnu. Confirmez le mois avant de l’importer.';
            field.setCustomValidity('');
            submit.disabled = false;
        } catch {
            if (current !== version) return;
            const message = 'Sélectionnez le ZIP du contrat (8 Mo maximum) ou son fichier price_breakdown.csv (2 Mo maximum).';
            status.textContent = message;
            field.setCustomValidity(message);
        }
    });
}

if (typeof document !== 'undefined') {
    document.querySelectorAll('[data-partner-statement]').forEach(prepareStatement);
}
