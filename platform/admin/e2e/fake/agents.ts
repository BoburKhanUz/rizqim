// The fake of Agentlar (docs/AGENTS.md): /admin/agents*, /admin/agent-places* and giving an application to an agent. It starts from
// the server's own example answers and keeps the rules the screens depend on: reads need agents.view, changes agents.manage (to
// approve also stores.manage); inviting, blocking, moving and approving a step-up; a place is approved in the version that was
// looked at; an agent who is not active is given nothing. Off (as AGENTS_ENABLED is by default) until a test sets `enabled`.
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { FakeAgentPay, type Who } from './agentPay'
import { fail, ok, validation, type FakeRequest, type Reply } from './types'

const example = <T>(name: string): T => JSON.parse(readFileSync(join(__dirname, `../../../../packages/api-spec/fixtures/agents/admin.${name}.json`), 'utf8')).response.data as T

export interface FakeAgent {
  id: number
  name: string
  phone: string
  telegram_username: string | null
  area: string
  region: { id: number; name: string }
  district: { id: number; name: string } | null
  state: 'invited' | 'active' | 'blocked'
  state_label: string
  invite_expires_at: string | null
  joined_at: string | null
  last_seen_at: string | null
  blocked_at: string | null
  block_reason: string | null
  places: { all: number; in_progress: number; open: number; opened_this_month: number }
  pay_this_month: string
}
interface Person {
  id: number
  name: string
}
export interface FakePlace extends Record<string, unknown> {
  uuid: string
  version: number
  name: string
  kind: string
  kind_label: string
  address: string
  district: Person | null
  agent: Person & { state: FakeAgent['state'] }
  step: string
  step_label: string
  submitted_at: string
  return_reason: string | null
  photo: boolean
  stand_photo: boolean
  facts: Record<string, { ok: boolean }> & { duplicates: { ok: boolean; rows: unknown[] } }
}
interface Areas {
  areas: Array<Person & { districts: Person[] }>
}

const STATE = { invited: 'Taklif yuborilgan', active: 'Ishlayapti', blocked: 'Bloklangan' }
const PIXEL = new Uint8Array(Buffer.from('R0lGODlhAQABAIAAAMLCwgAAACH5BAAAAAAALAAAAAABAAEAAAICRAEAOw==', 'base64'))

export class FakeAgents {
  enabled = false
  agents = example<{ agents: FakeAgent[] }>('agents').agents
  places: FakePlace[] = [example<FakePlace>('agent_place'), example<FakePlace>('agent_place.warnings')]
  /** The agent's place by the application's uuid */
  given = new Map<string, { id: number; name: string; place_uuid: string; step: string; step_label: string }>()
  approved: Array<{ uuid: string; tin: string; legal_name: string }> = []
  photo = PIXEL
  /** To'lov: e2e/fake/agentPay.ts */
  pay = new FakeAgentPay()
  private areas = example<Areas>('agents').areas
  private nextId = 40

  /** The key `agent` of an application's card: not there while agents are off */
  ofApplication(uuid: string): Record<string, unknown> {
    return this.enabled ? { agent: this.given.get(uuid) ?? null } : {}
  }

  private setState(agent: FakeAgent, state: FakeAgent['state']): void {
    agent.state = state
    agent.state_label = STATE[state]
    for (const place of this.places) if (place.agent.id === agent.id) place.agent.state = state
  }

  private invited(agent: FakeAgent, message: string, status = 200): Reply {
    agent.invite_expires_at = new Date(Date.now() + 3 * 86_400_000).toISOString()
    return { status, body: { success: true, message, data: { agent, invite_link: `https://t.me/NamunaAgentBot?startapp=i_e2e-${++this.nextId}`, sms_sent: true } } }
  }

