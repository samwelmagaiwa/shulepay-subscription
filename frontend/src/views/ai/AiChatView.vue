<script setup>
import { ref, nextTick, computed, onMounted } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { useBrandingStore } from '@/stores/branding'
import api from '@/services/api'

const auth     = useAuthStore()
const branding = useBrandingStore()

// ── State ────────────────────────────────────────────────────────────────────
const messages   = ref([])     // { id, role: 'user'|'assistant', content, ts }
const draft      = ref('')
const thinking   = ref(false)
const bottomEl   = ref(null)
const inputEl    = ref(null)
const error      = ref(null)
const usage      = ref(null)   // { requests_today, requests_limit, tokens_today, tokens_limit, tokens_this_message }

const usagePercent = computed(() => {
  if (!usage.value) return 0
  return Math.round((usage.value.requests_today / usage.value.requests_limit) * 100)
})

const usageColor = computed(() => {
  if (usagePercent.value >= 90) return '#dc3545'
  if (usagePercent.value >= 70) return '#fd7e14'
  return '#007f3e'
})

const usageLabel = computed(() => {
  if (!usage.value) return null
  const rem = usage.value.requests_limit - usage.value.requests_today
  if (rem <= 0) return '⚠️ Daily limit reached — resets at midnight'
  if (usagePercent.value >= 90) return `⚠️ Only ${rem} AI requests left today`
  if (usagePercent.value >= 70) return `${rem} requests remaining today`
  return null // quiet when plenty remain
})

// Suggested starter prompts vary by role
const suggestions = computed(() => {
  const base = [
    'How many students are enrolled this year?',
    'How much has been collected in fees this month?',
    'Which students have unpaid invoices?',
    'Show me the class distribution.',
  ]
  if (auth.isOwner || auth.isAccountant) {
    base.push(
      'What are this month\'s expenses by category?',
      'Show payroll summary for this month.',
      'Which suppliers have outstanding bills?',
    )
  }
  if (auth.isOwner || auth.isStaff) {
    base.push(
      'List all exams and their status.',
      'What were the top students in the last exam?',
    )
  }
  return base.slice(0, 6)
})

// ── Helpers ──────────────────────────────────────────────────────────────────
function newId() { return Date.now() + Math.random() }

function scrollToBottom() {
  nextTick(() => bottomEl.value?.scrollIntoView({ behavior: 'smooth' }))
}

