import axios from 'axios'
import { router, usePage } from '@inertiajs/vue3'
import { onBeforeUnmount, onMounted, watch } from 'vue'

const fallbackInterval = 3000
const streamTimeout = 10000
const pollHeader = 'X-Background-Poll'

export function useTicketUpdates(endpoint) {
  const page = usePage()
  const foregroundVisits = new Set()
  let currentVersion
  let latestVersion
  let stream
  let lastStreamEvent = 0
  let checkRequest
  let refreshRequest
  let retryAt = 0
  let timer
  let stopStartListener
  let stopFinishListener

  function cancelRequests() {
    checkRequest?.abort()
    refreshRequest?.cancel?.()
  }

  function refresh() {
    if (!endpoint.value || document.hidden || foregroundVisits.size || refreshRequest
        || !latestVersion || latestVersion === currentVersion) return

    const version = latestVersion
    const only = ['sidebarMetrics', 'notifications', 'requiredTicketReviews']
    if (page.component === 'Tickets/OnProgress') only.push('items')
    if (page.component === 'WorkItemReport') only.push('items', 'summary')
    if (page.component === 'Tickets/Show') only.push('ticket')

    const request = {}
    refreshRequest = request
    router.reload({
      only,
      showProgress: false,
      headers: { [pollHeader]: '1' },
      onCancelToken: token => { request.cancel = token.cancel },
      onSuccess: () => {
        if (refreshRequest === request) currentVersion = version
      },
      onFinish: () => {
        if (refreshRequest !== request) return
        refreshRequest = null
        if (latestVersion !== version) refresh()
      },
    })
  }

  function disconnect() {
    stream?.close()
    stream = null
    lastStreamEvent = 0
  }

  function connect() {
    if (!endpoint.value || document.hidden || stream || typeof EventSource === 'undefined') return

    const source = new EventSource(endpoint.value)
    stream = source
    const markActive = () => {
      if (stream !== source) return
      lastStreamEvent = Date.now()
      checkRequest?.abort()
    }
    source.addEventListener('heartbeat', markActive)
    source.addEventListener('update', event => {
      if (stream !== source) return
      markActive()
      latestVersion = event.data
      refresh()
    })
    source.addEventListener('reconnect', () => {
      if (stream !== source) return
      disconnect()
      connect()
    })
    source.onerror = () => {
      if (stream !== source) return
      lastStreamEvent = 0
      check()
    }
  }

  async function check() {
    if (!endpoint.value || document.hidden || foregroundVisits.size || checkRequest || refreshRequest || Date.now() < retryAt) return

    if (Date.now() - lastStreamEvent < streamTimeout) {
      refresh()
      return
    }

    const request = new AbortController()
    checkRequest = request
    try {
      const { data } = await axios.get(endpoint.value, {
        headers: { Accept: 'application/json', [pollHeader]: '1' },
        signal: request.signal,
        timeout: 8000,
      })
      if (!request.signal.aborted && typeof data?.version === 'string') {
        latestVersion = data.version
        refresh()
      }
    } catch (error) {
      if (!request.signal.aborted) {
        retryAt = [401, 403, 419, 423].includes(error.response?.status) ? Infinity : Date.now() + 15000
      }
    } finally {
      if (checkRequest === request) checkRequest = null
    }
  }

  function syncConnection() {
    if (!endpoint.value || document.hidden) {
      disconnect()
      cancelRequests()
      return
    }
    connect()
  }

  watch([endpoint, () => page.props.auth?.user?.id], () => {
    disconnect()
    cancelRequests()
    latestVersion = undefined
    currentVersion = undefined
    retryAt = 0
    syncConnection()
  })

  watch([() => page.component, () => page.url], () => {
    cancelRequests()
    currentVersion = undefined
    refresh()
  })

  onMounted(() => {
    stopStartListener = router.on('start', ({ detail: { visit } }) => {
      if (visit.headers?.[pollHeader] === '1') return
      foregroundVisits.add(visit)
      cancelRequests()
    })
    stopFinishListener = router.on('finish', ({ detail: { visit } }) => {
      if (foregroundVisits.delete(visit)) refresh()
    })
    timer = window.setInterval(check, fallbackInterval)
    window.addEventListener('online', syncConnection)
    document.addEventListener('visibilitychange', syncConnection)
    syncConnection()
  })

  onBeforeUnmount(() => {
    cancelRequests()
    disconnect()
    window.clearInterval(timer)
    stopStartListener?.()
    stopFinishListener?.()
    window.removeEventListener('online', syncConnection)
    document.removeEventListener('visibilitychange', syncConnection)
  })
}
