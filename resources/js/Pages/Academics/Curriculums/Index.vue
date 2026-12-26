<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  curriculums: {
    type: Array,
    default: () => [],
  },
  courses: {
    type: Array,
    default: () => [],
  },
  filters: {
    type: Object,
    default: () => ({}),
  },
});

const page = usePage();
const showCreateModal = ref(false);
const selectedCourseFilter = ref(props.filters.course_id || 'all');

const form = useForm({
  course_id: props.courses[0]?.id || '',
  title: '',
  description: '',
  parts: [
    { title: '', description: '' },
    { title: '', description: '' },
  ],
});

const addPartRow = () => {
  form.parts.push({ title: '', description: '' });
};

const removePartRow = (index) => {
  if (form.parts.length > 1) {
    form.parts.splice(index, 1);
  }
};

const submitCreate = () => {
  const cleanParts = form.parts.filter((p) => p.title && p.title.trim() !== '');
  form
    .transform((data) => ({
      ...data,
      parts: cleanParts,
    }))
    .post(route('curriculums.store'), {
      onSuccess: () => {
        showCreateModal.value = false;
        form.reset();
        form.parts = [{ title: '', description: '' }];
      },
    });
};

const deleteCurriculum = (id, title) => {
  if (confirm(`Delete curriculum "${title}" and all its parts?`)) {
    router.delete(route('curriculums.destroy', id));
  }
};

const filteredCurriculums = computed(() => {
  if (selectedCourseFilter.value === 'all') return props.curriculums;
  return props.curriculums.filter((c) => c.course_id === selectedCourseFilter.value);
});

watch(selectedCourseFilter, (val) => {
  router.get(
    route('curriculums.index'),
    { course_id: val === 'all' ? undefined : val },
    { preserveState: true, preserveScroll: true, replace: true }
  );
});
</script>