// Minimal markdown → HTML (bold, bullet lists, newlines)
function renderMarkdown(text) {
  if (!text) return ''
  return text
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    // Headers
    .replace(/^### (.+)$/gm, '<h6 class="mb-1 mt-2 fw-bold">$1</h6>')
    .replace(/^## (.+)$/gm,  '<h5 class="mb-1 mt-2 fw-semibold">$1</h5>')
    // Bold
    .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
    // Bullet lists
    .replace(/^\s*[-*] (.+)$/gm, '<li>$1</li>')
    .replace(/(<li>.*<\/li>)+/gs, '<ul class="mb-1 ps-3">$&</ul>')
    // Line breaks
    .replace(/\n/g, '<br>')
}

function formatTime(ts) {
  return new Date(ts).toLocaleTimeString('en-TZ', { hour: '2-digit', minute: '2-digit' })
}

// ── Send message ─────────────────────────────────────────────────────────────
async function send(text) {
  const content = (text ?? draft.value).trim()
  if (!content || thinking.value) return

  draft.value = ''
  error.value = null

  messages.value.push({ id: newId(), role: 'user', content, ts: Date.now() })
  scrollToBottom()

  thinking.value = true

  try {
    const { data } = await api.post('/ai/chat', {
      messages: messages.value.map(m => ({ role: m.role, content: m.content })),
    })
    messages.value.push({ id: newId(), role: 'assistant', content: data.reply ?? data.error ?? 'No response.', ts: Date.now() })
    if (data.usage) usage.value = data.usage
  } catch (e) {
    const msg = e.response?.data?.error ?? 'Something went wrong. Please try again.'
    error.value = msg
    messages.value.push({ id: newId(), role: 'assistant', content: '⚠️ ' + msg, ts: Date.now() })
  } finally {
    thinking.value = false
    scrollToBottom()
    nextTick(() => inputEl.value?.focus())
  }
}

function onKeydown(e) {
  if (e.key === 'Enter' && !e.shiftKey) {
    e.preventDefault()
    send()
  }
}

onMounted(() => inputEl.value?.focus())
</script>

<template>
  <div class="ai-chat-page d-flex flex-column" style="max-width: 860px; margin: 0 auto;">

    <!-- ── Header ─────────────────────────────────────────────────────────── -->
    <div class="ai-chat-header d-flex align-items-center gap-3 px-4 py-3 border-bottom flex-shrink-0">
      <div class="ai-avatar flex-shrink-0">
        <span style="font-size: 1.5rem;">🤖</span>
      </div>
      <div>
        <div class="fw-bold" style="font-size: 1rem; color: #007f3e;">ShuleAI</div>
        <div class="text-muted" style="font-size: .75rem;">
          Ask anything about {{ auth.user?.name?.split(' ')[0] ? auth.user.name.split(' ')[0] + "'s school" : 'your school' }} — data updates in real time
        </div>
      </div>
      <CBadge class="ms-auto" color="success" shape="rounded-pill" style="font-size: .65rem; letter-spacing: .04em;">
        LIVE DATA
      </CBadge>
    </div>

    <!-- ── Usage bar ────────────────────────────────────────────────────── -->
    <div v-if="usage" class="ai-usage-bar px-4 py-1 d-flex align-items-center gap-2 flex-shrink-0" style="border-bottom: 1px solid var(--cui-border-color, #dee2e6); font-size: .7rem;">
      <div style="flex: 1; background: var(--cui-border-color, #e9ecef); border-radius: 4px; height: 4px; overflow: hidden;">
        <div :style="{ width: usagePercent + '%', background: usageColor, height: '100%', transition: 'width .4s, background .4s', borderRadius: '4px' }" />
      </div>
      <span class="text-muted" style="white-space: nowrap;">
        {{ usage.requests_today }}/{{ usage.requests_limit }} req today
        · ~{{ Math.round(usage.tokens_today / 1000) }}k / {{ Math.round(usage.tokens_limit / 1000) }}k tokens
      </span>
      <span v-if="usageLabel" :style="{ color: usageColor, fontWeight: 600 }">{{ usageLabel }}</span>
    </div>

    <!-- ── Messages ───────────────────────────────────────────────────────── -->
    <div class="ai-messages overflow-auto px-3 px-md-4 py-3" style="scroll-behavior: smooth; height: calc(100vh - 280px); min-height: 300px;">

      <!-- Welcome state (no messages yet) -->
      <div v-if="messages.length === 0" class="ai-welcome text-center py-4">
        <div style="font-size: 3rem; margin-bottom: 12px;">🤖</div>
        <h5 class="fw-bold mb-1" style="color: #007f3e;">Hi {{ auth.user?.name?.split(' ')[0] || 'there' }}!</h5>
        <p class="text-muted mb-4" style="font-size: .9rem; max-width: 420px; margin: 0 auto;">
          I'm ShuleAI. I can answer questions about your school's students, finances, exams, staff, and more — all from live data.
        </p>

        <!-- Suggestion chips -->
        <div class="d-flex flex-wrap gap-2 justify-content-center">
          <button
            v-for="s in suggestions"
            :key="s"
            class="btn btn-sm ai-suggestion"
            @click="send(s)"
          >
            {{ s }}
          </button>
        </div>
      </div>

      <!-- Message list -->
      <template v-else>
        <div
          v-for="msg in messages"
          :key="msg.id"
          class="ai-message d-flex mb-3"
          :class="msg.role === 'user' ? 'justify-content-end' : 'justify-content-start'"
        >
          <!-- AI avatar (left side) -->
          <div v-if="msg.role === 'assistant'" class="ai-msg-avatar me-2 flex-shrink-0">
            🤖
          </div>

          <div class="ai-bubble-wrap" :class="msg.role === 'user' ? 'align-items-end' : 'align-items-start'">
            <div
              class="ai-bubble"
              :class="msg.role === 'user' ? 'ai-bubble-user' : 'ai-bubble-ai'"
              v-html="renderMarkdown(msg.content)"
            />
            <div class="ai-ts text-muted" style="font-size: .65rem; margin-top: 2px; padding: 0 4px;">
              {{ formatTime(msg.ts) }}
            </div>
          </div>

          <!-- User avatar (right side) -->
          <div v-if="msg.role === 'user'" class="ai-msg-avatar ms-2 flex-shrink-0 ai-user-avatar">
            {{ auth.user?.name?.split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase() }}
          </div>
        </div>
      </template>

      <!-- Thinking indicator -->
      <div v-if="thinking" class="ai-message d-flex justify-content-start mb-3">
        <div class="ai-msg-avatar me-2 flex-shrink-0">🤖</div>
        <div class="ai-bubble ai-bubble-ai ai-thinking">
          <span class="ai-dot" /><span class="ai-dot" /><span class="ai-dot" />
        </div>
      </div>

      <div ref="bottomEl" />
    </div>

    <!-- ── Input bar ──────────────────────────────────────────────────────── -->
    <div class="ai-input-bar px-3 px-md-4 py-3 border-top flex-shrink-0">
      <!-- Quick suggestions after first message -->
      <div v-if="messages.length > 0 && !thinking" class="d-flex flex-wrap gap-1 mb-2">
        <button
          v-for="s in suggestions.slice(0, 3)"
          :key="s"
          class="btn btn-xs ai-suggestion-mini"
          @click="send(s)"
        >
          {{ s }}
        </button>
      </div>

      <div class="d-flex gap-2 align-items-end">
        <textarea
          ref="inputEl"
          v-model="draft"
          @keydown="onKeydown"
          placeholder="Ask me anything about your school…"
          rows="1"
          class="form-control ai-input"
          :disabled="thinking"
          style="resize: none; border-radius: 20px; padding: 10px 16px; font-size: .9rem; line-height: 1.4; overflow-y: auto; max-height: 120px;"
        />
        <button
          class="btn ai-send-btn flex-shrink-0"
          :disabled="!draft.trim() || thinking"
          @click="send()"
          style="border-radius: 50%; width: 44px; height: 44px; padding: 0; display: flex; align-items: center; justify-content: center;"
        >
          <svg v-if="!thinking" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <line x1="22" y1="2" x2="11" y2="13" /><polygon points="22 2 15 22 11 13 2 9 22 2" />
          </svg>
          <CSpinner v-else size="sm" />
        </button>
      </div>
      <div class="text-muted text-center mt-1" style="font-size: .65rem;">
        Enter to send · Shift+Enter for new line · Data is live from the school database
      </div>
    </div>
  </div>
</template>

<style scoped>
.ai-avatar {
  width: 40px; height: 40px;
  background: linear-gradient(135deg, #007f3e 0%, #16a34a 100%);
  border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
}

.ai-msg-avatar {
  width: 32px; height: 32px;
  border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  font-size: .85rem;
  flex-shrink: 0;
  align-self: flex-end;
}

.ai-user-avatar {
  background: #16a34a;
  color: white;
  font-size: .7rem;
  font-weight: 700;
}

.ai-bubble-wrap {
  display: flex;
  flex-direction: column;
  max-width: min(75%, 600px);
}

.ai-bubble {
  padding: 10px 14px;
  border-radius: 18px;
  font-size: .88rem;
  line-height: 1.55;
  word-break: break-word;
}

.ai-bubble-user {
  background: #007f3e;
  color: white;
  border-bottom-right-radius: 4px;
}

.ai-bubble-ai {
  background: var(--cui-body-bg, #f8f9fa);
  border: 1px solid var(--cui-border-color, #dee2e6);
  color: var(--cui-body-color, #212529);
  border-bottom-left-radius: 4px;
}

.ai-thinking {
  display: flex;
  align-items: center;
  gap: 5px;
  padding: 14px 18px;
}

.ai-dot {
  width: 7px; height: 7px;
  background: #007f3e;
  border-radius: 50%;
  animation: ai-bounce 1.2s infinite ease-in-out;
}
.ai-dot:nth-child(2) { animation-delay: .2s; }
.ai-dot:nth-child(3) { animation-delay: .4s; }

@keyframes ai-bounce {
  0%, 60%, 100% { transform: translateY(0); opacity: .5; }
  30%            { transform: translateY(-6px); opacity: 1; }
}

.ai-suggestion {
  background: rgba(0, 127, 62, 0.07);
  border: 1.5px solid rgba(0, 127, 62, 0.2);
  color: #007f3e;
  border-radius: 20px;
  font-size: .8rem;
  padding: 5px 14px;
  transition: background .15s, border-color .15s;
}
.ai-suggestion:hover {
  background: rgba(0, 127, 62, 0.15);
  border-color: rgba(0, 127, 62, 0.4);
}

.ai-suggestion-mini {
  background: transparent;
  border: 1px solid var(--cui-border-color, #dee2e6);
  color: var(--cui-body-color, #555);
  border-radius: 12px;
  font-size: .72rem;
  padding: 3px 10px;
  transition: background .15s;
  white-space: nowrap;
}
.ai-suggestion-mini:hover {
  background: rgba(0, 127, 62, 0.07);
  border-color: rgba(0, 127, 62, 0.3);
}

.ai-send-btn {
  background: #007f3e;
  color: white;
  border: none;
}
.ai-send-btn:hover:not(:disabled) { background: #005f2e; }
.ai-send-btn:disabled { background: #ccc; }

.ai-input:focus { border-color: #007f3e; box-shadow: 0 0 0 0.2rem rgba(0, 127, 62, .15); }

/* Dark mode */
:root[data-coreui-theme="dark"] .ai-bubble-ai,
.dark .ai-bubble-ai {
  background: #1e2a1e;
  border-color: #2d4a2d;
  color: #e8f5e9;
}
</style>
