// Render each attempt from the source. Never feed an already compressed
// candidate back to the encoder. Large documents need a bounded search.
export async function fitToLimit(bytes, render, nativePdf = false) {
    let best;
    if (nativePdf) {
        best = await render(null); // Optimise PDF structure without re-encoding images.
        if (best.blob.size <= bytes || best.eligibleImages === 0) return best;
    }

    let lower = 40, upper = 95, quality = 80;
    let fits = false;
    for (let pass = 0; pass < 6 && lower <= upper; pass++) {
        const result = await render(quality);
        const size = result.blob.size;
        if (size <= bytes) {
            best = result;
            fits = true;
            lower = quality + 1;
        } else {
            if (!best || size < best.blob.size) best = result;
            upper = quality - 1;
        }
        // Check the appropriate extreme first, then refine within the bracket.
        quality = pass === 0 ? (fits ? upper : lower) : Math.ceil((lower + upper) / 2);
    }
    return best;
}
