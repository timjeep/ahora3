import { fieldWidth } from '@/lib/reportRows';
import { isPhotosField } from '@/lib/photos';

export const PHOTO_RATIOS = ['1:1', '4:3', '3:2', '16:9', '3:4', '2:3', '9:16'];

export function reportPhotoRatio(ratio) {
    return PHOTO_RATIOS.includes(ratio) ? ratio : '1:1';
}

export function reportWidthClass(width) {
    if (width === 'half') {
        return 'w-[calc((100%_-_0.5rem)/2)]';
    }
    if (width === 'third') {
        return 'w-[calc((100%_-_1rem)/3)]';
    }
    if (width === 'quarter') {
        return 'w-[calc((100%_-_1.5rem)/4)]';
    }

    return 'w-full';
}

export function reportPhotoColumns(columns) {
    const count = Number(columns);

    return count === 1 || count === 2 || count === 3 || count === 4 ? count : 1;
}

export function reportPhotoSlotStyle(columns, maxWidth = null, ratio = '1:1', maxHeight = null) {
    const count = reportPhotoColumns(columns);
    const gaps = (count - 1) * 0.5;
    const share = count === 1 ? 'min(100cqw, 100%)' : `min(calc((100cqw - ${gaps}rem) / ${count}), 100%)`;
    const [widthRatio, heightRatio] = reportPhotoRatio(ratio).split(':').map(Number);
    let ceilingPx = maxWidth ? Number(maxWidth) : null;
    if (ceilingPx && maxHeight) {
        ceilingPx = Math.min(ceilingPx, Math.round((Number(maxHeight) * widthRatio) / heightRatio));
    }
    const ceiling = ceilingPx ? `min(100%, ${ceilingPx}px)` : '100%';

    return {
        width: share,
        maxWidth: ceiling,
        aspectRatio: `${widthRatio} / ${heightRatio}`,
    };
}

export function sharedPhotoRuns(blocks) {
    const runs = [];
    let current = null;
    blocks.forEach((block, index) => {
        const flow = isPhotosField(block.type) ? block.reportStyle?.flow || null : null;
        if (flow && current && current.flow === flow) {
            current.blocks.push(block);
            current.end = index;

            return;
        }
        current = flow ? { flow, blocks: [block], start: index, end: index } : null;
        if (current) {
            runs.push(current);
        }
    });

    return runs
        .filter((run) => run.blocks.length > 1)
        .map((run) => {
            const offset = blocks.slice(0, run.start).reduce((total, block) => total + fieldWidth(block.reportStyle?.width), 0);
            const width = run.blocks.reduce((total, block) => total + fieldWidth(block.reportStyle?.width), 0);
            const lead = run.blocks[0].reportStyle ?? {};

            return {
                id: run.flow,
                offset,
                width,
                blocks: run.blocks,
                columns: lead.photoColumns,
                ratio: lead.photoRatio,
                align: lead.align,
                layout: lead.photoLayout,
            };
        });
}

export function reportValueAlignClass(align) {
    if (align === 'center') {
        return 'text-center';
    }
    if (align === 'right') {
        return 'text-right';
    }

    return 'text-left';
}

export function reportFlowAlignClass(align) {
    if (align === 'center') {
        return 'justify-center';
    }
    if (align === 'right') {
        return 'justify-end';
    }

    return 'justify-start';
}
