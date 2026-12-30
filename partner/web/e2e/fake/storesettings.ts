// The store tab of Sozlamalar in the fake backend (GET/POST /owner/settings, OwnerSettingsController): the store's own
// values and payment_settings. Wave P: the store's own Paylov account, with the server's rules that matter to the screen:
// the secrets (Store::isSecretKey) are never sent back, only has_*; a blank or masked secret keeps the stored one; the
// webhook (callback) password is at least 16 characters (422 on payment_settings.paylov.callback_password); a provider
// RIZQIM switched off cannot be switched on (422 on payment_settings). Owner decision 1: a credential equal to the
// platform's own (PlatformCredentialGuard) is 422 `platform_credential` on its field, nothing saved.
import type { FakeBackend } from './backend'
import { fail, ok, type FakeRequest, type Reply } from './types'

const PAYLOV_KEYS = ['merchant_id', 'consumer_key', 'consumer_secret', 'username', 'password', 'callback_login', 'callback_password'] as const
const OWN_FIELDS = ['merchant_id', 'service_id', 'secret_key'] as const
const PROVIDERS = ['cash', 'click', 'payme', 'uzum', 'paynet', 'paylov'] as const
const isSecret = (key: string) => /secret|password|passwd|token|private|(^|_)key$|(^|_)(username|login)$/i.test(key)
const masked = (value: unknown) => typeof value === 'string' && /^[\s*•]*$/u.test(value)

export class FakeStoreSettings {
  store: Record<string, unknown> = {
    id: 1, name: 'Osh markazi', timezone: 'Asia/Tashkent', logo: null, logo_url: null, banner: null, banner_url: null, description: 'Eng yaxshi osh',
    phone: '+998712000000', address: 'Amir Temur 1', location_url: null, is_open: true, min_order_amount: 30000, status: 'active', is_order_locked: false,
    tin: '305123456', tax_regime: 'turnover', telegram: { group_link: null, group_linked: false },
    // Wave P (receipts): the seller's details; the legal name is RIZQIM's (never taken from the owner)
    legal_name: '"Osh markazi" MChJ', legal_address: null, complaint_contact: null,
    fiscal_settings: { enabled: false, driver: 'none', active_driver: 'none', charges: {}, sandbox: { latency_ms: 0, fail_attempts: 0, failure_rate: 0, reject: false }, deposit_refund_receipt: null, retained_deposit_receipt: null },
  }
  accountType: 'own_account' | 'platform_account' = 'own_account'
  /** What payment_settings holds in the database: secrets in the clear, as the fake never shows them */
  payment: Record<string, unknown> = {
    delivery_fee: 12000, delivery_enabled: true, pickup_enabled: true, working_hours: { open: '09:00', close: '23:00' },
    cash: { enabled: true },
    click: { enabled: true, service_id: '111', merchant_id: '222', secret_key: 'click-secret' },
    payme: { enabled: true, merchant_id: 'pm-1', secret_key: 'payme-secret' },
    paylov: { enabled: true, merchant_id: '4f9c2a7e-1b3d-4e8f-9a6b-0c2d4e6f8a1b', consumer_key: 'ck-1', consumer_secret: 'cs-1', username: 'osh-markazi' },
  }
  /** The platform's own credentials (Tizim → To'lov tizimlari / .env), never a store's */
  platform: Record<string, Record<string, string>> = { payme: { merchant_id: 'rizqim-payme-cashbox', secret_key: 'rizqim-platform-payme-key' }, click: { service_id: '90001', merchant_id: '90002' } }
  /** Methods RIZQIM cannot process now: not integrated (uzum, paynet) or switched off (a test adds paylov) */
  unavailable: Record<string, 'not_integrated' | 'switched_off'> = { uzum: 'not_integrated', paynet: 'not_integrated' }

  constructor(private readonly backend: FakeBackend) {
    void this.backend
  }

