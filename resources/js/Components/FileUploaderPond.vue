<template>
  <div class="file-uploader-pond">
    <input ref="inputRef" type="file" />
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { route as ziggyRoute } from 'ziggy-js';
import indonesianLabels from 'filepond/locale/id-id.js';
import { translateUi, uiLocale } from '../i18n';
import { defaultAttachmentExtensions } from '../utils/attachmentFilters';

const props = defineProps({
  processUrl: { type: String, default: '' },
  revertUrl: { type: String, default: '' },
  multiple: { type: Boolean, default: false },
  maxFiles: { type: Number, default: null },
  requireSuccessfulUploads: Boolean,
  extensions: { type: Array, default: () => defaultAttachmentExtensions },
  meta: {
    type: Object,
    default: () => ({}),
  },
  disabled: {
    type: Boolean,
    default: false,
  },
});

const resolveRoute = (name, params = {}) => {
  const locale = typeof window !== 'undefined'
    ? (window.location.pathname.match(/^\/(en|id)\b/)?.[1] ?? '')
    : ''
  const finalParams = (params && typeof params === 'object' && !Array.isArray(params))
    ? (locale && !('locale' in params) ? { locale, ...params } : params)
    : params

  try {
    return ziggyRoute(name, finalParams, false);
  } catch (_) {
    if (typeof window !== 'undefined' && typeof window.route === 'function') {
      return window.route(name, finalParams, false);
    }
    return '#';
  }
};

const detectLocalePrefix = () => {
  if (typeof window === 'undefined') return '';
  const match = window.location.pathname.match(/^\/(en|id)\b/);
  return match ? `/${match[1]}` : '';
};

const normalizeEndpoint = (value, fallback) => {
  if (typeof value !== 'string' || value.trim() === '' || value.trim() === '#') {
    return fallback;
  }
  return value;
};

const localePrefix = detectLocalePrefix();
const defaultProcess = normalizeEndpoint(resolveRoute('attachments.process'), `${localePrefix}/dashboard/attachments`);
const defaultRevert = normalizeEndpoint(resolveRoute('attachments.revert'), `${localePrefix}/dashboard/attachments/revert`);

const processEndpoint = computed(() => normalizeEndpoint(props.processUrl, defaultProcess));
const revertEndpoint = computed(() => normalizeEndpoint(props.revertUrl, defaultRevert));
const acceptedFileTypes = computed(() => props.extensions.map(extension => `.${extension}`));

const emit = defineEmits(['uploaded', 'removed', 'error']);

const inputRef = ref(null);
let pondInstance = null;
let labelOptions = {};
let uploadForm;
let guardSubmit;

const disableInstance = state => {
  if (!pondInstance) {
    return;
  }
  pondInstance.setOptions({
    disabled: Boolean(state),
    allowBrowse: !state,
    allowDrop: !state,
    allowPaste: !state,
  });
};

const resetFiles = () => {
  if (pondInstance) {
    pondInstance.removeFiles();
  }
};

defineExpose({ reset: resetFiles });

onMounted(async () => {
  const token = document.head.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

  const [pondModule, validateTypeModule, validateSizeModule] = await Promise.all([
    import('filepond'),
    import('filepond-plugin-file-validate-type'),
    import('filepond-plugin-file-validate-size'),
    import('filepond/dist/filepond.min.css'),
  ]);
  if (!inputRef.value) return;

  const FilePondGlobal = pondModule.default ?? pondModule;
  const registerPlugin = FilePondGlobal.registerPlugin ?? pondModule.registerPlugin;
  const create = FilePondGlobal.create ?? pondModule.create ?? FilePondGlobal;

  const validateType = validateTypeModule.default ?? validateTypeModule;
  const validateSize = validateSizeModule.default ?? validateSizeModule;

  if (typeof registerPlugin === 'function') {
    registerPlugin(validateType, validateSize);
  }

  const defaults = pondModule.getOptions();
  const labels = Object.entries(indonesianLabels).filter(([key]) => Object.hasOwn(defaults, key));
  labelOptions = {
    'en-US': Object.fromEntries(labels.map(([key]) => [key, defaults[key]])),
    'id-ID': Object.fromEntries(labels),
  };

  uploadForm = inputRef.value.closest('form');
  pondInstance = create(inputRef.value, {
    ...labelOptions[uiLocale.value],
    name: 'file',
    allowMultiple: props.multiple,
    maxFiles: props.multiple ? props.maxFiles : 1,
    maxFileSize: 10 * 1024 * 1024,
    fileSizeBase: 1024,
    acceptedFileTypes: acceptedFileTypes.value,
    fileValidateTypeDetectType: file => Promise.resolve(file.name?.match(/\.[^.]+$/)?.[0].toLowerCase() ?? ''),
    allowBrowse: !props.disabled,
    allowDrop: !props.disabled,
    allowPaste: !props.disabled,
    server: {
      process: {
        url: processEndpoint.value,
        method: 'POST',
        headers: {
          'X-CSRF-TOKEN': token,
        },
        withCredentials: false,
        ondata: formData => {
          Object.entries(props.meta ?? {}).forEach(([key, value]) => {
            if (value === undefined || value === null) {
              return;
            }
            formData.set(key, value);
          });

          return formData;
        },
        onload: response => {
          try {
            const payload = JSON.parse(response);
            emit('uploaded', payload);
            return payload.id ?? response;
          } catch (error) {
            emit('uploaded', { id: response });
            return response;
          }
        },
        onerror: response => {
          emit('error', response);
        },
      },
      revert: {
        url: revertEndpoint.value,
        method: 'DELETE',
        headers: {
          'X-CSRF-TOKEN': token,
        },
      },
    },
  });

  pondInstance.on('processfile', (error, file) => {
    if (error) {
      emit('error', error);
    }
  });

  pondInstance.on('removefile', (_, file) => {
    const serverId = file?.serverId || file?.source;
    if (typeof serverId === 'string') {
      emit('removed', serverId);
    } else if (props.requireSuccessfulUploads) {
      emit('removed', null);
    }
  });

  const { INIT, IDLE, LOADING, PROCESSING, PROCESSING_QUEUED, PROCESSING_COMPLETE } = pondModule.FileStatus;
  const pendingStatuses = new Set([INIT, IDLE, LOADING, PROCESSING, PROCESSING_QUEUED]);
  guardSubmit = event => {
    const hasUnfinishedFile = pondInstance.getFiles().some(file => props.requireSuccessfulUploads
      ? file.status !== PROCESSING_COMPLETE
      : pendingStatuses.has(file.status));
    if (!hasUnfinishedFile) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    emit('error', translateUi('Selesaikan atau hapus unggahan yang belum selesai sebelum menyimpan.'));
  };
  uploadForm?.addEventListener('submit', guardSubmit, true);
  disableInstance(props.disabled);
});

onBeforeUnmount(() => {
  uploadForm?.removeEventListener('submit', guardSubmit, true);
  if (pondInstance) {
    pondInstance.destroy();
    pondInstance = null;
  }
});

watch(acceptedFileTypes, types => pondInstance?.setOptions({ acceptedFileTypes: types }));

watch(
  () => props.disabled,
  value => {
    disableInstance(value);
  }
);

watch(uiLocale, locale => pondInstance?.setOptions(labelOptions[locale]));
</script>

<style scoped>
.file-uploader-pond {
  padding-bottom: 1.5rem;
}

.file-uploader-pond :deep(.filepond--root) {
  margin-bottom: 0;
}

input[type='file'] {
  display: none;
}
</style>
