<script setup>
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps({
  institution: Object,
  modes: Array,
  locales: Object,
  currencies: Array,
  timezones: Object,
});

const contact = props.institution?.contact || {};

const form = useForm({
  name: props.institution?.name || '',
  mode: props.institution?.mode || 'hybrid',
  timezone: props.institution?.timezone || 'Africa/Addis_Ababa',
  currency: props.institution?.currency || 'ETB',
  locale: props.institution?.locale || 'en',
  phone: contact.phone || '',
  email: contact.email || '',
  address: contact.address || '',
});

const submit = () => {
  form.put(route('settings.institution.update'), { preserveScroll: true });
};
</script>

<template>
  <Head title="Institution Settings" />

  <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <div>
      <h1 class="text-2xl font-bold text-slate-900">Institution Settings</h1>
      <p class="text-sm text-slate-500 mt-1">
        Configure your madrasa profile, default language, timezone, currency, and contact details shown on receipts and reports.
      </p>
    </div>

    <form @submit.prevent="submit" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-5 text-sm">
      <div>
        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Madrasa / Institution Name *</label>
        <input v-model="form.name" type="text" required class="w-full px-3.5 py-2 border border-slate-300 rounded-xl" />
        <p v-if="form.errors.name" class="text-xs text-rose-600 mt-1">{{ form.errors.name }}</p>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Operating Mode *</label>
          <select v-model="form.mode" class="w-full px-3.5 py-2 border border-slate-300 rounded-xl capitalize">
            <option v-for="m in modes" :key="m" :value="m">{{ m }}</option>
          </select>
          <p v-if="form.errors.mode" class="text-xs text-rose-600 mt-1">{{ form.errors.mode }}</p>
        </div>

        <div>
          <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Default Language *</label>
          <select v-model="form.locale" class="w-full px-3.5 py-2 border border-slate-300 rounded-xl">
            <option v-for="(label, code) in locales" :key="code" :value="code">{{ label }}</option>
          </select>
          <p v-if="form.errors.locale" class="text-xs text-rose-600 mt-1">{{ form.errors.locale }}</p>
        </div>

        <div>
          <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Timezone *</label>
          <select v-model="form.timezone" class="w-full px-3.5 py-2 border border-slate-300 rounded-xl">
            <option v-for="(label, tz) in timezones" :key="tz" :value="tz">{{ label }}</option>
          </select>
          <p v-if="form.errors.timezone" class="text-xs text-rose-600 mt-1">{{ form.errors.timezone }}</p>
        </div>

        <div>
          <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Currency *</label>
          <select v-model="form.currency" class="w-full px-3.5 py-2 border border-slate-300 rounded-xl">
            <option v-for="c in currencies" :key="c" :value="c">{{ c }}</option>
          </select>
          <p v-if="form.errors.currency" class="text-xs text-rose-600 mt-1">{{ form.errors.currency }}</p>
        </div>
      </div>

      <div class="pt-4 border-t border-slate-100 space-y-4">
        <h2 class="text-sm font-bold text-slate-900">Contact Details</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Phone</label>
            <input v-model="form.phone" type="text" dir="ltr" placeholder="+251..." class="w-full px-3.5 py-2 border border-slate-300 rounded-xl" />
            <p v-if="form.errors.phone" class="text-xs text-rose-600 mt-1">{{ form.errors.phone }}</p>
          </div>
          <div>
            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Email</label>
            <input v-model="form.email" type="email" dir="ltr" class="w-full px-3.5 py-2 border border-slate-300 rounded-xl" />
            <p v-if="form.errors.email" class="text-xs text-rose-600 mt-1">{{ form.errors.email }}</p>
          </div>
        </div>
        <div>
          <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Campus Address</label>
          <textarea v-model="form.address" rows="2" class="w-full px-3.5 py-2 border border-slate-300 rounded-xl"></textarea>
          <p v-if="form.errors.address" class="text-xs text-rose-600 mt-1">{{ form.errors.address }}</p>
        </div>
      </div>

      <div class="pt-4 border-t border-slate-100 flex justify-end">
        <button
          type="submit"
          :disabled="form.processing"
          class="px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm shadow-xs disabled:opacity-50 transition"
        >
          {{ form.processing ? 'Saving...' : 'Save Settings' }}
        </button>
      </div>
    </form>
  </div>
</template>
