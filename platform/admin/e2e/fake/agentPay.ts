// The fake of Agentlar → To'lov (docs/AGENTS.md): /admin/agent-pay*, /admin/agent-disputes*, an agent's month, contracts and
// corrections. It starts from the server's own example answers and keeps what the screens depend on: who reads and who changes what,
// the step-up, one list for a period, a maker who does not approve, and a payout marked as paid once.
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { fail, ok, validation, type FakeRequest, type Reply } from './types'

const example = <T>(name: string): T => JSON.parse(readFileSync(join(__dirname, `../../../../packages/api-spec/fixtures/agents/admin.${name}.json`), 'utf8')).response.data as T

interface Payout extends Record<string, unknown> {
  id: number
  net: string
  paid: Record<string, unknown> | null
}
export interface FakePayList extends Record<string, unknown> {
  id: number
  state: 'pending' | 'approved' | 'rejected'
  state_label: string
  payouts: Payout[]
  paid: { payouts: number; of: number; net: string }
  approve_why_not: { reason: string; text: string } | null
}
interface FakeDispute extends Record<string, unknown> {
  uuid: string
  state: 'open' | 'answered'
  corrected: string | null
}
interface FakeContract extends Record<string, unknown> {
  id: number
  number: string
}
export interface Who {
  id: number
  name: string
  superadmin: boolean
}

export class FakeAgentPay {
  /** An example of the tab's answer (admin.agent_pay…): what is counted for the next list */
  page = 'agent_pay'
  lists: FakePayList[] = []
  disputes = example<{ disputes: FakeDispute[] }>('agent_disputes').disputes
  contracts = example<{ contracts: FakeContract[] }>('agent_month').contracts
  corrections: Array<Record<string, unknown>> = []
  private makers = new Map<number, number>()

  /** A list that waits, made by member `maker` */
  add(maker = 0): FakePayList {
    const list = { ...example<FakePayList>('agent_pay_list'), id: 88 + this.lists.length }
    this.lists.unshift(list)
    this.makers.set(list.id, maker)
    return list
  }