  route(req: FakeRequest, path: string, body: Record<string, unknown>, can: (permission: string) => boolean, needsRecent: () => Reply | null, me: Who): Reply | null {
    const application = /^\/store-applications\/([0-9a-f-]{36})\/agent$/.exec(path)
    if (!/^\/agent(s|-places|-pay|-disputes)(\/|$)/.test(path) && !application) return null
    if (!this.enabled) return fail(404, 'Topilmadi.')
    const pay = this.pay.route(req, path, body, can, needsRecent, me)
    if (pay) return pay
    const forbidden = fail(403, "Bu amal uchun ruxsatingiz yo'q.", { reason: 'forbidden' })
    const change = req.method !== 'GET'
    if (!can('admin.agents.view') || (change && !can('admin.agents.manage'))) return forbidden
    const reason = () => (typeof body.reason === 'string' && body.reason.trim().length >= 3 ? null : validation('reason', 'Sababni yozing (kamida 3 belgi).'))
    const say = (message: string, data: unknown): Reply => ({ status: 200, body: { success: true, message, data } })
    const taker = (id: unknown) => this.agents.find((agent) => agent.id === id && agent.state === 'active')
    const noTaker = fail(409, 'Bu agentga hozir joy berib bo\'lmaydi.', { reason: 'target_not_active' })

    if (application) {
      const agent = taker(body.agent_id)
      if (!agent) return noTaker
      const given = { id: agent.id, name: agent.name, place_uuid: this.places[0]!.uuid, step: 'lead', step_label: 'Saytdan ariza' }
      this.given.set(application[1]!, given)
      return say('Ariza agentga berildi.', given)
    }

    const check = this.places.filter((place) => place.step === 'in_review')
    const unassigned = this.places.filter((place) => place.agent.state === 'blocked' && place.step !== 'open')
    if (!change && path === '/agents') {
      const count = (state: FakeAgent['state']) => this.agents.filter((agent) => agent.state === state).length
      return ok({ agents: this.agents, totals: { active: count('active'), invited: count('invited'), blocked: count('blocked'), waiting: check.length, unassigned: unassigned.length }, areas: this.areas })
    }
    if (!change && path === '/agent-places') {
      const rows = (req.query.queue === 'unassigned' ? unassigned : check).map(({ uuid, name, kind, kind_label, address, district, agent, step, step_label, submitted_at, facts }) => ({
        uuid, name, kind, kind_label, address, district: district?.name ?? null, agent, step, step_label, submitted_at, duplicates: facts.duplicates.rows.length, warnings: Object.values(facts).filter((fact) => !fact.ok).length,
      }))
      return ok({ places: rows, counts: { check: check.length, unassigned: unassigned.length } })
    }

    if (path.startsWith('/agent-places/')) {
      const [, , uuid, sub, kind] = path.split('/')
      const place = this.places.find((row) => row.uuid === uuid)
      if (!place) return fail(404, 'Joy topilmadi.', { reason: 'not_found' })
      if (!change && !sub) return ok(place)
      if (!change && sub === 'photo') return (kind === 'stand' ? place.stand_photo : place.photo) ? { status: 200, raw: this.photo, headers: { 'Content-Type': 'image/jpeg' } } : fail(404, 'Topilmadi.')
      if (sub === 'return') {
        const refused = reason()
        if (refused) return refused
      } else {
        if (sub !== 'approve' || !can('admin.stores.manage')) return forbidden
        const refused = needsRecent()
        if (refused) return refused
      }
      if (place.step !== 'in_review') return fail(409, 'Bu joy hozir tekshiruvda emas.', { reason: 'not_in_review' })
      place.version++
      if (sub === 'return') {
        Object.assign(place, { step: 'returned', step_label: 'Qaytarildi', return_reason: String(body.reason) })
        return say('Joy agentga qaytarildi.', place)
      }
      if (body.version !== place.version - 1) return fail(409, "Joy ma'lumotlari o'zgardi.", { reason: 'version_changed' })
      this.approved.push({ uuid: place.uuid, tin: String(body.tin), legal_name: String(body.legal_name) })
      Object.assign(place, { step: 'approved', step_label: 'Tasdiqlandi' })
      return say('Joy tasdiqlandi. Agent endi uni ochishi mumkin.', { store_id: 51, step: 'approved' })
    }

    const refused = needsRecent()
    if (refused) return refused
    if (path === '/agents') {
      const region = this.areas.find((area) => area.id === body.region_id)
      if (!region) return validation('region_id', 'Hududni tanlang.')
      const district = region.districts.find((row) => row.id === body.district_id) ?? null
      const agent: FakeAgent = {
        id: ++this.nextId, name: String(body.name), phone: String(body.phone), telegram_username: null, area: (district ?? region).name, region: { id: region.id, name: region.name }, district, state: 'invited', state_label: STATE.invited,
        invite_expires_at: null, joined_at: null, last_seen_at: null, blocked_at: null, block_reason: null, places: { all: 0, in_progress: 0, open: 0, opened_this_month: 0 }, pay_this_month: '0.00',
      }
      this.agents.push(agent)
      return this.invited(agent, 'Taklif yuborildi.', 201)
    }
    const [, , id, action] = path.split('/')
    const agent = this.agents.find((row) => row.id === Number(id))
    if (!agent) return fail(404, 'Agent topilmadi.', { reason: 'not_found' })
    if (action === 'invite') return this.invited(agent, 'Yangi taklif yuborildi.')
    if (action === 'move-places') {
      const to = taker(body.to_agent_id)
      if (!to) return noTaker
      const moved = this.places.filter((place) => place.agent.id === agent.id && (body.all === true || (body.place_uuids as string[]).includes(place.uuid)))
      for (const place of moved) place.agent = { id: to.id, name: to.name, state: to.state }
      to.places.in_progress += agent.places.in_progress
      to.places.open += agent.places.open
      Object.assign(agent.places, { in_progress: 0, open: 0 })
      return say("Joylar boshqa agentga o'tkazildi.", { moved: moved.length })
    }
    const unexplained = reason()
    if (unexplained) return unexplained
    this.setState(agent, action === 'block' ? 'blocked' : 'invited')
    Object.assign(agent, { blocked_at: action === 'block' ? new Date().toISOString() : null, block_reason: action === 'block' ? body.reason : null })
    return action === 'block' ? say('Agent bloklandi.', agent) : this.invited(agent, 'Agent blokdan chiqarildi, yangi taklif yuborildi.')
  }
}
