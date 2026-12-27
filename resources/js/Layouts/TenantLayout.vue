<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import LanguageSwitcher from '@/Components/LanguageSwitcher.vue';
import SubscriptionPaywallModal from '@/Components/SubscriptionPaywallModal.vue';
import { useI18n } from '@/composables/useI18n';

const props = defineProps({
  institution: {
    type: Object,
    default: null,
  },
  isTeacherOnly: {
    type: Boolean,
    default: null,
  },
});

const page = usePage();
const { t, isRtl } = useI18n();

const user = computed(() => page.props.auth?.user);
const permissions = computed(() => page.props.auth?.permissions || []);
const roles = computed(() => page.props.auth?.roles || []);
const tenant = computed(() => props.institution || page.props.tenant);
const subscription = computed(() => page.props.tenant?.subscription || null);
const flash = computed(() => page.props.flash || {});

const dismissedFlash = ref(false);
const paywallModalOpen = ref(false);
const paywallPayload = ref(null);

const isReadOnly = computed(() => Boolean(subscription.value?.is_read_only || subscription.value?.is_expired));
const canManageBilling = computed(() => hasPerm('institution:manage-subscription'));

const openPaywallModal = (payload = null) => {
  paywallPayload.value = payload || {
    plan_name: subscription.value?.plan_name,
    ends_at: subscription.value?.ends_at,
    support: subscription.value?.support,
  };
  paywallModalOpen.value = true;
};

watch(
  () => page.props.flash?.subscription_paywall,
  (val) => {
    if (val) {
      openPaywallModal(val);
    }
  },
  { immediate: true }
);

const isWriteFormPath = (pathname) => {
  const clean = String(pathname || '').replace(/\/+$/, '');
  if (
    clean === '/students/create' ||
    /^\/students\/[^/]+\/edit$/.test(clean) ||
    clean === '/hifz/fast-entry' ||
    clean === '/qaida/fast-entry' ||
    clean === '/fast-entry' ||
    clean === '/fast-entery' ||
    clean === '/fast_entry' ||
    clean === '/fastentry'
  ) {
    return true;
  }
  return false;
};

const isAllowedMutationPath = (pathname) => {
  const clean = String(pathname || '').replace(/\/+$/, '');
  return (
    clean === '/logout' ||
    clean === '/platform/impersonate/stop' ||
    /^\/announcements\/[^/]+\/dismiss$/.test(clean)
  );
};

let removeBeforeListener = null;

onMounted(() => {
  removeBeforeListener = router.on('before', (event) => {
    if (!isReadOnly.value) return;

    const visit = event.detail?.visit;
    if (!visit) return;

    const method = String(visit.method || 'get').toLowerCase();
    let pathname = '';
    try {
      const parsed = typeof visit.url === 'string'
        ? new URL(visit.url, window.location.origin)
        : visit.url;
      pathname = parsed?.pathname || '';
    } catch {
      pathname = String(visit.url || '').split('?')[0];
    }

    if (method !== 'get') {
      if (isAllowedMutationPath(pathname)) return;
      event.preventDefault();
      openPaywallModal();
      return;
    }

    if (isWriteFormPath(pathname)) {
      event.preventDefault();
      openPaywallModal();
    }
  });
});

onUnmounted(() => {
  if (typeof removeBeforeListener === 'function') {
    removeBeforeListener();
  }
});

const SAFE_READ_BUTTON_RE = /^(cancel|close|dismiss|reset|clear|clear filters|apply|filter|compare|comparing\.\.\.|generate comparison report|all|all entries|all statuses|active|inactive|unpaid|partial|paid|sabaq|sabqi|manzil|reading|new lesson|revision|lesson test|progress overview|hifz history timeline|period comparison|completions|select all|back|view|print|download|export|✕|×|‹|›|«|»|\d+)$/i;
const MUTATING_BUTTON_RE = /\b(create|add|new|edit|update|delete|remove|save|record|invite|enroll|unenroll|transfer|upload|change status|change plan|assign plan|refund|reverse|send reminder|issue|set target|configure target|mark all present|dispatch|generate invoice|log next|take attendance|update roll call|set as current|present|absent|late|excused)\b/i;

