import makeWASocket, { DisconnectReason, fetchLatestWaWebVersion, useMultiFileAuthState } from '@whiskeysockets/baileys'
import P from 'pino'
import qr from 'qrcode-terminal'
import { appendFileSync, readFileSync, unlinkSync, writeFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { extractText, senderPhone, validConfig } from './bridge.js'

// Every event is written to the terminal and to bot.log (gitignored), so a message
// that never reached Laravel can be traced afterwards instead of guessed at.
const logFile = resolve('bot.log')
function log(level, ...parts) {
  const line = parts.map(part => (typeof part === 'string' ? part : JSON.stringify(part))).join(' ')
  const time = new Date().toISOString()
  const print = level === 'error' ? console.error : level === 'warn' ? console.warn : console.log
  print(`${time} ${line}`)
  try { appendFileSync(logFile, `${time} [${level}] ${line}\n`) } catch { /* logging must never break the bot */ }
}

// Read only local configuration; don't print secrets or session files.
try {
  for (const line of readFileSync(resolve('.env'), 'utf8').split(/\r?\n/)) {
    const match = line.match(/^([A-Z_]+)=(.*)$/)
    if (match && !process.env[match[1]]) process.env[match[1]] = match[2].trim()
  }
} catch { /* variables may come from the process environment */ }
const base = process.env.CRM_URL ?? 'http://127.0.0.1:8000'
const secret = process.env.BAILEYS_DEMO_SECRET
if (!validConfig(base, secret)) throw new Error('Set loopback CRM_URL and BAILEYS_DEMO_SECRET (32+ chars).')
const allowed = new Set((process.env.DEMO_ALLOWLIST ?? '').split(',').map(x => x.trim()).filter(Boolean))
const openMode = process.env.DEMO_OPEN_MODE === 'true'
if (!allowed.size && !openMode) throw new Error('Set DEMO_ALLOWLIST to dedicated tester numbers before starting.')

// Only one process may own the WhatsApp session. A second instance started with the
// same auth/ folder makes WhatsApp close both sockets with status 440 (connection
// replaced) in an endless reconnect loop, so refuse to start instead of fighting.
const lockFile = resolve('bot.lock')
function claimSessionLock() {
  try {
    const pid = Number.parseInt(readFileSync(lockFile, 'utf8').trim(), 10)
    if (Number.isInteger(pid) && pid !== process.pid) {
      try {
        process.kill(pid, 0)
        return `another bot instance is already running (PID ${pid}); stop it before starting a new one`
      } catch { /* stale lock left by a crashed run */ }
    }
  } catch { /* no lock file yet */ }
  try { writeFileSync(lockFile, String(process.pid)) } catch { /* best effort only */ }
  return null
}
const lockError = claimSessionLock()
if (lockError) { console.error(`Refusing to start: ${lockError}`); process.exit(1) }
for (const signal of ['SIGINT', 'SIGTERM']) process.on(signal, () => process.exit(0))
process.on('exit', () => { try { unlinkSync(lockFile) } catch { /* already gone */ } })

log('info', openMode ? 'OPEN DEMO MODE: direct messages from any number are accepted.' : 'Tester allowlist mode enabled.')
log('info', `CRM endpoint: ${base}; allowlist entries: ${allowed.size}`)

const { state, saveCreds } = await useMultiFileAuthState(resolve('auth'))
let socket
let reconnectTimer
async function connect() {
  // WhatsApp raises its minimum WhatsApp Web revision without notice. The version
  // bundled with Baileys is then rejected by the server with `Connection Failure`
  // status 405 (client_too_old) on every attempt, so announce the live revision
  // served by web.whatsapp.com. On any lookup failure this returns the bundled
  // version and the connection behaves exactly as before.
  const { version, isLatest } = await fetchLatestWaWebVersion({ signal: AbortSignal.timeout(5000) })
  log('info', isLatest ? `Using live WhatsApp Web version ${version.join('.')}` : 'Live WhatsApp Web version unavailable; using the bundled version')
  socket = makeWASocket({ auth: state, version, logger: P({ level: 'silent' }), printQRInTerminal: false, markOnlineOnConnect: false })
  socket.ev.on('creds.update', saveCreds)
  socket.ev.on('connection.update', ({ connection, qr: qrText, lastDisconnect }) => {
    if (qrText) { log('warn', 'QR generated; scan it with the demo number'); qr.generate(qrText, { small: true }) }
    if (connection === 'open') log('info', 'Demo WhatsApp connected')
    if (connection === 'close') {
      const code = lastDisconnect?.error?.output?.statusCode
      if (code === DisconnectReason.loggedOut) {
        log('error', 'Logged out. Stop and re-pair only with your demo number.')
        return
      }
      log('warn', `Demo WhatsApp disconnected; status: ${code ?? 'unknown'} | ${lastDisconnect?.error?.message ?? 'no message'}; reconnecting in 3000 ms`)
      clearTimeout(reconnectTimer)
      reconnectTimer = setTimeout(connect, 3000)
    }
  })
  socket.ev.on('messages.upsert', async ({ messages, type }) => {
    if (type !== 'notify') return
    for (const message of messages) {
      const jid = message.key?.remoteJid
      const id = message.key?.id ?? 'no-id'
      if (message.key?.fromMe) { log('info', `Pesan keluar (fromMe) diabaikan; id=${id}`); continue }
      if (!message.key?.id) { log('warn', `Pesan tanpa id diabaikan; jid=${jid}`); continue }
      let phone
      try { phone = await senderPhone(message.key, socket.signalRepository?.lidMapping) }
      catch (error) {
        log('error', `Identitas pengirim gagal diselesaikan; id=${id} jid=${jid} error=${error?.message ?? error}`)
        continue
      }
      if (!phone) { log('warn', `Pesan dilewati: identitas pengirim tidak didukung; id=${id} jid=${jid}`); continue }
      if (!openMode && !allowed.has(phone)) { log('warn', `Pesan dilewati: ${phone} tidak ada di allowlist; id=${id}`); continue }
      const text = extractText(message.message)
      if (!text) { log('warn', `Pesan dilewati: bukan teks yang didukung; id=${id} dari ${phone}`); continue }
      const started = Date.now()
      log('info', `Pesan masuk dari ${phone}; id=${id}; teks=${text.length} karakter`)
      try {
        const response = await fetch(new URL('/internal/baileys-demo/message', base), {
          method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Baileys-Secret': secret },
          body: JSON.stringify({ phone, message_id: message.key.id, text }), signal: AbortSignal.timeout(10000),
        })
        const elapsed = Date.now() - started
        if (!response.ok) {
          log('error', `CRM menolak pesan: HTTP ${response.status} setelah ${elapsed} ms; id=${id}`)
          continue
        }
        const data = await response.json()
        log('info', `CRM membalas dalam ${elapsed} ms; id=${id}; balasan=${typeof data.reply === 'string' ? data.reply.length : 0} karakter`)
        if (typeof data.reply === 'string' && data.reply.length) {
          const sendStarted = Date.now()
          try {
            await socket.sendMessage(jid, { text: data.reply })
            log('info', `Balasan terkirim ke ${jid} dalam ${Date.now() - sendStarted} ms`)
          } catch (error) {
            // The CRM already advanced its state. Do not retry automatically: a timeout
            // can mean WhatsApp accepted the reply even though the acknowledgement failed.
            log('error', `WhatsApp reply delivery uncertain after ${Date.now() - sendStarted} ms. Inspect the chat manually; do not resend blindly. error=${error?.message ?? error}`)
          }
        } else {
          log('info', `Tidak ada balasan untuk id=${id} (CRM sengaja diam)`)
        }
      } catch (error) {
        log('error', `CRM communication failed after ${Date.now() - started} ms; id=${id}; error=${error?.name ?? ''} ${error?.message ?? error}. Check Laravel/MySQL; no automatic reply retry.`)
      }
    }
  })
}
await connect()
