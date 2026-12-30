// @rizqim/staff: what the Mini App's staff screens and the partner web panel share (docs/PHASE2_PLAN.md, "Asosiy tamoyil").
// Business rules stay in the backend: this package only decides how things are shown (statuses, words, formats) and how
// the API is called. Read README.md.

export type * from './types';

// Order statuses as data (labels, colour groups, next actions)
export {
  CANCELABLE_STATUSES,
  FINISHED_STATUSES,
  GROUP_STATUSES,
  isCancellation,
  isFinishedStatus,
  isOpenStatus,
  isOrderStatus,
  getOrderActions,
  lesserStep,
  isPosChannel,
  ORDER_STATUSES,
  OPEN_STATUSES,
  STATUS_GROUPS,
  STATUS_TONE,
  statusGroup,
  statusTone,
  WITH_COURIER_STATUSES,
  isStoreNews,
  type OrderAction,
  type OrderActionId,
  type OrderActionRole,
  type StatusGroup,
} from './orders/status';
export { CANCEL_NOTE_MAX_LENGTH, getStaffCancelReasons, STAFF_CANCEL_REASONS } from './orders/cancel';
export { formatDuration, getStageDurations, stageRows, type StageDurations } from './orders/stages';
export { formatModifiers, getItemModifiers, getShippingAddress, isTillUnpaid, type OrderItemModifier, type ShippingAddress } from './orders/display';
// P2-33: the new-order chime and the waiting-time thresholds of the staff screens (partner web and Mini App alike)
export { createChime, type Chime } from './orders/chime';
export {
  getOrderWaiting,
  WAITING_RUNNING_STATUSES,
  WAITING_THRESHOLDS,
  waitingSecondsOf,
  waitingToneOf,
  type WaitTone,
} from './orders/waiting';
export { fleetLine, RIZQIM_DELIVERS, RIZQIM_DELIVERS_HINT, type OrderFleet } from './orders/fleet';
export { pickupForLaterWords, type PickupForLater, type PickupWords } from './orders/pickup';
export {
  applyFinishedOrderChange,
  mergeOrders,
  refetchOrders,
  someOrderLeft,
  type FinishedOrderChange,
  type OrderRef,
} from './orders/cache';

// Words
export {
  ACTION_LABELS,
  actionLabel,
  CANCEL_REASON_LABELS,
  cancelReasonLabel,
  COURIER_ACTION_LABELS,
  isHandedOver,
  normalizePaymentMethod,
  ORDER_TYPE_LABELS,
  orderTypeLabel,
  PAYMENT_METHOD_LABELS,
  PAYMENT_METHODS,
  paymentMethodLabel,
  STAFF_MESSAGES,
  STAFF_STATUS_LABELS,
  staffText,
  statusLabel,
  type PaymentMethodId,
  type StaffMessageKey,
} from './i18n/messages';
export { fillParams, isLanguage, LANGUAGES, localize, type Language, type Localized } from './i18n/localize';

// Formats
export * from './format';

// API layer
export { createStaffApi, toApiRoot, type StaffApi, type StaffApiOptions } from './api/client';
export { createAuthFetch, type AuthAdapter, type RequestFetch } from './api/auth';
export {
  getApiErrorMessage,
  getApiErrorStatus,
  getApiFieldError,
  getPendingOps,
  isStaffApiError,
  StaffApiError,
  unwrap,
} from './api/errors';
export type { JsonBody, JsonRequest, OkData } from './api/types';
export * from './api/orders';
export * from './api/menu';
export * from './format/batches';
export * from './api/team';
export * from './api/settings';
export * from './api/payments';
export * from './api/analytics';

// TanStack Query hooks
export { setDefaultStaffApi, StaffApiProvider, useStaffApi } from './hooks/context';
export { staffKeys } from './hooks/keys';
export * from './hooks/orders';
export * from './hooks/menu';
export * from './hooks/team';
export * from './hooks/business';

// P2-24: sales reports, CSV download and the money history of the partner web panel
export * from './api/reports';
export * from './hooks/reports';

// P4-32: the store's audit log (the old store panel's "Harakatlar jurnali")
export * from './api/audit';
export * from './hooks/audit';

// P2-22: modifier groups, channel prices, branch overrides and the branch list of the partner web menu screens
export * from './api/menuAdmin';
export * from './hooks/menuAdmin';

// P2-23: staff, branches and working hours, delivery zones, store settings, service fees and terminals of the partner web management screens
export * from './api/management';
export * from './hooks/management';
export * from './api/unpaidWork';
export * from './hooks/unpaidWork';
export { unpaidWorkText } from './i18n/unpaidWork';

// P2-21: the live orders board (GET /staff/orders*, POST /staff/orders/{uuid}/status, branch list for the picker)
export * from './api/board';
export * from './hooks/board';

// Phase 7 (K1): the store's couriers (/dispatch/*): who is on shift, deliveries and decisions about them, issues, settings
export * from './api/dispatch';
export * from './api/deliveryCode';
export * from './orders/dispatch';
export * from './orders/secondPress';
export * from './hooks/dispatch';
export * from './hooks/courierOnShift';
export * from './i18n/dispatch';
// Wave K2: the couriers' cash (/dispatch/cash*, and /courier/* for the courier themselves)
export * from './api/courierCash';
export * from './orders/courierCash';
export * from './hooks/courierCash';
export { setCashKept } from './hooks/cashKept';
export * from './i18n/courierCash';
// What the couriers earned, as the staff read it and mark it paid (/dispatch/earnings)
export * from './api/courierEarnings';
export * from './api/branchAttached';
export * from './hooks/branchAttached';
export * from './hooks/courierEarnings';
export * from './i18n/courierEarnings';

