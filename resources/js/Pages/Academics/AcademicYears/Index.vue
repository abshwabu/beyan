<script setup>
import { ref } from 'vue';
import { Head, useForm, router } from '@inertiajs/vue3';

defineProps({
  academicYears: {
    type: Array,
    default: () => [],
  },
});

const modalOpen = ref(false);
const editingId = ref(null);
const form = useForm({
  name: '',
  start_date: '',
  end_date: '',
  is_current: false,
});

const openCreate = () => {
  editingId.value = null;
  form.reset();
  form.clearErrors();
  modalOpen.value = true;
};

const openEdit = (year) => {
  editingId.value = year.id;
  form.clearErrors();
  form.name = year.name;
  form.start_date = year.start_date ? String(year.start_date).slice(0, 10) : '';
  form.end_date = year.end_date ? String(year.end_date).slice(0, 10) : '';
  form.is_current = Boolean(year.is_current);
  modalOpen.value = true;
};

const submit = () => {
  const opts = {
    preserveScroll: true,
    onSuccess: () => {
      modalOpen.value = false;
      form.reset();
    },
  };
  if (editingId.value) {
    form.put(route('academic-years.update', editingId.value), opts);
  } else {
    form.post(route('academic-years.store'), opts);
  }
};

const removeYear = (year) => {
  if (confirm(`Delete academic year '${year.name}'?`)) {
    router.delete(route('academic-years.destroy', year.id), { preserveScroll: true });
  }
};
</script>

<template>
  <Head title="Academic Years" />

  <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">Academic Years &amp; Terms</h1>
        <p class="text-sm text-slate-500 mt-1">Manage your madrasa's academic calendar and active year.</p>
      </div>
      <button
        type="button"
        @click="openCreate"
        class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition"
      >
        + New Academic Year
      </button>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div
        v-for="year in academicYears"
        :key="year.id"
        class="bg-white rounded-2xl border p-5 shadow-xs space-y-3"
        :class="year.is_current ? 'border-emerald-500 ring-2 ring-emerald-500/15' : 'border-slate-200'"
      >
        <div class="flex items-start justify-between gap-3">
          <div>
            <div class="flex items-center gap-2">
              <h2 class="text-lg font-bold text-slate-900">{{ year.name }}</h2>
              <span
                v-if="year.is_current"
                class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-100 text-emerald-800"
              >
                Current
              </span>
            </div>
            <p class="text-xs text-slate-500 font-mono mt-1">
              {{ String(year.start_date).slice(0, 10) }} → {{ String(year.end_date).slice(0, 10) }}
            </p>
          </div>
          <div class="flex items-center gap-2 text-xs">
            <button type="button" @click="openEdit(year)" class="font-bold text-slate-600 hover:text-slate-900">Edit</button>
            <button type="button" @click="removeYear(year)" class="font-bold text-rose-600 hover:text-rose-800">Delete</button>
          </div>
        </div>

        <div v-if="year.terms?.length" class="pt-3 border-t border-slate-100 space-y-1.5">
          <div class="text-[11px] font-bold uppercase text-slate-400">Terms</div>
          <div
            v-for="term in year.terms"
            :key="term.id"
            class="flex items-center justify-between text-xs bg-slate-50 px-3 py-2 rounded-xl"
          >
            <span class="font-semibold text-slate-800">{{ term.name }}</span>
            <span class="font-mono text-[11px] text-slate-500">
              {{ String(term.start_date).slice(0, 10) }} – {{ String(term.end_date).slice(0, 10) }}
            </span>
          </div>
        </div>
      </div>

      <div
        v-if="!academicYears.length"
        class="md:col-span-2 bg-white rounded-2xl border border-slate-200 p-10 text-center text-sm text-slate-400"
      >
        No academic years configured yet.
      </div>
    </div>

    <!-- Modal -->
    <div v-if="modalOpen" class="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
      <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-200">
        <h3 class="text-base font-bold text-slate-900 mb-4">
          {{ editingId ? 'Edit Academic Year' : 'Create Academic Year' }}
        </h3>
        <form @submit.prevent="submit" class="space-y-4 text-xs">
          <div>
            <label class="block font-bold text-slate-700 uppercase mb-1">Academic Year Name *</label>
            <input v-model="form.name" type="text" required placeholder="e.g. 2026-2027 / 1448 AH" class="w-full px-3 py-2 border border-slate-300 rounded-xl" />
            <p v-if="form.errors.name" class="text-rose-600 mt-1">{{ form.errors.name }}</p>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block font-bold text-slate-700 uppercase mb-1">Start Date *</label>
              <input v-model="form.start_date" type="date" required class="w-full px-3 py-2 border border-slate-300 rounded-xl" />
              <p v-if="form.errors.start_date" class="text-rose-600 mt-1">{{ form.errors.start_date }}</p>
            </div>
            <div>
              <label class="block font-bold text-slate-700 uppercase mb-1">End Date *</label>
              <input v-model="form.end_date" type="date" required class="w-full px-3 py-2 border border-slate-300 rounded-xl" />
              <p v-if="form.errors.end_date" class="text-rose-600 mt-1">{{ form.errors.end_date }}</p>
            </div>
          </div>
          <label class="flex items-center gap-2 font-semibold text-slate-700 cursor-pointer">
            <input v-model="form.is_current" type="checkbox" class="rounded text-emerald-600" />
            <span>Set as current active academic year</span>
          </label>
          <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
            <button type="button" @click="modalOpen = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Cancel</button>
            <button type="submit" :disabled="form.processing" class="px-5 py-2 rounded-xl bg-emerald-600 text-white font-bold disabled:opacity-50">
              {{ editingId ? 'Save Changes' : 'Create Year' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>
