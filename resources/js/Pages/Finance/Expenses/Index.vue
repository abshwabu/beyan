<script setup>
import { ref, computed } from 'vue';
import { Head, Link, useForm, usePage, router } from '@inertiajs/vue3';
import Pagination from '@/Components/Pagination.vue';

const props = defineProps({
  expenses: Object,
});

const page = usePage();
const currency = computed(() => page.props.tenant?.currency || 'ETB');

const categoryFilter = ref('');
const startDate = ref('');
const endDate = ref('');

const applyFilters = () => {
  router.get(route('finance.expenses.index'), {
    category: categoryFilter.value || undefined,
    start_date: startDate.value || undefined,
    end_date: endDate.value || undefined,
  }, { preserveState: true, replace: true });
};

const modalOpen = ref(false);
const form = useForm({
  category: 'salaries',
  title: '',
  amount_major: '',
  date: new Date().toISOString().slice(0, 10),
  payment_method: 'cash',
  reference_number: '',
  notes: '',
});

const submitExpense = () => {
  const minorAmount = Math.round(Number(form.amount_major || 0) * 100);
  form
    .transform((data) => ({
      category: data.category,
      title: data.title,
      amount: minorAmount,
      date: data.date,
      payment_method: data.payment_method,
      reference_number: data.reference_number,
      notes: data.notes,
    }))
    .post(route('finance.expenses.store'), {
      preserveScroll: true,
      onSuccess: () => {
        modalOpen.value = false;
        form.reset();
        form.category = 'salaries';
        form.date = new Date().toISOString().slice(0, 10);
        form.payment_method = 'cash';
      },
    });
};

const formatMoney = (minorUnits) => {
  const amt = Number(minorUnits || 0) / 100;
  return `${amt.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency.value}`;
};

const categories = ['salaries', 'rent', 'utilities', 'maintenance', 'supplies', 'other'];
</script>

