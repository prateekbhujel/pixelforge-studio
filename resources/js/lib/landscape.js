const palettes = {
    dawn: ['#437994', '#ffb486', '#ffebbd', '#fff6d4', '#cd7b64', '#50738b', '#29536b', '#11384a', '#061c2b'],
    sunset: ['#3a3c72', '#f48371', '#ffcb95', '#ffe1a5', '#bd5362', '#755679', '#493e66', '#2a284b', '#120f2a'],
    alpine: ['#2269a0', '#a2d9e1', '#fff1ca', '#fffbe7', '#6897ae', '#49899a', '#206073', '#123949', '#081f2b'],
    autumn: ['#507c80', '#efb16e', '#ffe7b5', '#fff3ce', '#c85c37', '#a5654c', '#605052', '#273443', '#111d2a'],
    night: ['#111833', '#3e6087', '#8fc3c7', '#fff3ce', '#708eaf', '#3a5279', '#283558', '#131e38', '#070c1c'],
};

function timeOfDay(prompt) {
    if (/night|moon|\bstars?\b|nocturne/i.test(prompt)) return 'night';
    if (/sunset|dusk|twilight|evening|purple/i.test(prompt)) return 'sunset';
    if (/sunrise|dawn|morning|pink/i.test(prompt)) return 'dawn';
    if (/autumn|fall|october|amber/i.test(prompt)) return 'autumn';
    if (/day|sunny|snow|winter|summer|spring|blue|noon/i.test(prompt)) return 'alpine';
    return 'dawn';
}

function randomSource(text) {
    let state = 2166136261;
    for (const char of text) {
        state = Math.imul(state ^ char.codePointAt(0), 16777619);
    }
    return () => {
        state = (Math.imul(1664525, state) + 1013904223) >>> 0;
        return state / 4294967296;
    };
}

// Midpoint displacement keeps ridge silhouettes crisp at print resolution.
function ridge(points, amount, random) {
    const result = [points[0]];
    function segment([x, y], [u, v], roughness) {
        if (roughness < 0.8 || Math.hypot(u - x, v - y) < 5) {
            result.push([u, v]);
            return;
        }
        const middle = [(x + u) / 2, (y + v) / 2 + (random() - 0.5) * roughness];
        segment([x, y], middle, roughness * 0.57);
        segment(middle, [u, v], roughness * 0.57);
    }
    for (let i = 1; i < points.length; i++) segment(points[i - 1], points[i], amount);
    return result;
}

function paperTexture(ctx, width, random) {
    const tile = typeof OffscreenCanvas === 'function'
        ? new OffscreenCanvas(160, 160)
        : ctx.canvas.ownerDocument?.createElement('canvas');
    if (!tile) return;
    tile.width = tile.height = 160;
    const paper = tile.getContext('2d');
    const pixels = paper.createImageData(160, 160);
    for (let i = 0; i < pixels.data.length; i += 4) {
        const shade = random() < 0.5 ? 255 : 0;
        pixels.data.set([shade, shade, shade, random() * 16], i);
    }
    paper.putImageData(pixels, 0, 0);
    ctx.fillStyle = ctx.createPattern(tile, 'repeat');
    ctx.fillRect(0, 0, width, 1000);
}

