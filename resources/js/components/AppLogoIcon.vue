<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        :class="className"
        v-bind="$attrs"
    >
        <path
            fill="currentColor"
            d="M3 4a1 1 0 0 1 1-1h16a1 1 0 0 1 1 1v3H3zm0 6h12v4H3zm0 7h8v4H4a1 1 0 0 1-1-1zm15-6h3v10h-3z"
        />
    </svg>
</template>
