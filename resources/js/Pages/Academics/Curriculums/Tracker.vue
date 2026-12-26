<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import Pagination from '@/Components/Pagination.vue';

const props = defineProps({
  courses: {
    type: Array,
    default: () => [],
  },
  classes: {
    type: Array,
    default: () => [],
  },
  students: {
    type: Array,
    default: () => [],
  },
  logs: {
    type: Object,
    required: true,
  },
  filters: {
    type: Object,
    default: () => ({}),
  },
});

const page = usePage();
const trackingMode = ref('curriculum'); // 'curriculum' | 'custom'

const form = useForm({
  target_type: props.classes.length > 0 ? 'class' : 'student',
  student_id: props.students[0]?.id || '',
  class_group_id: props.classes[0]?.id || '',
  student_ids: [],
  course_id: props.courses[0]?.id || '',
  curriculum_id: '',
  curriculum_part_id: '',
  date: new Date().toISOString().split('T')[0],
  status: 'completed',
  custom_comment: '',
});

const selectedClass = computed(() => {
  return props.classes.find((c) => c.id === form.class_group_id) || null;
});

// Auto-select all enrolled students when switching class
watch(
  () => form.class_group_id,
  () => {
    if (selectedClass.value) {
      form.student_ids = selectedClass.value.students.map((s) => s.id);
      if (selectedClass.value.course_id) {
        form.course_id = selectedClass.value.course_id;
      }
    } else {
      form.student_ids = [];
    }
  },
  { immediate: true }
);

const availableCurriculums = computed(() => {
  const course = props.courses.find((c) => c.id === form.course_id);
  return course?.curriculums || [];
});

watch(
  () => availableCurriculums.value,
  (list) => {
    if (list.length > 0) {
      if (!list.find((c) => c.id === form.curriculum_id)) {
        form.curriculum_id = list[0].id;
      }
    } else {
      form.curriculum_id = '';
      form.curriculum_part_id = '';
    }
  },
  { immediate: true }
);

const availableParts = computed(() => {
  const curr = availableCurriculums.value.find((c) => c.id === form.curriculum_id);
  return curr?.parts || [];
});

watch(
  () => availableParts.value,
  (parts) => {
    if (parts.length > 0) {
      if (!parts.find((p) => p.id === form.curriculum_part_id)) {
        form.curriculum_part_id = parts[0].id;
      }
    } else {
      form.curriculum_part_id = '';
    }
  },
  { immediate: true }
);

const toggleStudentInClass = (id) => {
  const idx = form.student_ids.indexOf(id);
  if (idx > -1) {
    form.student_ids.splice(idx, 1);
  } else {
    form.student_ids.push(id);
  }
};

const submitProgress = () => {
  form
    .transform((data) => ({
      ...data,
      curriculum_id: trackingMode.value === 'curriculum' ? data.curriculum_id : null,
      curriculum_part_id: trackingMode.value === 'curriculum' ? data.curriculum_part_id : null,
    }))
    .post(route('curriculums.progress.store'), {
      preserveScroll: true,
      onSuccess: () => {
        form.custom_comment = '';
      },
    });
};

const getStatusBadge = (status) => {
  switch (status) {
    case 'completed':
      return 'bg-emerald-50 text-emerald-800 ring-emerald-600/20';
    case 'in_progress':
      return 'bg-amber-50 text-amber-800 ring-amber-600/20';
    case 'needs_review':
      return 'bg-rose-50 text-rose-800 ring-rose-600/20';
    default:
      return 'bg-slate-100 text-slate-700 ring-slate-600/20';
  }
};
</script>

