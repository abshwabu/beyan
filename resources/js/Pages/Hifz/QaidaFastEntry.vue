<script setup>
import { computed, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';

const props = defineProps({
  students: {
    type: Array,
    default: () => [],
  },
  lessons: {
    type: Array,
    default: () => [],
  },
  last_entry: {
    type: Object,
    default: null,
  },
  completed_lessons: {
    type: Array,
    default: () => [],
  },
  selected_student_id: {
    type: String,
    default: '',
  },
});

const form = useForm({
  student_id: props.selected_student_id || (props.students[0]?.id || ''),
  entry_type: 'new_lesson',
  lesson_number: props.last_entry?.suggested_lesson || 1,
  line_or_page: '',
  lesson_completed: false,
  date: new Date().toISOString().split('T')[0],
  quality_rating: 'good',
  mistakes_count: 0,
  teacher_comment: '',
});

const selectedLesson = computed(() => {
  return props.lessons.find((l) => l.number === Number(form.lesson_number));
});

const isLessonCompleted = (lessonNum) => {
  return props.completed_lessons.includes(lessonNum);
};

const onStudentChange = () => {
  if (form.student_id) {
    router.get(
      route('qaida.fast-entry'),
      { student_id: form.student_id },
      { preserveState: true, preserveScroll: true }
    );
  }
};

watch(
  () => props.last_entry,
  (newEntry) => {
    if (newEntry) {
      form.lesson_number = newEntry.suggested_lesson || newEntry.lesson_number;
    } else {
      form.lesson_number = 1;
    }
  }
);

const applyContinueFromLast = () => {
  if (props.last_entry) {
    form.lesson_number = props.last_entry.suggested_lesson || props.last_entry.lesson_number;
  }
};

const commentTags = [
  'Letter Recognition',
  'Makhraj Practice',
  'Harakaat Clarity',
  'Sukoon Fluency',
  'Tashdeed Focus',
  'Ready for Next Lesson',
];

const appendTag = (tag) => {
  if (!form.teacher_comment) {
    form.teacher_comment = tag;
  } else if (!form.teacher_comment.includes(tag)) {
    form.teacher_comment += `, ${tag}`;
  }
};

const incrementMistakes = () => {
  form.mistakes_count++;
};

const decrementMistakes = () => {
  if (form.mistakes_count > 0) form.mistakes_count--;
};

const submit = () => {
  form.post(route('qaida.entries.store'));
};
</script>

<template>
  <Head title="Qaida Fast Entry - Beyan" />

  <div class="min-h-screen bg-slate-50/70 py-8 px-4 sm:px-6 lg:px-8" dir="ltr">
    <div class="max-w-3xl mx-auto space-y-6">
      <!-- Breadcrumbs & Header -->
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <nav class="flex items-center gap-2 text-xs font-medium text-slate-500 mb-1.5">
            <Link :href="route('qaida.index')" class="hover:text-emerald-700 transition-colors">
              Qaida Progress
            </Link>
            <span class="text-slate-300">/</span>
            <span class="text-slate-800 font-semibold">Fast Log (18 Lessons)</span>
          </nav>
          <h1 class="text-2xl font-bold tracking-tight text-slate-900 flex items-center gap-2.5">
            Qaida Fast Entry
            <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200">
              18 Lessons
            </span>
          </h1>
          <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
            Quickly track Noorani Qaida lessons, letter mastery, and readiness for Qur'an reading.
          </p>
        </div>

        <Link
          :href="route('qaida.index')"
          class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 shadow-2xs transition-all self-start sm:self-auto"
        >
          <span>&larr;</span>
          <span>Back to Qaida Log</span>
        </Link>
      </div>

      <form @submit.prevent="submit" class="space-y-6">
        <!-- 1. Student & Date -->
        <div class="bg-white p-6 sm:p-7 rounded-2xl shadow-xs border border-slate-200/90 space-y-5">
          <div class="flex items-center justify-between pb-3 border-b border-slate-100">
            <div class="flex items-center gap-3">
              <span class="flex items-center justify-center w-8 h-8 rounded-lg bg-emerald-50 text-emerald-700 font-bold text-xs border border-emerald-100">
                01
              </span>
              <div>
                <h2 class="text-base font-semibold text-slate-900">Student & Date</h2>
                <p class="text-xs text-slate-500">Select the student to load their completed Qaida lessons.</p>
              </div>
            </div>
            <span class="text-xs font-bold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-lg border border-emerald-200">
              {{ completed_lessons.length }} / 18 Completed
            </span>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                Student <span class="text-rose-500">*</span>
              </label>
              <select
                v-model="form.student_id"
                @change="onStudentChange"
                required
                class="block w-full rounded-lg border border-slate-300 text-sm px-3 py-2.5 bg-white font-medium text-slate-800 outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
              >
                <option value="" disabled>Select student...</option>
                <option v-for="s in students" :key="s.id" :value="s.id">
                  {{ s.full_name }} ({{ s.student_code }})
                </option>
              </select>
              <span v-if="form.errors.student_id" class="text-xs text-rose-600 mt-1 block">{{ form.errors.student_id }}</span>
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                Date <span class="text-rose-500">*</span>
              </label>
              <input
                v-model="form.date"
                type="date"
                required
                class="block w-full rounded-lg border border-slate-300 text-sm px-3 py-2.5 bg-white outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
              />
              <span v-if="form.errors.date" class="text-xs text-rose-600 mt-1 block">{{ form.errors.date }}</span>
            </div>
          </div>

          <div
            v-if="last_entry"
            class="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs"
          >
            <div class="text-emerald-900">
              Last recorded: <strong>Lesson {{ last_entry.lesson_number }}</strong>
              <span class="text-emerald-700">({{ last_entry.date }})</span>
              <span v-if="last_entry.lesson_completed" class="ml-1.5 px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[10px]">
                ✓ Passed
              </span>
            </div>
            <button
              type="button"
              @click="applyContinueFromLast"
              class="px-3 py-1.5 rounded-lg bg-white border border-emerald-300 text-emerald-800 font-bold hover:bg-emerald-100 transition self-start sm:self-auto"
            >
              Jump to Lesson {{ last_entry.suggested_lesson }}
            </button>
          </div>
        </div>

        <!-- 2. Entry Type -->
        <div class="bg-white p-6 sm:p-7 rounded-2xl shadow-xs border border-slate-200/90 space-y-5">
          <div class="flex items-center gap-3 pb-3 border-b border-slate-100">
            <span class="flex items-center justify-center w-8 h-8 rounded-lg bg-emerald-50 text-emerald-700 font-bold text-xs border border-emerald-100">
              02
            </span>
            <div>
              <h2 class="text-base font-semibold text-slate-900">Session Type</h2>
              <p class="text-xs text-slate-500">Choose whether the student is learning a new lesson, revising, or testing.</p>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <button
              type="button"
              @click="form.entry_type = 'new_lesson'"
              :class="[
                'p-4 rounded-xl border text-left transition-all active:scale-[0.98]',
                form.entry_type === 'new_lesson'
                  ? 'bg-emerald-50 border-emerald-500 ring-2 ring-emerald-500/20'
                  : 'bg-white border-slate-200 hover:bg-slate-50'
              ]"
            >
              <div class="font-bold text-sm text-slate-900">New Lesson</div>
              <p class="text-[11px] text-slate-500 mt-0.5">Learning new Qaida letters or rules</p>
            </button>

            <button
              type="button"
              @click="form.entry_type = 'revision'"
              :class="[
                'p-4 rounded-xl border text-left transition-all active:scale-[0.98]',
                form.entry_type === 'revision'
                  ? 'bg-amber-50 border-amber-500 ring-2 ring-amber-500/20'
                  : 'bg-white border-slate-200 hover:bg-slate-50'
              ]"
            >
              <div class="font-bold text-sm text-slate-900">Revision</div>
              <p class="text-[11px] text-slate-500 mt-0.5">Practicing & reinforcing lesson fluency</p>
            </button>

            <button
              type="button"
              @click="form.entry_type = 'test'"
              :class="[
                'p-4 rounded-xl border text-left transition-all active:scale-[0.98]',
                form.entry_type === 'test'
                  ? 'bg-indigo-50 border-indigo-500 ring-2 ring-indigo-500/20'
                  : 'bg-white border-slate-200 hover:bg-slate-50'
              ]"
            >
              <div class="font-bold text-sm text-slate-900">Lesson Test</div>
              <p class="text-[11px] text-slate-500 mt-0.5">Evaluation before moving to next lesson</p>
            </button>
          </div>
        </div>

        <!-- 3. Qaida Lesson Picker (1 to 18) -->
        <div class="bg-white p-6 sm:p-7 rounded-2xl shadow-xs border border-slate-200/90 space-y-5">
          <div class="flex items-center justify-between pb-3 border-b border-slate-100">
            <div class="flex items-center gap-3">
              <span class="flex items-center justify-center w-8 h-8 rounded-lg bg-emerald-50 text-emerald-700 font-bold text-xs border border-emerald-100">
                03
              </span>
              <div>
                <h2 class="text-base font-semibold text-slate-900">Qaida Lesson (1–18)</h2>
                <p class="text-xs text-slate-500">Tap any lesson number or select from the list below.</p>
              </div>
            </div>
          </div>

          <!-- Interactive 18-Lesson Grid -->
          <div class="grid grid-cols-6 sm:grid-cols-9 gap-2">
            <button
              v-for="l in lessons"
              :key="l.number"
              type="button"
              @click="form.lesson_number = l.number"
              :title="l.title"
              :class="[
                'relative py-2.5 px-1 rounded-xl border text-xs font-bold transition-all active:scale-95 flex flex-col items-center justify-center',
                Number(form.lesson_number) === l.number
                  ? 'bg-emerald-600 text-white border-emerald-600 shadow-sm ring-2 ring-emerald-600/30'
                  : isLessonCompleted(l.number)
                    ? 'bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100'
                    : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'
              ]"
            >
              <span>{{ l.number }}</span>
              <span
                v-if="isLessonCompleted(l.number)"
                class="text-[9px] leading-none mt-0.5"
                :class="Number(form.lesson_number) === l.number ? 'text-emerald-100' : 'text-emerald-600'"
              >
                ✓
              </span>
            </button>
          </div>

          <!-- Selected Lesson Info Card -->
          <div v-if="selectedLesson" class="p-4 rounded-xl bg-slate-50 border border-slate-200/90 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
              <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">
                Selected Lesson {{ selectedLesson.number }} of 18
              </div>
              <div class="text-sm font-bold text-slate-900 mt-0.5">{{ selectedLesson.title }}</div>
            </div>
            <div class="text-base font-arabic font-bold text-slate-800" dir="rtl">
              {{ selectedLesson.arabic }}
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-center">
            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">
                Page / Lines Covered (Optional)
              </label>
              <input
                v-model="form.line_or_page"
                type="text"
                placeholder="e.g. Page 3, Lines 1-4 or Full Lesson"
                class="block w-full rounded-lg border border-slate-300 text-sm px-3 py-2.5 bg-white outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20"
              />
            </div>

            <div class="pt-2 sm:pt-5">
              <label class="flex items-center gap-3 p-3 rounded-xl border border-slate-200 bg-slate-50/70 cursor-pointer hover:bg-emerald-50/50 transition">
                <input
                  v-model="form.lesson_completed"
                  type="checkbox"
                  class="rounded text-emerald-600 focus:ring-emerald-500 border-slate-300 w-4 h-4"
                />
                <div>
                  <div class="text-xs font-bold text-slate-900">Mark Lesson Completed (Pass)</div>
                  <div class="text-[11px] text-slate-500">Auto-advances student to Lesson {{ Math.min(18, Number(form.lesson_number) + 1) }} next time</div>
                </div>
              </label>
            </div>
          </div>
        </div>

        <!-- 4. Assessment, Mistakes & Notes -->
        <div class="bg-white p-6 sm:p-7 rounded-2xl shadow-xs border border-slate-200/90 space-y-5">
          <div class="flex items-center gap-3 pb-3 border-b border-slate-100">
            <span class="flex items-center justify-center w-8 h-8 rounded-lg bg-emerald-50 text-emerald-700 font-bold text-xs border border-emerald-100">
              04
            </span>
            <div>
              <h2 class="text-base font-semibold text-slate-900">Assessment & Notes</h2>
              <p class="text-xs text-slate-500">Rate reading accuracy, count mistakes, and add brief feedback.</p>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-2">
                Reading Quality
              </label>
              <div class="grid grid-cols-2 gap-2">
                <button
                  v-for="opt in [
                    { val: 'excellent', label: 'Excellent' },
                    { val: 'very_good', label: 'Very Good' },
                    { val: 'good', label: 'Good' },
                    { val: 'needs_practice', label: 'Needs Practice' }
                  ]"
                  :key="opt.val"
                  type="button"
                  @click="form.quality_rating = opt.val"
                  :class="[
                    'py-2 px-3 rounded-xl border text-xs font-bold transition-all active:scale-[0.98]',
                    form.quality_rating === opt.val
                      ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs'
                      : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'
                  ]"
                >
                  {{ opt.label }}
                </button>
              </div>
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-2">
                Mistakes Count
              </label>
              <div class="flex items-center gap-3">
                <button
                  type="button"
                  @click="decrementMistakes"
                  class="w-10 h-10 rounded-xl bg-slate-100 hover:bg-slate-200 active:scale-95 text-slate-700 font-bold text-base flex items-center justify-center transition"
                >
                  −
                </button>
                <input
                  v-model.number="form.mistakes_count"
                  type="number"
                  min="0"
                  class="w-20 text-center rounded-xl border border-slate-300 text-base font-black text-slate-900 py-2"
                />
                <button
                  type="button"
                  @click="incrementMistakes"
                  class="w-10 h-10 rounded-xl bg-slate-100 hover:bg-slate-200 active:scale-95 text-slate-700 font-bold text-base flex items-center justify-center transition"
                >
                  +
                </button>
              </div>
            </div>

            <div class="sm:col-span-2 space-y-2">
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider">
                Teacher Notes / Feedback
              </label>
              <input
                v-model="form.teacher_comment"
                type="text"
                placeholder="e.g. Clear pronunciation of heavy letters (Tafkheem)..."
                class="block w-full rounded-xl border border-slate-300 text-xs sm:text-sm px-3.5 py-2.5 outline-none focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 bg-white"
              />
              <div class="flex items-center gap-1.5 flex-wrap">
                <button
                  v-for="tag in commentTags"
                  :key="tag"
                  type="button"
                  @click="appendTag(tag)"
                  class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-emerald-50 hover:text-emerald-800 text-[11px] font-medium text-slate-600 border border-slate-200/80 transition"
                >
                  + {{ tag }}
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Submit Bar -->
        <div class="bg-white p-4 sm:p-5 rounded-2xl shadow-xs border border-slate-200/90 flex items-center justify-between gap-4">
          <Link
            :href="route('qaida.index')"
            class="px-4 py-2.5 text-xs sm:text-sm font-semibold text-slate-600 hover:text-slate-800 hover:bg-slate-100 rounded-xl transition-all"
          >
            Cancel
          </Link>

          <button
            type="submit"
            :disabled="form.processing"
            class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 active:scale-[0.98] px-6 sm:px-8 py-2.5 text-xs sm:text-sm font-bold text-white shadow-xs transition-all disabled:opacity-50"
          >
            <span>{{ form.processing ? 'Saving...' : 'Record Qaida Entry' }}</span>
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
