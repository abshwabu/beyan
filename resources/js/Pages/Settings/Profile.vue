<script setup>
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps({
  user: Object,
});

const profileForm = useForm({
  name: props.user?.name || '',
  email: props.user?.email || '',
  phone: props.user?.phone || '',
  locale: props.user?.locale || 'en',
});

const passwordForm = useForm({
  current_password: '',
  password: '',
  password_confirmation: '',
});

const saveProfile = () => {
  profileForm.put(route('profile.update'), { preserveScroll: true });
};

const savePassword = () => {
  passwordForm.put(route('profile.password'), {
    preserveScroll: true,
    onSuccess: () => passwordForm.reset(),
  });
};
</script>

<template>
  <Head title="My Profile" />

  <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <div>
      <h1 class="text-2xl font-bold text-slate-900">My Profile &amp; Security</h1>
      <p class="text-sm text-slate-500 mt-1">Manage your personal account details, preferred interface language, and password.</p>
    </div>

    <!-- Profile Details -->
    <form @submit.prevent="saveProfile" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-4 text-sm">
      <h2 class="text-base font-bold text-slate-900 pb-2 border-b border-slate-100">Account Details</h2>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Full Name *</label>
          <input v-model="profileForm.name" type="text" required class="w-full px-3.5 py-2 border border-slate-300 rounded-xl" />
          <p v-if="profileForm.errors.name" class="text-xs text-rose-600 mt-1">{{ profileForm.errors.name }}</p>
        </div>
        <div>
          <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Email Address *</label>
          <input v-model="profileForm.email" type="email" dir="ltr" required class="w-full px-3.5 py-2 border border-slate-300 rounded-xl" />
          <p v-if="profileForm.errors.email" class="text-xs text-rose-600 mt-1">{{ profileForm.errors.email }}</p>
        </div>
        <div>
          <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Phone</label>
          <input v-model="profileForm.phone" type="text" dir="ltr" class="w-full px-3.5 py-2 border border-slate-300 rounded-xl" />
          <p v-if="profileForm.errors.phone" class="text-xs text-rose-600 mt-1">{{ profileForm.errors.phone }}</p>
        </div>
        <div>
          <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Preferred Language</label>
          <select v-model="profileForm.locale" class="w-full px-3.5 py-2 border border-slate-300 rounded-xl">
            <option value="en">English</option>
            <option value="am">አማርኛ (Amharic)</option>
            <option value="om">Afaan Oromoo</option>
            <option value="ar">العربية (Arabic - RTL)</option>
          </select>
          <p v-if="profileForm.errors.locale" class="text-xs text-rose-600 mt-1">{{ profileForm.errors.locale }}</p>
        </div>
      </div>

      <div class="flex justify-end pt-2">
        <button
          type="submit"
          :disabled="profileForm.processing"
          class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-xs disabled:opacity-50"
        >
          {{ profileForm.processing ? 'Saving...' : 'Save Profile' }}
        </button>
      </div>
    </form>

    <!-- Change Password -->
    <form @submit.prevent="savePassword" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-4 text-sm">
      <h2 class="text-base font-bold text-slate-900 pb-2 border-b border-slate-100">Change Password</h2>

      <div>
        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Current Password *</label>
        <input v-model="passwordForm.current_password" type="password" required class="w-full px-3.5 py-2 border border-slate-300 rounded-xl" />
        <p v-if="passwordForm.errors.current_password" class="text-xs text-rose-600 mt-1">{{ passwordForm.errors.current_password }}</p>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-bold uppercase text-slate-600 mb-1">New Password *</label>
          <input v-model="passwordForm.password" type="password" required minlength="8" class="w-full px-3.5 py-2 border border-slate-300 rounded-xl" />
          <p v-if="passwordForm.errors.password" class="text-xs text-rose-600 mt-1">{{ passwordForm.errors.password }}</p>
        </div>
        <div>
          <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Confirm New Password *</label>
          <input v-model="passwordForm.password_confirmation" type="password" required minlength="8" class="w-full px-3.5 py-2 border border-slate-300 rounded-xl" />
        </div>
      </div>

      <div class="flex justify-end pt-2">
        <button
          type="submit"
          :disabled="passwordForm.processing"
          class="px-5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-xs disabled:opacity-50"
        >
          {{ passwordForm.processing ? 'Updating...' : 'Update Password' }}
        </button>
      </div>
    </form>
  </div>
</template>
