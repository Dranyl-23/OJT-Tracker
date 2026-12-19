import { nextTick, onBeforeUnmount, reactive, watch } from 'vue';

/**
 * Positions a teleported panel relative to its trigger with fixed positioning,
 * viewport clamping, automatic flip above when space is tight, and scroll/resize tracking.
 */
export function useAnchoredPanel(triggerRef, panelRef, isOpen, options = {}) {
    const gap = options.gap ?? 6;
    const padding = options.viewportPadding ?? 8;
    const maxHeight = options.maxHeight ?? 360;
    const zIndex = options.zIndex ?? 70;
    const matchTriggerWidth = options.matchTriggerWidth ?? true;
    const fixedWidth = options.width ?? null;
    const align = options.align ?? 'start';
    const minWidth = options.minWidth ?? 0;

    const panelStyle = reactive({
        position: 'fixed',
        zIndex,
        top: '0px',
        left: '0px',
        width: 'auto',
        maxHeight: `${maxHeight}px`,
    });

    let listening = false;

    function update() {
        const trigger = triggerRef.value;
        if (!trigger || !isOpen.value) return;

        const rect = trigger.getBoundingClientRect();
        const viewportW = window.innerWidth;
        const viewportH = window.innerHeight;

        let width = matchTriggerWidth ? Math.max(rect.width, minWidth) : (fixedWidth ?? rect.width);
        width = Math.min(width, viewportW - padding * 2);

        let left = rect.left;
        if (align === 'end') left = rect.right - width;
        else if (align === 'center') left = rect.left + rect.width / 2 - width / 2;
        left = Math.min(Math.max(left, padding), Math.max(padding, viewportW - width - padding));

        const spaceBelow = viewportH - rect.bottom - gap - padding;
        const spaceAbove = rect.top - gap - padding;
        const measured = panelRef.value?.offsetHeight ?? maxHeight;
        const wanted = Math.min(Math.max(measured, 120), maxHeight);
        const placeAbove = spaceBelow < wanted && spaceAbove > spaceBelow;

        panelStyle.width = `${width}px`;
        panelStyle.left = `${left}px`;
        if (placeAbove) {
            panelStyle.top = 'auto';
            panelStyle.bottom = `${viewportH - rect.top + gap}px`;
            panelStyle.maxHeight = `${Math.max(120, Math.min(maxHeight, spaceAbove))}px`;
        } else {
            panelStyle.bottom = 'auto';
            panelStyle.top = `${rect.bottom + gap}px`;
            panelStyle.maxHeight = `${Math.max(120, Math.min(maxHeight, spaceBelow))}px`;
        }
    }

    function addListeners() {
        if (listening) return;
        window.addEventListener('resize', update);
        window.addEventListener('scroll', update, true);
        listening = true;
    }

    function removeListeners() {
        if (!listening) return;
        window.removeEventListener('resize', update);
        window.removeEventListener('scroll', update, true);
        listening = false;
    }

    watch(isOpen, async (open) => {
        if (open) {
            await nextTick();
            update();
            addListeners();
        } else {
            removeListeners();
        }
    });

    onBeforeUnmount(removeListeners);

    return { panelStyle, update };
}