<template>
  <Head title="Course Curriculums - Beyan" />

  <div class="min-h-screen bg-slate-50/70 py-8 px-4 sm:px-6 lg:px-8">
    <div class="max-w-6xl mx-auto space-y-6">
      <!-- Flash Messages -->
      <div v-if="page.props.flash?.success" class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold">
        ✓ {{ page.props.flash.success }}
      </div>

      <!-- Header -->
      <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/90 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <nav class="flex items-center gap-2 text-xs font-medium text-slate-500 mb-1.5">
            <Link :href="route('dashboard')" class="hover:text-emerald-700 transition">Dashboard</Link>
            <span class="text-slate-300">/</span>
            <span class="text-slate-800 font-semibold">Curriculums</span>
          </nav>
          <h1 class="text-2xl font-bold tracking-tight text-slate-900">Course Curriculums</h1>
          <p class="text-xs text-slate-500 mt-0.5">
            Divide each course into multiple curriculum tracks and small teachable parts.
          </p>
        </div>

        <div class="flex flex-wrap gap-2">
          <Link
            :href="route('curriculums.tracker')"
            class="px-4 py-2.5 bg-white border border-slate-300 hover:bg-slate-50 text-slate-800 font-bold text-xs rounded-xl shadow-2xs transition"
          >
            📈 Progress Tracker
          </Link>
          <button
            type="button"
            @click="showCreateModal = true"
            class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.98] text-white font-bold text-xs rounded-xl shadow-sm transition"
          >
            + Create Curriculum
          </button>
        </div>
      </div>

      <!-- Course Filter Bar -->
      <div class="bg-white p-4 rounded-2xl border border-slate-200/90 shadow-xs flex flex-wrap items-center justify-between gap-3 text-xs">
        <div class="flex items-center gap-2">
          <span class="font-bold text-slate-700">Filter by Course:</span>
          <select
            v-model="selectedCourseFilter"
            class="px-3 py-2 rounded-xl border border-slate-300 bg-white font-semibold text-slate-800 focus:border-emerald-500 focus:ring-emerald-500"
          >
            <option value="all">All Courses ({{ curriculums.length }})</option>
            <option v-for="c in courses" :key="c.id" :value="c.id">
              {{ c.name }} ({{ c.code }})
            </option>
          </select>
        </div>
        <span class="text-slate-500 font-medium">
          Showing {{ filteredCurriculums.length }} curriculum(s)
        </span>
      </div>

      <!-- Curriculums Grid -->
      <div v-if="filteredCurriculums.length > 0" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        <div
          v-for="curr in filteredCurriculums"
          :key="curr.id"
          class="bg-white rounded-2xl border border-slate-200/90 p-5 shadow-xs hover:border-emerald-300 transition flex flex-col justify-between space-y-4"
        >
          <div class="space-y-2.5">
            <div class="flex items-center justify-between gap-2">
              <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-50 text-emerald-800 border border-emerald-200">
                {{ curr.course?.name || 'Course' }}
              </span>
              <span class="text-[11px] font-bold text-slate-500">
                {{ curr.parts?.length || 0 }} Parts
              </span>
            </div>

            <h2 class="text-base font-bold text-slate-900">{{ curr.title }}</h2>
            <p v-if="curr.description" class="text-xs text-slate-500 line-clamp-2">{{ curr.description }}</p>

            <!-- Preview first 3 parts -->
            <div v-if="curr.parts && curr.parts.length > 0" class="pt-2 space-y-1">
              <div
                v-for="part in curr.parts.slice(0, 3)"
                :key="part.id"
                class="text-[11px] text-slate-700 bg-slate-50 px-2.5 py-1.5 rounded-lg border border-slate-100 truncate"
              >
                <span class="font-bold text-emerald-700">{{ part.sort_order }}.</span> {{ part.title }}
              </div>
              <div v-if="curr.parts.length > 3" class="text-[10px] text-slate-400 font-semibold px-1">
                + {{ curr.parts.length - 3 }} more part(s)
              </div>
            </div>
            <div v-else class="text-[11px] text-slate-400 italic pt-1">
              No parts added yet.
            </div>
          </div>

          <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
            <Link
              :href="route('curriculums.show', curr.id)"
              class="font-bold text-emerald-700 hover:text-emerald-900 transition"
            >
              Manage Parts &rarr;
            </Link>
            <button
              type="button"
              @click="deleteCurriculum(curr.id, curr.title)"
              class="text-rose-600 hover:text-rose-800 font-semibold"
            >
              Delete
            </button>
          </div>
        </div>
      </div>

      <!-- Empty State -->
      <div v-else class="bg-white p-12 rounded-2xl border border-slate-200/90 text-center space-y-3">
        <div class="text-3xl">📑</div>
        <h3 class="text-base font-bold text-slate-900">No Curriculums Created Yet</h3>
        <p class="text-xs text-slate-500 max-w-md mx-auto">
          Create a curriculum to split a course into small parts, or go straight to the Progress Tracker to log student/class progress using custom comments.
        </p>
        <div class="pt-2 flex justify-center gap-3">
          <button
            type="button"
            @click="showCreateModal = true"
            class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl shadow transition"
          >
            + Create Curriculum
          </button>
          <Link
            :href="route('curriculums.tracker')"
            class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold text-xs rounded-xl transition"
          >
            Track with Custom Comments
          </Link>
        </div>
      </div>
    </div>

    <!-- Create Curriculum Modal -->
    <div v-if="showCreateModal" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4 z-50 overflow-y-auto">
      <div class="bg-white rounded-2xl max-w-xl w-full p-6 shadow-2xl border border-slate-200 space-y-4 my-8">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
          <h3 class="text-base font-bold text-slate-900">Create Course Curriculum</h3>
          <button type="button" @click="showCreateModal = false" class="text-slate-400 hover:text-slate-700 font-bold">✕</button>
        </div>

        <form @submit.prevent="submitCreate" class="space-y-4 text-xs">
          <div>
            <label class="block font-bold text-slate-700 mb-1">Course *</label>
            <select
              v-model="form.course_id"
              required
              class="w-full px-3 py-2 border border-slate-300 rounded-xl bg-white font-semibold focus:border-emerald-500 focus:ring-emerald-500"
            >
              <option value="" disabled>Select a course...</option>
              <option v-for="c in courses" :key="c.id" :value="c.id">{{ c.name }} ({{ c.code }})</option>
            </select>
            <p v-if="form.errors.course_id" class="text-rose-600 mt-1">{{ form.errors.course_id }}</p>
          </div>

          <div>
            <label class="block font-bold text-slate-700 mb-1">Curriculum Title *</label>
            <input
              v-model="form.title"
              type="text"
              required
              placeholder="e.g. Level 1 Tajweed Track or Term 1 Syllabus"
              class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:border-emerald-500 focus:ring-emerald-500"
            />
            <p v-if="form.errors.title" class="text-rose-600 mt-1">{{ form.errors.title }}</p>
          </div>

          <div>
            <label class="block font-bold text-slate-700 mb-1">Description (Optional)</label>
            <textarea
              v-model="form.description"
              rows="2"
              placeholder="Brief overview of this curriculum track..."
              class="w-full px-3 py-2 border border-slate-300 rounded-xl focus:border-emerald-500 focus:ring-emerald-500"
            ></textarea>
          </div>

          <!-- Small Parts Builder -->
          <div class="p-4 bg-slate-50 rounded-xl border border-slate-200 space-y-3">
            <div class="flex items-center justify-between">
              <label class="font-bold text-slate-800">Divide into Small Parts</label>
              <button
                type="button"
                @click="addPartRow"
                class="px-2.5 py-1 bg-emerald-50 text-emerald-800 border border-emerald-200 rounded-lg font-bold hover:bg-emerald-100"
              >
                + Add Part
              </button>
            </div>

            <div v-for="(part, idx) in form.parts" :key="idx" class="flex items-center gap-2">
              <span class="w-6 text-center font-bold text-slate-500">{{ idx + 1 }}.</span>
              <input
                v-model="part.title"
                type="text"
                :placeholder="`Part ${idx + 1} title (e.g. Lesson ${idx + 1}: Makharij)`"
                class="flex-1 px-3 py-2 border border-slate-300 rounded-xl bg-white focus:border-emerald-500 focus:ring-emerald-500"
              />
              <button
                v-if="form.parts.length > 1"
                type="button"
                @click="removePartRow(idx)"
                class="p-2 text-rose-500 hover:text-rose-700 font-bold"
              >
                ✕
              </button>
            </div>
          </div>

          <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
            <button type="button" @click="showCreateModal = false" class="px-4 py-2 font-semibold text-slate-600 hover:bg-slate-100 rounded-xl">
              Cancel
            </button>
            <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl shadow-sm">
              {{ form.processing ? 'Saving...' : 'Save Curriculum' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>
