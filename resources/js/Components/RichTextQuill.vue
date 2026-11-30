<template>
  <div class="rich-text-quill" ref="container" @paste.capture="handlePaste"></div>
  <p v-if="imageError" class="px-3 py-2 text-xs text-red-600 dark:text-red-400" role="status">
    {{ uiText(imageError) }}
  </p>
</template>

<script setup>
import { translateUi as uiText } from '../i18n'

import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
  modelValue: { type: String, default: '' },
  placeholder: { type: String, default: () => uiText("Tulis deskripsi di sini…") },
  inlineImages: { type: Boolean, default: false },
  disabled: Boolean,
  ariaLabel: String,
  toolbar: {
    type: Array,
    default: () => [
      [{ header: [1, 2, 3, false] }],
      ['bold', 'italic', 'underline', 'strike', 'blockquote'],
      [{ list: 'ordered' }, { list: 'bullet' }],
      [{ align: [] }],
      ['link', 'code-block'],
      ['clean'],
    ],
  },
});

const emit = defineEmits(['update:modelValue', 'blur', 'image-processing']);

const container = ref(null);
const imageError = ref('');
const imageTagPattern = /<img(?=[\s/>])/i;
const imageFormats = ['image/png', 'image/jpeg'];
const imageLimit = 'Maksimal 5 gambar dengan total ukuran 4 MB.';
const imageFormatError = 'Tempel gambar JPG atau PNG yang valid.';
let quillInstance = null;
let Delta;
let readingImages = false;

const ensureValue = value => (value == null || value === '' ? '' : value);

function readImage(file) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(reader.result);
    reader.onerror = reject;
    reader.onabort = reject;
    reader.readAsDataURL(file);
  });
}

async function handlePaste(event) {
  const editor = quillInstance;
  if (props.disabled || !props.inlineImages || !editor?.root.contains(event.target) || !event.clipboardData) return;

  const { clipboardData } = event;
  const files = Array.from(clipboardData.files).filter(file => file.type.startsWith('image/'));
  const html = clipboardData.getData('text/html');
  if (!files.length && !imageTagPattern.test(html)) return;

  event.preventDefault();
  event.stopPropagation();
  if (readingImages) return;

  const range = editor.getSelection();
  if (!range) return;
  if (files.length > 5 || files.reduce((total, file) => total + file.size, 0) > 4 * 1024 * 1024) {
    imageError.value = imageLimit;
    return;
  }
  const supportedFiles = files.filter(file => imageFormats.includes(file.type));
  imageError.value = supportedFiles.length === files.length ? '' : imageFormatError;
  const plain = clipboardData.getData('text/plain');

  let start = range.index;
  let end = start + range.length;
  const trackSelection = change => {
    start = change.transformPosition(start, true);
    end = change.transformPosition(end, true);
  };
  editor.on('text-change', trackSelection);
  readingImages = true;
  emit('image-processing', true);

  try {
    const sources = await Promise.all(supportedFiles.map(readImage));
    if (editor !== quillInstance) return;

    const copied = html ? editor.clipboard.convert(html) : new Delta().insert(plain);
    const pasted = new Delta();
    for (const { insert, attributes } of copied.ops) {
      if (!insert?.image) {
        pasted.insert(insert, attributes);
        continue;
      }

      const src = sources.shift() ?? insert.image;
      if (/^data:image\/(png|jpeg);base64,/i.test(src)) {
        pasted.insert({ image: src }, attributes);
      } else {
        imageError.value = imageFormatError;
      }
    }
    for (const src of sources) pasted.insert({ image: src });

    if (pasted.length()) {
      const cursor = start + pasted.length();
      editor.updateContents(new Delta().retain(start).delete(end - start).concat(pasted), 'user');
      editor.setSelection(cursor, 0, 'silent');
    }
  } catch (_) {
    imageError.value = imageFormatError;
  } finally {
    editor.off('text-change', trackSelection);
    readingImages = false;
    emit('image-processing', false);
  }
}

function syncValue() {
  const html = quillInstance.root.innerHTML;
  emit('update:modelValue', html === '<p><br></p>' ? '' : html);
}

onMounted(async () => {
  const [{ default: Quill }] = await Promise.all([
    import('quill'),
    import('quill/dist/quill.snow.css'),
  ]);

  if (!container.value) return;
  Delta = Quill.import('delta');
  quillInstance = new Quill(container.value, {
    theme: 'snow',
    placeholder: props.placeholder,
    readOnly: props.disabled,
    modules: {
      toolbar: props.toolbar,
    },
  });
  if (props.ariaLabel) quillInstance.root.setAttribute('aria-label', props.ariaLabel);

  if (props.modelValue) {
    quillInstance.clipboard.dangerouslyPasteHTML(props.modelValue);
  }

  quillInstance.on('text-change', syncValue);

  quillInstance.on('selection-change', range => {
    if (!range) {
      emit('blur');
    }
  });
});

watch(
  () => props.modelValue,
  value => {
    if (!quillInstance) return;
    const current = quillInstance.root.innerHTML;
    const incoming = ensureValue(value);
    if (incoming !== current) {
      const selection = quillInstance.getSelection();
      quillInstance.root.innerHTML = incoming;
      if (selection) {
        quillInstance.setSelection(selection);
      }
    }
  }
);

watch(() => props.disabled, disabled => quillInstance?.enable(!disabled));

onBeforeUnmount(() => {
  if (quillInstance) {
    quillInstance.off('text-change');
    quillInstance.off('selection-change');
    quillInstance = null;
  }
  if (readingImages) emit('image-processing', false);
});
</script>

<style scoped>
.rich-text-quill :deep(.ql-toolbar) {
  border-radius: 0.75rem 0.75rem 0 0;
  border-color: rgba(148, 163, 184, 0.35);
}

.rich-text-quill :deep(.ql-container) {
  min-height: 180px;
  border-radius: 0 0 0.75rem 0.75rem;
  border-color: rgba(148, 163, 184, 0.35);
  font-size: 0.95rem;
}

.dark .rich-text-quill :deep(.ql-toolbar),
.dark .rich-text-quill :deep(.ql-container) {
  border-color: rgba(71, 85, 105, 0.6);
}
</style>