const handleMainClickCapture = (event) => {
  if (!isReadOnly.value) return;
  if (isCurrent('/billing')) return;

  const target = event.target;
  if (!target || typeof target.closest !== 'function') return;

  const btn = target.closest('button');
  if (!btn || btn.hasAttribute('data-readonly-allowed')) return;

  // Submit buttons inside non-GET forms always trigger paywall
  if (btn.type === 'submit') {
    const form = btn.closest('form');
    const formMethod = String(form?.getAttribute('method') || 'post').toLowerCase();
    if (formMethod !== 'get') {
      event.preventDefault();
      event.stopPropagation();
      openPaywallModal();
      return;
    }
  }

  const label = (btn.textContent || '').replace(/\s+/g, ' ').trim();
  if (!label || SAFE_READ_BUTTON_RE.test(label)) return;

  if (label.startsWith('+') || MUTATING_BUTTON_RE.test(label)) {
    event.preventDefault();
    event.stopPropagation();
    openPaywallModal();
  }
};

const handleMainSubmitCapture = (event) => {
  if (!isReadOnly.value) return;
  if (isCurrent('/billing')) return;

  const form = event.target;
  const formMethod = String(form?.getAttribute?.('method') || 'post').toLowerCase();
  if (formMethod === 'get') return;

  event.preventDefault();
  event.stopPropagation();
  openPaywallModal();
};

const isOwner = computed(() => Boolean(user.value?.is_owner) || user.value?.role === 'owner' || roles.value.includes('Owner'));
const hasPerm = (perm) => isOwner.value || permissions.value.includes(perm);
const hasAnyPerm = (list) => isOwner.value || list.some((p) => permissions.value.includes(p));
const isTeacher = computed(() => roles.value.includes('Teacher') || String(user.value?.role || '').toLowerCase() === 'teacher');

const mobileMenuOpen = ref(false);
const desktopSidebarOpen = ref(
  typeof window !== 'undefined'
    ? window.localStorage.getItem('beyan_sidebar_open') !== 'false'
    : true
);

const toggleDesktopSidebar = () => {
  desktopSidebarOpen.value = !desktopSidebarOpen.value;
  if (typeof window !== 'undefined') {
    window.localStorage.setItem('beyan_sidebar_open', String(desktopSidebarOpen.value));
  }
};

const isCurrent = (path) => {
  const url = page.url || '';
  if (path === '/dashboard') {
    return url === '/dashboard' || url === '/';
  }
  return url === path || url.startsWith(path + '/') || url.startsWith(path + '?');
};

