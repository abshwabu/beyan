<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Pagination from '@/Components/Pagination.vue';

const props = defineProps({
  entries: {
    type: Object,
    required: true,
  },
  lessons: {
    type: Array,
    default: () => [],
  },
  filters: {
    type: Object,
    default: () => ({}),
  },
});

const page = usePage();

const filterByType = (entry_type) => {
  router.get(route('qaida.index'), { ...props.filters, entry_type }, { preserveState: true });
};

const filterByLesson = (event) => {
  const lesson_number = event.target.value || null;
  router.get(route('qaida.index'), { ...props.filters, lesson_number }, { preserveState: true });
};

const getLessonTitle = (num) => {
  return props.lessons.find((l) => l.number === num)?.title || `Lesson ${num}`;
};

const getTypeBadge = (type) => {
  switch (type) {
    case 'new_lesson':
      return { label: 'New Lesson', classes: 'bg-emerald-50 text-emerald-800 ring-emerald-600/20' };
    case 'revision':
      return { label: 'Revision', classes: 'bg-amber-50 text-amber-800 ring-amber-600/20' };
    case 'test':
      return { label: 'Lesson Test', classes: 'bg-indigo-50 text-indigo-800 ring-indigo-600/20' };
    default:
      return { label: type, classes: 'bg-slate-50 text-slate-700 ring-slate-600/20' };
  }
};
</script>

