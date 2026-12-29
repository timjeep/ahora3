import { reactive } from 'vue';

import { dragScrollOptions } from '@/lib/dragScroll';

export const reportDrag = reactive({
    active: false,
});

export const reportFieldDragOptions = {
    ...dragScrollOptions,
    swapThreshold: 0.65,
    invertSwap: true,
};

export function startReportFieldDrag() {
    reportDrag.active = true;
}

export function stopReportFieldDrag() {
    reportDrag.active = false;
}
