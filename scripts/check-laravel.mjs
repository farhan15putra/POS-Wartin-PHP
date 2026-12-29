import assert from 'node:assert/strict'
import { spawn, spawnSync } from 'node:child_process'
import { once } from 'node:events'
import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import { setTimeout as wait } from 'node:timers/promises'
import initSqlJs from 'sql.js'
import { hashPassword } from '../server/crypto.js'
import { backendDir, freePort, php, phpFlags } from './laravel.mjs'

const root = fs.mkdtempSync(path.join(os.tmpdir(), 'wartin-laravel-check-'))
const flags = phpFlags()

async function withServer(directory, demo, check) {
  const env = { ...process.env, WARTIN_DEMO: String(demo), WARTIN_DATA_DIR: directory, APP_DEBUG: 'false' }
  const options = { cwd: backendDir, env }
  const init = spawnSync(php, [...flags, 'artisan', 'wartin:init'], { ...options, encoding: 'utf8' })
  assert.equal(init.status, 0, init.stdout + init.stderr)
  const port = await freePort(0)
  const child = spawn(php, [...flags, '-S', `127.0.0.1:${port}`, '-t', 'public', 'public/index.php'], options)
  const stopped = once(child, 'close')
  let logs = ''
  child.stderr.on('data', (chunk) => { logs += chunk })
  child.stdout.on('data', (chunk) => { logs += chunk })
  const base = `http://127.0.0.1:${port}`
  async function request(route, { method = 'GET', body, cookie, status = 200, headers = {} } = {}) {
    const response = await fetch(base + route, {
      method, headers: { 'Content-Type': 'application/json', ...(cookie ? { Cookie: cookie } : {}), ...headers },
      body: body === undefined ? undefined : JSON.stringify(body),
    })
    const text = await response.text()
    assert.equal(response.status, status, `${method} ${route}: ${text.slice(0, 400)}`)
    return { data: response.headers.get('content-type')?.includes('application/json') ? JSON.parse(text) : text,
      cookie: response.headers.get('set-cookie')?.split(';')[0], headers: response.headers }
  }
  try {
    for (let i = 0; i < 50; i++) {
      if (await fetch(`${base}/api/health`).then((r) => r.ok).catch(() => false)) break
      await wait(100)
    }
    await check(request)
  } catch (error) {
    console.error(logs)
    throw error
  } finally {
    child.kill()
    await stopped
  }
}

