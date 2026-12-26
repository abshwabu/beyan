<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';

const props = defineProps({
  institution: Object,
  support: Object,
  reason: String,
});

const page = usePage();
const impersonation = computed(() => page.props.impersonation);
</script>

<template>
  <Head title="Subscription Suspended" />

  <div class="min-h-screen bg-slate-100 flex items-center justify-center p-4">
    <div class="max-w-lg w-full bg-white rounded-3xl border border-slate-200 shadow-lg overflow-hidden">
      <div class="bg-rose-600 px-6 py-5 text-white">
        <div class="flex items-center gap-3">
          <div class="w-10 h-10 rounded-xl bg-white/15 flex items-center justify-center text-xl font-bold">
            !
          </div>
          <div>
            <p class="text-xs uppercase tracking-wider font-semibold text-rose-100">Workspace Access Paused</p>
            <h1 class="text-xl font-bold">{{ institution?.name || 'Madrasa Workspace' }}</h1>
          </div>
        </div>
      </div>

      <div class="p-6 space-y-5">
        <div class="rounded-xl bg-rose-50 border border-rose-200 p-4 text-sm text-rose-900">
          {{ reason || 'Your institution subscription is currently suspended or inactive. Please renew to restore workspace access.' }}
        </div>

        <div class="grid grid-cols-2 gap-3 text-xs bg-slate-50 rounded-xl p-4 border border-slate-200">
          <div>
            <span class="text-slate-500 block">Status</span>
            <span class="font-bold text-rose-700 uppercase">{{ institution?.status || 'suspended' }}</span>
          </div>
          <div>
            <span class="text-slate-500 block">Plan</span>
            <span class="font-bold text-slate-900 capitalize">{{ institution?.subscription_plan || 'trial' }}</span>
          </div>
          <div class="col-span-2" v-if="institution?.subscription_ends_at">
            <span class="text-slate-500 block">Subscription End Date</span>
            <span class="font-semibold text-slate-800">{{ institution.subscription_ends_at }}</span>
          </div>
        </div>

        <div class="space-y-2 text-sm text-slate-600">
          <p class="font-semibold text-slate-900">How to restore access immediately:</p>
          <p>
            Complete your subscription renewal via CBE Bank Transfer or Telebirr and send the confirmation reference to Beyan Support:
          </p>
          <div class="rounded-xl bg-slate-900 text-slate-100 p-4 text-xs space-y-1.5">
            <div><span class="text-slate-400">Phone:</span> <span class="font-semibold" dir="ltr">{{ support?.phone }}</span></div>
            <div><span class="text-slate-400">Telegram:</span> <span class="font-semibold" dir="ltr">{{ support?.telegram }}</span></div>
            <div><span class="text-slate-400">Email:</span> <span class="font-semibold" dir="ltr">{{ support?.email }}</span></div>
          </div>
        </div>

        <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
          <Link
            v-if="impersonation?.active"
            :href="route('platform.impersonate.stop')"
            method="post"
            as="button"
            class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold text-sm transition"
          >
            Exit Impersonation
          </Link>

          <Link
            :href="route('logout')"
            method="post"
            as="button"
            class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-800 font-semibold text-sm transition ms-auto"
          >
            Log Out
          </Link>
        </div>
      </div>
    </div>
  </div>
</template>
