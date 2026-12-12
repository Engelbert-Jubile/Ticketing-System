<template>
  <div class="mx-auto max-w-3xl space-y-6 px-4 py-6">
    <MenuPageHeader icon="badge" :title="$t('User Detail')" :description="$t('Informasi lengkap akun pengguna.')">
      <Link :href="backUrl" class="menu-page-action">
        <span class="material-icons text-base">arrow_back</span>
        {{ $t("Kembali") }}
      </Link>
    </MenuPageHeader>

    <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900 sm:p-6" aria-labelledby="user-profile-name">
      <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex min-w-0 items-center gap-4">
          <ProfileAvatar :src="user.photo_url" :template="user.avatar_template" class="h-16 w-16 sm:h-20 sm:w-20" aria-hidden="true" />
          <div class="min-w-0">
            <h2 id="user-profile-name" class="break-words text-xl font-bold">{{ user.name || user.username }}</h2>
            <dl class="mt-2 inline-flex items-center gap-2 rounded-lg bg-slate-100 px-2.5 py-1 text-xs dark:bg-slate-800">
              <dt class="font-medium text-slate-600 dark:text-slate-300">{{ $t('User ID') }}</dt>
              <dd class="font-bold tabular-nums">{{ user.id }}</dd>
            </dl>
          </div>
        </div>

        <div class="flex flex-wrap gap-2">
          <Link
            v-if="can.update"
            :href="user.links.edit"
            class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 dark:bg-blue-500 dark:hover:bg-blue-600"
          >
            <span class="material-icons text-base">edit</span>
            {{ $t("Edit") }}
          </Link>
          <button
            v-if="can.delete"
            type="button"
            class="inline-flex items-center gap-2 rounded-lg border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-600 transition hover:bg-rose-50 dark:border-rose-900/40 dark:text-rose-300 dark:hover:bg-rose-900/20"
            @click="confirmDelete"
          >
            <span class="material-icons text-base">delete</span>
            {{ $t("Hapus") }}
          </button>
        </div>
      </div>

      <dl class="mt-6 grid gap-x-6 gap-y-4 border-t border-slate-200 pt-5 text-sm dark:border-slate-700 sm:grid-cols-2">
        <div v-for="field in profileFields" :key="field.key" class="min-w-0" :class="{ 'sm:col-span-2': field.multiline }">
          <dt class="text-xs font-semibold text-slate-600 dark:text-slate-300">{{ field.label }}</dt>
          <dd class="mt-1 break-words font-medium" :class="{ 'whitespace-pre-wrap': field.multiline }">
            <a v-if="field.key === 'email' && user.email" :href="`mailto:${user.email}`" class="text-blue-700 hover:underline dark:text-blue-300">{{ user.email }}</a>
            <template v-else>{{ user[field.key] || '—' }}</template>
          </dd>
        </div>
        <div class="sm:col-span-2">
          <dt class="text-xs font-semibold text-slate-600 dark:text-slate-300">{{ $t('Roles') }}</dt>
          <dd class="mt-2 flex flex-wrap gap-2">
            <span v-for="role in user.roles" :key="role.name" :class="['rounded-full px-2.5 py-1 text-xs font-semibold', role.badge]">{{ role.label }}</span>
            <span v-if="!user.roles.length">—</span>
          </dd>
        </div>
      </dl>
    </section>

    <Teleport to="body">
      <Transition name="fade">
        <div v-if="deleteDialog.open" class="fixed inset-0 z-50 grid place-items-center bg-black/40 px-4">
          <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xl dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-center gap-2">
              <span class="material-icons text-rose-500">delete</span>
              <h3 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ $t("Hapus User") }}</h3>
            </div>
            <p class="mt-3 text-sm text-slate-600 dark:text-slate-300">
              {{ $t("Anda yakin ingin menghapus akun") }} <strong>{{ user.username }}</strong>?
            </p>
            <div class="mt-6 flex justify-end gap-2">
              <button type="button" class="rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-600 hover:bg-slate-100 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-800" @click="closeDelete">
                {{ $t("Batal") }}
              </button>
              <button type="button" class="inline-flex items-center gap-2 rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700" :disabled="deleteDialog.processing" @click="performDelete">
                <span class="material-icons text-base">delete</span>
                {{ $t("Hapus") }}
              </button>
            </div>
          </div>
        </div>
      </Transition>
    </Teleport>
  </div>
</template>

<script setup>
import MenuPageHeader from '@/Components/MenuPageHeader.vue';
import ProfileAvatar from '@/Components/ProfileAvatar.vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { useI18n } from '@/i18n';

const props = defineProps({
  user: { type: Object, required: true },
  can: { type: Object, default: () => ({}) },
  meta: { type: Object, default: () => ({}) },
});

const deleteDialog = ref({ open: false, processing: false });

function confirmDelete() {
  deleteDialog.value.open = true;
}

function closeDelete() {
  deleteDialog.value.open = false;
}

function performDelete() {
  deleteDialog.value.processing = true;
  router.delete(props.user.links.destroy, {
    preserveScroll: true,
    onFinish: () => {
      deleteDialog.value.processing = false;
      deleteDialog.value.open = false;
    },
  });
}

function handleEscape(event) {
  if (event.key === 'Escape' && deleteDialog.value.open) {
    closeDelete();
  }
}

onMounted(() => document.addEventListener('keydown', handleEscape));
onBeforeUnmount(() => document.removeEventListener('keydown', handleEscape));

const user = computed(() => props.user);
const can = computed(() => props.can ?? {});
const backUrl = computed(() => props.meta?.backUrl || '/');
const { t } = useI18n();
const profileFields = computed(() => [
  { key: 'username', label: t('Username') },
  { key: 'email', label: 'Email' },
  { key: 'first_name', label: t('Nama depan') },
  { key: 'last_name', label: t('Nama belakang') },
  { key: 'unit', label: 'Unit' },
  { key: 'position', label: t('Jabatan') },
  { key: 'phone_wa', label: t('Nomor telepon / WhatsApp') },
  { key: 'address', label: t('Alamat'), multiline: true },
  { key: 'bio', label: t('Tentang pengguna'), multiline: true },
]);
</script>

<style scoped>
.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.15s ease;
}
.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}

.material-icons {
  font-size: inherit;
}
</style>
