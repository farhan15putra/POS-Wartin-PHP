import { spawnSync } from 'node:child_process'
import fs from 'node:fs'
import net from 'node:net'
import { fileURLToPath } from 'node:url'

export const backendDir = fileURLToPath(new URL('../backend-laravel/', import.meta.url))
export const php = process.env.WARTIN_PHP || 'php'

export function phpFlags() {
  if (!fs.existsSync(new URL('../backend-laravel/vendor/autoload.php', import.meta.url))) {
    throw new Error('Dependensi Laravel belum ada. Jalankan composer install di backend-laravel/.')
  }
  const check = ['-r', 'exit(PHP_VERSION_ID >= 80300 && extension_loaded("pdo_sqlite") && extension_loaded("sodium") ? 0 : 1);']
  const plain = spawnSync(php, check, { stdio: 'ignore' })
  if (plain.status === 0) return []
  const flags = ['-d', 'extension=sodium']
  if (spawnSync(php, [...flags, ...check], { stdio: 'ignore' }).status === 0) return flags
  throw new Error('Perlu PHP 8.3+ dengan ekstensi pdo_sqlite dan sodium.')
}

export async function freePort(port, host = '127.0.0.1') {
  const probe = net.createServer()
  return new Promise((resolve, reject) => {
    probe.once('error', reject)
    probe.listen(port, host, () => {
      const selected = probe.address().port
      probe.close(() => resolve(selected))
    })
  })
}