  route(req: FakeRequest, path: string, body: Record<string, unknown>, can: (permission: string) => boolean, needsRecent: () => Reply | null, me: Who): Reply | null {
    const agent = /^\/agents\/(\d+)\/(pay|contracts)(?:\/(corrections|\d+))?$/.exec(path)
    if (!agent && !/^\/agent-(pay|disputes)(\/|$)/.test(path)) return null
    const forbidden = fail(403, "Bu amal uchun ruxsatingiz yo'q.", { reason: 'forbidden' })
    const change = req.method !== 'GET'
    const by = { id: me.id, name: me.name }
    const now = new Date().toISOString()
    const say = (message: string, data: unknown, status = 200): Reply => ({ status, body: { success: true, message, data } })

    if (path.startsWith('/agent-disputes')) {
      if (!can(change ? 'admin.agents.manage' : 'admin.agents.view')) return forbidden
      if (!change) return ok({ disputes: this.disputes, open: this.disputes.filter((row) => row.state === 'open').length, next_cursor: null })
      const dispute = this.disputes.find((row) => row.uuid === path.split('/')[2])
      if (!dispute) return fail(404, "E'tiroz topilmadi.", { reason: 'not_found' })
      if (dispute.state !== 'open') return fail(409, "Bu e'tirozga javob berilgan.", { reason: 'dispute_answered' })
      Object.assign(dispute, { state: 'answered', late: false, answer: body.answer, answered_by: by, answered_at: now })
      return say('Javob yuborildi.', dispute)
    }

    if (agent?.[2] === 'contracts') {
      if (!can('admin.agents.manage')) return forbidden
      const refused = needsRecent()
      if (refused) return refused
      const { cancel, ...typed } = body
      if (cancel) this.contracts = this.contracts.filter((row) => row.id !== Number(agent[3]))
      else if (agent[3]) Object.assign(this.contracts.find((row) => row.id === Number(agent[3]))!, typed)
      else this.contracts.unshift({ ...example<{ contracts: FakeContract[] }>('agent_contract_added').contracts[0]!, ...typed, id: 400 + this.contracts.length })
      return say(cancel ? 'Shartnoma bekor qilindi.' : 'Shartnoma saqlandi.', { contracts: this.contracts })
    }

    if (agent && !change) {
      const reads = can('admin.agents.view')
      if (!reads && !can('admin.finance.view') && !can('admin.payouts.approve')) return forbidden
      const month = example<{ pay: { disputes: Array<Record<string, unknown>> } }>(req.query.month === '2027-01' ? 'agent_month.past' : 'agent_month')
      // The words of a dispute are for who reads the disputes
      if (!reads) for (const dispute of month.pay.disputes) Object.assign(dispute, { text: null, answer: null })
      return ok({ ...month, contracts: this.contracts })
    }

    // The pay itself: a money step is a superadmin's or finance's, with a step-up and a key
    if (!(change ? can('admin.payouts.approve') : can('admin.finance.view') || can('admin.payouts.approve'))) return forbidden
    if (change) {
      const refused = needsRecent()
      if (refused) return refused
      if (!req.headers?.['idempotency-key']) return fail(400, 'Kalit kerak.', { reason: 'idempotency_key_required' })
    }
    if (agent) {
      const dispute = this.disputes.find((row) => row.uuid === body.dispute_uuid)
      if (dispute) dispute.corrected = `${body.amount}.00`
      this.corrections.push(body)
      return say('Tuzatish yozildi.', example('agent_corrected'), 201)
    }

    const whyNot = (list: FakePayList) =>
      list.state !== 'pending'
        ? { reason: 'list_decided', text: "Ro'yxat haqida qaror qilingan." }
        : !me.superadmin
          ? example<FakePayList>('agent_pay_list.not_superadmin').approve_why_not
          : this.makers.get(list.id) === me.id
            ? example<FakePayList>('agent_pay_list.own').approve_why_not
            : null
    const shown = (list: FakePayList) => ({ ...list, approve_why_not: whyNot(list) })
    if (!change && path === '/agent-pay') {
      const page = example<{ lists: FakePayList[] }>(this.page)
      return ok({ ...page, lists: [...this.lists, ...page.lists] })
    }
    if (change && path === '/agent-pay/lists') {
      const there = this.lists.find((list) => list.state !== 'rejected')
      if (there) return fail(409, "Bu davr uchun ro'yxat bor.", { reason: 'list_exists', list_id: there.id })
      return say("Ro'yxat tuzildi. Endi uni boshqa odam tasdiqlaydi.", shown(this.add(me.id)), 201)
    }
    const [, , , id, action] = path.split('/')
    const list = this.lists.find((row) => row.id === Number(id))
    if (!list) return fail(404, "Ro'yxat topilmadi.", { reason: 'not_found' })
    if (!change) return ok(shown(list))
    if (action === 'paid') {
      const payout = list.payouts.find((row) => row.id === body.payout_id)
      if (list.state !== 'approved' || !payout) return fail(409, "Ro'yxat tasdiqlanmagan.", { reason: 'list_not_approved' })
      if (payout.paid) return fail(409, "Bu agentga to'langan.", { reason: 'already_paid' })
      if (!String(body.ref ?? '').trim()) return validation('ref', "O'tkazma raqamini yozing.")
      payout.paid = { way: body.way, way_label: body.way === 'card' ? 'Kartaga' : 'Bank orqali', ref: body.ref, at: now, by }
      const paid = list.payouts.filter((row) => row.paid)
      list.paid = { payouts: paid.length, of: list.payouts.length, net: `${paid.reduce((sum, row) => sum + Number(row.net), 0)}.00` }
      return say("To'landi deb belgilandi.", shown(list))
    }
    const why = whyNot(list)
    if (why && (action === 'approve' || why.reason === 'list_decided')) return fail(why.reason === 'list_decided' ? 409 : 403, why.text, { reason: why.reason })
    Object.assign(list, action === 'approve' ? { state: 'approved', state_label: 'Tasdiqlangan' } : { state: 'rejected', state_label: 'Rad etilgan', reject_reason: body.reason, payouts: list.payouts.map((row) => ({ ...row, entries: [], shares: [] })) }, { decided_by: by, decided_at: now })
    return say(action === 'approve' ? "Ro'yxat tasdiqlandi." : "Ro'yxat rad etildi.", shown(list))
  }
}
