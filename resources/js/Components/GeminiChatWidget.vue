<template>
  <div class="gemini-floating workspace-header-theme gooey-popup" :class="{ 'is-open': isOpen }"
    :data-workspace="workspace" @keydown.esc.stop="close">
    <GooeyPopupEffect />

    <section :id="panelId" class="chat-panel gooey-popup__panel" :aria-labelledby="titleId" :inert="!isOpen">
      <div class="chat-frame gooey-popup__content">
        <header class="chat-header">
          <img class="chat-mark" :src="brandMark" alt="" width="38" height="38" />
          <div class="chat-heading">
            <h2 :id="titleId">TICKME! AI</h2>
            <p>{{ label('scope') }}</p>
          </div>
          <button type="button" class="icon-btn" :aria-label="t('Tutup')" @click="close">
            <span class="material-icons" aria-hidden="true">close</span>
          </button>
        </header>

        <div ref="messagesRef" class="chat-body" role="log" :aria-label="label('conversation')">
          <div v-if="!messages.length" class="chat-start">
            <p>{{ label('greeting') }}</p>
            <div class="chat-suggestions">
              <button v-for="key in suggestions" :key="key" type="button" @click="sendMessage(label(key))">
                {{ label(key) }}
              </button>
            </div>
          </div>
          <div v-for="message in messages" :key="message.id" class="chat-bubble" :class="'chat-bubble--' + message.role">
            <p>{{ message.text }}</p>
            <div v-if="message.sources?.length" class="chat-sources">
              <span>{{ label('sources') }}</span>
              <ul>
                <li v-for="source in message.sources" :key="source.ref">
                  <a :href="source.url" :title="source.title">
                    <b>{{ source.ref }}</b> {{ source.title }}
                  </a>
                </li>
              </ul>
            </div>
          </div>
          <p v-if="sending" class="chat-bubble chat-bubble--assistant chat-pending" role="status">{{ label('answering') }}</p>
        </div>

        <footer class="chat-footer">
          <form class="chat-form" @submit.prevent="sendMessage()">
            <textarea
              ref="inputRef"
              v-model="draft"
              rows="1"
              maxlength="600"
              :aria-label="t('Pertanyaan untuk asisten AI')"
              :placeholder="label('placeholder')"
              :disabled="sending"
              @keydown="handleComposerKeydown"
            ></textarea>
            <button type="submit" class="send-btn" :aria-label="t('Kirim pertanyaan')" :disabled="sending || !draft.trim()">
              <span class="material-icons send-icon" aria-hidden="true">send</span>
            </button>
          </form>
          <p v-if="error" class="chat-error" role="alert">{{ error }}</p>
        </footer>
      </div>
    </section>

    <button ref="launcher" type="button" class="fab gooey-popup__launcher" :aria-expanded="isOpen" :aria-controls="panelId"
      :aria-label="isOpen ? label('close') : label('open')" @click="toggle">
      <span class="fab-mark gooey-popup__mark" aria-hidden="true">
        <img class="gooey-popup__mark--closed" :src="brandMark" alt="" width="26" height="26" />
        <span class="material-icons gooey-popup__mark--open">close</span>
      </span>
      <span class="fab-label">TICKME!</span>
    </button>
  </div>
</template>

<script setup>
import axios from 'axios'
import { nextTick, ref, useId } from 'vue'
import { useI18n } from '../i18n'
import GooeyPopupEffect from './GooeyPopupEffect.vue'

const props = defineProps({
  endpoint: { type: String, required: true },
  workspace: { type: String, required: true },
})

const { t } = useI18n()
const label = (key) => t('dashboard.assistant.' + key)
const brandMark = '/branding/tickme-mark.svg'
const suggestions = ['summaryQuestion', 'mathQuestion']
const panelId = useId()
const titleId = panelId + '-title'
const isOpen = ref(false)
const draft = ref('')
const sending = ref(false)
const error = ref('')
const messages = ref([])
const messagesRef = ref(null)
const inputRef = ref(null)
const launcher = ref(null)
let nextId = 0

async function toggle() {
  if (isOpen.value) {
    close()
    return
  }

  isOpen.value = true
  await scrollToBottom()
  if (isOpen.value) inputRef.value?.focus({ preventScroll: true })
}

