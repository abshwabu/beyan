<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';

const props = defineProps({
  institution: Object,
  usage: Object,
  plans: Array,
  payments: Array,
  support: Object,
});

const statusBadgeClass = computed(() => {
  const status = props.usage?.subscription_status;
  if (status === 'active') return 'bg-emerald-100 text-emerald-800 border-emerald-200';
  if (status === 'trial') return 'bg-sky-100 text-sky-800 border-sky-200';
  if (status === 'grace_period') return 'bg-amber-100 text-amber-800 border-amber-200';
  return 'bg-rose-100 text-rose-800 border-rose-200';
});

const formatMoney = (minorUnits, currency = 'ETB') => {
  const amount = Number(minorUnits || 0) / 100;
  return `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;
};
</script>

<template>
  <Head title="Subscription & Billing" />

  <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
      <!-- Page Header -->
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-bold text-slate-900">Subscription &amp; Billing</h1>
          <p class="text-sm text-slate-500 mt-1">
            Monitor your active plan, student and staff quotas, renewal dates, and payment receipts.
          </p>
        </div>
        <span
          class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider border self-start sm:self-auto"
          :class="statusBadgeClass"
        >
          {{ (usage?.subscription_status || 'active').replace('_', ' ') }}
        </span>
      </div>

      <!-- Read-Only / Grace Period / Expiring Soon Alert -->
      <div
        v-if="usage?.is_read_only || usage?.is_expired || usage?.is_in_grace_period || (usage?.days_remaining !== null && usage?.days_remaining <= 7)"
        class="rounded-2xl border p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
        :class="(usage?.is_read_only || usage?.is_expired || usage?.is_in_grace_period) ? 'bg-rose-50 border-rose-200 text-rose-900' : 'bg-amber-50 border-amber-200 text-amber-900'"
      >
        <div>
          <p class="font-bold text-sm">
            <template v-if="usage?.is_read_only || usage?.is_expired">
              Your {{ usage.plan_name }} subscription has ended — Read-Only Mode is active.
            </template>
            <template v-else-if="usage?.is_in_grace_period">
              Your subscription is currently in its {{ usage.grace_days }}-day grace period.
            </template>
            <template v-else-if="usage?.days_remaining <= 0">
              Your subscription period ends today.
            </template>
            <template v-else>
              Your {{ usage.plan_name }} plan ends in {{ usage.days_remaining }} day(s) ({{ usage.ends_at }}).
            </template>
          </p>
          <p class="text-xs opacity-85 mt-0.5">
            <template v-if="usage?.is_read_only || usage?.is_expired">
              You can still browse and view all your records, but creating and editing are paused. Contact Beyan Support below to pay via CBE Bank Transfer, Telebirr, or Cash and restore full access immediately.
            </template>
            <template v-else>
              Contact Beyan Support via phone, Telegram, or email below to renew via CBE Bank Transfer or Telebirr without service interruption.
            </template>
          </p>
        </div>
      </div>

      <!-- Current Plan & Quotas -->
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <!-- Plan Summary Card -->
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col justify-between">
          <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Current Plan</p>
            <h2 class="text-2xl font-black text-slate-900 mt-1">{{ usage?.plan_name }}</h2>
            <p class="text-xs text-slate-500 mt-1 capitalize">
              Billing cycle: <span class="font-semibold text-slate-700">{{ usage?.billing_cycle || 'monthly' }}</span>
            </p>
          </div>
          <div class="mt-5 pt-4 border-t border-slate-100 text-xs space-y-1.5">
            <div class="flex justify-between">
              <span class="text-slate-500">Current Period Ends</span>
              <span class="font-semibold text-slate-900">{{ usage?.ends_at || '—' }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-slate-500">Days Remaining</span>
              <span
                class="font-bold"
                :class="(usage?.days_remaining ?? 99) <= 7 ? 'text-rose-600' : 'text-emerald-700'"
              >
                {{ usage?.days_remaining !== null ? `${Math.max(0, usage.days_remaining)} days` : '—' }}
              </span>
            </div>
          </div>
        </div>

        <!-- Student Quota Card -->
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col justify-between">
          <div>
            <div class="flex items-center justify-between">
              <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Active Students Quota</p>
              <span
                v-if="usage?.is_limit_reached"
                class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-700"
              >
                Limit Reached
              </span>
            </div>
            <div class="mt-2 flex items-baseline gap-1.5">
              <span class="text-3xl font-black text-slate-900">{{ usage?.student_count ?? 0 }}</span>
              <span class="text-sm text-slate-500">
                / {{ usage?.is_unlimited ? 'Unlimited' : usage?.student_limit }}
              </span>
            </div>
          </div>
          <div class="mt-4">
            <div class="w-full h-2.5 rounded-full bg-slate-100 overflow-hidden">
              <div
                class="h-full rounded-full transition-all"
                :class="usage?.usage_percentage >= 90 ? 'bg-rose-500' : usage?.usage_percentage >= 75 ? 'bg-amber-500' : 'bg-emerald-500'"
                :style="{ width: usage?.is_unlimited ? '15%' : `${usage?.usage_percentage || 0}%` }"
              ></div>
            </div>
            <p class="text-xs text-slate-500 mt-1.5">
              {{ usage?.is_unlimited ? 'Unlimited active student enrollments.' : `${usage?.usage_percentage || 0}% of plan allowance used.` }}
            </p>
          </div>
        </div>

        <!-- Staff / Users Quota Card -->
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col justify-between">
          <div>
            <div class="flex items-center justify-between">
              <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Staff &amp; User Accounts</p>
              <span
                v-if="usage?.is_user_limit_reached"
                class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-700"
              >
                Limit Reached
              </span>
            </div>
            <div class="mt-2 flex items-baseline gap-1.5">
              <span class="text-3xl font-black text-slate-900">{{ usage?.user_count ?? 0 }}</span>
              <span class="text-sm text-slate-500">
                / {{ usage?.is_user_unlimited ? 'Unlimited' : usage?.user_limit }}
              </span>
            </div>
          </div>
          <div class="mt-4">
            <div class="w-full h-2.5 rounded-full bg-slate-100 overflow-hidden">
              <div
                class="h-full rounded-full transition-all"
                :class="usage?.user_usage_percentage >= 90 ? 'bg-rose-500' : 'bg-indigo-500'"
                :style="{ width: usage?.is_user_unlimited ? '15%' : `${usage?.user_usage_percentage || 0}%` }"
              ></div>
            </div>
            <p class="text-xs text-slate-500 mt-1.5">
              {{ usage?.is_user_unlimited ? 'Unlimited staff and teacher accounts.' : `${usage?.user_usage_percentage || 0}% of user seats occupied.` }}
            </p>
          </div>
        </div>
      </div>

      <!-- Renewal & Upgrade Instructions -->
      <div class="bg-slate-900 text-white rounded-2xl p-6 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
          <h3 class="text-lg font-bold">Renew or Upgrade Your Plan</h3>
          <p class="text-sm text-slate-300 mt-1">
            Pay via CBE Bank Transfer, Telebirr, or Cash and share your reference number with our onboarding team for instant activation.
          </p>
        </div>
        <div class="text-xs space-y-1 bg-slate-800/80 rounded-xl p-4 border border-slate-700 shrink-0">
          <div><span class="text-slate-400">Phone:</span> <span class="font-semibold" dir="ltr">{{ support?.phone }}</span></div>
          <div><span class="text-slate-400">Telegram:</span> <span class="font-semibold" dir="ltr">{{ support?.telegram }}</span></div>
          <div><span class="text-slate-400">Email:</span> <span class="font-semibold" dir="ltr">{{ support?.email }}</span></div>
        </div>
      </div>

      <!-- Available Plans -->
      <div v-if="plans && plans.length" class="space-y-3">
        <h3 class="text-lg font-bold text-slate-900">Available Subscription Plans</h3>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
          <div
            v-for="plan in plans"
            :key="plan.id"
            class="bg-white rounded-2xl border p-5 shadow-xs flex flex-col justify-between"
            :class="plan.slug === usage?.plan_slug ? 'border-emerald-500 ring-2 ring-emerald-500/20' : 'border-slate-200'"
          >
            <div>
              <div class="flex items-center justify-between gap-2">
                <h4 class="font-bold text-slate-900">{{ plan.name }}</h4>
                <span
                  v-if="plan.slug === usage?.plan_slug"
                  class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800"
                >
                  Current
                </span>
                <span
                  v-else-if="plan.badge"
                  class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700"
                >
                  {{ plan.badge }}
                </span>
              </div>
              <div class="mt-3 flex items-baseline gap-1">
                <span class="text-2xl font-black text-slate-900">
                  {{ Number(plan.monthly_price / 100).toLocaleString() }}
                </span>
                <span class="text-xs text-slate-500">{{ plan.currency }} / mo</span>
              </div>
              <p class="text-xs text-slate-500 mt-1">
                {{ plan.student_limit ? `Up to ${plan.student_limit} students` : 'Unlimited students' }}
                <template v-if="plan.user_limit"> · Up to {{ plan.user_limit }} users</template>
              </p>
              <ul v-if="plan.features?.length" class="mt-4 space-y-1.5 text-xs text-slate-600">
                <li v-for="(feat, idx) in plan.features" :key="idx" class="flex items-start gap-2">
                  <span class="text-emerald-600 font-bold">✓</span>
                  <span>{{ feat }}</span>
                </li>
              </ul>
            </div>
          </div>
        </div>
      </div>

      <!-- Subscription Payment History -->
      <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
          <h3 class="text-base font-bold text-slate-900">Subscription Payment History</h3>
          <span class="text-xs text-slate-500">{{ payments?.length || 0 }} record(s)</span>
        </div>

        <div v-if="!payments || payments.length === 0" class="p-8 text-center text-sm text-slate-500">
          No platform subscription payments have been recorded yet.
        </div>

        <div v-else class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
              <tr>
                <th class="px-5 py-3 text-start font-semibold">Date</th>
                <th class="px-5 py-3 text-start font-semibold">Amount</th>
                <th class="px-5 py-3 text-start font-semibold">Method</th>
                <th class="px-5 py-3 text-start font-semibold">Reference</th>
                <th class="px-5 py-3 text-start font-semibold">Status</th>
                <th class="px-5 py-3 text-end font-semibold">Receipt</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="p in payments" :key="p.id" class="hover:bg-slate-50/70">
                <td class="px-5 py-3 text-slate-700 whitespace-nowrap">
                  {{ p.paid_at ? String(p.paid_at).slice(0, 10) : '—' }}
                </td>
                <td class="px-5 py-3 font-semibold text-slate-900 whitespace-nowrap">
                  {{ formatMoney(p.amount, p.currency) }}
                </td>
                <td class="px-5 py-3 capitalize text-slate-600 whitespace-nowrap">
                  {{ String(p.method || '').replace('_', ' ') }}
                </td>
                <td class="px-5 py-3 font-mono text-xs text-slate-600 whitespace-nowrap">
                  {{ p.reference || '—' }}
                </td>
                <td class="px-5 py-3 whitespace-nowrap">
                  <span
                    class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold capitalize"
                    :class="p.status === 'completed' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-700'"
                  >
                    {{ p.status }}
                  </span>
                </td>
                <td class="px-5 py-3 text-end whitespace-nowrap">
                  <a
                    :href="route('billing.payments.receipt', p.id)"
                    target="_blank"
                    rel="noopener"
                    class="text-xs font-semibold text-emerald-700 hover:text-emerald-900 underline"
                  >
                    Print Receipt
                  </a>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
</template>
