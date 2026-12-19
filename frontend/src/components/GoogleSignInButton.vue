<script setup>
import { computed, onMounted, ref } from 'vue';
import GoogleMark from '@/components/GoogleMark.vue';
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
        <a :href="href" class="btn btn-secondary btn-lg w-full gap-2.5">
            <GoogleMark class="size-[18px]" />
            <span>{{ label }}</span>
        </a>

        <div class="relative my-5 flex items-center">
            <span class="flex-1 border-t border-line"></span>
            <span class="px-3 text-[11px] font-medium tracking-[0.08em] text-mute uppercase">{{ dividerLabel }}</span>
            <span class="flex-1 border-t border-line"></span>
        </div>
    </div>
</template>
