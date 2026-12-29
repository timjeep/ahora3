export function fieldWidth(width) {
    if (width === 'half') {
        return 50;
    }
    if (width === 'third') {
        return 33;
    }
    if (width === 'quarter') {
        return 25;
    }
    const percent = Number(width);
    if (Number.isFinite(percent) && percent >= 1 && percent <= 100) {
        return Math.round(percent);
    }

    return 100;
}

export function fitRow(blocks) {
    if (blocks.length === 0) {
        return;
    }
    blocks.forEach((block) => {
        block.reportStyle.width = fieldWidth(block.reportStyle?.width);
    });
    const sum = blocks.reduce((total, block) => total + block.reportStyle.width, 0);
    if (sum <= 100) {
        return;
    }
    const minimum = Math.min(12, Math.floor(100 / blocks.length));
    let used = 0;
    blocks.forEach((block, index) => {
        if (index === blocks.length - 1) {
            block.reportStyle.width = Math.max(minimum, 100 - used);

            return;
        }
        const width = Math.max(minimum, Math.round((block.reportStyle.width / sum) * 100));
        block.reportStyle.width = width;
        used += width;
    });
}

export function groupLegacyRows(blocks) {
    const rows = [];
    let current = [];
    let sum = 0;
    blocks.forEach((block) => {
        const width = fieldWidth(block.reportStyle?.width);
        if (current.length > 0 && sum + width > 100) {
            rows.push(current);
            current = [];
            sum = 0;
        }
        block.reportStyle.width = width;
        current.push(block);
        sum += width;
    });
    if (current.length > 0) {
        rows.push(current);
    }

    return rows.map((rowBlocks) => {
        const id = crypto.randomUUID();
        rowBlocks.forEach((block) => {
            block.reportStyle.row = id;
        });

        return { id, blocks: rowBlocks };
    });
}
