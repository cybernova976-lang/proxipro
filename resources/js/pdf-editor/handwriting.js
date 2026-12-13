// The model reads one line at a time. Blank frames separate repeated
// characters in a CTC sequence, so "ll" and a sustained "l" stay distinct.
export function decodeLine({data, dims}, alphabet) {
    const [, classes, steps] = dims;
    let previous = 0, text = '';
    for (let t = 0; t < steps; t++) {
        let best = 0;
        for (let k = 1; k < classes; k++) {
            if (data[k * steps + t] > data[best * steps + t]) best = k;
        }
        if (best && best !== previous) text += alphabet[best] ?? '';
        previous = best;
    }
    return text.normalize('NFC').trim();
}

function linePixels(canvas, padding, aspect) {
    const height = 96;
    const lineHeight = height - 2 * padding;
    const width = Math.min(3072, Math.max(32, Math.round(lineHeight * aspect * canvas.width / canvas.height)));
    const resized = document.createElement('canvas');
    resized.width = width;
    resized.height = height;
    const ctx = resized.getContext('2d');
    ctx.imageSmoothingQuality = 'high';
    ctx.fillStyle = 'white';
    ctx.fillRect(0, 0, width, height);
    ctx.drawImage(canvas, 0, padding, width, lineHeight);
    const {data} = ctx.getImageData(0, 0, width, height);
    // Kraken uses inverted RGB, channel first, with 16 pixels of white
    // padding on each side after resizing.
    const stride = width + 32;
    const plane = height * stride;
    const input = new Float32Array(3 * plane);
    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
            const source = (y * width + x) * 4;
            const dest = y * stride + x + 16;
            for (let c = 0; c < 3; c++) input[dest + c * plane] = 1 - data[source + c] / 255;
        }
    }
    return {input, shape:[1, 3, height, stride]};
}

export class HandwritingReader {
    #worker;
    #pending;

    // Capitals spaced out on a form and cursive text need different
    // amounts of context. Present alternatives instead of autocorrecting names.
    async read(canvas, clean, active) {
        const proposals = new Set();
        const variants = [[canvas, 12, 1], [clean, 0, .75], [clean, 16, 1]];
        for (const [image, padding, aspect] of variants) {
            if (!active()) break;
            const text = await this.#recognize(linePixels(image, padding, aspect));
            if (proposals.has(text)) break;
            if (text) proposals.add(text);
        }
        return [...proposals];
    }

    #recognize({input, shape}) {
        if (!this.#worker) {
            this.#worker = new Worker(new URL('./handwriting.worker.js', import.meta.url), {type:'module'});
            this.#worker.onerror = () => this.close();
            this.#worker.onmessage = ({data}) => {
                if (data.error) this.close();
                else this.#pending?.resolve(data.text);
                this.#pending = null;
            };
        }
        return new Promise((resolve, reject) => {
            this.#pending = {resolve, reject};
            this.#worker.postMessage({input, shape}, [input.buffer]);
        });
    }

    close() {
        this.#worker?.terminate();
        this.#worker = null;
        this.#pending?.reject(new Error('Lecture manuscrite interrompue'));
        this.#pending = null;
    }
}