// Phase 8 (H1-W): the partner app's part of the web: "Ko'rdim" on the order cards, the branches without a ready phone
export * from './api/partner';
export * from './hooks/partner';
export * from './i18n/partner';
// Phase 8 (H2-W): a branch's pause ("Band"): its state, starting and ending it, the paused branches of the orders board
export * from './api/pause';
export * from './hooks/pause';
export * from './i18n/pause';

// P3-23: fiscal setup and receipts, halls and the floor layout, room tariffs, POS setup, bookings, customer accounts (nasiya)
// and shifts with X/Z of the partner web POS screens (the Mini App's shift summary and debtors share the last two)
export * from './api/idempotency';
export * from './api/fiscal';
export * from './hooks/fiscal';
export * from './api/floor';
export * from './hooks/floor';
export * from './api/posSetup';
export * from './hooks/posSetup';
// P6 stage B: the branch's local bridge (the hub till, the port, the key rotation)
export * from './api/posLan';
export * from './hooks/posLan';
// P6-11: the branch's format profile, module switches and sample stations and menu
export * from './api/posFormat';
export * from './hooks/posFormat';
export * from './api/bookings';
export * from './hooks/bookings';
// P6-24/P6-26: the table booking rules of a branch and the owner's view of the hostess' waitlist
export * from './api/hostess';
export * from './hooks/hostess';
// P6-32: the branch's sticker and label settings
export * from './api/labels';
export * from './hooks/labels';
// P6-34: packaging rules, the pickup-time rules and the 24/7 business-day report of a branch
export * from './api/takeaway';
export * from './hooks/takeaway';
export * from './api/accounts';
export * from './hooks/accounts';
// P6-44: corporate accounts (members with talons, the monthly statement)
export * from './api/corporate';
export * from './hooks/corporate';
// P6-41/P6-42: Click, Payme and UzQR QR payments at the till (the branch's settings, the merchant status)
export * from './api/qrPayments';
export * from './hooks/qrPayments';
export * from './api/uzqr';
export * from './hooks/uzqr';
export * from './api/shifts';
export * from './hooks/shifts';
// The tills' unsettled sync errors (read-only in the panel)
export * from './api/syncErrors';
export * from './hooks/syncErrors';
// P6-16: fiscal terminal flows (card mode, installation checklist, smart kassa tills, bank terminal vs Z)
export * from './api/fiscalTerminal';
export * from './hooks/fiscalTerminal';
// Wave U-2: a waiter in the browser (the floor, the POS menu, hall orders with a normal staff sign-in; no payments)
export * from './api/kitchenSilence';
export * from './hooks/kitchenSilence';
export * from './api/posOrders';
export * from './hooks/posOrders';

// P3-37: the role permission table of the partner web's "Huquqlar" page (GET/PUT /owner/permissions)
export * from './api/permissions';
export * from './hooks/permissions';

// P4-21: what the plan lets the store use (GET /owner/billing/entitlements): "Asosiy tarifda bor" locks, the unpaid-invoice
// notice and the server's plan refusals
export * from './api/entitlements';
export * from './hooks/entitlements';

// Wave M2: change tokens (`rev`, X-Revision), the heartbeat silence, GET /realtime and the reconnect spread of the
// real-time screens (partner web board, the Mini App's staff screens and order tracking)
export {
  channelsOfScope,
  DEFAULT_READ_TTL_MS,
  isNextToken,
  isOlderToken,
  isSingleRecordRead,
  isToken,
  noteResponseRevision,
  revOf,
  RevisionTracker,
  withRevisionCapture,
  type HeartbeatVerdict,
  type RevisionTrackerOptions,
  type RevisionVerdict,
} from './realtime/revision';
// Wave M2 fix round 2: pacing of event-driven re-reads, and the owner board patching an order in instead of re-reading
export { createRefreshThrottle, spreadDelay, type RefreshPacing, type RefreshThrottle, type RefreshThrottleOptions, type ThrottleTimers } from './realtime/throttle';
export {
  applyBoardOrder,
  applyKitchenEvent,
  matchesBoardQuery,
  parseKitchenEvent,
  removeBoardOrder,
  type ApplyResult,
  type BoardCacheOptions,
  type KitchenEventPayload,
} from './realtime/boardCache';
export {
  createSilenceWatch,
  fetchRealtimeStatus,
  onPageReturn,
  parseRealtimeStatus,
  RECONNECT_SPREAD_MS,
  REALTIME_STATUS_PATH,
  reverbConnectionOf,
  spreadFirstReconnect,
  type PusherLike,
  type RealtimeStatus,
  type ReverbConnection,
  type ReverbSettings,
  type SilenceWatch,
} from './realtime/liveness';

// A1: the margin table, "nima bo'lsa" and the profit report (tannarx kartasi)
export * from './api/costingReports';
export * from './hooks/costingReports';

// A1 "Tannarx kartasi": ingredients, their prices and recipes (the reports of it are api/costingReports.ts)
export * from './api/costing';
export * from './hooks/costing';

// A2 "Ombor": stock balances and movements
export * from './api/stock';
export * from './hooks/stock';
// A2 "Ombor": stock-in, the receipts and the bozorlik expenses
export * from './api/stockReceipts';
export * from './hooks/stockReceipts';
// A3 "Nazorat": thresholds, write-offs, the waste report and the dishes without a recipe
export * from './api/stockControl';
export * from './hooks/stockControl';
// A3 "Sanoq": stock counts, their review and variance
export * from './api/stockCounts';
export * from './hooks/stockCounts';
