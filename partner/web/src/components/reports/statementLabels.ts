// The ru/en names of the statement's lines, by the server's key. The Uzbek name is the server's own label
// (StatementLine::label, StatementSummaryRow::label) and is shown as it came; these say the same thing, with the same
// "(to the wallet)" / "(from the debt)" qualifiers, so the three languages never disagree about what a line is. A key
// that is not here (a line added on the server later) is shown with the server's label.

export type StatementLabels = Record<string, { ru: string; en: string }>;

// The lines of the two accounts (StatementLine)
export const STATEMENT_LINE_LABELS: StatementLabels = {
  wallet_collected: { ru: 'Деньги, пришедшие через RIZQIM (в кошелёк)', en: 'Money received through RIZQIM (to the wallet)' },
  wallet_commission: { ru: 'Комиссия (из кошелька)', en: 'Commission (from the wallet)' },
  wallet_commission_returned: { ru: 'Возвращённая комиссия (в кошелёк)', en: 'Commission returned (to the wallet)' },
  wallet_refund_clawback: { ru: 'Деньги, удержанные при возврате (из кошелька)', en: 'Money taken back on a refund (from the wallet)' },
  wallet_payout_netting: { ru: 'Переведено в счёт долга при выплате', en: 'Moved to the debt at a payout' },
  wallet_payouts: { ru: 'Деньги, переведённые ресторану', en: 'Money paid out to the restaurant' },
  wallet_adjustments: { ru: 'Ручные корректировки (кошелёк)', en: 'Manual adjustments (wallet)' },
  debt_commission: { ru: 'Комиссия (в долг)', en: 'Commission (to the debt)' },
  debt_referral_legacy: { ru: 'Бонус за приглашение друга (старый: платил ресторан)', en: 'Refer-a-friend bonus (legacy: paid by the restaurant)' },
  debt_commission_returned: { ru: 'Возвращённая комиссия (из долга)', en: 'Commission returned (from the debt)' },
  debt_refund_clawback: { ru: 'Деньги, добавленные к долгу при возврате', en: 'Money added to the debt on a refund' },
  debt_collected_netting: { ru: 'Долг, закрытый деньгами, пришедшими через RIZQIM', en: 'Debt paid off from money received through RIZQIM' },
  debt_payout_netting: { ru: 'Долг, закрытый при выплате', en: 'Debt paid off at a payout' },
  debt_store_topups: { ru: 'Оплачено самим рестораном (пополнение)', en: 'Paid by the restaurant itself (top-up)' },
  debt_subscriptions: { ru: 'Счета-фактуры за подписку', en: 'Subscription invoices' },
  debt_subscription_voids: { ru: 'Отменённые счета-фактуры за подписку', en: 'Voided subscription invoices' },
  debt_adjustments: { ru: 'Ручные корректировки (долг)', en: 'Manual adjustments (debt)' },
};

// The rows of the summary (StatementSummaryRow)
export const STATEMENT_SUMMARY_LABELS: StatementLabels = {
  collected_by_platform: { ru: 'Деньги, пришедшие через RIZQIM (Click, Payme, Paylov, кешбэк)', en: 'Money received through RIZQIM (Click, Payme, Paylov, cashback)' },
  commission: { ru: 'Комиссия', en: 'Commission' },
  commission_returned: { ru: 'Возвращённая комиссия', en: 'Commission returned' },
  refund_clawback: { ru: 'Деньги, удержанные с ресторана при возврате', en: 'Money taken back from the restaurant on a refund' },
  referral_legacy: { ru: 'Бонус за приглашение друга (старый: платил ресторан)', en: 'Refer-a-friend bonus (legacy: paid by the restaurant)' },
  subscriptions: { ru: 'Счета-фактуры за подписку', en: 'Subscription invoices' },
  subscription_voids: { ru: 'Отменённые счета-фактуры за подписку', en: 'Voided subscription invoices' },
  store_topups: { ru: 'Оплачено самим рестораном (пополнение)', en: 'Paid by the restaurant itself (top-up)' },
  payout_netting: { ru: 'Долг, удержанный при выплате (перевод из кошелька в долг)', en: 'Debt withheld at a payout (transfer from the wallet to the debt)' },
  payouts: { ru: 'Деньги, переведённые ресторану', en: 'Money paid out to the restaurant' },
  adjustments: { ru: 'Ручные корректировки', en: 'Manual adjustments' },
};