const navSections = computed(() => {
  const sections = [
    {
      label: t('nav.overview', 'Overview'),
      items: [
        { name: t('nav.dashboard', 'Dashboard'), href: route('dashboard'), path: '/dashboard', icon: '🏠' },
      ],
    },
  ];

  // Academics section (permission-filtered so users never hit 403 dead-ends)
  const academicItems = [];
  if (hasAnyPerm(['students:view', 'students:view-assigned'])) {
    academicItems.push({ name: t('nav.students', 'Students'), href: route('students.index'), path: '/students', icon: '🎓' });
  }
  if (hasPerm('academics:manage')) {
    academicItems.push({ name: t('nav.courses', 'Courses'), href: route('courses.index'), path: '/courses', icon: '📚' });
    academicItems.push({ name: t('nav.classes', 'Classes'), href: route('classes.index'), path: '/classes', icon: '🏫' });
    academicItems.push({ name: t('nav.academic_years', 'Academic Years'), href: route('academic-years.index'), path: '/academic-years', icon: '🗓️' });
  }
  if (isTeacher.value || hasPerm('academics:manage')) {
    academicItems.push({ name: t('nav.timetable', 'Timetable'), href: route('timetable.today'), path: '/timetable', icon: '📅' });
  }
  if (hasAnyPerm(['attendance:view', 'attendance:view-assigned', 'attendance:record'])) {
    academicItems.push({ name: t('nav.attendance', 'Attendance'), href: route('attendance.index'), path: '/attendance', icon: '✓' });
  }
  if (hasAnyPerm(['academics:view', 'academics:manage'])) {
    academicItems.push({ name: t('nav.curriculums', 'Curriculums'), href: route('curriculums.index'), path: '/curriculums', exactOnly: true, icon: '📑' });
    academicItems.push({ name: t('nav.progress_tracker', 'Progress Tracker'), href: route('curriculums.tracker'), path: '/curriculums/tracker', icon: '📈' });
  }
  if (academicItems.length) {
    sections.push({ label: t('nav.academics', 'Academics'), items: academicItems });
  }

  // Qur'an & Hifz section
  const hifzItems = [];
  if (hasAnyPerm(['hifz:view', 'hifz:view-assigned'])) {
    hifzItems.push({ name: t('nav.quran_hifz', "Qur'an & Hifz"), href: route('hifz.index'), path: '/hifz', exactOnly: true, icon: '📖' });
  }
  if (hasPerm('hifz:record')) {
    hifzItems.push({ name: t('nav.fast_entry', 'Fast Entry'), href: route('hifz.fast-entry'), path: '/hifz/fast-entry', icon: '⚡' });
  }
  if (hasAnyPerm(['hifz:view', 'hifz:view-assigned'])) {
    hifzItems.push({ name: t('nav.qaida_progress', 'Qaida Progress'), href: route('qaida.index'), path: '/qaida', exactOnly: true, icon: '🔤' });
  }
  if (hasPerm('hifz:record')) {
    hifzItems.push({ name: t('nav.qaida_fast_entry', 'Qaida Fast Entry'), href: route('qaida.fast-entry'), path: '/qaida/fast-entry', icon: '✨' });
  }
  if (hifzItems.length) {
    sections.push({ label: t('nav.quran_hifz', "Qur'an & Hifz"), items: hifzItems });
  }

  // Administration section
  const adminItems = [];
  if (hasPerm('users:view')) {
    adminItems.push({ name: t('nav.staff_roles', 'Staff & Roles'), href: route('staff.index'), path: '/staff', icon: '👥' });
  }
  if (hasPerm('finance:view')) {
    adminItems.push({ name: t('nav.finance_fees', 'Finance & Fees'), href: route('finance.invoices.index'), path: '/finance/invoices', icon: '💳' });
    adminItems.push({ name: t('nav.expenses', 'Expenses'), href: route('finance.expenses.index'), path: '/finance/expenses', icon: '🧾' });
  }
  if (hasAnyPerm(['students:view', 'attendance:view', 'hifz:view', 'finance:view-reports', 'users:view'])) {
    adminItems.push({ name: t('nav.reports', 'Reports'), href: route('reports.index'), path: '/reports', icon: '📊' });
  }
  if (hasPerm('institution:manage-subscription')) {
    adminItems.push({ name: t('nav.billing', 'Subscription & Billing'), href: route('billing.index'), path: '/billing', icon: '⭐' });
  }
  if (hasPerm('institution:update')) {
    adminItems.push({ name: t('nav.settings', 'Institution Settings'), href: route('settings.institution.edit'), path: '/settings/institution', icon: '⚙️' });
  }
  if (adminItems.length) {
    sections.push({ label: t('nav.administration', 'Administration'), items: adminItems });
  }

  return sections;
});

const isItemActive = (item) => {
  const url = page.url || '';
  if (item.exactOnly) {
    return url === item.path || url.startsWith(item.path + '?');
  }
  return isCurrent(item.path);
};

const showSubscriptionBanner = computed(() => {
  if (!subscription.value) return false;
  if (isReadOnly.value) return false;
  if (subscription.value.is_in_grace_period) return true;
  if (subscription.value.days_remaining !== null && subscription.value.days_remaining <= 7) return true;
  return false;
});
</script>

