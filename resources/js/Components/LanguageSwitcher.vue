<script setup>
import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

const props = defineProps({
  dark: {
    type: Boolean,
    default: false,
  },
  compact: {
    type: Boolean,
    default: false,
  },
});

const page = usePage();
const currentLocale = computed(() => page.props.i18n?.locale || 'en');
const locales = computed(() => page.props.i18n?.supportedLocales || [
  { code: 'en', name: 'English', native: 'English', dir: 'ltr' },
  { code: 'am', name: 'Amharic', native: 'አማርኛ', dir: 'ltr' },
  { code: 'om', name: 'Afaan Oromoo', native: 'Afaan Oromoo', dir: 'ltr' },
  { code: 'ar', name: 'Arabic', native: 'العربية', dir: 'rtl' },
]);

const switchLocale = (event) => {
  const code = event.target.value;
  if (!code || code === currentLocale.value) return;
  router.visit(`/locale/${code}`, {
    preserveScroll: true,
    preserveState: false,
  });
};
</script>

<template>
  <label class="inline-flex items-center gap-1.5 text-xs">
    <span class="sr-only">Language</span>
    <select
      :value="currentLocale"
      @change="switchLocale"
      aria-label="Language"
      :class="[
        'rounded-lg border text-xs font-semibold transition focus:outline-none focus:ring-2 focus:ring-emerald-500 cursor-pointer',
        compact ? 'px-2 py-1' : 'px-2.5 py-1.5',
        dark
          ? 'bg-slate-800 border-slate-700 text-slate-200 hover:bg-slate-700'
          : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50',
      ]"
    >
      <option v-for="loc in locales" :key="loc.code" :value="loc.code">
        {{ loc.native }}
      </option>
    </select>
  </label>
</template>