<template>
  <Head title="Student & Class Progress Tracker - Beyan" />

  <div class="min-h-screen bg-slate-50/70 py-8 px-4 sm:px-6 lg:px-8">
    <div class="max-w-6xl mx-auto space-y-6">
      <div v-if="page.props.flash?.success" class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold">
        ✓ {{ page.props.flash.success }}
      </div>

      <!-- Header -->
      <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/90 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <nav class="flex items-center gap-2 text-xs font-medium text-slate-500 mb-1.5">
            <Link :href="route('curriculums.index')" class="hover:text-emerald-700 transition">Curriculums</Link>
            <span class="text-slate-300">/</span>
            <span class="text-slate-800 font-semibold">Progress Tracker</span>
          </nav>
          <h1 class="text-2xl font-bold tracking-tight text-slate-900">Student & Class Progress Tracker</h1>
          <p class="text-xs text-slate-500 mt-0.5">
            Track progress through a course curriculum's parts, or log custom comments anytime without a curriculum.
          </p>
        </div>

        <Link
          :href="route('curriculums.index')"
          class="px-4 py-2 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold text-xs rounded-xl shadow-2xs transition self-start sm:self-auto"
        >
          📑 Manage Curriculums
        </Link>
      </div>

      <!-- Progress Entry Form -->
      <form @submit.prevent="submitProgress" class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/90 space-y-5 text-xs">
        <!-- Row 1: Track By (Class vs Student) & Method (Curriculum vs Custom Comment) -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pb-4 border-b border-slate-100">
          <div>
            <label class="block font-bold text-slate-700 uppercase tracking-wider mb-2">1. Track Who?</label>
            <div class="grid grid-cols-2 gap-2">
              <button
                type="button"
                @click="form.target_type = 'class'"
                :class="[
                  'py-2.5 px-3 rounded-xl border font-bold transition',
                  form.target_type === 'class' ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'
                ]"
              >
                🏫 Whole Class
              </button>
              <button
                type="button"
                @click="form.target_type = 'student'"
                :class="[
                  'py-2.5 px-3 rounded-xl border font-bold transition',
                  form.target_type === 'student' ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'
                ]"
              >
                🎓 Single Student
              </button>
            </div>
          </div>

          <div>
            <label class="block font-bold text-slate-700 uppercase tracking-wider mb-2">2. Tracking Method</label>
            <div class="grid grid-cols-2 gap-2">
              <button
                type="button"
                @click="trackingMode = 'curriculum'"
                :class="[
                  'py-2.5 px-3 rounded-xl border font-bold transition',
                  trackingMode === 'curriculum' ? 'bg-slate-900 text-white border-slate-900 shadow-xs' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'
                ]"
              >
                📑 Curriculum Part
              </button>
              <button
                type="button"
                @click="trackingMode = 'custom'"
                :class="[
                  'py-2.5 px-3 rounded-xl border font-bold transition',
                  trackingMode === 'custom' ? 'bg-slate-900 text-white border-slate-900 shadow-xs' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'
                ]"
              >
                💬 Custom Comment Only
              </button>
            </div>
          </div>
        </div>

        <!-- Row 2: Target Picker (Class + Enrolled Roster OR Single Student) -->
        <div v-if="form.target_type === 'class'" class="space-y-3">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block font-bold text-slate-700 mb-1">Select Class *</label>
              <select
                v-model="form.class_group_id"
                required
                class="w-full px-3 py-2.5 border border-slate-300 rounded-xl bg-white font-semibold focus:border-emerald-500 focus:ring-emerald-500"
              >
                <option value="" disabled>Select a class...</option>
                <option v-for="c in classes" :key="c.id" :value="c.id">
                  {{ c.name }} ({{ c.students.length }} students)
                </option>
              </select>
              <p v-if="form.errors.class_group_id" class="text-rose-600 mt-1">{{ form.errors.class_group_id }}</p>
            </div>

            <div>
              <label class="block font-bold text-slate-700 mb-1">Date *</label>
              <input
                v-model="form.date"
                type="date"
                required
                class="w-full px-3 py-2.5 border border-slate-300 rounded-xl bg-white focus:border-emerald-500 focus:ring-emerald-500"
              />
            </div>
          </div>

          <div v-if="selectedClass && selectedClass.students.length > 0" class="p-3.5 bg-slate-50 rounded-xl border border-slate-200 space-y-2">
            <div class="flex items-center justify-between">
              <span class="font-bold text-slate-700">
                Students in {{ selectedClass.name }} ({{ form.student_ids.length }} / {{ selectedClass.students.length }} selected)
              </span>
              <button
                type="button"
                @click="form.student_ids = selectedClass.students.map((s) => s.id)"
                class="text-[11px] font-bold text-emerald-700 hover:underline"
              >
                Select All
              </button>
            </div>
            <div class="flex flex-wrap gap-2">
              <button
                v-for="st in selectedClass.students"
                :key="st.id"
                type="button"
                @click="toggleStudentInClass(st.id)"
                :class="[
                  'px-2.5 py-1 rounded-lg border text-[11px] font-semibold transition',
                  form.student_ids.includes(st.id)
                    ? 'bg-emerald-50 text-emerald-800 border-emerald-300'
                    : 'bg-white text-slate-400 border-slate-200 line-through'
                ]"
              >
                {{ form.student_ids.includes(st.id) ? '✓' : '✕' }} {{ st.full_name }}
              </button>
            </div>
          </div>
        </div>

        <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block font-bold text-slate-700 mb-1">Select Student *</label>
            <select
              v-model="form.student_id"
              required
              class="w-full px-3 py-2.5 border border-slate-300 rounded-xl bg-white font-semibold focus:border-emerald-500 focus:ring-emerald-500"
            >
              <option value="" disabled>Select student...</option>
              <option v-for="s in students" :key="s.id" :value="s.id">
                {{ s.full_name }} ({{ s.student_code }})
              </option>
            </select>
          </div>

          <div>
            <label class="block font-bold text-slate-700 mb-1">Date *</label>
            <input
              v-model="form.date"
              type="date"
              required
              class="w-full px-3 py-2.5 border border-slate-300 rounded-xl bg-white focus:border-emerald-500 focus:ring-emerald-500"
            />
          </div>
        </div>

        <!-- Row 3: Curriculum & Part Selection (if trackingMode === 'curriculum') -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div>
            <label class="block font-bold text-slate-700 mb-1">Course (Optional)</label>
            <select
              v-model="form.course_id"
              class="w-full px-3 py-2.5 border border-slate-300 rounded-xl bg-white font-semibold focus:border-emerald-500 focus:ring-emerald-500"
            >
              <option value="">Any / General</option>
              <option v-for="c in courses" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
          </div>

          <template v-if="trackingMode === 'curriculum'">
            <div>
              <label class="block font-bold text-slate-700 mb-1">Curriculum Track</label>
              <select
                v-model="form.curriculum_id"
                class="w-full px-3 py-2.5 border border-slate-300 rounded-xl bg-white font-semibold focus:border-emerald-500 focus:ring-emerald-500"
              >
                <option value="" v-if="availableCurriculums.length === 0">No curriculum prepared</option>
                <option v-for="curr in availableCurriculums" :key="curr.id" :value="curr.id">
                  {{ curr.title }}
                </option>
              </select>
            </div>

            <div>
              <label class="block font-bold text-slate-700 mb-1">Curriculum Part</label>
              <select
                v-model="form.curriculum_part_id"
                class="w-full px-3 py-2.5 border border-slate-300 rounded-xl bg-white font-semibold focus:border-emerald-500 focus:ring-emerald-500"
              >
                <option value="" v-if="availableParts.length === 0">No parts defined</option>
                <option v-for="p in availableParts" :key="p.id" :value="p.id">
                  {{ p.sort_order }}. {{ p.title }}
                </option>
              </select>
            </div>
          </template>
        </div>

        <div
          v-if="trackingMode === 'curriculum' && availableParts.length === 0"
          class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-medium"
        >
          No curriculum parts found for this course yet. You can still record progress right now by typing a <strong>Custom Progress Comment</strong> below!
        </div>

        <!-- Row 4: Status & Custom Comment -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-start">
          <div>
            <label class="block font-bold text-slate-700 mb-1.5">Progress Status *</label>
            <div class="grid grid-cols-2 gap-2">
              <button
                v-for="opt in [
                  { val: 'completed', label: '✓ Completed' },
                  { val: 'in_progress', label: 'In Progress' },
                  { val: 'needs_review', label: 'Needs Review' },
                  { val: 'not_started', label: 'Not Started' }
                ]"
                :key="opt.val"
                type="button"
                @click="form.status = opt.val"
                :class="[
                  'py-2 px-2.5 rounded-xl border font-bold transition text-[11px]',
                  form.status === opt.val
                    ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs'
                    : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'
                ]"
              >
                {{ opt.label }}
              </button>
            </div>
          </div>

          <div class="md:col-span-2">
            <label class="block font-bold text-slate-700 mb-1.5">
              Custom Progress Comment
              <span v-if="trackingMode === 'custom' || availableParts.length === 0" class="text-rose-600">*</span>
              <span v-else class="text-slate-400 font-normal">(Optional)</span>
            </label>
            <textarea
              v-model="form.custom_comment"
              rows="3"
              placeholder="e.g. Completed Unit 2 exercises; students mastered Madd rules and are ready for next week..."
              class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl bg-white focus:border-emerald-500 focus:ring-emerald-500"
            ></textarea>
            <p v-if="form.errors.custom_comment" class="text-rose-600 mt-1 font-medium">{{ form.errors.custom_comment }}</p>
          </div>
        </div>

        <div class="flex justify-end pt-2 border-t border-slate-100">
          <button
            type="submit"
            :disabled="form.processing"
            class="px-6 py-2.5 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.98] text-white font-bold rounded-xl shadow-sm transition disabled:opacity-50"
          >
            {{ form.processing ? 'Saving...' : 'Save Progress Entry' }}
          </button>
        </div>
      </form>

      <!-- Recent Progress Feed -->
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200/90 overflow-hidden">
        <div class="p-5 border-b border-slate-100">
          <h2 class="text-base font-bold text-slate-900">Recorded Progress History</h2>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-start text-xs border-collapse">
            <thead>
              <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-bold uppercase tracking-wider">
                <th class="p-3.5">Date</th>
                <th class="p-3.5">Student / Class</th>
                <th class="p-3.5">Course / Curriculum Part</th>
                <th class="p-3.5">Custom Comment</th>
                <th class="p-3.5">Status</th>
                <th class="p-3.5">Logged By</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="log in logs.data" :key="log.id" class="hover:bg-slate-50/70">
                <td class="p-3.5 text-slate-500 whitespace-nowrap">{{ log.date?.slice(0, 10) }}</td>
                <td class="p-3.5">
                  <div class="font-bold text-slate-900">{{ log.student?.full_name }}</div>
                  <div v-if="log.class_group" class="text-[10px] font-semibold text-emerald-700">{{ log.class_group.name }}</div>
                </td>
                <td class="p-3.5">
                  <div v-if="log.part" class="font-bold text-slate-900">
                    {{ log.part.sort_order }}. {{ log.part.title }}
                  </div>
                  <div v-else class="text-slate-400 italic">Custom Entry</div>
                  <div class="text-[10px] text-slate-500">
                    {{ log.course?.name || 'General' }}
                    <span v-if="log.curriculum"> · {{ log.curriculum.title }}</span>
                  </div>
                </td>
                <td class="p-3.5 text-slate-700 max-w-xs">
                  <span v-if="log.custom_comment">{{ log.custom_comment }}</span>
                  <span v-else class="text-slate-300">—</span>
                </td>
                <td class="p-3.5">
                  <span :class="['px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase ring-1 ring-inset', getStatusBadge(log.status)]">
                    {{ log.status?.replace('_', ' ') }}
                  </span>
                </td>
                <td class="p-3.5 text-slate-600">{{ log.recorder?.name || 'Teacher' }}</td>
              </tr>
              <tr v-if="!logs.data || logs.data.length === 0">
                <td colspan="6" class="p-8 text-center text-slate-400 italic">
                  No progress entries recorded yet.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-if="logs.links && logs.links.length > 3" class="p-4 border-t border-slate-100">
          <Pagination
            :links="logs.links"
            :from="logs.from"
            :to="logs.to"
            :total="logs.total"
          />
        </div>
      </div>
    </div>
  </div>
</template>