function close() {
  isOpen.value = false
  launcher.value?.focus()
}

async function scrollToBottom() {
  await nextTick()
  const body = messagesRef.value
  if (body) body.scrollTop = body.scrollHeight
}

function handleComposerKeydown(event) {
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
    event.preventDefault()
    sendMessage()
  }
}

async function sendMessage(value = draft.value) {
  const content = value.trim()
  if (!content || sending.value) return

  const history = messages.value.slice(-6).map(({ role, text }) => ({ role, text: text.slice(0, 1000) }))
  sending.value = true
  draft.value = ''
  error.value = ''
  messages.value.push({ id: nextId++, role: 'user', text: content })
  scrollToBottom()

  try {
    const { data } = await axios.post(props.endpoint, {
      message: content,
      history,
    })
    messages.value.push({ id: nextId++, role: 'assistant', text: data.reply, sources: data.sources })
  } catch (requestError) {
    messages.value.pop()
    draft.value = content
    error.value = label(requestError.response?.status === 429 ? 'rateLimit' : 'error')
  } finally {
    sending.value = false
    await scrollToBottom()
    if (isOpen.value) inputRef.value?.focus({ preventScroll: true })
  }
}
</script>

<style scoped>
.gemini-floating {
  --chat-header: var(--workspace-header-background);
  --chat-control: var(--workspace-accent);
  --chat-focus: var(--workspace-accent);
  --chat-surface: #fff;
  --chat-body: #f6f8fc;
  --chat-line: #e0e5ef;
  --chat-text: #172139;
  --chat-muted: #4f5f77;
  --gooey-launcher-size: 2.7rem;
  --gooey-gap: .65rem;
  --gooey-radius: 1.35rem;
  --gooey-surface: var(--chat-control);
  position: fixed;
  inset: auto max(1rem, env(safe-area-inset-right)) max(1rem, env(safe-area-inset-bottom)) auto;
  z-index: 70;
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: var(--gooey-gap);
  font-family: inherit;
}
:global(.dark .gemini-floating) {
  --chat-focus: var(--hero-ring);
  --chat-surface: #172338;
  --chat-body: #101a2c;
  --chat-line: #33435d;
  --chat-text: #f0f4fd;
  --chat-muted: #b7c5dd;
}
.chat-panel {
  display: flex;
  flex-direction: column;
  width: min(27rem, calc(100vw - 2rem));
  height: min(33rem, calc(100dvh - 6rem));
  overflow: hidden;
  border: 1px solid var(--chat-line);
  border-radius: var(--gooey-radius);
  background: var(--chat-surface);
  color: var(--chat-text);
  box-shadow: 0 22px 70px -30px color-mix(in srgb, var(--hero-start) 60%, transparent);
}
.chat-frame { display: flex; flex: 1; flex-direction: column; min-height: 0; }
.chat-header {
  display: flex;
  flex: none;
  align-items: center;
  gap: .75rem;
  padding: .85rem 1rem;
  background: var(--chat-header);
  color: #fff;
}
.chat-mark, .fab-mark {
  flex: none;
  border-radius: 50%;
  background: #fff;
}
.chat-mark { width: 2.4rem; height: 2.4rem; padding: .3rem; object-fit: contain; }
.fab-mark { width: 1.65rem; height: 1.65rem; overflow: hidden; }
.fab-mark > img {
  display: block;
  width: 100%;
  height: 100%;
  padding: .14rem;
  border-radius: inherit;
  object-fit: contain;
}
.fab-mark .material-icons { color: var(--chat-control); font-size: 1rem; }
.chat-heading { flex: 1; min-width: 0; }
.chat-heading h2 { margin: 0; color: #fff; font-size: 1rem; font-weight: 750; }
.chat-heading p { margin: .12rem 0 0; color: #fff; font-size: .78rem; }
.icon-btn {
  display: grid;
  width: 2rem;
  aspect-ratio: 1;
  flex: none;
  place-items: center;
  border-radius: .65rem;
  background: #ffffff26;
}
.icon-btn:hover { background: #ffffff42; }
.icon-btn .material-icons { font-size: 1.15rem; color: #fff !important; }
.chat-body {
  display: flex;
  flex: 1 1 auto;
  flex-direction: column;
  align-items: flex-start;
  gap: .72rem;
  min-height: 0;
  overflow-y: auto;
  overscroll-behavior-y: contain;
  padding: 1rem;
  background: var(--chat-body);
}
.chat-start { width: 100%; margin: auto 0; }
.chat-start p { margin: 0 0 .85rem; font-size: .9rem; color: var(--chat-muted); }
.chat-suggestions { display: flex; flex-wrap: wrap; gap: .45rem; }
.chat-suggestions button, .chat-sources a {
  border: 1px solid var(--chat-line);
  border-radius: .6rem;
  background: var(--chat-surface);
  color: var(--chat-text);
  font-size: .76rem;
}
.chat-suggestions button { padding: .48rem .65rem; text-align: left; }
.chat-suggestions button:hover, .chat-sources a:hover {
  background: color-mix(in srgb, var(--chat-surface) 90%, var(--workspace-accent));
}
.chat-bubble {
  max-width: 93%;
  padding: .65rem .8rem;
  border: 1px solid var(--chat-line);
  border-radius: .85rem .85rem .85rem .2rem;
  background: var(--chat-surface);
  line-height: 1.52;
  font-size: .86rem;
}
.chat-bubble p, .chat-pending { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; }
.chat-bubble--user {
  align-self: flex-end;
  border-color: transparent;
  border-radius: .85rem .85rem .2rem .85rem;
  background: var(--chat-control);
  color: #fff;
}
.chat-bubble--user > p {
  color: #fff !important;
  -webkit-text-fill-color: #fff !important;
}
.chat-pending { color: var(--chat-muted); }
.chat-sources { display: grid; gap: .3rem; margin-top: .6rem; color: var(--chat-muted); font-size: .72rem; }
.chat-sources ul { display: grid; gap: .3rem; margin: 0; padding: 0; list-style: none; }
.chat-sources a { display: block; overflow: hidden; padding: .25rem .4rem; text-overflow: ellipsis; white-space: nowrap; }
.chat-footer { flex: none; padding: .75rem; border-top: 1px solid var(--chat-line); }
.chat-form { display: flex; align-items: flex-end; gap: .5rem; }
.chat-form textarea {
  flex: 1;
  min-width: 0;
  min-height: 2.65rem;
  max-height: 6rem;
  resize: none;
  field-sizing: content;
  padding: .62rem .75rem;
  border: 1px solid var(--chat-line);
  border-radius: .75rem;
  background: var(--chat-body);
  color: var(--chat-text);
  font-size: .86rem;
  line-height: 1.4;
}
.chat-form textarea::placeholder { color: var(--chat-muted); opacity: 1; }
.fab, .send-btn {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  background: var(--chat-control);
  color: #fff !important;
  transition: box-shadow 160ms ease, transform 160ms ease;
}
.fab {
  gap: .5rem;
  height: var(--gooey-launcher-size);
  padding: 0 .85rem 0 .55rem;
  border-radius: 999px;
  box-shadow: 0 8px 24px -12px #172041c0;
}
.fab-label, .send-icon { color: #fff !important; -webkit-text-fill-color: #fff !important; }
.fab-label { font-size: .84rem; font-weight: 800; letter-spacing: .035em; }
.send-btn { width: 2.65rem; height: 2.65rem; border-radius: .75rem; }
.send-icon { font-size: 1.17rem; }
.gemini-floating .fab:is(:hover, :focus-visible),
.gemini-floating .send-btn:enabled:is(:hover, :focus-visible) {
  box-shadow: 0 8px 20px -9px #1720419c;
}
.gemini-floating .send-btn:enabled:is(:hover, :focus-visible) { background: var(--chat-header) !important; }
.send-btn:disabled { opacity: .56; cursor: not-allowed; }
.gemini-floating :is(button, textarea, a):focus-visible {
  outline: 2px solid var(--chat-focus);
  outline-offset: 2px;
}
.chat-error { margin: .45rem 0 0; color: #b91c1c; font-size: .76rem; }
:global(.dark .gemini-floating .chat-error) { color: #fca5a5; }
</style>
