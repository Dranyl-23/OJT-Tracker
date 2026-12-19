<script setup>
import { computed, onMounted, ref } from 'vue';
import { getRuntimeConfig } from '@/services/config';
import { googleAuthUrl } from '@/services/endpoints';

const props = defineProps({
    label: { type: String, default: 'Continue with Google' },
    redirect: { type: String, default: null },
    dividerLabel: { type: String, default: 'or continue with email' },
});

const googleEnabled = ref(false);
const href = computed(() => googleAuthUrl({ redirect: props.redirect }));

onMounted(async () => {
    const config = await getRuntimeConfig();
    googleEnabled.value = Boolean(config?.oauth?.google);
});
</script>

<template>
    <div v-if="googleEnabled" class="mt-6">
        <a :href="href" class="btn btn-secondary btn-lg w-full">
            <svg class="size-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                <path
                    fill="#EA4335"
                    d="M12 10.2v3.9h5.4c-.2 1.3-1.5 3.9-5.4 3.9-3.3 0-6-2.7-6-6s2.7-6 6-6c1.9 0 3.1.8 3.8 1.5l2.6-2.5C16.8 3.5 14.6 2.6 12 2.6 6.8 2.6 2.6 6.8 2.6 12S6.8 21.4 12 21.4c6.9 0 9.1-4.8 9.1-7.3 0-.5-.1-.9-.1-1.3H12z"
                />
                <path
                    fill="#34A853"
                    d="M3.7 7.6l3.2 2.4C7.7 7.7 9.7 6.3 12 6.3c1.9 0 3.1.8 3.8 1.5l2.6-2.5C16.8 3.5 14.6 2.6 12 2.6 8.3 2.6 5.2 4.7 3.7 7.6z"
                />
                <path
                    fill="#FBBC05"
                    d="M12 21.4c2.5 0 4.6-.8 6.2-2.2l-2.9-2.4c-.8.6-1.9 1-3.3 1-2.5 0-4.7-1.7-5.5-4l-3.2 2.5c1.5 3 4.6 5.1 8.7 5.1z"
                />
                <path
                    fill="#4285F4"
                    d="M21.1 14.1c0-.5-.1-.9-.1-1.3H12v3.9h5.4c-.3 1.4-1.1 2.4-2.1 3l2.9 2.4c1.7-1.6 2.9-4 2.9-8z"
                />
            </svg>
            {{ label }}
        </a>

        <div class="relative my-5 flex items-center">
            <span class="flex-1 border-t border-line"></span>
            <span class="px-3 text-[11px] font-medium tracking-[0.08em] text-mute uppercase">{{ dividerLabel }}</span>
            <span class="flex-1 border-t border-line"></span>
        </div>
    </div>
</template>
