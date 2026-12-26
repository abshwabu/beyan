<script setup>
import { computed } from 'vue';
import { usePage, Link, Head } from '@inertiajs/vue3';

const props = defineProps({
  institution: Object,
  is_teacher_only: Boolean,
  admin_metrics: Object,
  teacher_metrics: Object,
  academicYears: Array,
  currentYear: Object,
  currentTerm: Object,
  stats: Object,
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const currency = computed(() => props.institution?.currency || page.props.tenant?.currency || 'ETB');

const formatCurrency = (minorUnits) => {
  if (!minorUnits) return `0.00 ${currency.value}`;
  return (minorUnits / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + currency.value;
};

const formatSessionTime = (session) => {
  if (session.formatted_time_range) return session.formatted_time_range;
  if (session.local_start_time && session.local_end_time) {
    return `${session.local_start_time} - ${session.local_end_time}`;
  }
  const tz = props.institution?.timezone || 'UTC';
  const fmt = (iso) => {
    if (!iso) return '';
    try {
      return new Intl.DateTimeFormat(undefined, { hour: '2-digit', minute: '2-digit', timeZone: tz }).format(new Date(iso));
    } catch {
      return String(iso).slice(11, 16);
    }
  };
  return `${fmt(session.start_time)} - ${fmt(session.end_time)}`;
};

const showOnboarding = computed(() => {
  if (!props.admin_metrics) return false;
  return (props.admin_metrics.active_students_count || 0) === 0 || (props.admin_metrics.active_classes_count || 0) === 0;
});
</script>

<template>
  <Head title="Dashboard - Beyan" />

  <!-- Main Workspace Content -->
  <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8 space-y-6">
      <!-- Flash Notification -->
      <div v-if="page.props.flash?.success" class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-medium">
        ✓ {{ page.props.flash.success }}
      </div>

      <!-- Academic Context Header -->
      <div v-if="currentYear || currentTerm" class="flex flex-wrap items-center justify-between gap-2 bg-white px-4 py-3 rounded-2xl border border-slate-200 shadow-2xs text-xs">
        <div class="flex flex-wrap items-center gap-2">
          <span class="font-bold text-slate-800">{{ institution?.name || page.props.tenant?.name }}</span>
          <span v-if="currentYear" class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 font-semibold">
            📅 {{ currentYear.name }}
          </span>
          <span v-if="currentTerm" class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200 font-semibold">
            {{ currentTerm.name }}
          </span>
        </div>
        <Link :href="route('academic-years.index')" class="font-bold text-emerald-700 hover:underline">
          Academic Calendar →
        </Link>
      </div>

      <!-- Compact Onboarding Checklist for New Madrasas -->
      <div v-if="showOnboarding" class="bg-emerald-50/70 border border-emerald-200 rounded-2xl p-5 space-y-3">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
          <div>
            <h2 class="text-sm font-bold text-emerald-950">Get Started with Your Madrasa Workspace</h2>
            <p class="text-xs text-emerald-800">Complete these quick setup steps to begin taking attendance and logging Qur'an progress.</p>
          </div>
          <Link :href="route('settings.institution.edit')" class="text-xs font-bold text-emerald-800 hover:underline self-start sm:self-auto">
            Institution Settings →
          </Link>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5 text-xs">
          <Link :href="route('courses.index')" class="p-3 rounded-xl bg-white border border-emerald-200/80 hover:border-emerald-400 transition flex items-center justify-between">
            <span class="font-semibold text-slate-800">1. Review Courses</span>
            <span class="text-emerald-700 font-bold">→</span>
          </Link>
          <Link :href="route('classes.index')" class="p-3 rounded-xl bg-white border border-emerald-200/80 hover:border-emerald-400 transition flex items-center justify-between">
            <span class="font-semibold text-slate-800">2. Create Class Groups</span>
            <span class="font-bold" :class="(admin_metrics?.active_classes_count || 0) > 0 ? 'text-emerald-600' : 'text-amber-600'">
              {{ (admin_metrics?.active_classes_count || 0) > 0 ? '✓' : '→' }}
            </span>
          </Link>
          <Link :href="route('staff.index')" class="p-3 rounded-xl bg-white border border-emerald-200/80 hover:border-emerald-400 transition flex items-center justify-between">
            <span class="font-semibold text-slate-800">3. Invite Teachers</span>
            <span class="font-bold" :class="(admin_metrics?.active_teachers_count || 0) > 0 ? 'text-emerald-600' : 'text-amber-600'">
              {{ (admin_metrics?.active_teachers_count || 0) > 0 ? '✓' : '→' }}
            </span>
          </Link>
          <Link :href="route('students.create')" class="p-3 rounded-xl bg-white border border-emerald-200/80 hover:border-emerald-400 transition flex items-center justify-between">
            <span class="font-semibold text-slate-800">4. Register Students</span>
            <span class="font-bold" :class="(admin_metrics?.active_students_count || 0) > 0 ? 'text-emerald-600' : 'text-amber-600'">
              {{ (admin_metrics?.active_students_count || 0) > 0 ? '✓' : '→' }}
            </span>
          </Link>
        </div>
      </div>

      <!-- TEACHER VIEW (If teacher or teacher-only) -->
      <div v-if="teacher_metrics" class="space-y-6">
        <div class="bg-gradient-to-r from-emerald-800 to-emerald-700 rounded-2xl p-6 text-white shadow-sm flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
          <div>
            <h1 class="text-xl sm:text-2xl font-black">As-salamu alaykum, {{ user?.name }}</h1>
            <p class="text-xs text-emerald-100 mt-1">Today's assigned teaching sessions and student memorization logs</p>
          </div>

          <div class="flex gap-2">
            <Link
              :href="route('hifz.fast-entry')"
              class="px-4 py-2 bg-white text-emerald-900 font-bold text-xs rounded-xl shadow hover:bg-emerald-50 transition"
            >
              📖 Fast Qur'an Entry
            </Link>
            <Link
              :href="route('timetable.today')"
              class="px-4 py-2 bg-emerald-900 text-white font-bold text-xs rounded-xl shadow hover:bg-emerald-950 transition border border-emerald-600"
            >
              📅 Today's Schedule
            </Link>
          </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <!-- Today's Sessions -->
          <div class="lg:col-span-2 bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-4">
            <div class="flex justify-between items-center">
              <h2 class="text-base font-bold text-slate-900">Today's Assigned Sessions</h2>
              <span class="text-xs text-slate-500 font-medium">{{ teacher_metrics.today_sessions?.length || 0 }} sessions today</span>
            </div>

            <div v-if="teacher_metrics.today_sessions && teacher_metrics.today_sessions.length > 0" class="divide-y divide-slate-100">
              <div
                v-for="session in teacher_metrics.today_sessions"
                :key="session.id"
                class="py-3 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2"
              >
                <div>
                  <div class="text-sm font-bold text-slate-900">{{ session.class_name }}</div>
                  <div class="text-xs text-slate-500">
                    {{ session.course_name }} · {{ formatSessionTime(session) }}
                  </div>
                </div>

                <div class="flex items-center gap-3">
                  <span
                    :class="[
                      'px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase',
                      session.attendance_marked ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'
                    ]"
                  >
                    {{ session.attendance_marked ? 'Attendance Marked' : 'Pending Attendance' }}
                  </span>
                  <Link
                    :href="route('attendance.index', { session_id: session.id })"
                    class="px-3 py-1 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-lg shadow-sm transition"
                  >
                    Mark
                  </Link>
                </div>
              </div>
            </div>
            <div v-else class="text-xs text-slate-400 py-8 text-center italic">
              No sessions scheduled for you today.
            </div>
          </div>

          <!-- Students Needing Attention -->
          <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-4">
            <div class="flex justify-between items-center">
              <h2 class="text-base font-bold text-slate-900">Needs Attention</h2>
              <span class="text-[10px] uppercase font-bold text-amber-700 bg-amber-50 px-2 py-0.5 rounded">Absences & Sabaq</span>
            </div>

            <div v-if="teacher_metrics.students_needing_attention && teacher_metrics.students_needing_attention.length > 0" class="space-y-3">
              <div
                v-for="st in teacher_metrics.students_needing_attention"
                :key="st.id"
                class="p-3 bg-slate-50 rounded-xl border border-slate-200 text-xs flex justify-between items-center"
              >
                <div>
                  <div class="font-bold text-slate-900">{{ st.name }} ({{ st.student_code }})</div>
                  <div class="text-[10px] text-amber-700 font-medium mt-0.5">
                    {{ st.reasons?.join(' · ') }}
                  </div>
                </div>
                <Link
                  :href="route('hifz.student.profile', st.id)"
                  class="px-2.5 py-1 bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold rounded-lg text-[11px]"
                >
                  Log Sabaq
                </Link>
              </div>
            </div>
            <div v-else class="text-xs text-slate-400 py-6 text-center italic">
              All assigned students are in good standing!
            </div>
          </div>
        </div>
      </div>

      <!-- ADMIN / OWNER / ACADEMIC COORDINATOR VIEW -->
      <div v-if="admin_metrics" class="space-y-6">
        <!-- Quick Action Bar -->
        <div class="flex flex-wrap gap-2 text-xs">
          <Link :href="route('students.create')" class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl shadow transition">
            + Register Student
          </Link>
          <Link :href="route('courses.index')" class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-800 font-bold border border-slate-300 rounded-xl shadow-sm transition">
            📚 Courses
          </Link>
          <Link :href="route('classes.index')" class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-800 font-bold border border-slate-300 rounded-xl shadow-sm transition">
            🏫 Manage Classes
          </Link>
          <Link :href="route('staff.index')" class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-800 font-bold border border-slate-300 rounded-xl shadow-sm transition">
            👥 Staff & Roles
          </Link>
          <Link :href="route('hifz.fast-entry')" class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-800 font-bold border border-slate-300 rounded-xl shadow-sm transition">
            📖 Fast Qur'an Entry
          </Link>
          <Link :href="route('finance.invoices.index')" class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-800 font-bold border border-slate-300 rounded-xl shadow-sm transition">
            💳 Invoices & Fees
          </Link>
          <Link :href="route('reports.index')" class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-800 font-bold border border-slate-300 rounded-xl shadow-sm transition">
            📊 Reports Center
          </Link>
        </div>

        <!-- Metric Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
          <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
            <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Active Students</div>
            <div class="text-2xl font-black text-slate-900 mt-2">{{ admin_metrics.active_students_count }}</div>
            <div class="text-[11px] text-emerald-600 font-medium mt-1">Enrolled & Active</div>
          </div>

          <Link :href="route('classes.index')" class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm hover:border-emerald-300 transition block">
            <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Active Teachers & Classes</div>
            <div class="text-2xl font-black text-slate-900 mt-2">
              {{ admin_metrics.active_teachers_count }} <span class="text-sm font-normal text-slate-400">/ {{ admin_metrics.active_classes_count }} classes</span>
            </div>
            <div class="text-[11px] text-emerald-600 font-bold mt-1">Manage Classes & Staff &rarr;</div>
          </Link>

          <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
            <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Today's Attendance</div>
            <div class="text-2xl font-black text-emerald-700 mt-2">
              {{ admin_metrics.today_attendance.percentage }}%
            </div>
            <div class="text-[11px] text-slate-500 mt-1">
              {{ admin_metrics.today_attendance.marked_sessions_count }} / {{ admin_metrics.today_attendance.sessions_count }} sessions marked
            </div>
          </div>

          <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
            <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Pending Tuition Fees</div>
            <div class="text-xl font-black text-slate-900 mt-2">{{ formatCurrency(admin_metrics.fees.pending_total) }}</div>
            <div class="text-[11px] font-bold mt-1" :class="admin_metrics.fees.overdue_count > 0 ? 'text-red-600' : 'text-slate-400'">
              {{ admin_metrics.fees.overdue_count }} Overdue Invoices ({{ formatCurrency(admin_metrics.fees.overdue_total) }})
            </div>
          </div>
        </div>

        <!-- Split Grid: Upcoming Sessions & Recent Activity -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <!-- Upcoming Sessions -->
          <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-4">
            <div class="flex justify-between items-center">
              <h2 class="text-base font-bold text-slate-900">Today's Timetable Sessions</h2>
              <Link :href="route('timetable.today')" class="text-xs text-emerald-700 font-bold hover:underline">View All →</Link>
            </div>

            <div v-if="admin_metrics.upcoming_sessions && admin_metrics.upcoming_sessions.length > 0" class="divide-y divide-slate-100">
              <div
                v-for="session in admin_metrics.upcoming_sessions"
                :key="session.id"
                class="py-3 flex justify-between items-center text-xs"
              >
                <div>
                  <div class="font-bold text-slate-900">{{ session.class_name }} ({{ session.course_name }})</div>
                  <div class="text-slate-500 mt-0.5">Teacher: {{ session.teacher_name }}</div>
                </div>
                <div class="text-end">
                  <span
                    :class="[
                      'px-2 py-0.5 rounded text-[10px] font-bold uppercase',
                      session.attendance_marked ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600'
                    ]"
                  >
                    {{ session.attendance_marked ? 'Marked' : 'Unmarked' }}
                  </span>
                </div>
              </div>
            </div>
            <div v-else class="text-xs text-slate-400 py-6 text-center italic">
              No sessions scheduled for today.
            </div>
          </div>

          <!-- Recent Activity Feed -->
          <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 space-y-4">
            <div class="flex justify-between items-center">
              <h2 class="text-base font-bold text-slate-900">Recent Audit Activity</h2>
              <span class="text-xs text-slate-400">Live Audit Trail</span>
            </div>

            <div v-if="admin_metrics.recent_activity && admin_metrics.recent_activity.length > 0" class="divide-y divide-slate-100">
              <div
                v-for="act in admin_metrics.recent_activity"
                :key="act.id"
                class="py-2.5 flex justify-between items-center text-xs"
              >
                <div>
                  <span class="font-bold text-slate-800">{{ act.user_name }}</span>
                  <span class="text-slate-500"> {{ act.action }} {{ act.auditable_type }}</span>
                </div>
                <div class="text-[11px] text-slate-400">{{ act.created_at }}</div>
              </div>
            </div>
            <div v-else class="text-xs text-slate-400 py-6 text-center italic">
              No recent activity logged.
            </div>
          </div>
        </div>
      </div>
  </div>
</template>
