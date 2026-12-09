<template>
  <div ref="editorFrame" class="relative">
    <div class="rich-text-quill" ref="container" @paste.capture="handlePaste" @click="selectImage"
      @keydown.capture="handleImageKey" @scroll.capture="positionImageAction"></div>
    <button v-if="selectedImage && !disabled" type="button" :style="imageActionPosition"
      class="absolute z-10 rounded-md bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white shadow hover:bg-rose-700"
      @mousedown.prevent @click="removeSelectedImage">
      {{ uiText('Hapus gambar') }}
    </button>
  </div>
  <p v-if="imageError" class="px-3 py-2 text-xs text-red-600 dark:text-red-400" role="status">
    {{ uiText(imageError) }}
  </p>
</template>

<script setup>
import { translateUi as uiText } from '../i18n'

import { onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';

const props = defineProps({
  modelValue: { type: String, default: '' },
  placeholder: { type: String, default: () => uiText("Tulis deskripsi di sini…") },
  inlineImages: { type: Boolean, default: false },
  countCharacters: Boolean,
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

const emit = defineEmits(['update:modelValue', 'blur', 'image-processing', 'character-count']);

const container = ref(null);
const editorFrame = ref(null);
const selectedImage = shallowRef(null);
const imageActionPosition = ref({});
const imageError = ref('');
const imageTagPattern = /<img(?=[\s/>])/i;
const imageFormats = ['image/png', 'image/jpeg'];
const imageLimit = 'Maksimal 5 gambar dengan total ukuran 4 MB.';
const imageFormatError = 'Tempel gambar JPG atau PNG yang valid.';
let quillInstance = null;
let Delta;
let Quill;
let pasteQueue = Promise.resolve();
let pendingPastes = 0;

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

function handlePaste(event) {
  const editor = quillInstance;
  if (props.disabled || !props.inlineImages || !editor?.root.contains(event.target) || !event.clipboardData) return;

  const { clipboardData } = event;
  const clipboardFiles = Array.from(clipboardData.files ?? []);
  const files = (clipboardFiles.length ? clipboardFiles : Array.from(clipboardData.items ?? [])
    .filter(item => item.kind === 'file').map(item => item.getAsFile()).filter(Boolean))
    .filter(file => file.type.startsWith('image/'));
  const html = clipboardData.getData('text/html');
  if (!files.length && !imageTagPattern.test(html)) return;

  event.preventDefault();
  event.stopPropagation();

  const range = editor.getSelection();
  if (!range) return;
  if (files.length > 5 || files.reduce((total, file) => total + file.size, 0) > 4 * 1024 * 1024) {
    imageError.value = imageLimit;
    return;
  }
  const plain = clipboardData.getData('text/plain');
  let start = range.index;
  let length = range.length;
  let edited = false;
  const trackSelection = change => {
    start = change.transformPosition(start);
    length = 0; // Preserve any text typed or edited while the image was being read.
    edited = true;
  };
  editor.on('text-change', trackSelection);
  if (++pendingPastes === 1) emit('image-processing', true);
  pasteQueue = pasteQueue.then(async () => {
    try {
      if (editor !== quillInstance) return;
      const supported = files.filter(file => imageFormats.includes(file.type));
      imageError.value = supported.length === files.length ? '' : imageFormatError;
      const sources = await Promise.all(supported.map(readImage));
      if (editor !== quillInstance || props.disabled) return;

      const copied = html ? editor.clipboard.convert(html) : new Delta().insert(plain);
      const pasted = buildPastedContent(copied, sources, editor, start);
      const existing = editor.getContents(0, start).concat(editor.getContents(start + length));
      const images = existing.concat(pasted).ops.flatMap(({ insert }) => insert?.image ? [insert.image] : []);
      const bytes = images.reduce((total, src) => {
        if (!src.startsWith('data:')) return total;
        const encoded = src.slice(src.indexOf(',') + 1);
        return total + Math.floor(encoded.length * 3 / 4) - (encoded.match(/=+$/)?.[0].length ?? 0);
      }, 0);
      if (images.length > 5 || bytes > 4 * 1024 * 1024) {
        imageError.value = imageLimit;
        return;
      }

      if (pasted.length()) {
        const current = editor.getSelection();
        const moveCaret = !edited && current?.index === start && current.length === length;
        editor.off('text-change', trackSelection);
        editor.updateContents(new Delta().retain(start).delete(length).concat(pasted), 'user');
        if (moveCaret) editor.setSelection(start + pasted.length(), 0, 'silent');
      }
    } catch (_) {
      imageError.value = imageFormatError;
    } finally {
      editor.off('text-change', trackSelection);
      if (--pendingPastes === 0 && editor === quillInstance) emit('image-processing', false);
    }
  });
}

function buildPastedContent(copied, sources, editor, start) {
  const pasted = new Delta();
  let atLineStart = start === 0 || editor.getText(start - 1, 1) === '\n';
  let addedImageLine = false;
  const addImage = (src, attributes) => {
    if (!/^data:image\/(png|jpeg);base64,/i.test(src)) {
      imageError.value = imageFormatError;
      return;
    }
    if (!atLineStart) pasted.insert('\n');
    pasted.insert({ image: src }, attributes).insert('\n');
    atLineStart = true;
    addedImageLine = true;
  };

  for (const { insert, attributes } of copied.ops) {
    if (insert?.image) {
      addImage(sources.shift() ?? insert.image, attributes);
    } else if (typeof insert === 'string') {
      const text = addedImageLine ? insert.replace(/^\n/, '') : insert;
      if (text) {
        pasted.insert(text, attributes);
        atLineStart = text.endsWith('\n');
      }
      addedImageLine = false;
    } else {
      pasted.insert(insert, attributes);
      atLineStart = false;
      addedImageLine = false;
    }
  }
  for (const src of sources) addImage(src);
  return pasted;
}

function imageIndex() {
  if (!quillInstance?.root.contains(selectedImage.value)) return null;
  const blot = Quill.find(selectedImage.value);
  return blot ? quillInstance.getIndex(blot) : null;
}

function positionImageAction() {
  if (!selectedImage.value || !editorFrame.value) return;
  const image = selectedImage.value.getBoundingClientRect();
  const frame = editorFrame.value.getBoundingClientRect();
  const viewport = quillInstance.root.getBoundingClientRect();
  if (image.bottom <= viewport.top || image.top >= viewport.bottom) {
    imageActionPosition.value = { display: 'none' };
    return;
  }
  imageActionPosition.value = {
    top: `${Math.max(image.top, viewport.top) - frame.top + 6}px`,
    right: `${Math.max(6, frame.right - image.right + 6)}px`,
  };
}

function selectImage(event) {
  if (!props.inlineImages || props.disabled) return;
  selectedImage.value = event.target.tagName === 'IMG' && quillInstance?.root.contains(event.target) ? event.target : null;
  const index = imageIndex();
  if (index === null) return;
  quillInstance.setSelection(index, 1, 'silent');
  positionImageAction();
}

function removeSelectedImage() {
  const index = imageIndex();
  if (props.disabled || index === null) return;
  selectedImage.value = null;
  quillInstance.deleteText(index, 1, 'user');
  quillInstance.setSelection(index, 0, 'silent');
  imageError.value = '';
}

function handleImageKey(event) {
  if (!selectedImage.value || !['Backspace', 'Delete'].includes(event.key)) return;
  const range = quillInstance?.getSelection();
  if (range?.length !== 1 || range.index !== imageIndex()) return;
  event.preventDefault();
  event.stopPropagation();
  removeSelectedImage();
}

function syncValue() {
  if (selectedImage.value && imageIndex() === null) selectedImage.value = null;
  const html = quillInstance.root.innerHTML;
  emit('update:modelValue', html === '<p><br></p>' ? '' : html);
  emitCharacterCount();
}

function emitCharacterCount() {
  if (props.countCharacters) {
    emit('character-count', Array.from(quillInstance.root.textContent).length);
  }
}

onMounted(async () => {
  const [{ default: QuillEditor }] = await Promise.all([
    import('quill'),
    import('quill/dist/quill.snow.css'),
  ]);

  if (!container.value) return;
  Quill = QuillEditor;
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
  emitCharacterCount();

  quillInstance.on('text-change', syncValue);

  quillInstance.on('selection-change', range => {
    if (range && (range.length !== 1 || range.index !== imageIndex())) selectedImage.value = null;
    if (!range) {
      emit('blur');
    }
  });
  window.addEventListener('resize', positionImageAction);
});

watch(
  () => props.modelValue,
  value => {
    if (!quillInstance) return;
    const current = quillInstance.root.innerHTML;
    const incoming = ensureValue(value);
    if (incoming === current || (!incoming && current === '<p><br></p>')) return;
    const selection = quillInstance.getSelection();
    selectedImage.value = null;
    quillInstance.clipboard.dangerouslyPasteHTML(incoming, 'silent');
    emitCharacterCount();
    if (selection) {
      quillInstance.setSelection(selection, 'silent');
    }
  }
);

watch(() => props.disabled, disabled => quillInstance?.enable(!disabled));

onBeforeUnmount(() => {
  window.removeEventListener('resize', positionImageAction);
  if (quillInstance) {
    quillInstance.off('text-change');
    quillInstance.off('selection-change');
    quillInstance = null;
  }
  if (pendingPastes) emit('image-processing', false);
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

.rich-text-quill :deep(.ql-editor img) {
  max-width: 100%;
  height: auto;
  vertical-align: top;
}

.dark .rich-text-quill :deep(.ql-toolbar),
.dark .rich-text-quill :deep(.ql-container) {
  border-color: rgba(71, 85, 105, 0.6);
}
</style>
