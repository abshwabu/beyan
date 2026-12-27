<script setup>
import { computed, onMounted, onUnmounted } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from '@/composables/useI18n';

const props = defineProps({
  open: {
    type: Boolean,
    default: false,
  },
  subscription: {
    type: Object,
    default: null,
  },
  payload: {
    type: Object,
    default: null,
  },
  canManageBilling: {
    type: Boolean,
    default: false,
  },
});

const emit = defineEmits(['close']);
const { t } = useI18n();

const planName = computed(() => props.payload?.plan_name || props.subscription?.plan_name || 'Subscription');
const endsAt = computed(() => props.payload?.ends_at || props.subscription?.ends_at || null);
const support = computed(() => props.payload?.support || props.subscription?.support || {
  phone: '+251 91 123 4567',
  email: 'salam@beyan.io',
  telegram: '@beyan_academy',
});

const onKeydown = (e) => {
  if (e.key === 'Escape' && props.open) {
    emit('close');
  }
};

onMounted(() => {
  if (typeof window !== 'undefined') {
    window.addEventListener('keydown', onKeydown);
  }
});

onUnmounted(() => {
  if (typeof window !== 'undefined') {
    window.removeEventListener('keydown', onKeydown);
  }
});
</script>

<template>
  <Teleport to="body">
    <Transition
      enter-active-class="transition duration-200 ease-out"
      enter-from-class="opacity-0"
      enter-to-class="opacity-100"
      leave-active-class="transition duration-150 ease-in"
      leave-from-class="opacity-100"
      leave-to-class="opacity-0"
    >
      <div
        v-if="open"
        class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="subscription-paywall-title"
        @click.self="emit('close')"
      >
        <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden">
          <!-- Accent Header -->
          <div class="bg-gradient-to-r from-rose-600 to-amber-600 px-6 py-5 text-white flex items-start justify-between gap-4">
            <div class="flex items-start gap-3">
              <div class="w-10 h-10 rounded-xl bg-white/20 flex items-center justify-center shrink-0 text-xl">
                🔒
              </div>
              <div>
                <h2 id="subscription-paywall-title" class="text-base sm:text-lg font-extrabold leading-snug">
                  {{ t('paywall.title', 'Subscription Ended — Payment Required') }}
                </h2>
                <p class="text-xs text-white/90 mt-0.5">
                  {{ t('paywall.subtitle', 'Your workspace is currently in read-only mode.') }}
                </p>
              </div>
            </div>
            <button
              type="button"
              @click="emit('close')"
              class="text-white/80 hover:text-white font-bold text-lg leading-none p-1 rounded-lg hover:bg-white/10 transition"
              aria-label="Close"
            >
              ✕
            </button>
          </div>

          <!-- Body -->
          <div class="p-6 space-y-5">
            <p class="text-sm text-slate-600 leading-relaxed">
              {{ t('paywall.body', 'You can continue browsing and viewing all your madrasa records, students, attendance, and reports. To create, edit, or update records, please renew your subscription.') }}
            </p>

            <!-- Plan Summary Strip -->
            <div class="grid grid-cols-2 gap-3 p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs">
              <div>
                <div class="text-slate-400 font-semibold uppercase tracking-wider text-[10px]">
                  {{ t('paywall.plan_label', 'Plan') }}
                </div>
                <div class="font-bold text-slate-900 mt-0.5">{{ planName }}</div>
              </div>
              <div>
                <div class="text-slate-400 font-semibold uppercase tracking-wider text-[10px]">
                  {{ t('paywall.ended_label', 'Ended On') }}
                </div>
                <div class="font-bold text-rose-700 mt-0.5" dir="ltr">{{ endsAt || '—' }}</div>
              </div>
            </div>

            <!-- Payment & Support Box -->
            <div class="p-4 rounded-xl bg-emerald-50/70 border border-emerald-200 space-y-2.5 text-xs">
              <div class="font-bold text-emerald-950">
                {{ t('paywall.payment_methods_title', 'How to Renew Your Subscription') }}
              </div>
              <p class="text-emerald-900/85 leading-relaxed">
                {{ t('paywall.payment_methods_desc', 'Complete your payment via CBE Bank Transfer, Telebirr, or Cash and share your payment reference with Beyan Support for immediate reactivation.') }}
              </p>
              <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 pt-1 text-[11px]">
                <div v-if="support?.phone" class="bg-white rounded-lg px-2.5 py-2 border border-emerald-200/80">
                  <span class="text-slate-400 block font-semibold">Phone</span>
                  <span class="font-bold text-slate-900" dir="ltr">{{ support.phone }}</span>
                </div>
                <div v-if="support?.telegram" class="bg-white rounded-lg px-2.5 py-2 border border-emerald-200/80">
                  <span class="text-slate-400 block font-semibold">Telegram</span>
                  <span class="font-bold text-slate-900" dir="ltr">{{ support.telegram }}</span>
                </div>
                <div v-if="support?.email" class="bg-white rounded-lg px-2.5 py-2 border border-emerald-200/80">
                  <span class="text-slate-400 block font-semibold">Email</span>
                  <span class="font-bold text-slate-900 truncate block" dir="ltr">{{ support.email }}</span>
                </div>
              </div>
            </div>

            <p v-if="!canManageBilling" class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3.5 py-2.5 font-medium">
              {{ t('paywall.contact_admin_note', 'Please notify your madrasa owner or administrator to complete subscription renewal.') }}
            </p>

            <!-- Action Buttons -->
            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-1">
              <button
                type="button"
                @click="emit('close')"
                class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition text-center"
              >
                {{ t('paywall.continue_viewing', 'Continue Viewing (Read-Only)') }}
              </button>
              <Link
                v-if="canManageBilling"
                :href="route('billing.index')"
                @click="emit('close')"
                class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-sm transition text-center"
              >
                {{ t('paywall.go_to_billing', 'Go to Billing & Renew') }} →
              </Link>
            </div>
          </div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>
