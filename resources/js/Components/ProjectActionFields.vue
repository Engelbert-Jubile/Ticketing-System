<template>
  <div class="grid gap-4 text-sm sm:grid-cols-2">
    <div class="sm:col-span-2">
      <label :for="prefix + '-title'" class="block font-semibold">{{ $t('Judul Action') }} <span class="text-rose-600">*</span></label>
      <input :id="prefix + '-title'" v-model="item.title" :class="inputClass" maxlength="60" :placeholder="$t('Contoh: Workshop Implementasi')" />
      <p v-if="error('title')" role="alert" :class="errorClass">{{ error('title') }}</p>
    </div>
    <div>
      <label class="block font-semibold">{{ $t('Penanggung Jawab') }}</label>
      <FancySelect v-model="item.pic_user_id" :options="picOptions" :aria-label="$t('Penanggung Jawab')" class="mt-1" clear-on-reselect />
      <p v-if="error('pic_user_id')" role="alert" :class="errorClass">{{ error('pic_user_id') }}</p>
    </div>
    <div>
      <label class="block font-semibold">Status</label>
      <FancySelect v-model="item.status_id" :options="statuses" aria-label="Status" class="mt-1" clear-on-reselect />
      <p v-if="error('status_id')" role="alert" :class="errorClass">{{ error('status_id') }}</p>
    </div>
    <div>
      <label class="block font-semibold">{{ $t('Mulai') }}</label>
      <DatePickerFlatpickr v-model="item.start_date" :config="dateConfig" :aria-label="$t('Mulai')" class="mt-1" placeholder="dd/mm/yyyy hh:mm" />
      <p v-if="error('start_date')" role="alert" :class="errorClass">{{ error('start_date') }}</p>
    </div>
    <div>
      <label class="block font-semibold">{{ $t('Selesai') }}</label>
      <DatePickerFlatpickr v-model="item.end_date" :config="dateConfig" :aria-label="$t('Selesai')" class="mt-1" placeholder="dd/mm/yyyy hh:mm" />
      <p v-if="error('end_date')" role="alert" :class="errorClass">{{ error('end_date') }}</p>
    </div>
    <div>
      <label :for="prefix + '-progress'" class="block font-semibold">{{ $t('Progress (%)') }}</label>
      <input :id="prefix + '-progress'" v-model.number="item.progress" :class="inputClass" type="number" min="0" max="100" />
      <p v-if="error('progress')" role="alert" :class="errorClass">{{ error('progress') }}</p>
    </div>
    <div class="sm:col-span-2">
      <label :for="prefix + '-description'" class="block font-semibold">{{ $t('Deskripsi') }}</label>
      <textarea :id="prefix + '-description'" v-model="item.description" :class="inputClass" rows="2" :placeholder="$t('Penjelasan singkat action')" />
      <p v-if="error('description')" role="alert" :class="errorClass">{{ error('description') }}</p>
    </div>
  </div>
</template>

<script setup>
import DatePickerFlatpickr from './DatePickerFlatpickr.vue'
import FancySelect from './FancySelect.vue'

const props = defineProps({
  prefix: { type: String, required: true },
  errors: { type: Object, required: true },
  statuses: { type: Array, required: true },
  picOptions: { type: Array, required: true },
  dateConfig: { type: Object, required: true },
})
const item = defineModel({ type: Object, required: true })
const error = field => props.errors[`${props.prefix}.${field}`]
const inputClass = 'mt-1 w-full rounded-xl border-slate-300 bg-white text-sm dark:border-slate-600 dark:bg-slate-900'
const errorClass = 'mt-1 text-xs text-rose-600 dark:text-rose-400'
</script>