  handle(req: FakeRequest, body: Record<string, unknown> | null): Reply | null {
    if (req.path !== '/v1/owner/settings') return null
    if (req.method === 'GET') return ok(this.present())
    if (req.method !== 'POST') return null

    const input = (body?.payment_settings ?? {}) as Record<string, Record<string, unknown> | unknown>
    const paylov = (input.paylov ?? {}) as Record<string, unknown>
    const callback = paylov.callback_password
    if (typeof callback === 'string' && !masked(callback) && callback.trim().length < 16) {
      return fail(422, "Paylov webhook paroli kamida 16 belgidan iborat bo'lishi kerak.", { 'payment_settings.paylov.callback_password': ["Paylov webhook paroli kamida 16 belgidan iborat bo'lishi kerak."] })
    }
    const refused: string[] = []
    for (const [provider, keys] of Object.entries(this.platform)) {
      const requested = (input[provider] ?? {}) as Record<string, unknown>
      for (const [field, value] of Object.entries(keys)) if (typeof requested[field] === 'string' && (requested[field] as string).trim() === value) refused.push(`payment_settings.${provider}.${field}`)
    }
    if (refused.length > 0) {
      const errors = Object.fromEntries(refused.map((field) => [field, ["Bu RIZQIM platformasining kaliti: do'kon o'z hisobi uchun uni kirita olmaydi."]]))
      return { status: 422, body: { success: false, message: 'Xato', code: 'platform_credential', errors, data: { reason: 'platform_credential', fields: refused, errors } } }
    }
    for (const [method, reason] of Object.entries(this.unavailable)) {
      const requested = input[method] as Record<string, unknown> | undefined
      if (requested?.enabled === true) {
        const name = method.charAt(0).toUpperCase() + method.slice(1)
        return fail(422, 'Xato', { payment_settings: [reason === 'switched_off' ? `${name} orqali to'lovni RIZQIM vaqtincha o'chirgan, uni yoqib bo'lmaydi.` : `${name} orqali to'lov hozircha mavjud emas, uni yoqib bo'lmaydi.`] })
      }
    }

    // Delivery stage 1: known only to a store that has the key; of the two words the one that was changed counts
    if ('delivery_by' in this.payment && typeof input.delivery_by === 'string') {
      const options = (this.payment.delivery_by_options as string[] | undefined) ?? ['store', 'none']
      if (!options.includes(input.delivery_by)) return fail(422, 'Xato', { 'payment_settings.delivery_by': ["RIZQIM kuryerlari hali ishlamayapti: hozircha buni tanlab bo'lmaydi."] })
      const was = this.payment.delivery_by
      this.payment.delivery_by = input.delivery_by !== was ? input.delivery_by : input.delivery_enabled === false ? 'none' : 'store'
      input.delivery_enabled = this.payment.delivery_by !== 'none'
    }
    for (const key of ['delivery_fee', 'working_hours', 'delivery_enabled', 'pickup_enabled'] as const) if (input[key] !== undefined) this.payment[key] = input[key]
    for (const provider of PROVIDERS) {
      const requested = input[provider] as Record<string, unknown> | undefined
      if (!requested || this.unavailable[provider]) continue
      const current = { ...((this.payment[provider] as Record<string, unknown> | undefined) ?? {}) }
      current.enabled = requested.enabled === true
      if (this.accountType === 'own_account') {
        for (const field of provider === 'paylov' ? PAYLOV_KEYS : OWN_FIELDS) {
          if (!(field in requested)) continue
          const value = requested[field]
          // A blank or masked secret keeps the stored one
          if (isSecret(field) && (value === null || value === '' || masked(value))) continue
          current[field] = value
        }
      }
      this.payment[provider] = current
    }
    for (const key of ['legal_address', 'complaint_contact'] as const) {
      const value = body?.[key]
      if (typeof value === 'string' && value.length > (key === 'legal_address' ? 500 : 255)) {
        return fail(422, 'Xato', { [key]: [key === 'legal_address' ? "Yuridik manzil ko'pi bilan 500 belgi bo'lishi mumkin." : "Shikoyat uchun aloqa ko'pi bilan 255 belgi bo'lishi mumkin."] })
      }
    }
    for (const key of ['name', 'timezone', 'phone', 'description', 'address', 'location_url', 'is_open', 'min_order_amount', 'logo', 'banner', 'legal_address', 'complaint_contact'] as const) if (body && key in body) this.store[key] = body[key]
    return ok(null, { message: "Do'kon sozlamalari muvaffaqiyatli yangilandi." })
  }

  /** The stored Paylov keys (for the assertions: the fake keeps them in the clear) */
  paylov(): Record<string, unknown> {
    return { ...((this.payment.paylov as Record<string, unknown> | undefined) ?? {}) }
  }

  private present() {
    const forOwner = (value: Record<string, unknown>): Record<string, unknown> =>
      Object.fromEntries(Object.entries(value).map(([key, inner]) => (isSecret(key) ? [`has_${key}`, typeof inner === 'string' && inner !== ''] : [key, inner])))
    const payment: Record<string, unknown> = {}
    for (const [key, value] of Object.entries(this.payment)) payment[key] = value && typeof value === 'object' && !Array.isArray(value) && key !== 'working_hours' ? forOwner(value as Record<string, unknown>) : value
    for (const [method, reason] of Object.entries(this.unavailable)) payment[method] = { enabled: false, available: false, unavailable_reason: reason }
    return {
      ...this.store,
      payment_settings: payment,
      payment_account_type: this.accountType,
      allowed_methods: PROVIDERS.filter((method) => !this.unavailable[method]),
    }
  }
}
