import { drawLandscape } from './landscape';
import { wrapLines } from './poster';

const inks = [
    ['#170c28', '#ff6050', '#ffcc69', '#fff2ca'],
    ['#091c30', '#17cda6', '#e8fa7f', '#ebfff4'],
    ['#1c0f29', '#a67bff', '#ff83bc', '#fff0fc'],
    ['#0e1539', '#297cff', '#70f8ff', '#e6f4ff'],
];

function drawGraphic(ctx, w, h, seed, variation) {
    let hash = 0;
    for (const ch of seed) hash = (Math.imul(hash, 31) + ch.codePointAt(0)) >>> 0;
    const [paper, first, second, accent] = inks[(hash + variation) % inks.length];
    ctx.fillStyle = paper;
    ctx.fillRect(0, 0, w, h);
    const unit = Math.min(w, h);
    const gradient = ctx.createLinearGradient(0, h * 0.6, w, 0);
    gradient.addColorStop(0, first);
    gradient.addColorStop(0.5, second);
    gradient.addColorStop(1, first);
    ctx.strokeStyle = gradient;
    ctx.lineWidth = unit * 0.003;
    const phase = (hash % 63) / 10 + variation;
    for (let i = 0; i < 85; i++) {
        const t = i / 84;
        ctx.beginPath();
        ctx.ellipse(w * (0.08 + 0.9 * t), h * 0.32 + Math.sin(phase + t * 5) * h * 0.085,
            unit * 0.26, unit * 0.115, phase + t * 4.5, 0, 2 * Math.PI);
        ctx.stroke();
    }
    return accent;
}

function photoCover(ctx, image, w, h, center) {
    const scale = Math.max(w / image.width, h / image.height);
    const width = scale * image.width;
    const height = scale * image.height;
    ctx.drawImage(image, (w - width) * center[0], (h - height) * center[1], width, height);
}

function textBlock(ctx, text, typeface, start, maxWidth, maxHeight) {
    if (!text.trim()) return { lines: [], height: 0 };
    for (let size = Math.floor(start); size > 0; size -= 1) {
        const font = typeface.replace('*', size);
        ctx.font = font;
        const lines = wrapLines(text, part => ctx.measureText(part).width <= maxWidth);
        const lineHeight = size * 1.14;
        if (lines.length * lineHeight <= maxHeight) {
            return { font, lines, lineHeight, height: lines.length * lineHeight };
        }
    }
    return { lines: [], height: 0 };
}

export function drawPoster(canvas, design, photo, scale = 1) {
    const [w, h] = design.size.split('x').map(Number);
    canvas.width = w * scale;
    canvas.height = h * scale;
    const ctx = canvas.getContext('2d');
    ctx.scale(scale, scale);
    const unit = Math.min(w, h);
    const pad = unit * 0.065;
    const width = w - pad * 2;
    let accent = '#ffdfa3';
    if (design.art === 'graphic') {
        accent = drawGraphic(ctx, w, h, design.title, design.variation);
    } else if (design.art === 'landscape') {
        drawLandscape(ctx, w, h, design.title + ' ' + design.variation);
    } else {
        photoCover(ctx, photo, w, h, design.art === 'phewa' ? [0.76, 0.06] : [0.5, 0.5]);
    }

    const label = textBlock(ctx, design.label.toUpperCase(), '600 *px "Instrument Sans", sans-serif', unit * 0.024, width - pad, h * 0.047);
    const titleFont = design.art === 'graphic' ? '700 *px "Instrument Sans", sans-serif' : 'normal *px Georgia, serif';
    const title = textBlock(ctx, design.title, titleFont, unit * 0.106, width, h * 0.235);
    const caption = textBlock(ctx, design.caption, '500 *px "Instrument Sans", sans-serif', unit * 0.032, width, h * 0.077);
    const gap = unit * 0.019;
    let y = h - pad - title.height - (label.height ? label.height + gap : 0) - (caption.height ? caption.height + gap : 0);
    if (y === h - pad) return;
    const shade = ctx.createLinearGradient(0, y - unit * 0.17, 0, h);
    shade.addColorStop(0, 'rgba(3, 8, 16, 0)');
    shade.addColorStop(0.46, 'rgba(3, 8, 16, .66)');
    shade.addColorStop(1, 'rgba(3, 8, 16, .92)');
    ctx.fillStyle = shade;
    ctx.fillRect(0, 0, w, h);
    ctx.textBaseline = 'alphabetic';
    for (const block of [label, title, caption]) {
        if (!block.height) continue;
        ctx.font = block.font;
        ctx.fillStyle = block === label ? accent : '#fffdf4';
        if (block === label) ctx.fillRect(pad, y + block.lineHeight * 0.47, pad * 0.72, unit * 0.003);
        for (const line of block.lines) {
            ctx.fillText(line, block === label ? pad * 2 : pad, y + block.lineHeight * 0.78);
            y += block.lineHeight;
        }
        y += gap;
    }
}
