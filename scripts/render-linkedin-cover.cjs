// Run from the repository root with Node and @napi-rs/canvas (installed with pdfjs-dist).
// Company Page format. Keep the lower left clear for LinkedIn's profile badge.
const fs = require('node:fs');
const { createCanvas, loadImage } = require('@napi-rs/canvas');

const width = 1512, height = 256;
const documents = fs.readFileSync('resources/views/tools/share-documents.blade.php', 'utf8');
const artwork = `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}" viewBox="0 0 1512 256">
  <defs>
    <linearGradient id="ocean" x2="1" y2=".3">
      <stop stop-color="#104ab9"/><stop offset=".26" stop-color="#06247f"/>
      <stop offset=".57" stop-color="#071a67"/><stop offset="1" stop-color="#1944cb"/>
    </linearGradient>
    <linearGradient id="light" x2="1" y2="1">
      <stop stop-color="#526ff3"/><stop offset="1" stop-color="#2632b9"/>
    </linearGradient>
    <pattern id="dots" width="17" height="17" patternUnits="userSpaceOnUse">
      <circle cx="2" cy="2" r="1.5" fill="#ffffff" opacity=".37"/>
    </pattern>
  </defs>
  <rect width="1512" height="256" fill="url(#ocean)"/>
  <g transform="rotate(-20 145 120)" fill="none" stroke="#90caff" stroke-opacity=".14" stroke-width="4">
    <path d="M-70 46h196l56 57h141M-40 149h163l72 75h140M45 -60v342M134 -10v66M255 -40v143M-40 205h107q23 0 46 -20l84 -82V-40M254 104v60l-88 88v78"/>
    <path d="M-52 -5h185q42 0 42 39t42 38h140M-53 93h155v282" stroke-width="11"/>
  </g>
  <path d="M-22 146C46 60 112 214 223 124Q253 99 263 68" stroke="#cddfff" stroke-dasharray="4 10" stroke-linecap="round" stroke-width="3" fill="none"/>
  <path d="M250 115c-9-10-33-36-33-56a33 33 0 1 1 66 0c0 20-24 46-33 56" fill="#ffdd36"/>
  <circle cx="250" cy="59" r="13" fill="#1139a2"/>
  <path d="M1036 273 1201-24h400v293Z" fill="url(#light)"/>
  <path d="m1054 275 167-301" fill="none" stroke="#ffdf29" stroke-width="5"/>
  <path d="m1321 275 167-301h48v300Z" fill="url(#dots)"/>
  <g transform="translate(1139 1) scale(.53125)" fill="none">${documents.slice(documents.indexOf('>') + 1, documents.lastIndexOf('</svg>'))}</g>
</svg>`;

async function render() {
    const canvas = createCanvas(width, height);
    const ctx = canvas.getContext('2d');
    ctx.drawImage(await loadImage(Buffer.from(artwork)), 0, 0);
    function line(text, size, weight, y, color) {
        ctx.fillStyle = color;
        ctx.font = `${weight} ${size}px "Segoe UI", "DejaVu Sans", sans-serif`;
        ctx.fillText(text, 343, y, 717);
    }
    line('Présentez vos services.', 62, 800, 95, '#ffffff');
    line('Préparez vos devis et factures.', 41, 600, 155, '#e3edff');
    line('prokejem.fr', 30, 700, 211, '#ffdf29');
    fs.writeFileSync('public/images/brand/prokejem-linkedin.png', canvas.toBuffer('image/png'));
}

render().catch(error => { console.error(error); process.exitCode = 1; });
