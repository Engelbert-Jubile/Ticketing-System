import { computed } from 'vue';
import { translateUi } from '../i18n';

export const attachmentFilterOptions = [
  {
    value: 'pdf',
    label: 'PDF (.pdf)',
    extensions: ['pdf'],
  },
  {
    value: 'images',
    label: 'Gambar (.jpg, .jpeg, .png)',
    extensions: ['jpg', 'jpeg', 'png'],
  },
  {
    value: 'word',
    label: 'Dokumen Word (.doc, .docx)',
    extensions: ['doc', 'docx'],
  },
  {
    value: 'excel',
    label: 'Spreadsheet (.xls, .xlsx)',
    extensions: ['xls', 'xlsx'],
  },
  {
    value: 'powerpoint',
    label: 'Presentasi (.ppt, .pptx)',
    extensions: ['ppt', 'pptx'],
  },
  {
    value: 'archives',
    label: 'Arsip (.zip, .rar)',
    extensions: ['zip', 'rar'],
  },
  {
    value: 'text',
    label: 'Teks (.txt, .csv)',
    extensions: ['txt', 'csv'],
  },
];

export const defaultAttachmentExtensions = attachmentFilterOptions.flatMap(option => option.extensions);
export const allAttachmentTypes = 'all';

export const localizedAttachmentFilterOptions = computed(() => [
  { value: allAttachmentTypes, label: 'Semua ekstensi yang didukung', extensions: defaultAttachmentExtensions },
  ...attachmentFilterOptions,
].map(option => ({
  ...option,
  label: translateUi(option.label),
})));
