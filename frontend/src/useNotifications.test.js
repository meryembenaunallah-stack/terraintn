import { createRenderer } from 'vue'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { getNotifications } from './api'
import { useNotifications } from './useNotifications'

vi.mock('./api', () => ({
  getNotifications: vi.fn(),
  readNotifications: vi.fn(),
}))

function notificationPage(items, currentPage = 1, lastPage = 1) {
  return {
    unread_count: items.length,
    notifications: {
      data: items,
      current_page: currentPage,
      last_page: lastPage,
    },
  }
}

afterEach(() => {
  vi.clearAllMocks()
  vi.unstubAllGlobals()
})

describe('useNotifications', () => {
  it('detects only new notifications while preserving the visible page', async () => {
    const existing = { id: 1, title: 'Ancienne notification' }
    const pageTwo = { id: 2, title: 'Notification page 2' }
    const newest = { id: 3, title: 'Nouvelle notification' }
    getNotifications
      .mockResolvedValueOnce(notificationPage([existing], 1, 2))
      .mockResolvedValueOnce(notificationPage([pageTwo], 2, 2))
      .mockResolvedValue(notificationPage([newest, existing], 1, 2))

    let visibilityHandler
    const documentStub = {
      visibilityState: 'visible',
      addEventListener: vi.fn((event, handler) => {
        if (event === 'visibilitychange') visibilityHandler = handler
      }),
      removeEventListener: vi.fn(),
    }
    vi.stubGlobal('document', documentStub)
    vi.stubGlobal('window', { setInterval: vi.fn(() => 1), clearInterval: vi.fn() })

    let state
    const onNewNotifications = vi.fn()
    const onBecameVisible = vi.fn()
    const renderer = createRenderer({
      createElement: (type) => ({ type, children: [] }),
      createText: (text) => ({ text }),
      createComment: (text) => ({ text }),
      setText: (node, text) => { node.text = text },
      setElementText: (node, text) => { node.text = text },
      patchProp: () => {},
      insert: (node, parent) => {
        parent.children.push(node)
        node.parent = parent
      },
      remove: () => {},
      parentNode: (node) => node.parent,
      nextSibling: () => null,
    })
    const app = renderer.createApp({
      setup() {
        state = useNotifications(onNewNotifications, onBecameVisible)
        return () => null
      },
    })
    app.mount({ children: [] })

    await vi.waitFor(() => expect(state.notifications.value).toEqual([existing]))
    await state.changePage(2)
    await state.pollLatest()

    expect(state.notifications.value).toEqual([pageTwo])
    expect(state.unreadCount.value).toBe(2)
    expect(onNewNotifications).toHaveBeenCalledTimes(1)
    expect(onNewNotifications).toHaveBeenCalledWith([newest])

    await state.pollLatest()
    expect(onNewNotifications).toHaveBeenCalledTimes(1)

    getNotifications.mockResolvedValueOnce(notificationPage([newest, existing], 1, 2))
    visibilityHandler()
    await vi.waitFor(() => expect(onBecameVisible).toHaveBeenCalledTimes(1))

    const latest = { id: 4, title: 'Notification pendant le retour' }
    getNotifications.mockResolvedValueOnce(notificationPage([latest, newest, existing], 1, 2))
    visibilityHandler()
    await vi.waitFor(() => expect(onNewNotifications).toHaveBeenCalledTimes(2))
    expect(onBecameVisible).toHaveBeenCalledTimes(1)
    app.unmount()
  })
})
