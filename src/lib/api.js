import { ref } from 'vue'

// Same-origin in production (server serves dist + /api). In dev, Vite proxies /api.
export const backendOnline = ref(false)
export const demoServer = ref(false)

export async function checkBackend() {
  const status = await api.health().catch(() => null)
  backendOnline.value = status?.ok === true
  demoServer.value = backendOnline.value && status?.demo === true
  return backendOnline.value
}

async function request(path, options = {}) {
  const response = await fetch(`/api${path}`, {
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', ...(options.headers || {}) },
    ...options,
  })
  let payload = null
  try {
    payload = await response.json()
  } catch {
    payload = null
  }
  if (!response.ok) throw new Error(payload?.error || `Permintaan gagal (${response.status})`)
  return payload
}

export const api = {
  health: () => request('/health'),
  me: () => request('/me'),
  login: (username, password, role) => request('/login', { method: 'POST', body: JSON.stringify({ username, password, role }) }),
  logout: () => request('/logout', { method: 'POST' }),
  changePassword: (current, next) => request('/change-password', { method: 'POST', body: JSON.stringify({ current, next }) }),
  bootstrap: () => request('/bootstrap'),
  saveCollection: (name, items) => request(`/collection/${name}`, { method: 'PUT', body: JSON.stringify({ items }) }),
  setAvailability: (id, available) => request(`/products/${id}/availability`, { method: 'POST', body: JSON.stringify({ available }) }),
  saveOpname: (rows) => request('/opname', { method: 'PUT', body: JSON.stringify({ rows }) }),
  saveTransaction: (receipt) => request('/transactions', { method: 'POST', body: JSON.stringify(receipt) }),
  setTransactionStatus: (id, status) => request(`/transactions/${encodeURIComponent(id)}/status`, { method: 'POST', body: JSON.stringify({ status }) }),
  listUsers: () => request('/users'),
  createUser: (payload) => request('/users', { method: 'POST', body: JSON.stringify(payload) }),
  updateUser: (id, payload) => request(`/users/${id}`, { method: 'POST', body: JSON.stringify(payload) }),
  toggleUser: (id) => request(`/users/${id}/toggle`, { method: 'POST' }),
  saveSettings: (settings) => request('/settings', { method: 'PUT', body: JSON.stringify({ settings }) }),
  summary: () => request('/summary'),
  finance: () => request('/finance'),
  transactionReceipt: (id) => request(`/transactions/${encodeURIComponent(id)}/receipt`),
}