<template>
  <div class="min-h-screen bg-slate-100 flex flex-col lg:flex-row">
    <!-- Mobile Slide-over Backdrop -->
    <div
      v-if="mobileMenuOpen"
      @click="mobileMenuOpen = false"
      class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs z-40 lg:hidden"
    ></div>

    <!-- Sidebar (RTL & LTR Safe via logical start-0 / border-e) -->
    <aside
      :class="[
        'fixed inset-y-0 start-0 z-50 w-64 bg-white border-e border-slate-200 flex flex-col transition-transform duration-200 ease-in-out',
        mobileMenuOpen
          ? 'translate-x-0 shadow-2xl'
          : (isRtl ? 'translate-x-full' : '-translate-x-full'),
        desktopSidebarOpen
          ? 'lg:translate-x-0'
          : (isRtl ? 'lg:translate-x-full' : 'lg:-translate-x-full'),
      ]"
    >
      <!-- Brand Header -->
      <div class="h-16 px-4 border-b border-slate-200 flex items-center justify-between flex-shrink-0">
        <Link :href="route('dashboard')" class="flex items-center gap-2.5 min-w-0">
          <span class="w-9 h-9 rounded-xl bg-emerald-600 text-white font-black text-sm flex items-center justify-center flex-shrink-0 shadow-xs">
            ب
          </span>
          <div class="min-w-0">
            <div class="text-sm font-bold text-slate-900 truncate">
              {{ tenant?.name || 'Madrasa Workspace' }}
            </div>
            <span class="inline-block px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-50 text-emerald-800 uppercase tracking-wide">
              {{ tenant?.mode || 'hybrid' }}
            </span>
          </div>
        </Link>

        <!-- Mobile Close Button -->
        <button
          type="button"
          @click="mobileMenuOpen = false"
          class="lg:hidden p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100"
          aria-label="Close menu"
        >
          ✕
        </button>

        <!-- Desktop Collapse Button -->
        <button
          type="button"
          @click="toggleDesktopSidebar"
          title="Collapse sidebar"
          class="hidden lg:inline-flex items-center justify-center p-1.5 rounded-lg text-slate-400 hover:text-slate-800 hover:bg-slate-100 transition"
          aria-label="Collapse sidebar"
        >
          <svg class="w-4 h-4" :class="isRtl ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7" />
          </svg>
        </button>
      </div>

      <!-- Navigation Groups -->
      <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5">
        <div v-for="section in navSections" :key="section.label" class="space-y-1">
          <div class="px-3 text-[10px] font-bold uppercase tracking-wider text-slate-400">
            {{ section.label }}
          </div>
          <Link
            v-for="item in section.items"
            :key="item.path"
            :href="item.href"
            @click="mobileMenuOpen = false"
            :class="[
              'flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-bold transition-all',
              isItemActive(item)
                ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-600/20 shadow-2xs'
                : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900',
            ]"
          >
            <span class="w-5 text-center text-sm">{{ item.icon }}</span>
            <span class="truncate">{{ item.name }}</span>
          </Link>
        </div>
      </nav>

      <!-- Bottom Language Switcher & User Card -->
      <div class="p-3 border-t border-slate-200 bg-slate-50/70 flex-shrink-0 space-y-2.5">
        <div class="flex items-center justify-between px-1">
          <span class="text-[11px] font-semibold text-slate-500">{{ t('locale', 'Language') }}</span>
          <LanguageSwitcher :compact="true" />
        </div>

        <div class="flex items-center justify-between gap-2 p-2 rounded-xl bg-white border border-slate-200/80">
          <Link :href="route('profile.edit')" class="min-w-0 hover:text-emerald-700 transition">
            <div class="text-xs font-bold text-slate-900 truncate">{{ user?.name }}</div>
            <div class="text-[10px] text-slate-500 uppercase font-semibold truncate">
              {{ user?.role }} · {{ t('nav.profile', 'My Profile') }}
            </div>
          </Link>
          <Link
            href="/logout"
            method="post"
            as="button"
            class="px-2.5 py-1.5 text-[11px] font-bold text-slate-700 bg-slate-100 hover:bg-rose-50 hover:text-rose-700 rounded-lg transition flex-shrink-0"
          >
            {{ t('nav.logout', 'Log Out') }}
          </Link>
        </div>
      </div>
    </aside>

    <!-- Main Column -->
    <div
      :class="[
        'flex-1 flex flex-col min-w-0 transition-all duration-200 ease-in-out',
        desktopSidebarOpen ? 'lg:ps-64' : 'lg:ps-0',
      ]"
    >
      <!-- Collapsed Desktop Top Strip (non-overlapping) -->
      <div
        v-if="!desktopSidebarOpen"
        class="hidden lg:flex items-center justify-between bg-white border-b border-slate-200 px-4 h-12 sticky top-0 z-30"
      >
        <button
          type="button"
          @click="toggleDesktopSidebar"
          title="Open sidebar"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-700 transition"
        >
          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
          </svg>
          <span>{{ tenant?.name || 'Menu' }}</span>
        </button>
        <div class="flex items-center gap-3">
          <LanguageSwitcher :compact="true" />
          <Link :href="route('profile.edit')" class="text-xs font-semibold text-slate-600 hover:text-slate-900">
            {{ user?.name }}
          </Link>
        </div>
      </div>

      <!-- Impersonation Banner -->
      <div
        v-if="$page.props.impersonation?.active"
        class="bg-amber-400 text-slate-900 px-4 py-2.5 font-bold text-xs sm:text-sm shadow-md flex flex-wrap items-center justify-between gap-2 border-b border-amber-500"
      >
        <div class="flex items-center gap-2">
          <span class="px-2 py-0.5 bg-slate-900 text-white rounded text-[11px] uppercase tracking-wider font-extrabold">Support Session</span>
          <span>
            Viewing <strong>{{ $page.props.impersonation.institution_name }}</strong> ·
            <em>"{{ $page.props.impersonation.reason }}"</em>
            (~{{ $page.props.impersonation.minutes_remaining }} min left)
          </span>
        </div>
        <Link
          href="/platform/impersonate/stop"
          method="post"
          as="button"
          class="px-3 py-1 bg-slate-900 text-white rounded-md text-xs hover:bg-slate-800 font-bold transition"
        >
          Leave Support Impersonation
        </Link>
      </div>

      <!-- Read-Only Mode Banner (Shown to ALL users when subscription has ended) -->
      <div
        v-if="isReadOnly"
        class="bg-rose-600 text-white px-4 py-2.5 text-xs sm:text-sm font-semibold flex flex-wrap items-center justify-between gap-2 border-b border-rose-700 shadow-xs"
      >
        <div class="flex items-center gap-2">
          <span class="px-2 py-0.5 rounded bg-white/20 text-white font-extrabold uppercase tracking-wider text-[10px] shrink-0">
            🔒 {{ t('paywall.banner_badge', 'Read-Only Mode') }}
          </span>
          <span>
            {{ t('paywall.banner_text', 'Your subscription has ended. You can still view all records, but creating or editing is paused until renewal.') }}
          </span>
        </div>
        <button
          type="button"
          @click="openPaywallModal()"
          class="px-3 py-1 rounded-lg bg-white text-rose-700 hover:bg-rose-50 font-extrabold text-xs shadow-xs transition shrink-0"
        >
          {{ t('paywall.banner_cta', 'Renew / Pay Now') }}
        </button>
      </div>

      <!-- Subscription Trial / Grace Period Banner -->
      <div
        v-if="showSubscriptionBanner && hasPerm('institution:manage-subscription')"
        class="px-4 py-2 text-xs font-semibold flex flex-wrap items-center justify-between gap-2 border-b"
        :class="subscription?.is_in_grace_period ? 'bg-rose-600 text-white border-rose-700' : 'bg-amber-50 text-amber-900 border-amber-200'"
      >
        <span>
          <template v-if="subscription?.is_in_grace_period">
            Grace Period Active: Please renew your subscription to avoid workspace suspension.
          </template>
          <template v-else>
            Your {{ subscription?.plan_name }} plan ends in {{ Math.max(0, subscription?.days_remaining ?? 0) }} day(s) ({{ subscription?.ends_at }}).
          </template>
        </span>
        <Link
          :href="route('billing.index')"
          class="px-2.5 py-1 rounded-lg font-bold underline"
          :class="subscription?.is_in_grace_period ? 'bg-white/20 text-white' : 'bg-amber-200/70 text-amber-950'"
        >
          {{ t('nav.billing', 'Subscription & Billing') }}
        </Link>
      </div>

      <!-- Platform Announcement Banner -->
      <div
        v-if="$page.props.announcement"
        class="bg-indigo-700 text-white px-4 py-2 text-xs sm:text-sm shadow-sm flex items-center justify-between gap-4 border-b border-indigo-800"
      >
        <div class="flex items-center gap-2 truncate">
          <span class="font-extrabold uppercase tracking-wider bg-white/20 px-2 py-0.5 rounded text-[10px]">Announcement</span>
          <span class="truncate"><strong>{{ $page.props.announcement.title }}:</strong> {{ $page.props.announcement.body }}</span>
        </div>
        <Link
          :href="`/announcements/${$page.props.announcement.id}/dismiss`"
          method="post"
          as="button"
          class="text-white/80 hover:text-white font-black text-sm ms-2 flex-shrink-0"
          title="Dismiss announcement"
        >
          ✕
        </Link>
      </div>

      <!-- Mobile Top Bar -->
      <header class="lg:hidden bg-white border-b border-slate-200 sticky top-0 z-30 px-4 h-14 flex items-center justify-between gap-2">
        <div class="flex items-center gap-2.5 min-w-0">
          <button
            type="button"
            @click="mobileMenuOpen = true"
            class="p-2 -ms-2 rounded-lg text-slate-700 hover:bg-slate-100 font-bold text-lg"
            aria-label="Open menu"
          >
            ☰
          </button>
          <span class="p-1.5 bg-emerald-600 rounded-lg text-white font-bold text-xs">ب</span>
          <span class="text-sm font-bold text-slate-900 truncate">{{ tenant?.name || 'Madrasa Workspace' }}</span>
        </div>
        <div class="flex items-center gap-2">
          <LanguageSwitcher :compact="true" />
          <Link
            href="/logout"
            method="post"
            as="button"
            class="px-2.5 py-1 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg transition"
          >
            {{ t('nav.logout', 'Log Out') }}
          </Link>
        </div>
      </header>

      <!-- Global Flash Banners (so no tenant page silently swallows errors or successes) -->
      <div v-if="(flash.success || flash.error) && !dismissedFlash" class="px-4 sm:px-6 lg:px-8 pt-4 max-w-7xl w-full mx-auto space-y-2">
        <div
          v-if="flash.success"
          class="rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 px-4 py-3 text-xs sm:text-sm font-semibold flex items-center justify-between gap-3 shadow-2xs"
        >
          <span>{{ flash.success }}</span>
          <button type="button" @click="dismissedFlash = true" class="text-emerald-700 hover:text-emerald-950 font-bold">✕</button>
        </div>
        <div
          v-if="flash.error"
          class="rounded-xl bg-rose-50 border border-rose-200 text-rose-900 px-4 py-3 text-xs sm:text-sm font-semibold flex items-center justify-between gap-3 shadow-2xs"
        >
          <span>{{ flash.error }}</span>
          <button type="button" @click="dismissedFlash = true" class="text-rose-700 hover:text-rose-950 font-bold">✕</button>
        </div>
      </div>

      <!-- Page Content -->
      <main
        class="flex-1"
        @click.capture="handleMainClickCapture"
        @submit.capture="handleMainSubmitCapture"
      >
        <slot />
      </main>
    </div>

    <!-- Subscription Expired / Payment Required Modal -->
    <SubscriptionPaywallModal
      :open="paywallModalOpen"
      :subscription="subscription"
      :payload="paywallPayload"
      :can-manage-billing="canManageBilling"
      @close="paywallModalOpen = false"
    />
  </div>
</template>
