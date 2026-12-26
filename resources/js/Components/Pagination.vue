<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
  links: {
    type: Array,
    default: () => [],
  },
  from: {
    type: Number,
    default: null,
  },
  to: {
    type: Number,
    default: null,
  },
  total: {
    type: Number,
    default: null,
  },
});

const cleanLabel = (label) => {
  if (!label) return '';
  return String(label)
    .replace(/&laquo;\s*/g, '« ')
    .replace(/\s*&raquo;/g, ' »')
    .replace(/&hellip;/g, '…')
    .trim();
};
</script>

<template>
  <div
    v-if="links && links.length > 3"
    class="px-4 py-3 border-t border-slate-200 bg-white flex flex-col sm:flex-row items-center justify-between gap-3"
  >
    <p v-if="total !== null" class="text-xs text-slate-500">
      Showing <span class="font-semibold text-slate-700">{{ from || 0 }}</span>–<span class="font-semibold text-slate-700">{{ to || 0 }}</span>
      of <span class="font-semibold text-slate-700">{{ total }}</span>
    </p>

    <nav class="flex flex-wrap items-center gap-1" aria-label="Pagination">
      <template v-for="(link, idx) in links" :key="idx">
        <span
          v-if="!link.url"
          class="px-3 py-1.5 rounded-lg text-xs font-medium text-slate-400 bg-slate-50 border border-slate-200 cursor-not-allowed select-none"
        >
          {{ cleanLabel(link.label) }}
        </span>
        <Link
          v-else
          :href="link.url"
          preserve-scroll
          class="px-3 py-1.5 rounded-lg text-xs font-semibold border transition"
          :class="
            link.active
              ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs'
              : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
          "
        >
          {{ cleanLabel(link.label) }}
        </Link>
      </template>
    </nav>
  </div>
</template>
