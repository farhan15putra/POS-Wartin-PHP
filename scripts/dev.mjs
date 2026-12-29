import { spawn, spawnSync } from 'node:child_process'
import path from 'node:path'
import { backendDir, freePort, php, phpFlags } from './laravel.mjs'

const args = process.argv.slice(2)
const demo = args.includes('--demo')
const apiOnly = args.includes('--api-only')
const children = []
let stopping = false

try {
  const flags = phpFlags()
  const env = { ...process.env, WARTIN_DEMO: String(demo),
    WARTIN_DATA_DIR: demo ? path.resolve(process.env.WARTIN_DEMO_DATA_DIR || 'data/demo') : path.resolve(process.env.WARTIN_DATA_DIR || 'data') }
  const options = { cwd: backendDir, env, stdio: 'inherit' }
  if (args.includes('--check-api')) {
    const result = spawnSync(php, [...flags, 'artisan', 'route:list', '--except-vendor'], options)
    process.exit(result.status ?? 1)
  }
  const port = Number(demo ? process.env.WARTIN_DEMO_API_PORT || 3002 : process.env.PORT || 3001)
  if (!Number.isInteger(port) || port < 1 || port > 65535) throw new Error('Port API tidak valid.')
  const host = demo ? '127.0.0.1' : process.env.WARTIN_HOST || '127.0.0.1'
  await freePort(port, host)
  const result = spawnSync(php, [...flags, 'artisan', 'wartin:init'], options)
  if (result.status !== 0) process.exit(result.status ?? 1)
  const address = host.includes(':') && !host.startsWith('[') ? `[${host}]` : host
  start(php, [...flags, '-S', `${address}:${port}`, '-t', 'public', 'public/index.php'], options)
  if (!apiOnly) {
    const webArgs = args.filter((arg) => !['--demo', '--api-only'].includes(arg))
    start(process.execPath, ['node_modules/vite/bin/vite.js',
      ...(demo ? ['--mode', 'wartin-demo', '--port', '5174', '--strictPort'] : []), ...webArgs],
    { stdio: 'inherit', env: { ...process.env, WARTIN_PROXY_PORT: String(port) } })
  }
} catch (error) {
  console.error(error.message)
  process.exitCode = 1
}

function start(command, args, options) {
  const child = spawn(command, args, options)
  children.push(child)
  child.on('error', (error) => { console.error(error.message); shutdown(1) })
  child.on('exit', (code) => shutdown(code ?? 0))
}

function shutdown(code = 0) {
  if (stopping) return
  stopping = true
  process.exitCode = code
  for (const child of children) if (child.exitCode === null) child.kill()
}

process.on('SIGINT', () => shutdown())
process.on('SIGTERM', () => shutdown())
