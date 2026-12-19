import { computed, ref } from 'vue';

const stack = ref([]);
const entries = new Map();
let nextId = 1;
let originalOverflow = null;
let listening = false;

function getFocusable(panel) {
    if (!panel) return [];
    return Array.from(
        panel.querySelectorAll(
            'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
        ),
    ).filter((element) => element.offsetParent !== null || element === document.activeElement);
}

function onDocumentKeydown(event) {
    const topId = stack.value[stack.value.length - 1];
    if (topId === undefined) return;
    const entry = entries.get(topId);
    if (!entry) return;

    if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        entry.close();
        return;
    }

    if (event.key !== 'Tab') return;
    const panel = entry.panelRef?.value;
    if (!panel) return;
    const focusable = getFocusable(panel);
    if (focusable.length === 0) {
        event.preventDefault();
        panel.focus?.();
        return;
    }

    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    const active = document.activeElement;

    if (event.shiftKey) {
        if (active === first || !panel.contains(active)) {
            event.preventDefault();
            last.focus();
        }
    } else if (active === last || !panel.contains(active)) {
        event.preventDefault();
        first.focus();
    }
}

function startListening() {
    if (listening) return;
    document.addEventListener('keydown', onDocumentKeydown);
    listening = true;
}

function stopListening() {
    if (!listening) return;
    document.removeEventListener('keydown', onDocumentKeydown);
    listening = false;
}

export function useModalStack() {
    const id = nextId++;
    const zIndex = computed(() => 50 + Math.max(0, stack.value.indexOf(id)) * 10);
    const isTop = computed(() => stack.value[stack.value.length - 1] === id);

    function push(entry) {
        if (stack.value.includes(id)) return;
        if (stack.value.length === 0) {
            originalOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            startListening();
        }
        entries.set(id, entry);
        stack.value.push(id);
    }

    function remove() {
        const index = stack.value.indexOf(id);
        if (index === -1) return false;
        const wasTop = index === stack.value.length - 1;
        stack.value.splice(index, 1);
        entries.delete(id);

        if (stack.value.length === 0) {
            document.body.style.overflow = originalOverflow ?? '';
            originalOverflow = null;
            stopListening();
        }
        return wasTop;
    }

    return { id, zIndex, isTop, push, remove };
}
