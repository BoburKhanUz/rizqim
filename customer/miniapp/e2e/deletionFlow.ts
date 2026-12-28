// The server's side of an account deletion, for the specs of both builds (docs/API.md, "Hisobni o'chirish"; the shapes of
// packages/api-spec/fixtures/customer/deletion.*)
import type { FakeApi } from './fakeApi'

export interface Deletion {
  /** The server lets people ask for it (ACCOUNT_DELETION_ENABLED). */
  open: boolean
  state: { state: 'pending'; execute_after: string } | { state: 'held'; held_reason: string; execute_after?: string } | null
}

export const EXECUTE_AFTER = '2027-01-10T09:00:00Z'

export function installDeletion(api: FakeApi, keshbek: string): Deletion {
  const deletion: Deletion = { open: true, state: null }
  const handle = api.handle.bind(api)
  const refuse = (status: number, data: object) => ({ status, body: { success: false, message: 'x', data } })
  const done = (data: object = {}) => ({ status: 200, body: { success: true, message: '', data } })
  api.handle = (...args) => {
    const [method, path, , body, authorization] = args
    if (method === 'POST' && path.startsWith('/me/deletion')) {
      const user = handle('GET', '/user', {}, null, authorization)
      if (user.status === 401) return user
      if (path === '/me/deletion/cancel') {
        deletion.state = null
        return done({ state: 'none' })
      }
      if (!deletion.open) return refuse(403, { reason: 'account_deletion_off' })
      if (path === '/me/deletion/code') return done()
      if (Number(keshbek) > 0 && body?.forfeit_keshbek !== true) return refuse(422, { reason: 'keshbek_confirmation_required', keshbek_at_stake: keshbek })
      if (body?.code !== '123456') return refuse(422, { reason: 'code_invalid' })
      deletion.state = { state: 'pending', execute_after: EXECUTE_AFTER }
      // Every session of the account ends with the request, the one it came with too
      api.expireTokens()
      return done(deletion.state)
    }
    // The number is not proved: the Mini App asks whether there is an installed app to turn the sign-in on for
    if (method === 'GET' && path === '/app/config') return done({ enabled: true })
    const reply = handle(...args)
    const data = (reply.body as { data?: Record<string, unknown> }).data
    if (reply.status === 200 && data && (path === '/user' || path === '/auth/telegram')) {
      if (path === '/user' && deletion.open) data.account_deletion = true
      if (data.user) data.user = { ...(data.user as object), balance: keshbek, phone: '+998901234567' }
      if (deletion.state) data.deletion = deletion.state
    }
    return reply
  }
  return deletion
}
