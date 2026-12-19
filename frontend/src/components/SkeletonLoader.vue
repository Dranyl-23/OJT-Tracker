<script setup>
defineProps({
    variant: {
        type: String,
        default: 'list',
        validator: (value) => ['dashboard', 'reports', 'table', 'list', 'profile'].includes(value),
    },
    rows: { type: Number, default: 5 },
    label: { type: String, default: 'Loading…' },
});
</script>

<template>
    <div role="status" aria-busy="true">
        <span class="sr-only">{{ label }}</span>

        <!-- Dashboard skeleton -->
        <div v-if="variant === 'dashboard'" class="space-y-4 sm:space-y-5">
            <div class="card overflow-hidden">
                <div class="grid gap-0 lg:grid-cols-[1.24fr_0.76fr]">
                    <div class="space-y-4 p-5 sm:p-6">
                        <div class="skeleton-block h-3 w-32 rounded-full"></div>
                        <div class="skeleton-block h-6 w-24 rounded-full"></div>
                        <div class="skeleton-block h-11 w-56 rounded-xl"></div>
                        <div class="skeleton-block h-4 w-72 max-w-full rounded-full"></div>
                        <div class="flex gap-2.5 pt-2">
                            <div class="skeleton-block h-10 w-36 rounded-full"></div>
                            <div class="skeleton-block h-10 w-32 rounded-full"></div>
                        </div>
                    </div>
                    <div class="space-y-4 border-t border-line bg-surface/25 p-5 sm:p-6 lg:border-t-0 lg:border-l">
                        <div class="skeleton-block h-3 w-16 rounded-full"></div>
                        <div class="skeleton-block h-10 w-32 rounded-xl"></div>
                        <div class="space-y-2.5 border-t border-line pt-4">
                            <div class="skeleton-block h-4 w-full rounded-full"></div>
                            <div class="skeleton-block h-4 w-5/6 rounded-full"></div>
                            <div class="skeleton-block h-4 w-4/5 rounded-full"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
                <div v-for="n in 4" :key="n" class="card space-y-3 p-4 sm:p-5">
                    <div class="skeleton-block h-3 w-20 rounded-full"></div>
                    <div class="skeleton-block h-8 w-24 rounded-xl"></div>
                    <div class="skeleton-block h-3 w-32 rounded-full"></div>
                </div>
            </div>

            <div class="grid gap-4 sm:gap-5 xl:grid-cols-12">
                <div class="card card-pad space-y-4 xl:col-span-7">
                    <div class="flex items-center justify-between gap-3">
                        <div class="skeleton-block h-5 w-44 rounded-full"></div>
                        <div class="skeleton-block h-8 w-40 rounded-full"></div>
                    </div>
                    <div class="skeleton-block h-52 w-full rounded-[16px]"></div>
                </div>
                <div class="card card-pad space-y-4 xl:col-span-5">
                    <div class="skeleton-block h-5 w-40 rounded-full"></div>
                    <div class="grid grid-cols-3 gap-2">
                        <div class="skeleton-block h-14 rounded-[14px]"></div>
                        <div class="skeleton-block h-14 rounded-[14px]"></div>
                        <div class="skeleton-block h-14 rounded-[14px]"></div>
                    </div>
                    <div class="skeleton-block h-36 w-full rounded-[16px]"></div>
                </div>
            </div>
        </div>

        <!-- Reports skeleton -->
        <div v-else-if="variant === 'reports'" class="space-y-4 sm:space-y-5">
            <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
                <div v-for="n in 4" :key="n" class="card space-y-3 p-4 sm:p-5">
                    <div class="skeleton-block h-3 w-20 rounded-full"></div>
                    <div class="skeleton-block h-8 w-28 rounded-xl"></div>
                    <div class="skeleton-block h-3 w-36 rounded-full"></div>
                </div>
            </div>
            <div class="grid gap-4 sm:gap-5 xl:grid-cols-12">
                <div class="card card-pad xl:col-span-7">
                    <div class="skeleton-block h-56 w-full rounded-[16px]"></div>
                </div>
                <div class="card card-pad xl:col-span-5">
                    <div class="skeleton-block h-56 w-full rounded-[16px]"></div>
                </div>
            </div>
            <div class="card overflow-hidden p-5 sm:p-6">
                <div class="space-y-3">
                    <div v-for="n in rows" :key="n" class="skeleton-block h-10 w-full rounded-[12px]"></div>
                </div>
            </div>
        </div>

        <!-- Table skeleton (History) -->
        <div v-else-if="variant === 'table'" class="divide-y divide-line">
            <div v-for="n in rows" :key="n" class="flex flex-wrap items-center justify-between gap-4 px-5 py-4 sm:px-6">
                <div class="space-y-2">
                    <div class="skeleton-block h-4 w-36 rounded-full"></div>
                    <div class="skeleton-block h-3 w-48 rounded-full"></div>
                </div>
                <div class="flex items-center gap-3">
                    <div class="skeleton-block h-6 w-20 rounded-full"></div>
                    <div class="skeleton-block h-5 w-16 rounded-full"></div>
                    <div class="skeleton-block h-8 w-16 rounded-full"></div>
                </div>
            </div>
        </div>

        <!-- Profile skeleton -->
        <div v-else-if="variant === 'profile'" class="space-y-4 sm:space-y-5">
            <div class="card card-pad flex flex-wrap items-center gap-5">
                <div class="skeleton-block size-24 rounded-full"></div>
                <div class="flex-1 space-y-2.5">
                    <div class="skeleton-block h-6 w-48 rounded-full"></div>
                    <div class="skeleton-block h-4 w-64 rounded-full"></div>
                    <div class="flex gap-2 pt-1">
                        <div class="skeleton-block h-9 w-32 rounded-full"></div>
                        <div class="skeleton-block h-9 w-28 rounded-full"></div>
                    </div>
                </div>
            </div>
            <div class="grid gap-4 sm:gap-5 xl:grid-cols-2">
                <div v-for="n in 2" :key="n" class="card card-pad space-y-4">
                    <div class="skeleton-block h-5 w-36 rounded-full"></div>
                    <div class="skeleton-block h-11 w-full rounded-[14px]"></div>
                    <div class="skeleton-block h-11 w-full rounded-[14px]"></div>
                </div>
            </div>
        </div>

        <!-- List skeleton (Activities / Audit) -->
        <div v-else class="divide-y divide-line">
            <div v-for="n in rows" :key="n" class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <div class="min-w-0 flex-1 space-y-2">
                    <div class="flex items-center gap-2">
                        <div class="skeleton-block h-4 w-52 max-w-full rounded-full"></div>
                        <div class="skeleton-block h-5 w-24 rounded-full"></div>
                    </div>
                    <div class="skeleton-block h-3 w-40 rounded-full"></div>
                    <div class="skeleton-block h-3.5 w-3/4 rounded-full"></div>
                </div>
                <div class="flex gap-2">
                    <div class="skeleton-block h-8 w-16 rounded-full"></div>
                    <div class="skeleton-block h-8 w-16 rounded-full"></div>
                </div>
            </div>
        </div>
    </div>
</template>