<template>
  <Head title="Qaida Progress Tracking - Beyan" />

  <div class="min-h-screen bg-slate-50/70 py-8 px-4 sm:px-6 lg:px-8">
    <div class="max-w-6xl mx-auto space-y-6">
      <!-- Flash Messages -->
      <div
        v-if="page.props.flash?.success"
        class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200/90 text-emerald-800 text-xs font-bold flex items-center gap-2 shadow-xs"
      >
        <span>✓</span>
        <span>{{ page.props.flash.success }}</span>
      </div>
      <div
        v-if="page.props.flash?.error"
        class="p-4 rounded-2xl bg-rose-50 border border-rose-200/90 text-rose-800 text-xs font-bold flex items-center gap-2 shadow-xs"
      >
        <span>✕</span>
        <span>{{ page.props.flash.error }}</span>
      </div>

      <!-- Header -->
      <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-6 rounded-2xl shadow-sm border border-slate-200/90">
        <div>
          <nav class="flex items-center gap-2 text-xs font-medium text-slate-500 mb-1.5">
            <Link :href="route('dashboard')" class="hover:text-emerald-700 transition-colors">
              Dashboard
            </Link>
            <span class="text-slate-300">/</span>
            <span class="text-slate-800 font-semibold">Qaida Tracking (18 Lessons)</span>
          </nav>
          <h1 class="text-2xl font-bold tracking-tight text-slate-900">Noorani Qaida Progress</h1>
          <p class="text-xs text-slate-500 mt-0.5">
            Track foundational Arabic reading lessons (Lessons 1–18) for young learners
          </p>
        </div>

        <Link
          :href="route('qaida.fast-entry')"
          class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.98] text-white font-bold text-xs rounded-xl shadow-sm transition-all"
        >
          + Qaida Fast Entry
        </Link>
      </div>

      <!-- Filters -->
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2 text-xs font-bold">
          <button
            @click="filterByType(null)"
            :class="['px-3.5 py-2 rounded-xl border transition-all active:scale-[0.98]', !filters.entry_type ? 'bg-slate-900 text-white border-slate-900 shadow-sm' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50']"
          >
            All Entries
          </button>
          <button
            @click="filterByType('new_lesson')"
            :class="['px-3.5 py-2 rounded-xl border transition-all active:scale-[0.98]', filters.entry_type === 'new_lesson' ? 'bg-emerald-600 text-white border-emerald-600 shadow-sm' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50']"
          >
            New Lesson
          </button>
          <button
            @click="filterByType('revision')"
            :class="['px-3.5 py-2 rounded-xl border transition-all active:scale-[0.98]', filters.entry_type === 'revision' ? 'bg-amber-600 text-white border-amber-600 shadow-sm' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50']"
          >
            Revision
          </button>
          <button
            @click="filterByType('test')"
            :class="['px-3.5 py-2 rounded-xl border transition-all active:scale-[0.98]', filters.entry_type === 'test' ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50']"
          >
            Lesson Test
          </button>
        </div>

        <select
          :value="filters.lesson_number || ''"
          @change="filterByLesson"
          class="px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 focus:border-emerald-500 focus:ring-emerald-500"
        >
          <option value="">All 18 Lessons</option>
          <option v-for="l in lessons" :key="l.number" :value="l.number">
            Lesson {{ l.number }}: {{ l.title }}
          </option>
        </select>
      </div>

      <!-- Table -->
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200/90 overflow-hidden">
        <div class="overflow-x-auto">
          <table class="w-full text-start text-xs border-collapse">
            <thead>
              <tr class="bg-slate-50 border-b border-slate-200 text-slate-700 font-bold uppercase tracking-wider">
                <th class="p-3.5">Date</th>
                <th class="p-3.5">Student</th>
                <th class="p-3.5">Type</th>
                <th class="p-3.5">Qaida Lesson</th>
                <th class="p-3.5">Status</th>
                <th class="p-3.5">Quality / Mistakes</th>
                <th class="p-3.5">Teacher</th>
                <th class="p-3.5 text-end">Action</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="entry in entries.data" :key="entry.id" class="hover:bg-slate-50/70 transition-colors">
                <td class="p-3.5 text-slate-600 font-medium whitespace-nowrap">{{ entry.date?.slice(0, 10) }}</td>
                <td class="p-3.5 font-bold text-slate-900">
                  <Link :href="route('students.show', entry.student_id)" class="text-emerald-700 hover:underline">
                    {{ entry.student?.full_name || entry.student?.name }}
                  </Link>
                  <span class="block text-[10px] font-mono text-slate-400 font-normal">{{ entry.student?.student_code }}</span>
                </td>
                <td class="p-3.5">
                  <span :class="['px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase ring-1 ring-inset', getTypeBadge(entry.entry_type).classes]">
                    {{ getTypeBadge(entry.entry_type).label }}
                  </span>
                </td>
                <td class="p-3.5">
                  <div class="font-bold text-slate-900">
                    Lesson {{ entry.lesson_number }} / 18
                  </div>
                  <div class="text-[11px] text-slate-500">
                    {{ getLessonTitle(entry.lesson_number) }}
                    <span v-if="entry.line_or_page"> · {{ entry.line_or_page }}</span>
                  </div>
                </td>
                <td class="p-3.5">
                  <span
                    v-if="entry.lesson_completed"
                    class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800"
                  >
                    ✓ Completed
                  </span>
                  <span v-else class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600">
                    In Progress
                  </span>
                </td>
                <td class="p-3.5 capitalize">
                  <span class="font-bold text-slate-800">{{ entry.quality_rating?.replace('_', ' ') }}</span>
                  <span class="text-slate-500 block text-[10px]">{{ entry.mistakes_count }} mistake(s)</span>
                </td>
                <td class="p-3.5 text-slate-600 font-medium">{{ entry.teacher?.user?.name || entry.teacher?.full_name || 'N/A' }}</td>
                <td class="p-3.5 text-end">
                  <Link
                    :href="route('qaida.fast-entry', { student_id: entry.student_id })"
                    class="text-xs font-bold text-emerald-700 hover:text-emerald-900 transition-colors"
                  >
                    Log Next &rarr;
                  </Link>
                </td>
              </tr>
              <tr v-if="!entries.data || entries.data.length === 0">
                <td colspan="8" class="p-10 text-center text-slate-400 italic">
                  No Qaida lesson entries recorded yet. Click "+ Qaida Fast Entry" to start tracking.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-if="entries.links && entries.links.length > 3" class="p-4 border-t border-slate-100">
          <Pagination
            :links="entries.links"
            :from="entries.from"
            :to="entries.to"
            :total="entries.total"
          />
        </div>
      </div>
    </div>
  </div>
</template>