try {
  await withServer(path.join(root, 'demo'), true, async (request) => {
    const get = (route, cookie, status) => request('/api' + route, { cookie, status })
    const post = (route, body, cookie, status) => request('/api' + route, { method: 'POST', body, cookie, status })
    const put = (route, body, cookie, status) => request('/api' + route, { method: 'PUT', body, cookie, status })
    async function login(username, password = 'wartin123') {
      const result = await post('/login', { username, password, role: username })
      assert.equal(result.data.user.role, username)
      assert.match(result.headers.get('set-cookie'), /^wartin_demo_session=.*httponly.*samesite=strict/i)
      return result.cookie
    }
    assert.deepEqual((await get('/health')).data, { ok: true, demo: true })
    await get('/bootstrap', null, 401)
    await get('/missing', null, 404)
    const owner = await login('owner')
    const admin = await login('admin')
    const cashier = await login('kasir')
    const warehouse = await login('staf-gudang')
    await post('/login', { username: 'admin', password: 'wartin123', role: 'owner' }, null, 403)
    assert.equal((await get('/finance', owner)).data.history.find((row) => row.date === '2026-11-05').revenue, 596000)
    const ownerId = (await get('/users', owner)).data.users.find((u) => u.role === 'owner').id
    await post(`/users/${ownerId}/toggle`, undefined, owner, 400)
    await post(`/users/${ownerId}`, { role: 'kasir' }, admin, 403)
    const employee = (await post('/users', { username: 'check', name: 'Uji Akun', role: 'kasir', password: 'Regression123!' }, admin, 201)).data.users.find((u) => u.username === 'check')
    await post(`/users/${employee.id}`, { role: 'staf-gudang' }, admin)
    assert.equal((await post(`/users/${employee.id}/toggle`, undefined, admin)).data.active, false)
    await get('/finance', admin, 403)
    await get('/summary', admin)
    await put('/settings', { settings: { store_name: 'Toko Uji' } }, admin)
    assert.equal((await get('/settings', admin)).data.settings.store_name, 'Toko Uji')

    const cashierData = (await get('/bootstrap', cashier)).data
    assert.ok(cashierData.transactions.length > 0)
    assert.deepEqual(cashierData.incoming, [])
    assert.deepEqual(Object.keys(cashierData.ingredients[0]).sort(), ['code', 'stock'])
    assert.equal((await get('/bootstrap', warehouse)).data.transactions.length, 0)
    await get('/summary', warehouse, 403)
    await get('/transactions/TRX-0042/receipt', warehouse, 403)
    await put('/opname', { rows: [] }, cashier, 403)
    await put('/collection/categories', { items: [] }, warehouse, 403)
    const categories = (await get('/bootstrap', admin)).data.categories
    await put('/collection/categories', { items: [{ id: 'uji', label: 'Tambah' }, ...categories] }, admin)
    await put('/collection/categories', { items: [{ id: 'uji', label: 'Ubah' }, ...categories] }, admin)
    assert.equal((await get('/bootstrap', admin)).data.categories[0].label, 'Ubah')
    await put('/collection/categories', { items: [categories[0], ...categories] }, admin, 400)
    assert.equal((await get('/bootstrap', admin)).data.categories[0].id, 'uji')
    await put('/collection/categories', { items: categories }, admin)
    assert.deepEqual((await get('/bootstrap', admin)).data.categories, categories)

    const body = { items: [{ id: 6, qty: 1, extra: 0, note: '<b>Uji</b>' }], orderLabel: 'Take Away',
      subtotal: 18000, discount: 2700, total: 15300, method: 'cash', methodLabel: 'Tunai', cash: 20000, promoCode: 'PROMO15' }
    await post('/transactions', { ...body, items: [{ id: 7, qty: 1 }] }, cashier, 400)
    await post('/transactions', { ...body, total: 1 }, cashier, 400)
    await post('/transactions', { ...body, cash: 1 }, cashier, 400)
    await post('/transactions', { ...body, items: [{ id: 6, qty: 1, selections: { suhu: 'salah' } }] }, cashier, 400)
    const [first, second] = await Promise.all([post('/transactions', body, cashier, 201), post('/transactions', body, cashier, 201)])
    assert.deepEqual([first.data.id, second.data.id].sort(), ['TRX-0043', 'TRX-0044'])
    const receipt = (await get(`/transactions/${first.data.id}/receipt`, cashier)).data.receipt
    assert.equal(receipt.change, 4700)
    assert.equal(receipt.items[0].originalTotal, 18000)
    assert.equal(receipt.promoDiscount, 0)
    assert.match((await request(`/receipt/${first.data.id}`, { cookie: cashier })).data, /&lt;b&gt;Uji&lt;\/b&gt;/)
    await post(`/transactions/${first.data.id}/status`, { status: 'Dibatalkan' }, cashier)
    assert.equal((await get('/finance', owner)).data.today.revenue, 15300)

    const stock = (await get('/bootstrap', warehouse)).data
    const tea = stock.opname.rows.find((row) => row.code === 'BHK-019')
    await put('/opname', { rows: [{ ...tea, physical: 12.5 }, { ...tea, id: 999, physical: -1 }] }, warehouse, 400)
    assert.equal((await get('/bootstrap', warehouse)).data.ingredients.find((r) => r.code === tea.code).stock, 0)
    await put('/opname', { rows: [{ ...tea, physical: 12.5 }] }, warehouse)
    const after = (await get('/bootstrap', warehouse)).data
    assert.equal(after.opname.rows[0].physical, 12.5)
    assert.equal(after.ingredients.find((r) => r.code === tea.code).status, 'menipis')
    await post('/transactions', { items: [{ id: 7, qty: 1 }], method: 'qris', subtotal: 6000, discount: 0, total: 6000 }, cashier, 201)

    for (const role of ['owner', 'admin', 'kasir', 'staf-gudang']) {
      const firstSession = await login(role)
      const secondSession = await login(role)
      await post('/change-password', { current: 'wartin123', next: 'Regression✓123!' }, firstSession)
      assert.equal((await get('/me', secondSession)).data.user, null)
      await post('/login', { username: role, password: 'wartin123' }, null, 401)
      const fresh = await login(role, 'Regression✓123!')
      await post('/logout', undefined, fresh)
      assert.equal((await get('/me', fresh)).data.user, null)
    }
  })

  const legacy = path.join(root, 'legacy')
  fs.mkdirSync(legacy)
  const { Database } = await initSqlJs()
  const db = new Database()
  db.run(fs.readFileSync(path.join(backendDir, 'database/schema.sql'), 'utf8'))
  db.run('ALTER TABLE users DROP COLUMN active')
  const password = 'Legacy✓123!'
  const { salt, hash } = hashPassword(password)
  db.run("INSERT INTO users (username,name,role,role_label,initials,terminal,salt,password_hash,created_at) VALUES ('admin','Akun Lama','admin','Admin/Owner','AL','Terminal Admin',?,?,'2026-01-10')", [salt, hash])
  db.run("INSERT INTO settings (key,value) VALUES ('store_name','Toko Lama')")
  fs.writeFileSync(path.join(legacy, 'wartin.sqlite'), db.export())
  db.close()
  for (let i = 0; i < 2; i++) {
    await withServer(legacy, false, async (request) => {
      const { cookie, data } = await request('/api/login', { method: 'POST', body: { username: 'admin', password, role: 'owner' } })
      assert.match(cookie, /^wartin_session=/)
      assert.equal(data.user.name, 'Akun Lama')
      const store = (await request('/api/bootstrap', { cookie })).data
      assert.equal(store.settings.store_name, 'Toko Lama')
      assert.deepEqual(store.products, [])
      assert.equal((await request('/api/users', { cookie })).data.users.length, 1)
    })
  }
  assert.equal(fs.readdirSync(path.join(legacy, 'backups')).length, 2)
  console.log('Laravel API checks passed: four roles, sessions, CRUD, checkout, receipts, finance, atomic stock count, and legacy SQLite.')
} finally {
  fs.rmSync(root, { recursive: true, force: true })
}
