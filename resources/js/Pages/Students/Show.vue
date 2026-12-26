<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm, usePage, router } from '@inertiajs/vue3';

const props = defineProps({
  student: {
    type: Object,
    required: true,
  },
  feePlans: {
    type: Array,
    default: () => [],
  },
  classGroups: {
    type: Array,
    default: () => [],
  },
  attendance: {
    type: Object,
    default: () => ({
      summary: {
        attended_count: 0,
        total_records: 0,
        present_count: 0,
        late_count: 0,
        absent_count: 0,
        excused_count: 0,
        attendance_percentage: 0,
      },
      records: [],
      start_date: '',
      end_date: '',
    }),
  },
});

const statusPriority = { present: 4, late: 3, excused: 2, absent: 1 };
const statusLabel = { present: 'Present', late: 'Late', excused: 'Excused', absent: 'Absent' };

const formatLocalYmd = (d) => {
  const y = d.getFullYear();
  const m = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${y}-${m}-${day}`;
};

const attendanceGrid = computed(() => {
  const recordsMap = {};
  for (const rec of props.attendance?.records || []) {
    if (!rec.date) continue;
    const prev = recordsMap[rec.date];
    if (!prev || (statusPriority[rec.status] || 0) > (statusPriority[prev.status] || 0)) {
      recordsMap[rec.date] = rec;
    }
  }

  const endStr = props.attendance?.end_date || formatLocalYmd(new Date());
  const startStr = props.attendance?.start_date;
  const startDate = startStr ? new Date(`${startStr}T00:00:00`) : (() => {
    const d = new Date(`${endStr}T00:00:00`);
    d.setDate(d.getDate() - 25 * 7 - d.getDay());
    return d;
  })();

  const weeks = [];
  const monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  let lastMonth = -1;

  for (let w = 0; w < 26; w++) {
    const days = [];
    let monthLabel = '';
    for (let d = 0; d < 7; d++) {
      const cur = new Date(startDate);
      cur.setDate(startDate.getDate() + w * 7 + d);
      const ymd = formatLocalYmd(cur);
      const isFuture = ymd > endStr;
      const rec = recordsMap[ymd] || null;

      if (d === 0 && cur.getMonth() !== lastMonth && !isFuture) {
        monthLabel = monthNames[cur.getMonth()];
        lastMonth = cur.getMonth();
      }

      days.push({
        date: ymd,
        isFuture,
        status: rec?.status || null,
        tooltip: isFuture
          ? ''
          : `${ymd}: ${rec ? statusLabel[rec.status] || rec.status : 'No session recorded'}`,
      });
    }
    weeks.push({ index: w, monthLabel, days });
  }

  return weeks;
});

const getAttendanceCellClass = (day) => {
  if (day.isFuture) return 'bg-transparent';
  switch (day.status) {
    case 'present':
      return 'bg-emerald-500 ring-1 ring-emerald-600/20';
    case 'late':
      return 'bg-amber-400 ring-1 ring-amber-500/20';
    case 'excused':
      return 'bg-sky-400 ring-1 ring-sky-500/20';
    case 'absent':
      return 'bg-rose-400 ring-1 ring-rose-500/20';
    default:
      return 'bg-slate-100 ring-1 ring-slate-200/70';
  }
};

const page = usePage();
const can = (perm) => {
  if (page.props.auth?.user?.is_owner) return true;
  return (page.props.auth?.permissions || []).includes(perm);
};
const canEdit = computed(() => can('students:edit'));
const canDelete = computed(() => can('students:delete'));
const canManageFees = computed(() => can('finance:manage-fees'));
const currency = computed(() => page.props.tenant?.currency || 'ETB');

const showStatusModal = ref(false);
const showTransferModal = ref(false);
const showUploadModal = ref(false);
const showFeePlanModal = ref(false);
const showDiscountModal = ref(false);

const discountForm = useForm({
  fee_plan_id: props.student.fee_plan_id || '',
  discount_type: 'percentage',
  value: 10,
  reason: '',
});

const submitDiscount = () => {
  const payload = {
    ...discountForm.data(),
    fee_plan_id: discountForm.fee_plan_id || null,
    value: discountForm.discount_type === 'fixed' ? Math.round(Number(discountForm.value) * 100) : Number(discountForm.value),
  };
  discountForm
    .transform(() => payload)
    .post(route('finance.students.discounts.store', props.student.id), {
      preserveScroll: true,
      onSuccess: () => {
        showDiscountModal.value = false;
        discountForm.reset('reason');
      },
    });
};

const deleteStudent = () => {
  if (confirm(`Are you sure you want to delete student "${props.student.full_name || props.student.name}"?`)) {
    router.delete(route('students.delete', props.student.id));
  }
};

const feePlanForm = useForm({
  fee_plan_id: props.student.fee_plan_id || '',
});

const submitFeePlan = () => {
  feePlanForm
    .transform((data) => ({
      fee_plan_id: data.fee_plan_id || null,
    }))
    .put(route('students.update', props.student.id), {
      preserveScroll: true,
      onSuccess: () => {
        showFeePlanModal.value = false;
      },
    });
};

const statusForm = useForm({
  status: props.student.status,
  reason: '',
  effective_date: new Date().toISOString().slice(0, 10),
});

const transferForm = useForm({
  class_group_id: props.student.class_groups?.[0]?.id || '',
  transfer_date: new Date().toISOString().slice(0, 10),
  notes: '',
});

const uploadForm = useForm({
  title: '',
  document: null,
});

const submitStatusChange = () => {
  statusForm.post(route('students.status', props.student.id), {
    onSuccess: () => {
      showStatusModal.value = false;
      statusForm.reset('reason');
    },
  });
};

const submitTransfer = () => {
  transferForm.post(route('students.transfer', props.student.id), {
    onSuccess: () => {
      showTransferModal.value = false;
      transferForm.reset();
    },
  });
};

const submitUpload = () => {
  uploadForm.post(route('students.documents.upload', props.student.id), {
    onSuccess: () => {
      showUploadModal.value = false;
      uploadForm.reset();
    },
  });
};

const deleteDoc = (docId) => {
  if (confirm('Are you sure you want to delete this document?')) {
    router.delete(route('students.documents.delete', [props.student.id, docId]));
  }
};

const getStatusBadgeClass = (s) => {
  switch (s) {
    case 'active':
      return 'bg-emerald-50 text-emerald-700 ring-emerald-600/20';
    case 'inactive':
      return 'bg-gray-50 text-gray-700 ring-gray-600/20';
    case 'suspended':
      return 'bg-amber-50 text-amber-700 ring-amber-600/20';
    case 'withdrawn':
      return 'bg-rose-50 text-rose-700 ring-rose-600/20';
    case 'graduated':
      return 'bg-blue-50 text-blue-700 ring-blue-600/20';
    default:
      return 'bg-gray-50 text-gray-700 ring-gray-600/20';
  }
};
</script>

<template>
  <Head :title="`${student.full_name || student.name} - Profile`" />

  <div class="min-h-screen bg-slate-50/70 py-8 px-4 sm:px-6 lg:px-8">
    <div class="max-w-6xl mx-auto space-y-6">
      <!-- Breadcrumbs & Header -->
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <div class="flex items-center space-x-2 text-xs font-medium text-slate-500 mb-1.5">
            <Link :href="route('students.index')" class="hover:text-emerald-700 transition-colors">Students</Link>
            <span class="text-slate-300">/</span>
            <span class="text-slate-800 font-semibold">{{ student.student_code || student.admission_number }}</span>
          </div>
          <div class="flex items-center space-x-3">
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">{{ student.full_name || student.name }}</h1>
            <span
              :class="[
                'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset capitalize',
                getStatusBadgeClass(student.status)
              ]"
            >
              {{ student.status }}
            </span>
          </div>
        </div>

        <div class="flex flex-wrap gap-2">
          <button
            v-if="canEdit"
            @click="showStatusModal = true"
            class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700 shadow-sm hover:bg-slate-50 active:scale-[0.98] transition-all"
          >
            Change Status
          </button>
          <button
            v-if="canEdit"
            @click="showTransferModal = true"
            class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700 shadow-sm hover:bg-slate-50 active:scale-[0.98] transition-all"
          >
            Transfer Class
          </button>
          <button
            v-if="canEdit"
            @click="showUploadModal = true"
            class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700 shadow-sm hover:bg-slate-50 active:scale-[0.98] transition-all"
          >
            Upload Document
          </button>
          <Link
            :href="route('hifz.student.profile', student.id)"
            class="px-3.5 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-xs font-bold text-emerald-800 shadow-sm hover:bg-emerald-100 active:scale-[0.98] transition-all flex items-center gap-1.5"
          >
            <span>📖</span> Qur'an Profile
          </Link>
          <Link
            v-if="canEdit"
            :href="route('students.edit', student.id)"
            class="px-4 py-2 rounded-xl bg-emerald-600 text-xs font-bold text-white shadow-sm hover:bg-emerald-700 active:scale-[0.98] transition-all"
          >
            Edit Profile
          </Link>
          <button
            v-if="canDelete"
            type="button"
            @click="deleteStudent"
            class="px-3.5 py-2 rounded-xl bg-rose-50 border border-rose-200 text-xs font-bold text-rose-700 shadow-sm hover:bg-rose-100 active:scale-[0.98] transition-all"
          >
            Delete
          </button>
        </div>
      </div>

      <!-- Main Layout: 2 Columns -->
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Left: Summary & Guardians -->
        <div class="space-y-6 lg:col-span-1">
          <!-- Student Details Card -->
          <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/90 space-y-4">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-700 border-b border-slate-100 pb-2">Student Profile</h2>
            <dl class="divide-y divide-slate-100 text-xs space-y-2">
              <div class="pt-2 flex justify-between">
                <dt class="text-slate-500 font-medium">Student Code</dt>
                <dd class="font-mono font-semibold text-slate-900">{{ student.student_code || student.admission_number }}</dd>
              </div>
              <div class="pt-2 flex justify-between">
                <dt class="text-slate-500 font-medium">Gender</dt>
                <dd class="capitalize font-medium text-slate-900">{{ student.gender }}</dd>
              </div>
              <div class="pt-2 flex justify-between">
                <dt class="text-slate-500 font-medium">Date of Birth</dt>
                <dd class="text-slate-900 font-medium">{{ student.date_of_birth || 'Not specified' }}</dd>
              </div>
              <div class="pt-2 flex justify-between">
                <dt class="text-slate-500 font-medium">Admission Date</dt>
                <dd class="text-slate-900 font-medium">{{ student.admission_date || 'N/A' }}</dd>
              </div>
              <div class="pt-2 flex justify-between">
                <dt class="text-slate-500 font-medium">Current Class</dt>
                <dd class="font-bold text-emerald-700">{{ student.class_groups?.[0]?.name || student.current_enrollment?.class_name || 'Unassigned' }}</dd>
              </div>
              <div class="pt-2 flex justify-between items-center gap-2">
                <dt class="text-slate-500 font-medium">Tuition Fee Plan</dt>
                <dd class="text-end">
                  <span v-if="student.fee_plan" class="font-bold text-slate-900 block">
                    {{ student.fee_plan.name }}
                    <span class="text-[11px] font-normal text-slate-500">
                      ({{ ((student.fee_plan.amount || 0) / 100).toLocaleString('en-US', { minimumFractionDigits: 2 }) }} {{ student.fee_plan.currency || 'ETB' }})
                    </span>
                  </span>
                  <span v-else class="text-slate-400 italic">Not assigned</span>
                  <button
                    v-if="canEdit || canManageFees"
                    type="button"
                    @click="showFeePlanModal = true"
                    class="text-[11px] font-bold text-emerald-700 hover:underline mt-0.5"
                  >
                    {{ student.fee_plan ? 'Change Plan' : '+ Assign Plan' }}
                  </button>
                </dd>
              </div>
              <div v-if="student.contact?.phone" class="pt-2 flex justify-between">
                <dt class="text-slate-500 font-medium">Phone</dt>
                <dd class="font-mono text-slate-900 font-medium">{{ student.contact.phone }}</dd>
              </div>
              <div v-if="student.contact?.email" class="pt-2 flex justify-between">
                <dt class="text-slate-500 font-medium">Email</dt>
                <dd class="text-slate-900 font-medium">{{ student.contact.email }}</dd>
              </div>
              <div v-if="student.contact?.address" class="pt-2 flex justify-between gap-2">
                <dt class="text-slate-500 font-medium shrink-0">Address</dt>
                <dd class="text-slate-900 font-medium text-end">{{ student.contact.address }}</dd>
              </div>
            </dl>
          </div>

          <!-- Discounts Card -->
          <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/90 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-2">
              <h2 class="text-xs font-bold uppercase tracking-wider text-slate-700">Scholarships & Discounts</h2>
              <button
                v-if="canManageFees"
                type="button"
                @click="showDiscountModal = true"
                class="text-[11px] font-bold text-emerald-700 hover:underline"
              >
                + Add Discount
              </button>
            </div>
            <div v-if="student.discounts && student.discounts.length > 0" class="space-y-2.5 text-xs">
              <div
                v-for="disc in student.discounts"
                :key="disc.id"
                class="p-3 bg-emerald-50/60 rounded-xl border border-emerald-100 flex items-center justify-between gap-2"
              >
                <div>
                  <div class="font-bold text-emerald-900">
                    {{ disc.discount_type === 'percentage' ? `${disc.value}% Off` : `${((disc.value || 0) / 100).toLocaleString('en-US', { minimumFractionDigits: 2 })} ${currency} Off` }}
                  </div>
                  <div class="text-[11px] text-slate-600">{{ disc.reason || 'Tuition discount' }}</div>
                  <div v-if="disc.fee_plan?.name" class="text-[10px] text-emerald-700 font-semibold">Plan: {{ disc.fee_plan.name }}</div>
                </div>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-white text-emerald-800 border border-emerald-200">
                  {{ disc.is_active === false ? 'Inactive' : 'Active' }}
                </span>
              </div>
            </div>
            <div v-else class="text-xs text-slate-400 italic py-2">No discounts applied.</div>
          </div>

          <!-- Guardians Card -->
          <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/90 space-y-4">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-700 border-b border-slate-100 pb-2">Guardians</h2>
            <div v-if="student.guardians && student.guardians.length > 0" class="space-y-3">
              <div
                v-for="g in student.guardians"
                :key="g.id"
                class="p-4 bg-slate-50 rounded-xl border border-slate-200/80 text-xs space-y-1.5"
              >
                <div class="flex items-center justify-between">
                  <span class="font-bold text-slate-900">{{ g.full_name }}</span>
                  <span
                    v-if="g.pivot?.is_primary"
                    class="bg-emerald-100 text-emerald-800 px-2 py-0.5 rounded-full text-[10px] font-bold"
                  >
                    Primary
                  </span>
                </div>
                <div class="text-slate-600">Relationship: <span class="capitalize font-semibold text-slate-800">{{ g.pivot?.relationship_type || 'Guardian' }}</span></div>
                <div v-if="g.phone" class="text-slate-600">Phone: <span class="font-medium text-slate-800">{{ g.phone }}</span></div>
                <div v-if="g.email" class="text-slate-600">Email: <span class="font-medium text-slate-800">{{ g.email }}</span></div>
                <div v-if="g.user_id" class="text-[11px] text-emerald-700 font-semibold pt-1">✓ Portal Account Active</div>
              </div>
            </div>
            <div v-else class="text-xs text-slate-400 italic py-2">No guardians linked to this student.</div>
          </div>
        </div>

        <!-- Right: Attendance, Enrollment History, Status History & Documents -->
        <div class="space-y-6 lg:col-span-2">
          <!-- Attendance Activity (GitHub-style Heatmap) -->
          <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/90 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
              <div>
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-700">Attendance Activity</h2>
                <p class="text-[11px] text-slate-400 mt-0.5">Last 26 weeks daily attendance</p>
              </div>
              <div class="flex items-center gap-2">
                <span class="font-mono text-sm font-black text-slate-900 bg-slate-100 border border-slate-200 px-3 py-1 rounded-xl">
                  {{ attendance.summary?.attended_count || 0 }} / {{ attendance.summary?.total_records || 0 }}
                </span>
                <span
                  :class="[
                    'px-2.5 py-1 rounded-xl text-xs font-bold border',
                    (attendance.summary?.attendance_percentage || 0) >= 80
                      ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                      : (attendance.summary?.attendance_percentage || 0) >= 50
                        ? 'bg-amber-50 text-amber-700 border-amber-200'
                        : 'bg-slate-50 text-slate-600 border-slate-200'
                  ]"
                >
                  {{ Math.round(attendance.summary?.attendance_percentage || 0) }}%
                </span>
              </div>
            </div>

            <!-- Commit-style Grid -->
            <div class="overflow-x-auto pb-1">
              <div class="inline-flex gap-2 items-end">
                <!-- Weekday labels -->
                <div class="grid grid-rows-7 gap-1 text-[10px] font-medium text-slate-400 pr-1 pb-0.5">
                  <span class="h-3 leading-3"></span>
                  <span class="h-3 leading-3">Mon</span>
                  <span class="h-3 leading-3"></span>
                  <span class="h-3 leading-3">Wed</span>
                  <span class="h-3 leading-3"></span>
                  <span class="h-3 leading-3">Fri</span>
                  <span class="h-3 leading-3"></span>
                </div>

                <!-- Weeks columns -->
                <div class="space-y-1">
                  <div class="flex gap-1 text-[10px] font-medium text-slate-400 h-4">
                    <div v-for="week in attendanceGrid" :key="`m-${week.index}`" class="w-3 shrink-0 overflow-visible whitespace-nowrap">
                      {{ week.monthLabel }}
                    </div>
                  </div>
                  <div class="flex gap-1">
                    <div v-for="week in attendanceGrid" :key="week.index" class="grid grid-rows-7 gap-1">
                      <div
                        v-for="day in week.days"
                        :key="day.date"
                        :title="day.tooltip"
                        :class="['w-3 h-3 rounded-[3px] transition-transform hover:scale-125', getAttendanceCellClass(day)]"
                      ></div>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- Breakdown & Legend -->
            <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100 text-[11px] text-slate-500">
              <div class="flex flex-wrap items-center gap-3 font-medium">
                <span>Present: <strong class="text-emerald-700">{{ attendance.summary?.present_count || 0 }}</strong></span>
                <span>Late: <strong class="text-amber-600">{{ attendance.summary?.late_count || 0 }}</strong></span>
                <span>Excused: <strong class="text-sky-600">{{ attendance.summary?.excused_count || 0 }}</strong></span>
                <span>Absent: <strong class="text-rose-600">{{ attendance.summary?.absent_count || 0 }}</strong></span>
              </div>
              <div class="flex items-center gap-2">
                <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-[2px] bg-slate-100 ring-1 ring-slate-200"></span> None</span>
                <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-[2px] bg-emerald-500"></span> Present</span>
                <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-[2px] bg-amber-400"></span> Late</span>
                <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-[2px] bg-sky-400"></span> Excused</span>
                <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-[2px] bg-rose-400"></span> Absent</span>
              </div>
            </div>
          </div>

          <!-- Class Enrollment History (Effective-dated) -->
          <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/90 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-2">
              <h2 class="text-xs font-bold uppercase tracking-wider text-slate-700">Class Enrollment History</h2>
              <span class="text-xs text-slate-400">Never deleted • Effective dated</span>
            </div>
            <div class="overflow-x-auto">
              <table class="min-w-full divide-y divide-slate-100 text-xs text-start">
                <thead class="text-slate-600 font-bold bg-slate-50">
                  <tr>
                    <th class="py-2.5 px-3 rounded-l-lg">Class</th>
                    <th class="py-2.5 px-3">Start Date</th>
                    <th class="py-2.5 px-3">End Date</th>
                    <th class="py-2.5 px-3 text-end rounded-r-lg">Status</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                  <tr
                    v-for="enr in (student.class_enrollments && student.class_enrollments.length > 0 ? student.class_enrollments : student.enrollments)"
                    :key="enr.id"
                    class="hover:bg-slate-50/60 transition-colors"
                  >
                    <td class="py-3 px-3 font-bold text-slate-900">{{ enr.class_group?.name || enr.class_name }}</td>
                    <td class="py-3 px-3 text-slate-600 font-medium">{{ enr.start_date }}</td>
                    <td class="py-3 px-3 text-slate-600 font-medium">{{ enr.end_date || 'Present' }}</td>
                    <td class="py-3 px-3 text-end">
                      <span
                        :class="[
                          'px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase',
                          enr.status === 'current' || enr.status === 'enrolled' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600'
                        ]"
                      >
                        {{ enr.status }}
                      </span>
                    </td>
                  </tr>
                  <tr v-if="(!student.class_enrollments || student.class_enrollments.length === 0) && (!student.enrollments || student.enrollments.length === 0)">
                    <td colspan="4" class="py-6 text-center text-slate-400 italic">No enrollment history records found.</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- Documents (Private Storage) -->
          <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/90 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-2">
              <h2 class="text-xs font-bold uppercase tracking-wider text-slate-700">Documents</h2>
              <span class="text-xs text-slate-400">Private tenant storage</span>
            </div>
            <div v-if="student.documents && student.documents.length > 0" class="divide-y divide-slate-100">
              <div
                v-for="doc in student.documents"
                :key="doc.id"
                class="py-3 flex items-center justify-between text-xs"
              >
                <div>
                  <p class="font-bold text-slate-900">{{ doc.title }}</p>
                  <p class="text-[11px] text-slate-400 mt-0.5">
                    {{ doc.file_name }} • {{ (doc.file_size / 1024).toFixed(1) }} KB • {{ doc.created_at?.slice(0, 10) }}
                  </p>
                </div>
                <div class="flex items-center space-x-3">
                  <a
                    :href="route('students.documents.download', [student.id, doc.id])"
                    class="text-emerald-700 hover:text-emerald-800 font-bold transition-colors"
                  >
                    Download
                  </a>
                  <button
                    v-if="canEdit"
                    @click="deleteDoc(doc.id)"
                    class="text-rose-600 hover:text-rose-700 font-bold transition-colors"
                  >
                    Delete
                  </button>
                </div>
              </div>
            </div>
            <div v-else class="text-xs text-slate-400 italic py-4 text-center">No documents uploaded.</div>
          </div>

          <!-- Status History Log -->
          <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/90 space-y-4">
            <div class="border-b border-slate-100 pb-2">
              <h2 class="text-xs font-bold uppercase tracking-wider text-slate-700">Status Change Log</h2>
            </div>
            <div v-if="student.status_histories && student.status_histories.length > 0" class="space-y-2.5">
              <div
                v-for="hist in student.status_histories"
                :key="hist.id"
                class="p-4 bg-slate-50 rounded-xl border border-slate-200/80 text-xs space-y-1"
              >
                <div class="flex items-center justify-between">
                  <span class="font-semibold text-slate-900">
                    Changed from <span class="capitalize text-slate-600">{{ hist.previous_status }}</span> → <span class="capitalize font-bold text-emerald-700">{{ hist.new_status }}</span>
                  </span>
                  <span class="text-slate-400 text-[11px]">{{ hist.effective_date }}</span>
                </div>
                <p class="text-slate-600 italic">"{{ hist.reason }}"</p>
                <p v-if="hist.changed_by" class="text-[10px] text-slate-400">By: {{ hist.changed_by.name }}</p>
              </div>
            </div>
            <div v-else class="text-xs text-slate-400 italic py-4 text-center">No status changes recorded.</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Modals -->
    <!-- Status Change Modal -->
    <div v-if="showStatusModal" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4 z-50">
      <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 space-y-4">
        <h3 class="text-base font-bold text-slate-900">Change Student Status</h3>
        <form @submit.prevent="submitStatusChange" class="space-y-4">
          <div v-if="Object.keys(statusForm.errors).length > 0" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-800 space-y-0.5">
            <p v-for="(msg, field) in statusForm.errors" :key="field" class="font-medium">{{ msg }}</p>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-700">New Status</label>
            <select v-model="statusForm.status" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-emerald-500 focus:ring-emerald-500">
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
              <option value="suspended">Suspended</option>
              <option value="withdrawn">Withdrawn</option>
              <option value="graduated">Graduated</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-700">Effective Date</label>
            <input v-model="statusForm.effective_date" type="date" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-emerald-500 focus:ring-emerald-500" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-700">Reason *</label>
            <textarea
              v-model="statusForm.reason"
              required
              rows="3"
              placeholder="e.g. Relocated to another city or Completed Hifz program"
              class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-emerald-500 focus:ring-emerald-500"
            ></textarea>
          </div>
          <div class="flex justify-end space-x-2 pt-2">
            <button type="button" @click="showStatusModal = false" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-900 rounded-xl hover:bg-slate-100 transition-colors">Cancel</button>
            <button type="submit" :disabled="statusForm.processing" class="px-4 py-2 text-xs font-bold rounded-xl bg-emerald-600 text-white hover:bg-emerald-700 active:scale-[0.98] transition-all shadow-sm">Save Status</button>
          </div>
        </form>
      </div>
    </div>

    <!-- Class Transfer Modal -->
    <div v-if="showTransferModal" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4 z-50">
      <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 space-y-4">
        <h3 class="text-base font-bold text-slate-900">Transfer Student Class</h3>
        <form @submit.prevent="submitTransfer" class="space-y-4">
          <div>
            <div class="flex items-center justify-between mb-1">
              <label class="block text-xs font-bold text-slate-700">New Class Group *</label>
              <Link :href="route('classes.index')" class="text-[11px] font-bold text-emerald-700 hover:underline">Manage Classes</Link>
            </div>
            <select
              v-model="transferForm.class_group_id"
              required
              class="mt-1 block w-full rounded-xl border-slate-300 text-sm bg-white focus:border-emerald-500 focus:ring-emerald-500"
            >
              <option value="" disabled>Select a class group...</option>
              <option v-for="cg in classGroups" :key="cg.id" :value="cg.id">
                {{ cg.name }}{{ cg.course?.name ? ` — ${cg.course.name}` : '' }}
              </option>
            </select>
            <span v-if="transferForm.errors.class_group_id" class="text-xs text-rose-600 mt-1 block">{{ transferForm.errors.class_group_id }}</span>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-700">Transfer Effective Date</label>
            <input v-model="transferForm.transfer_date" type="date" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-emerald-500 focus:ring-emerald-500" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-700">Notes</label>
            <textarea v-model="transferForm.notes" rows="2" placeholder="e.g. Passed Level 1 evaluation" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-emerald-500 focus:ring-emerald-500"></textarea>
          </div>
          <div class="flex justify-end space-x-2 pt-2">
            <button type="button" @click="showTransferModal = false" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-900 rounded-xl hover:bg-slate-100 transition-colors">Cancel</button>
            <button type="submit" :disabled="transferForm.processing" class="px-4 py-2 text-xs font-bold rounded-xl bg-emerald-600 text-white hover:bg-emerald-700 active:scale-[0.98] transition-all shadow-sm">Record Transfer</button>
          </div>
        </form>
      </div>
    </div>

    <!-- Document Upload Modal -->
    <div v-if="showUploadModal" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4 z-50">
      <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 space-y-4">
        <h3 class="text-base font-bold text-slate-900">Upload Student Document</h3>
        <form @submit.prevent="submitUpload" class="space-y-4">
          <div v-if="Object.keys(uploadForm.errors).length > 0" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-800 space-y-0.5">
            <p v-for="(msg, field) in uploadForm.errors" :key="field" class="font-medium">{{ msg }}</p>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-700">Document Title</label>
            <input v-model="uploadForm.title" type="text" placeholder="e.g. Birth Certificate or Previous Madrasa Report" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-emerald-500 focus:ring-emerald-500" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-700">File * (PDF, JPG, PNG)</label>
            <input
              type="file"
              required
              @input="uploadForm.document = $event.target.files[0]"
              class="mt-1 block w-full text-xs text-slate-500 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100"
            />
          </div>
          <div class="flex justify-end space-x-2 pt-2">
            <button type="button" @click="showUploadModal = false" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-900 rounded-xl hover:bg-slate-100 transition-colors">Cancel</button>
            <button type="submit" :disabled="uploadForm.processing" class="px-4 py-2 text-xs font-bold rounded-xl bg-emerald-600 text-white hover:bg-emerald-700 active:scale-[0.98] transition-all shadow-sm">Upload</button>
          </div>
        </form>
      </div>
    </div>

    <!-- Assign / Change Fee Plan Modal -->
    <div v-if="showFeePlanModal" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4 z-50">
      <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-bold text-slate-900">Assign Tuition Fee Plan</h3>
          <Link :href="route('finance.fee-plans.index')" class="text-[11px] font-bold text-emerald-700 hover:underline">
            Manage Fee Plans
          </Link>
        </div>
        <form @submit.prevent="submitFeePlan" class="space-y-4">
          <div>
            <label class="block text-xs font-bold text-slate-700">Select Fee Plan</label>
            <select v-model="feePlanForm.fee_plan_id" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-emerald-500 focus:ring-emerald-500">
              <option value="">No Fee Plan Assigned</option>
              <option v-for="plan in feePlans" :key="plan.id" :value="plan.id">
                {{ plan.name }} — {{ ((plan.amount || 0) / 100).toLocaleString('en-US', { minimumFractionDigits: 2 }) }} {{ plan.currency || 'ETB' }} ({{ plan.period_type }})
              </option>
            </select>
            <p v-if="feePlanForm.errors.fee_plan_id" class="text-xs text-rose-600 mt-1">{{ feePlanForm.errors.fee_plan_id }}</p>
          </div>
          <div class="flex justify-end space-x-2 pt-2">
            <button type="button" @click="showFeePlanModal = false" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-900 rounded-xl hover:bg-slate-100 transition-colors">Cancel</button>
            <button type="submit" :disabled="feePlanForm.processing" class="px-4 py-2 text-xs font-bold rounded-xl bg-emerald-600 text-white hover:bg-emerald-700 active:scale-[0.98] transition-all shadow-sm">Save Fee Plan</button>
          </div>
        </form>
      </div>
    </div>
    <!-- Add Student Discount Modal -->
    <div v-if="showDiscountModal" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4 z-50">
      <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 space-y-4">
        <h3 class="text-base font-bold text-slate-900">Add Scholarship / Fee Discount</h3>
        <form @submit.prevent="submitDiscount" class="space-y-4">
          <div v-if="Object.keys(discountForm.errors).length > 0" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-800 space-y-0.5">
            <p v-for="(msg, field) in discountForm.errors" :key="field" class="font-medium">{{ msg }}</p>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-700">Apply to Fee Plan (Optional)</label>
            <select v-model="discountForm.fee_plan_id" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-emerald-500 focus:ring-emerald-500">
              <option value="">All Fee Plans</option>
              <option v-for="plan in feePlans" :key="plan.id" :value="plan.id">{{ plan.name }}</option>
            </select>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-bold text-slate-700">Discount Type *</label>
              <select v-model="discountForm.discount_type" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-emerald-500 focus:ring-emerald-500">
                <option value="percentage">Percentage (%)</option>
                <option value="fixed">Fixed ({{ currency }})</option>
              </select>
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-700">
                Value * ({{ discountForm.discount_type === 'percentage' ? '1–100%' : currency }})
              </label>
              <input
                v-model.number="discountForm.value"
                type="number"
                min="1"
                :max="discountForm.discount_type === 'percentage' ? 100 : undefined"
                step="0.01"
                required
                class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-emerald-500 focus:ring-emerald-500"
              />
            </div>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-700">Reason</label>
            <input
              v-model="discountForm.reason"
              type="text"
              placeholder="e.g. Sibling discount / Orphan scholarship"
              class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-emerald-500 focus:ring-emerald-500"
            />
          </div>
          <div class="flex justify-end space-x-2 pt-2">
            <button type="button" @click="showDiscountModal = false" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-900 rounded-xl hover:bg-slate-100 transition-colors">Cancel</button>
            <button type="submit" :disabled="discountForm.processing" class="px-4 py-2 text-xs font-bold rounded-xl bg-emerald-600 text-white hover:bg-emerald-700 active:scale-[0.98] transition-all shadow-sm">Save Discount</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>
