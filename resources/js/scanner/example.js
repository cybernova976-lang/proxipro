import { encodeImage } from '../image-export.js';

// A fictional sheet with oblique edges, shadow, fine text and blue ink.
// It goes through exactly the same detection and export path as an import.
export async function example() {
    const canvas = document.createElement('canvas');
    canvas.width = 1500;
    canvas.height = 1800;
    const c = canvas.getContext('2d');
    const wood = c.createLinearGradient(0, 0, 1500, 700);
    wood.addColorStop(0, '#664839');
    wood.addColorStop(1, '#ac8161');
    c.fillStyle = wood;
    c.fillRect(0, 0, 1500, 1800);
    for (let i = 0; i < 690; i++) {
        c.fillStyle = i % 2 ? '#f6c69115' : '#220e0e14';
        c.fillRect(i * 2.2, (i * 181) % 1610, 1 + i % 4, 740);
    }
    c.transform(1, -.14, .11, .96, 142, 257);
    c.shadowColor = '#22101390';
    c.shadowBlur = 33;
    c.shadowOffsetY = 16;
    c.fillStyle = '#fffefa';
    c.fillRect(0, 0, 1050, 1485);
    c.shadowColor = 'transparent';
    const ink = '#1f304e', blue = '#3848ba';
    function line(text, x, y, size, color = ink, bold = false) {
        c.font = (bold ? 'bold ' : '') + size + 'px Arial';
        c.fillStyle = color;
        c.fillText(text, x, y);
    }
    line('ATELIER  /  LUMIÈRE', 82, 118, 36, blue, true);
    line('EXEMPLE', 800, 118, 30, '#586276', true);
    c.fillRect(82, 160, 886, 2);
    line('Bon de livraison', 82, 312, 76, ink, true);
    line('Commande 0248     •     15 avril 2026', 82, 382, 33);
    c.fillStyle = '#e9edfc';
    c.fillRect(82, 468, 886, 92);
    line('Désignation', 110, 526, 32, blue, true);
    line('Quantité', 788, 526, 32, blue, true);
    ['Suspension en laiton', 'Applique murale', 'Ampoule LED'].forEach((item, i) => {
        line(item, 110, 638 + i * 112, 34);
        line(String(2 ** (i + 1)), 835, 638 + i * 112, 34);
        c.fillStyle = '#adb9d4';
        c.fillRect(82, 678 + i * 112, 886, 2);
    });
    line('Observations', 82, 1010, 34, ink, true);
    line('Livraison complète. Colis reçus en bon état.', 82, 1076, 32);
    line('Signature', 728, 1206, 29);
    c.strokeStyle = '#2445b9';
    c.lineWidth = 6;
    c.lineCap = 'round';
    c.stroke(new Path2D('M678 1324Q833 1140 759 1284T823 1283Q858 1250 831 1300T874 1282L860 1305L949 1276M706 1340L918 1315'));
    const shadow = c.createLinearGradient(70, 1340, 770, 970);
    shadow.addColorStop(0, '#26253176');
    shadow.addColorStop(1, '#18183405');
    c.fillStyle = shadow;
    c.fillRect(0, 0, 1050, 1485);
    return new File([await encodeImage(canvas, 'jpg')], 'exemple.jpg', { type: 'image/jpeg' });
}
