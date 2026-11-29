<script setup>
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  curriculum: {
    type: Object,
    required: true,
  },
  logs: {
    type: Array,
    default: () => [],
  },
});

const page = usePage();

const partForm = useForm({
  title: '',
  description: '',
});

const addPart = () => {
  partForm.post(route('curriculums.parts.store', props.curriculum.id), {
    preserveScroll: true,
    onSuccess: () => {
      partForm.reset();
    },
  });
};

const removePart = (partId, title) => {
  if (confirm(`Remove part "${title}"?`)) {
    router.delete(route('curriculums.parts.destroy', [props.curriculum.id, partId]), {
      preserveScroll: true,
    });
  }
};
</script>

<template>
  <Head :title="`${curriculum.title} - Curriculum Parts`" />

  <div class="min-h-screen bg-slate-50/70 py-8 px-4 sm:px-6 lg:px-8" dir="ltr">
    <div class="max-w-5xl mx-auto space-y-6">
      <div v-if="page.props.flash?.success" class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold">
        ✓ {{ page.props.flash.success }}
      </div>

      <!-- Header -->
      <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/90 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <nav class="flex items-center gap-2 text-xs font-medium text-slate-500 mb-1.5">
            <Link :href="route('curriculums.index')" class="hover:text-emerald-700 transition">Curriculums</Link>
            <span class="text-slate-300">/</span>
            <span class="text-slate-800 font-semibold">{{ curriculum.title }}</span>
          </nav>
          <div class="flex items-center gap-2.5">
            <h1 class="text-2xl font-bold text-slate-900">{{ curriculum.title }}</h1>
            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
              {{ curriculum.course?.name }}
            </span>
          </div>
          <p v-if="curriculum.description" class="text-xs text-slate-500 mt-1">{{ curriculum.description }}</p>
        </div>

        <Link
          :href="route('curriculums.tracker')"
          class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl shadow-sm transition self-start sm:self-auto"
        >
          📈 Track Student / Class Progress
        </Link>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Left: Curriculum Parts List + Add Part -->
        <div class="lg:col-span-2 bg-white p-6 rounded-2xl shadow-sm border border-slate-200/90 space-y-4">
          <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <h2 class="text-sm font-bold uppercase tracking-wider text-slate-700">
              Curriculum Parts ({{ curriculum.parts?.length || 0 }})
            </h2>
          </div>

          <div v-if="curriculum.parts && curriculum.parts.length > 0" class="space-y-2.5">
            <div
              v-for="part in curriculum.parts"
              :key="part.id"
              class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 flex items-start justify-between gap-3"
            >
              <div class="flex items-start gap-3">
                <span class="w-7 h-7 rounded-lg bg-emerald-600 text-white font-bold text-xs flex items-center justify-center flex-shrink-0">
                  {{ part.sort_order }}
                </span>
                <div>
                  <div class="text-sm font-bold text-slate-900">{{ part.title }}</div>
                  <div v-if="part.description" class="text-xs text-slate-500 mt-0.5">{{ part.description }}</div>
                </div>
              </div>
              <button
                type="button"
                @click="removePart(part.id, part.title)"
                class="text-xs font-semibold text-rose-600 hover:text-rose-800"
              >
                Remove
              </button>
            </div>
          </div>
          <div v-else class="text-xs text-slate-400 italic py-6 text-center">
            No parts added to this curriculum yet. Add your first part on the right.
          </div>
        </div>

        <!-- Right: Add Part Form -->
        <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/90 space-y-4 h-fit">
          <h2 class="text-sm font-bold uppercase tracking-wider text-slate-700 border-b border-slate-100 pb-3">
            Add Small Part
          </h2>

          <form @submit.prevent="addPart" class="space-y-3 text-xs">
            <div>
              <label class="block font-bold text-slate-700 mb-1">Part Title *</label>
              <input
                v-model="partForm.title"
                type="text"
                required
                placeholder="e.g. Part 1: Intro & Definitions"
                class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:border-emerald-500 focus:ring-emerald-500"
              />
              <p v-if="partForm.errors.title" class="text-rose-600 mt-1">{{ partForm.errors.title }}</p>
            </div>

            <div>
              <label class="block font-bold text-slate-700 mb-1">Notes / Scope (Optional)</label>
              <textarea
                v-model="partForm.description"
                rows="3"
                placeholder="Pages, exercises, or key objectives..."
                class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:border-emerald-500 focus:ring-emerald-500"
              ></textarea>
            </div>

            <button
              type="submit"
              :disabled="partForm.processing"
              class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl shadow-sm transition"
            >
              {{ partForm.processing ? 'Adding...' : '+ Add Part to Curriculum' }}
            </button>
          </form>
        </div>
      </div>

      <!-- Recent Progress Logs for this Curriculum -->
      <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/90 space-y-4">
        <h2 class="text-sm font-bold uppercase tracking-wider text-slate-700 border-b border-slate-100 pb-3">
          Recent Student Progress on This Curriculum
        </h2>
        <div v-if="logs && logs.length > 0" class="divide-y divide-slate-100 text-xs">
          <div v-for="log in logs" :key="log.id" class="py-3 flex items-center justify-between gap-4">
            <div>
              <span class="font-bold text-slate-900">{{ log.student?.full_name }}</span>
              <span v-if="log.class_group" class="text-slate-500"> ({{ log.class_group.name }})</span>
              <span class="text-slate-600"> — {{ log.part ? `Part ${log.part.sort_order}: ${log.part.title}` : 'General Note' }}</span>
              <div v-if="log.custom_comment" class="text-slate-500 italic mt-0.5">"{{ log.custom_comment }}"</div>
            </div>
            <div class="text-right flex-shrink-0">
              <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-50 text-emerald-800">
                {{ log.status?.replace('_', ' ') }}
              </span>
              <div class="text-[10px] text-slate-400 mt-0.5">{{ log.date?.slice(0, 10) }}</div>
            </div>
          </div>
        </div>
        <div v-else class="text-xs text-slate-400 italic py-4 text-center">
          No progress logged on this curriculum yet.
        </div>
      </div>
    </div>
  </div>
</template>