export function drawLandscape(ctx, width, height, seedText) {
    const random = randomSource(seedText);
    const time = timeOfDay(seedText);
    const [sky, haze, glow, snow, accent, far, rock, pine, ink] = palettes[time];
    const w = 1000 * width / height;
    const lake = 468;
    const sunX = (0.67 + random() * 0.1) * w;
    const sunY = 145 + random() * 65;
    const radius = Math.min(w, 1000) * (0.069 + random() * 0.021);
    ctx.save();
    ctx.scale(height / 1000, height / 1000);

    function gradient(top, bottom, ...colors) {
        const fill = ctx.createLinearGradient(0, top, 0, bottom);
        colors.forEach((color, i) => fill.addColorStop(i / (colors.length - 1), color));
        return fill;
    }

    function polygon(points, fill) {
        ctx.fillStyle = fill;
        ctx.beginPath();
        ctx.moveTo(...points[0]);
        for (let i = 1; i < points.length; i++) ctx.lineTo(...points[i]);
        ctx.closePath();
        ctx.fill();
    }

    function disk(x, y, r, fill) {
        ctx.beginPath();
        ctx.arc(x, y, r, 0, Math.PI * 2);
        ctx.fillStyle = fill;
        ctx.fill();
    }

    ctx.fillStyle = gradient(0, lake, sky, haze, glow);
    ctx.fillRect(0, 0, w, 1000);
    if (time === 'night') {
        for (let i = 0; i < 115; i++) disk(w * random(), 285 * random(), random() * 1.4, snow + 'bd');
    }
    const halo = ctx.createRadialGradient(sunX, sunY, radius, sunX, sunY, radius * 3);
    halo.addColorStop(0, glow + '89');
    halo.addColorStop(1, glow + '00');
    disk(sunX, sunY, radius * 3, halo);
    disk(sunX, sunY, radius, snow);
    for (let i = 0; i < 20; i++) {
        const x = random() * w;
        const y = 115 + random() * 180;
        const length = 55 + random() * 175;
        polygon([[x - length, y], [x, y - random() * 7], [x + length * 0.45, y], [x - 45, y + 2]], glow + '48');
    }

    // Receding ranges behind the two faces of the main summit.
    for (let i = 0; i < 2; i++) {
        const line = Array.from({ length: 13 }, (_, j) => [w * j / 12, 238 + 50 * i + random() * 95]);
        polygon([...ridge(line, 42, random), [w, lake], [0, lake]], gradient(245, lake, (i ? rock : far) + 'ae', glow));
    }

    const summit = (0.29 + random() * 0.13) * w;
    const top = 104 + random() * 56;
    const span = Math.min(900, w * 0.96);
    const point = ([x, y]) => [summit + x * span / 1000, top + y * (lake - top) / 330];
    const crest = (points) => ridge(points.map(point), 13, random);
    const west = crest([[-540, 312], [-345, 196], [-292, 183], [-212, 103], [-180, 118], [-129, 77], [-95, 76], [-36, 23], [-20, 27], [0, 0]]);
    const east = crest([[0, 0], [39, 43], [69, 22], [128, 85], [177, 106], [198, 100], [275, 173], [328, 180], [530, 312]]);
    const spine = crest([[0, 0], [-24, 72], [-59, 122], [-47, 132], [-150, 238], [-122, 247], [-220, 330]]);
    polygon([...west, ...east, point([530, 330]), point([-540, 330])], gradient(top, lake, pine, far));
    polygon([...east, point([530, 330]), ...spine.slice().reverse()], gradient(top, lake, accent, far));
    polygon([...west, ...crest([[-23, 45], [-33, 43], [-148, 159], [-118, 105], [-195, 145], [-206, 120], [-301, 222], [-287, 194]])], far);
    polygon([...east, ...crest([[295, 180], [216, 138], [253, 196], [154, 116], [161, 144], [81, 57], [80, 105], [22, 33], [8, 75], [-45, 148], [-18, 65]])], snow);
    polygon(crest([[8, 75], [55, 151], [59, 141], [131, 245], [37, 175], [-18, 172], [-114, 243], [-42, 146]]), far + '83');
    polygon(crest([[8, 75], [55, 151], [59, 141], [131, 245], [40, 179], [-6, 103]]), snow + '8c');
    // Sharp spurs alternate between warm light and cool shaded gullies.
    for (const [x, y, direction] of [[-206, 128, -1], [-85, 87, -1], [-18, 63, -1], [24, 35, 1], [86, 64, 1], [170, 130, 1]]) {
        const length = 85 + random() * 65;
        const spur = (u, v) => point([x + length * direction * u, y + length * v]);
        const edge = ridge([spur(0, 0), spur(0.36, 0.65), spur(0.34, 0.59), spur(0.96, 1.37)], 16, random);
        polygon([...edge, spur(-0.15, 0.54)], pine + '47');
        polygon([...edge, spur(0.71, 0.75), spur(0.72, 0.93)], (direction > 0 ? snow : far) + '76');
        for (let i = 0; i < 9; i++) {
            const [u, v] = edge[Math.floor(random() * edge.length)];
            const size = 5 + random() * 40;
            polygon([[u, v], [u + direction * size, v + size * 1.25], [u, v + 6]], snow + '58');
        }
    }
    ctx.fillStyle = gradient(215, lake, glow + '00', glow + 'ce');
    ctx.fillRect(0, 215, w, lake - 215);

    for (let i = 0; i < 3; i++) {
        const x = w * (0.14 + i * 0.036);
        const y = 102 + random() * 28;
        const r = 8 + random() * 6;
        polygon([[x - r, y - 3], [x - 4, y - 2], [x, y + 1], [x + 4, y - 3], [x + r, y - 5], [x, y + 4]], time === 'night' ? snow : ink);
    }

    // Interlocking headlands descend toward the sunlit channel.
    for (let i = 0; i < 4; i++) {
        const side = i % 2 ? 1 : 0;
        const edge = side * w;
        const reach = (side ? -1 : 1) * w * (0.81 - i * 0.14);
        const base = lake - Math.max(0, 2 - i) * 20;
        const line = ridge([[edge, 276 + i * 28], [edge + reach * 0.33, base - 68], [edge + reach * 0.6, base - 47], [edge + reach, base]], 22, random);
        const shade = [far, rock, pine, ink][i];
        polygon([...line, [edge, base]], gradient(base - 112, base, shade, i < 2 ? glow : shade));
        if (i >= 2) {
            for (const [x, y] of line) {
                const tree = (3 + random() * 14) * (1 - (x - edge) / reach);
                polygon([[x - tree * 0.24, y + 2], [x, y - tree], [x + tree * 0.24, y + 2]], shade);
            }
        }
    }

    // One compressed reflection pass, then horizontal flecks of reflected light.
    ctx.save();
    ctx.translate(0, lake);
    ctx.scale(1, -0.58);
    ctx.drawImage(ctx.canvas, 0, 0, ctx.canvas.width, ctx.canvas.height * lake / 1000, 0, -lake, w, lake);
    ctx.restore();
    ctx.fillStyle = gradient(lake, 735, glow + '52', rock + '97', pine + 'ed', ink);
    ctx.fillRect(0, lake, w, 1000 - lake);
    for (let i = 0; i < 700; i++) {
        const t = random();
        const x = random() * w;
        ctx.fillStyle = (random() < 0.5 ? snow : ink) + '25';
        ctx.fillRect(x, lake + 220 * t, random() * (9 + 44 * t), 0.6 + t * 1.6);
    }
    for (let i = 0; i < 155; i++) {
        const t = random();
        ctx.fillStyle = snow + 'a8';
        ctx.fillRect(sunX + (random() - 0.5) * radius * (0.47 + t) - 9, lake + t * 137, 2 + 29 * random(), 0.8 + 1.8 * t);
    }

    const boatX = sunX - radius * (0.6 + random());
    ctx.translate(boatX, 569 + random() * 24);
    ctx.scale(Math.min(1, w / 850), Math.min(1, w / 850));
    polygon([[-48, 0], [44, -3], [32, 8], [-31, 8]], ink);
    polygon([[-40, -5], [-4, -80], [-4, -5]], snow);
    polygon([[-40, -5], [-4, -80], [-17, -8]], glow);
    polygon([[1, -68], [31, -8], [1, -6]], '#e45a35');
    polygon([[-2, -85], [-2, -72], [20, -81]], '#ff7440');
    ctx.fillStyle = ink;
    ctx.fillRect(-3, -85, 2, 85);
    for (let i = 0; i < 19; i++) {
        ctx.fillStyle = i < 4 ? ink + 'b0' : snow + '5a';
        ctx.fillRect(-31 + random() * 20, 10 + i * 2.2, random() * 40 + 4, 1.5);
    }
    ctx.restore();
    ctx.save();
    ctx.scale(height / 1000, height / 1000);
    paperTexture(ctx, w, random);
    ctx.restore();
}
