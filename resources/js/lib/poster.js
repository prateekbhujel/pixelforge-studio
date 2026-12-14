export const formats = {
    '1024x1024': 'Square',
    '1536x1024': 'Wide',
    '1024x1536': 'Tall',
};

const characters = (text, limit) => [...text].slice(0, limit).join('').trim();

export function posterFromPrompt(prompt, size) {
    const clean = prompt.replace(/\[(succeed|fail|blocked|slow|overloaded|duplicate)\]/gi, ' ').trim();
    const [title = '', ...details] = clean.split(/[|\n]/).map(line => line.replace(/\s+/g, ' ').trim()).filter(Boolean);
    const lake = !title || /\b(phewa|fewa|pokhara)\b/i.test(title);
    const landscape = /\b(sunrise|sunset|night|dawn|dusk|hills?|valley|mountains?|lake|himalayas?|hiking|trek|snow|peaks?|alpine|mist|nepal)\b/i.test(title);
    return {
        art: lake ? 'phewa' : landscape ? 'landscape' : 'graphic',
        size: Object.hasOwn(formats, size) ? size : '1024x1024',
        label: lake ? 'Pokhara  /  Nepal' : '',
        title: characters(title, 72) || 'Sunrise over Phewa Lake',
        caption: characters(details.join('   ·   '), 84),
        variation: 0,
    };
}

export function posterFilename({ title, size }) {
    const slug = title.toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-|-$/g, '');
    return (characters(slug, 64) || 'poster') + '-' + size + '.png';
}

// Split long words as well as sentences so a URL or a CJK title cannot leave the canvas.
export function wrapLines(text, fits) {
    const lines = [];
    let line = '';
    for (const word of text.trim().split(/\s+/)) {
        const next = line ? line + ' ' + word : word;
        if (fits(next)) {
            line = next;
            continue;
        }
        if (line) lines.push(line);
        line = '';
        for (const letter of word) {
            if (line && !fits(line + letter)) {
                lines.push(line);
                line = '';
            }
            line += letter;
        }
    }
    if (line) lines.push(line);
    return lines;
}