<template>
  <Head title="Operational Expenses" />

  <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">Operational Expenses</h1>
        <p class="text-sm text-slate-500 mt-1">
          Track salaries, rent, utilities, supplies, and facility maintenance for Income vs. Expense reporting.
        </p>
      </div>
      <div class="flex items-center gap-2">
        <Link
          :href="route('finance.reports.income-expense')"
          class="px-4 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-xs font-bold text-slate-700 transition"
        >
          Income vs Expense Report
        </Link>
        <button
          type="button"
          @click="modalOpen = true"
          class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition"
        >
          + Record Expense
        </button>
      </div>
    </div>

    <!-- Filters -->
    <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap items-center gap-3 text-xs">
      <select v-model="categoryFilter" @change="applyFilters" class="px-3 py-2 rounded-xl border border-slate-300 capitalize">
        <option value="">All Categories</option>
        <option v-for="c in categories" :key="c" :value="c">{{ c }}</option>
      </select>
      <input v-model="startDate" type="date" class="px-3 py-2 rounded-xl border border-slate-300" />
      <span class="text-slate-400">to</span>
      <input v-model="endDate" type="date" class="px-3 py-2 rounded-xl border border-slate-300" />
      <button type="button" @click="applyFilters" class="px-4 py-2 rounded-xl bg-slate-900 text-white font-bold">
        Filter
      </button>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
          <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
            <tr>
              <th class="px-5 py-3 text-start font-semibold">Date</th>
              <th class="px-5 py-3 text-start font-semibold">Category</th>
              <th class="px-5 py-3 text-start font-semibold">Title &amp; Notes</th>
              <th class="px-5 py-3 text-start font-semibold">Method / Ref</th>
              <th class="px-5 py-3 text-start font-semibold">Recorded By</th>
              <th class="px-5 py-3 text-end font-semibold">Amount</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="exp in expenses.data" :key="exp.id" class="hover:bg-slate-50/70">
              <td class="px-5 py-3 font-mono text-xs text-slate-600 whitespace-nowrap">
                {{ exp.date ? String(exp.date).slice(0, 10) : '—' }}
              </td>
              <td class="px-5 py-3 whitespace-nowrap">
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold capitalize bg-slate-100 text-slate-700">
                  {{ exp.category }}
                </span>
              </td>
              <td class="px-5 py-3">
                <div class="font-semibold text-slate-900">{{ exp.title }}</div>
                <div v-if="exp.notes" class="text-xs text-slate-500">{{ exp.notes }}</div>
              </td>
              <td class="px-5 py-3 text-xs text-slate-600 capitalize whitespace-nowrap">
                {{ (exp.payment_method || 'cash').replace('_', ' ') }}
                <span v-if="exp.reference_number" class="font-mono text-slate-400"> · {{ exp.reference_number }}</span>
              </td>
              <td class="px-5 py-3 text-xs text-slate-600 whitespace-nowrap">
                {{ exp.recorder?.name || 'Staff' }}
              </td>
              <td class="px-5 py-3 text-end font-bold text-rose-700 whitespace-nowrap">
                {{ formatMoney(exp.amount) }}
              </td>
            </tr>
            <tr v-if="!expenses.data?.length">
              <td colspan="6" class="px-5 py-10 text-center text-sm text-slate-400">
                No operational expenses recorded yet.
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <Pagination :links="expenses.links" :from="expenses.from" :to="expenses.to" :total="expenses.total" />
    </div>

    <!-- Add Expense Modal -->
    <div v-if="modalOpen" class="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4">
      <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-200">
        <h2 class="text-lg font-bold text-slate-900 mb-4">Record Operational Expense</h2>
        <form @submit.prevent="submitExpense" class="space-y-4 text-xs">
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block font-bold text-slate-700 uppercase mb-1">Category *</label>
              <select v-model="form.category" class="w-full px-3 py-2 border border-slate-300 rounded-xl capitalize">
                <option v-for="c in categories" :key="c" :value="c">{{ c }}</option>
              </select>
              <p v-if="form.errors.category" class="text-rose-600 mt-1">{{ form.errors.category }}</p>
            </div>
            <div>
              <label class="block font-bold text-slate-700 uppercase mb-1">Date *</label>
              <input v-model="form.date" type="date" required class="w-full px-3 py-2 border border-slate-300 rounded-xl" />
              <p v-if="form.errors.date" class="text-rose-600 mt-1">{{ form.errors.date }}</p>
            </div>
          </div>

          <div>
            <label class="block font-bold text-slate-700 uppercase mb-1">Description / Title *</label>
            <input v-model="form.title" type="text" required placeholder="e.g. Monthly Teacher Salaries" class="w-full px-3 py-2 border border-slate-300 rounded-xl" />
            <p v-if="form.errors.title" class="text-rose-600 mt-1">{{ form.errors.title }}</p>
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block font-bold text-slate-700 uppercase mb-1">Amount ({{ currency }}) *</label>
              <input v-model="form.amount_major" type="number" step="0.01" min="0.01" required class="w-full px-3 py-2 border border-slate-300 rounded-xl font-mono" />
              <p v-if="form.errors.amount" class="text-rose-600 mt-1">{{ form.errors.amount }}</p>
            </div>
            <div>
              <label class="block font-bold text-slate-700 uppercase mb-1">Payment Method</label>
              <select v-model="form.payment_method" class="w-full px-3 py-2 border border-slate-300 rounded-xl">
                <option value="cash">Cash</option>
                <option value="bank_transfer">Bank Transfer</option>
                <option value="mobile_money">Mobile Money</option>
              </select>
            </div>
          </div>

          <div>
            <label class="block font-bold text-slate-700 uppercase mb-1">Reference #</label>
            <input v-model="form.reference_number" type="text" class="w-full px-3 py-2 border border-slate-300 rounded-xl font-mono" />
          </div>

          <div>
            <label class="block font-bold text-slate-700 uppercase mb-1">Notes</label>
            <textarea v-model="form.notes" rows="2" class="w-full px-3 py-2 border border-slate-300 rounded-xl"></textarea>
          </div>

          <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
            <button type="button" @click="modalOpen = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Cancel</button>
            <button type="submit" :disabled="form.processing" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold disabled:opacity-50">
              {{ form.processing ? 'Saving...' : 'Save Expense' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>
