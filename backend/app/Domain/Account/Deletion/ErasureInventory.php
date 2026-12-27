<?php

namespace App\Domain\Account\Deletion;

/**
 * Phase 9, C0-S3: the closed list of what an account erasure does with every column that names a user or holds a
 * customer's personal data. tests/Feature/Account/Deletion/AccountErasureInventoryTest compares it with the schema:
 *
 * - every foreign key to users, every column named like a person or a contact (user_id, telegram_id, phone, address,
 *   latitude, ip, user_agent, push_token, e-mail, customer_/guest_/contact_/buyer_ name and phone), every column of
 *   users itself and every text or JSON column of the tables a customer's rows live in must be in exactly ONE of
 *   ERASED, KEPT and STAFF_ACTORS;
 * - an entry that matches no such column fails too, so the list cannot rot.
 *
 * A migration that adds such a column fails the test until somebody decides here what the erasure does with it; when
 * the answer is "it goes", AccountEraser needs the statement (the test looks for the table's name in its code).
 * "LAWYER" marks what the lawyer has to confirm before the privacy policy says it.
 */
final class ErasureInventory
{
    /**
     * Gone after the erasure: column => how.
     *
     * @var array<string, string>
     */
    public const ERASED = [
        'addresses.user_id' => 'the saved addresses are deleted with every column (address, coordinates, flat, entrance, comment)',
        'addresses.address' => 'deleted with the row (addresses.user_id)',
        'addresses.comment' => 'deleted with the row (addresses.user_id)',
        'addresses.latitude' => 'deleted with the row (addresses.user_id)',
        'addresses.longitude' => 'deleted with the row (addresses.user_id)',
        'addresses.title' => 'deleted with the row (addresses.user_id)',
        'addresses.apartment' => 'deleted with the row (addresses.user_id)',
        'addresses.entrance' => 'deleted with the row (addresses.user_id)',
        'addresses.floor' => 'deleted with the row (addresses.user_id)',
        'addresses.intercom' => 'deleted with the row (addresses.user_id)',
        'device_account_links.user_id' => 'the devices the account signed in on in the customer app (a hash of the device id, dates) are deleted',
        'sign_in_notices.user_id' => "the account's sign-in notices (\"somebody signed in on a new device\") are deleted",
        'sign_in_notices.device_name' => 'deleted with the row (sign_in_notices.user_id)',
        'sign_in_notices.telegram_message_id' => 'deleted with the row (sign_in_notices.user_id)',
        'sign_in_notices.platform' => 'deleted with the row (sign_in_notices.user_id)',
        'sign_in_notices.answer' => 'deleted with the row (sign_in_notices.user_id)',
        'phone_proof_handovers.user_id' => "the record that this account's phone proof went to another account is deleted (no phone in it)",
        'phone_proof_handovers.taken_by_user_id' => "the record that this account took another account's phone proof is deleted",
        'area_demand_requests.user_id' => "the customer's 'tell me when a store opens here' requests are deleted",
        'area_demand_requests.lat' => 'deleted with the row (area_demand_requests.user_id)',
        'area_demand_requests.lng' => 'deleted with the row (area_demand_requests.user_id)',
        'area_demand_requests.region' => 'deleted with the row (area_demand_requests.user_id)',
        'area_demand_requests.district' => 'deleted with the row (area_demand_requests.user_id)',
        'notification_preferences.user_id' => "the account's notification settings are deleted",
        'notification_logs.user_id' => 'the log of messages sent to the account is deleted',
        'notification_logs.error_message' => 'deleted with the row (notification_logs.user_id)',
        'store_broadcast_recipients.user_id' => "the account's rows in the stores' mailing lists are deleted",
        'store_broadcast_recipients.telegram_id' => 'deleted with the row (store_broadcast_recipients.user_id)',
        'idempotency_keys.response_body' => "the stored answers of the account's own requests are deleted (actor_type user, actor_id)",
        'idempotency_keys.actor_id' => "the account's id without a foreign key (actor_type user): the rows are deleted by it",
        'idempotency_keys.key' => 'deleted with the row (idempotency_keys.actor_id): a key the client made up',
        'phone_verifications.code_hash' => 'deleted with the row (phone_verifications.phone)',
        'personal_access_tokens.token' => 'deleted with the row (personal_access_tokens.tokenable_id)',
        'sessions.id' => 'deleted with the row (sessions.user_id): the session cookie value',
        'phone_verifications.phone' => "the spent and expired SMS codes of the account's number are deleted",
        'refresh_tokens.user_id' => 'revoked at the request, deleted at the erasure',
        'personal_access_tokens.tokenable_id' => 'every token of the account is deleted at the request and again at the erasure',
        'personal_access_tokens.name' => 'deleted with the row (personal_access_tokens.tokenable_id)',
        'personal_access_tokens.abilities' => 'deleted with the row (personal_access_tokens.tokenable_id)',
        'personal_access_tokens.ip_address' => 'deleted with the row (personal_access_tokens.tokenable_id)',
        'personal_access_tokens.user_agent' => 'deleted with the row (personal_access_tokens.tokenable_id)',
        'sessions.user_id' => 'web sessions of the account are deleted',
        'sessions.ip_address' => 'deleted with the row (sessions.user_id)',
        'sessions.user_agent' => 'deleted with the row (sessions.user_id)',
        'sessions.payload' => 'deleted with the row (sessions.user_id)',
        'devices.user_id' => "the account's devices are deleted; one a journal names is detached and emptied instead",
        'devices.name' => 'deleted with the device, or overwritten when the row must stay',
        'devices.push_token' => 'cleared at the request (no push reaches a closed session), gone with the device',
        'orders.shipping_address' => "set NULL on the account's own orders: the delivery address, coordinates, flat and floor",
        'orders.address_id' => 'set NULL: the saved address it named is deleted',
        'orders.notes' => "set NULL on the account's own orders: the customer's free text",
        'orders.cancel_note' => "set NULL on the account's own orders: free text about the cancellation",
        'order_status_logs.comment' => "set NULL for the account's own orders: free text of the status history",
        'order_status_histories.notes' => "set NULL for the account's own orders: free text of the status history",
        'store_ratings.user_id' => 'set NULL: the review stays as written under the nameless author (StoreRating::DELETED_AUTHOR)',
        'users.referred_by' => "set NULL on the friends the account referred (no bonus is earned for an account that is gone). The erased row's OWN pointer to its referrer stays: an id, needed to take the referrer's bonus back when one of this row's orders is refunded later (LedgerService::clawBackReferralReward)",
        'erased_account_markers.applied_user_id' => "a marker bound to the account is merged into the account's own marker, unbound or deleted (ErasedAccountMarkers::leaveFor)",
        'analytics_events.user_id' => 'deleted by AnalyticsErasure::forget: every stored Mini App event of the account',
        'analytics_events.props' => 'deleted with the row (analytics_events.user_id)',
        'user_attributions.user_id' => 'deleted by AnalyticsErasure::forget: the first-touch row',
        'pending_attributions.telegram_id' => "deleted by AnalyticsErasure::forget: the links parked for the account's Telegram id",
        'client_error_reports.user_id' => 'set NULL by ClientErrorErasure::forget: the error samples are untied from the account',
        'users.name' => "overwritten with StoreRating::DELETED_AUTHOR — EXCEPT on a row with staff history (a former cashier, waiter or courier: AccountEraser::hasStaffHistory), where the name alone stays: the store's shifts, cash movements, payments, refunds and pay records name that row, and the store must still read who was at the till (accounting and labour records). Everything else of the row is erased. LAWYER: confirm the legal basis and the period",
        'users.email' => 'set NULL on the users row by the erasure',
        'users.email_verified_at' => 'set NULL on the users row by the erasure',
        'users.password' => 'overwritten with the hash of a random string nobody holds',
        'users.remember_token' => 'set NULL on the users row by the erasure',
        'users.telegram_id' => 'set NULL: the same Telegram account signing in again is a new, empty account',
        'users.telegram_username' => 'set NULL on the users row by the erasure',
        'users.telegram_photo_url' => "set NULL (a link to Telegram's picture; no file of ours is stored)",
        'users.telegram_invite_token' => 'set NULL on the users row by the erasure',
        'users.phone' => 'set NULL: the same number signing in again is a new, empty account',
        'users.phone_verified_at' => 'set NULL on the users row by the erasure',
        'users.phone_verified_via' => 'set NULL on the users row by the erasure',
        'users.address' => 'set NULL on the users row by the erasure',
        'users.pin_hash' => 'set NULL (a customer has none; cleared all the same)',
        'users.pin_set_at' => 'set NULL on the users row by the erasure',
        'users.staff_code' => 'set NULL (a customer has none; cleared all the same)',
        'users.branch_id' => 'set NULL (a customer has none; cleared all the same)',
        'users.app_authentication_secret' => 'set NULL (a customer has none; cleared all the same)',
        'users.app_authentication_recovery_codes' => 'set NULL (a customer has none; cleared all the same)',
        'users.two_factor_confirmed_at' => 'set NULL on the users row by the erasure',
        'users.two_factor_last_timestep' => 'set NULL on the users row by the erasure',
        'users.two_factor_setup_allowed_until' => 'set NULL on the users row by the erasure',
        'users.blocked_reason' => 'set NULL: free text about the person',
        'users.deletion_requested_at' => 'set NULL once the erasure is done (the request row keeps the dates)',
    ];

    /**
     * Still there after the erasure: column => why (and what it then holds).
     *
     * @var array<string, string>
     */
    public const KEPT = [
        'users.id' => 'the row stays: orders, reviews, complaints and money rows name it; it names nobody',
        'users.uuid' => 'a random public id of the row; it was never derived from the person',
        'users.store_id' => 'always NULL on a customer row; a staff account is never erased',
        'users.role' => 'stays `customer`: what kind of row the orders belonged to',
        'users.created_at' => 'when the row was made: the cohort reports count customers by it',
        'users.updated_at' => 'set to the time of the erasure',
        'users.deleted_at' => 'not used by the application (no soft delete of users)',
        'users.balance' => 'a positive balance is forfeited to 0 with a record; a debt stays here until the marker carries it to the account that proves the same phone',
        'users.courier_type' => 'a column default that says nothing about a customer',
        'users.platform_role' => 'always NULL on a customer row: a team member is never erased',
        'users.platform_roles' => 'always NULL on a customer row: a team member is never erased',
        'users.platform_disabled_at' => 'always NULL on a customer row: a team member is never erased',
        'users.platform_last_login_at' => 'always NULL on a customer row: a team member is never erased',
        'users.blocked_at' => 'that the account was blocked by support stays (the reason, free text, is cleared)',
        'users.blocked_by' => "which team member blocked the account: a staff id, not the customer's data",
        'users.erased_at' => 'set by the erasure: marks the row as one that names nobody',
        'orders.user_id' => "the order stays under the nameless users row: receipts, settlement and the store's reports need the order",
        'orders.cancelled_by' => "who cancelled, an id: the customer's own cancellation points at the nameless row",
        'orders.cancel_reason' => 'a code from a fixed list (CancelReason), not text',
        'orders.delivery_zone_name' => "the store's delivery zone at checkout: an area of the store's, not an address",
        'orders.discount_reason' => 'staff text about a till discount; an online order has none',
        'orders.promo_note' => "the promo rule's own text at checkout, not the customer's",
        'orders.settlement_error' => "the ledger's technical error text",
        'orders.table_label' => "a hall table's label (POS orders)",
        'orders.banquet_lines' => 'banquet price lines (POS orders)',
        'orders.packaging_lines' => 'packaging price lines of the order',
        'orders.seller_snapshot' => "the SELLER's legal details at checkout (consumer law), nothing of the buyer",
        'orders.sync_flags' => 'offline-sync flags of a till order',
        'order_items.product_name' => "what was bought: the receipt's lines",
        'order_items.variant_name' => "what was bought: the receipt's lines",
        'order_items.modifiers' => "what was bought: the receipt's lines",
        'order_items.set_parts' => "what was bought: the receipt's lines",
        'order_items.combo_parts' => "what was bought: the receipt's lines",
        'order_items.brand' => 'the kitchen brand of the line',
        'order_items.note' => "a kitchen note on a line ('piyozsiz'): typed at a till; the online checkout has no such field",
        'order_items.void_reason' => 'staff text about a voided line',
        'order_items.unavailable_reason' => "the store's text about a missing dish",
        'order_status_histories.user_id' => "who moved the order, an id: a customer's own step points at the nameless row",
        'order_status_logs.user_id' => "who moved the order, an id: a customer's own step points at the nameless row",
        'payments.payload' => "the payment provider's own messages about the payment, kept with the payment as its proof; LAWYER: confirm (a provider may echo a masked card or its own customer id)",
        'users.is_app_review' => "marks the one account the store reviewers sign in with (a flag the platform sets; not about a person). Such an account is the platform's and is not deleted by its user",
        'payments.card_last4' => "the last four digits and (card_type) the scheme of the card a till payment was made with: the store's proof in a card dispute, on a payment whose order names nobody any more. LAWYER: confirm",
        'payments.reference' => "the bank terminal's reference number of a till card payment (RRN): the store's proof in a dispute, not a person",
        'audit_logs.model_id' => 'the id of the row a journal entry is about (may be a users row: an id only); the journal is append-only, see audit_logs.user_id',
        'fiscal_receipts.subject_id' => 'the id of the order, bill or refund the fiscal receipt is for: never a user',
        'integration_events.subject_id' => "the id of the order or product an integration message is about: never a user; the bodies are the store's exchange with its own systems",
        'external_refs.entity_id' => "the id of a store's product, category or order in an outside system's mapping: never a user",
        'stop_list_entries.subject_id' => 'the id of a product, variant or modifier on the stop list (StopListSubject): never a user',
        'store_availability_events.actor_id' => 'the team member who opened or closed the store (a journal without a foreign key): staff, see STAFF_ACTOR_REASON',
        'keshbek_transfers.moved_friend_ids' => "the ids of the referred friends that an account merge moved to the surviving account: ids of users rows only, needed to read the merge's money record",
        'customer_accounts.inn' => "the tax number of a store's own debtor (a company or a regular the store keeps a tab for, typed by the store): not an app account, the store's bookkeeping",
        'payout_requests.card_number' => "the store owner's own payout card, typed by the owner for the platform's payment: a staff account is never erased",
        'devices.uzqr_api_key_last4' => "the tail of a store terminal's payment key, shown to the store's manager: a till, not a customer's phone",
        'client_error_reports.path' => 'the screen path of an error sample, scrubbed of ids and tokens before it was stored (ClientErrorScrubber::path); untied from the account',
        'fiscal_receipts.lines' => 'the fiscal document as it was registered: tax law keeps it unchanged',
        'fiscal_receipts.payments' => 'the fiscal document as it was registered: tax law keeps it unchanged',
        'fiscal_receipts.provider_payload' => "the fiscal operator's answer for the registered receipt: kept with the receipt",
        'fiscal_receipts.error' => "the fiscal operator's technical error text",
        'ofd_marketplace_receipts.request_json' => "the signed fiscal document sent to the tax operator; it may carry the buyer's phone when the receipt was sent to it. LAWYER: confirm that tax retention covers it",
        'ofd_marketplace_receipts.response' => "the tax operator's answer for that document: kept with it",
        'keshbek_transfers.from_user_id' => 'the keshbek ledger: ids of users rows and amounts; the forfeit and the carried debt are recorded here',
        'keshbek_transfers.to_user_id' => 'the keshbek ledger: ids of users rows and amounts',
        'order_refund_requests.requested_by' => "who asked for the refund, an id: the customer's request points at the nameless row",
        'order_refund_requests.reason' => "the refund request's text, kept as the record of a money dispute. LAWYER: confirm the retention",
        'order_refund_requests.decision_note' => "the store's or support's text of the decision",
        'order_refund_requests.execution' => 'how the refund was paid out: amounts and provider references',
        'store_ratings.comment' => "the review's text stays as written: e-commerce law O'RQ-1173 art. 13 (reviews are kept and never altered)",
        'store_ratings.hidden_reason' => "the moderator's reason for hiding a review",
        'complaints.user_id' => 'the complaint stays with its order under the nameless users row: the record of a dispute',
        'complaints.description' => "the complaint's text, kept as the record of a dispute. LAWYER: confirm the retention (plan 3.1 [Y])",
        'complaints.reply' => "the store's answer to the complaint",
        'complaints.resolution_comment' => "support's closing note of the complaint",
        'complaint_replies.body' => "support's answers in the complaint's thread",
        'audit_logs.user_id' => 'the security journal is append-only (a database trigger refuses any change) and has its own retention; it holds ids, masked phones and no customer address (AuditLogger, AuditRedactor). LAWYER: confirm',
        'audit_logs.ip' => 'never stored for a customer (AuditLogger::ipOf): staff and terminals only',
        'audit_logs.user_agent' => "stored for the control centre's sign-ins only, never for a customer",
        'store_customer_stats.user_id' => 'order totals of the nameless row at one store, kept as long as the orders (AnalyticsErasure::KEPT)',
        'platform_customer_stats.user_id' => 'order totals of the nameless row; the copy of the attribution in it is reset by AnalyticsErasure::forget',
        'user_attributions.referrer_user_id' => "the id of the erased row in a FRIEND's first-touch row: the friend's record, an id that names nobody",
        'client_error_reports.stack' => 'error text scrubbed of personal data before it was stored (ClientErrorScrubber); untied from the account',
        'client_error_reports.context' => 'error context scrubbed before it was stored (ClientErrorScrubber); untied from the account',
        'account_deletion_requests.user_id' => "the request's own record: the id of the nameless row, the dates and the forfeited amount (its phone_hmac, a keyed hash, is cleared when the request ends)",
        'erased_account_markers.promo_ids' => 'ids of promo codes limited per customer and how often the erased account used them: numbers only, kept until the marker expires (owner decision; LAWYER: the period)',
        'erased_account_markers.debt_user_id' => 'the erased row that still carries the debt, until the number is proved again or the marker expires (owner decision; LAWYER: the period)',
        'devices.sync_key' => "a till's sync key: POS terminals only, never a customer's device",
        'devices.sync_key_prev' => "a till's sync key: POS terminals only, never a customer's device",
        'devices.uzqr_api_key' => "a till's payment key: POS terminals only, never a customer's device",
        'admin_login_challenges.user_id' => 'control-centre sign-ins of team members: a team member is never erased',
        'admin_login_challenges.ip' => 'control-centre sign-ins of team members: a team member is never erased',
        'admin_login_challenges.user_agent' => 'control-centre sign-ins of team members: a team member is never erased',
        'platform_invites.user_id' => 'invitations of team members: a team member is never erased',
        'password_reset_tokens.email' => "the framework's table, unused: nobody signs in by e-mail and password",
        'bookings.contact_name' => "a store's own table booking, typed by its staff and not tied to the account. LAWYER: the store is its keeper",
        'bookings.contact_phone' => "a store's own table booking, typed by its staff and not tied to the account. LAWYER: the store is its keeper",
        'banquet_events.customer_name' => "a store's own banquet contract, typed by its staff and not tied to the account",
        'banquet_events.customer_phone' => "a store's own banquet contract, typed by its staff and not tied to the account",
        'pos_waitlist_entries.guest_name' => "a store's hall waitlist of the day, typed by its staff and not tied to the account",
        'pos_waitlist_entries.guest_phone' => "a store's hall waitlist of the day, typed by its staff and not tied to the account",
        'customer_accounts.phone' => "a store's own credit (nasiya) account with a guest: the store's contract and the debt owed to the store stay",
        'customer_accounts.contact_name' => "a store's own credit (nasiya) account with a guest: the store's contract stays",
        'customer_accounts.contact_phone' => "a store's own credit (nasiya) account with a guest: the store's contract stays",
        'customer_account_members.phone' => "phones a store allowed to order on its credit account: the store's contract stays",
        'vouchers.buyer_name' => "a gift certificate sold at a till: the store's money record, not tied to the account",
        'vouchers.buyer_phone' => "a gift certificate sold at a till: the store's money record, not tied to the account",
        'stores.phone' => "a store's business phone, not a customer's",
        'stores.address' => "a store's business address, not a customer's",
        'stores.telegram_admin_chat_id' => "a store's own Telegram chat for orders, not a customer's",
        'branches.phone' => "a branch's business phone, not a customer's",
        'branches.address' => "a branch's business address, not a customer's",
        'branches.latitude' => "a branch's location, not a customer's",
        'branches.longitude' => "a branch's location, not a customer's",
        'printers.address' => "a printer's network address at a store",
        'store_applications.phone' => "a restaurant's application to join: the applicant's business contact",
        'store_applications.ip' => "a restaurant's application to join: the form's sender address (spam control)",
    ];

    /** Why the STAFF_ACTORS columns stay */
    public const STAFF_ACTOR_REASON = "who of the staff did it (a cashier, a waiter, a courier, a manager, a team member): the store's and the platform's own records. A staff account is never erased; a former employee who later deletes their customer account stays there as the id of the nameless users row.";

    /**
     * Columns that name the member of staff who did something, never the customer a row is about.
     *
     * @var list<string>
     */
    public const STAFF_ACTORS = [
        'alert_rules.updated_by', 'alerts.acknowledged_by', 'alerts.resolved_by', 'bank_terminal_reports.entered_by',
        'banquet_cancellations.approved_by', 'banquet_cancellations.cancelled_by', 'banquet_event_staff.user_id',
        'banquet_events.created_by', 'banquet_events.frozen_by', 'banquet_payment_entries.approved_by',
        'banquet_payment_entries.user_id', 'banquet_payments.paid_by', 'banquet_settlements.created_by',
        'booking_items.created_by', 'booking_payments.approved_by', 'booking_payments.settled_by',
        'booking_payments.user_id', 'bookings.created_by', 'branch_lan_settings.rotated_by',
        'branch_terminal_setups.updated_by', 'campaigns.created_by', 'cash_movements.approved_by',
        'cash_movements.employee_id', 'cash_movements.user_id', 'client_error_groups.resolved_by', 'combos.created_by',
        'complaint_replies.author_id', 'complaints.assigned_to', 'complaints.resolved_by',
        'customer_account_entries.approved_by', 'customer_account_entries.user_id', 'customer_accounts.created_by',
        'daily_menus.created_by', 'daily_menus.updated_by', 'daily_sets.created_by', 'device_pairing_codes.created_by',
        'devices.paired_by', 'devices.revoked_by', 'dining_tables.service_state_by', 'finance_adjustments.approved_by',
        'finance_adjustments.rejected_by', 'finance_adjustments.requested_by', 'ingredient_prices.created_by',
        'integration_connections.created_by', 'integration_connections.paused_by', 'menu_batch_plans.created_by',
        'menu_batch_writeoffs.written_off_by', 'menu_batches.closed_by', 'menu_batches.opened_by',
        'order_assignments.assigned_by', 'order_assignments.courier_id', 'order_bills.created_by',
        'order_bills.waiter_id', 'order_charge_waivers.approved_by', 'order_charge_waivers.waived_by',
        'order_items.added_by', 'order_items.voided_by', 'order_items.weighed_by',
        'order_ledger_reversals.performed_by', 'order_packaging_removals.removed_by',
        'order_refund_requests.decided_by', 'orders.assembled_by', 'orders.bill_requested_by', 'orders.courier_id',
        'orders.discount_by', 'orders.manager_id', 'orders.waiter_id', 'owner_report_settings.updated_by',
        'payments.received_by', 'payout_requests.first_approved_by', 'payout_requests.processed_by',
        'platform_invites.created_by', 'platform_role_permissions.updated_by', 'pos_app_releases.created_by',
        'pos_approvals.manager_id', 'pos_approvals.requested_by', 'pos_approvals.used_by',
        'pos_qr_refund_attempts.user_id', 'pos_refunds.approved_by', 'pos_refunds.user_id', 'pos_shifts.closed_by',
        'pos_shifts.forced_by', 'pos_shifts.opened_by', 'pos_sync_operations.resolved_by',
        'pos_sync_operations.staff_id', 'pos_tip_distribution_lines.staff_id', 'pos_tip_distributions.closed_by',
        'pos_tip_distributions.computed_by', 'pos_tip_settings.updated_by', 'pos_tips.approved_by',
        'pos_tips.recorded_by', 'pos_tips.staff_id', 'pos_waitlist_entries.created_by',
        'pos_waitlist_entries.updated_by', 'recipes.created_by', 'role_permission_overrides.updated_by',
        'staff_pay_rules.created_by', 'staff_pay_rules.updated_by', 'staff_pay_rules.user_id',
        'staff_pay_settings.updated_by', 'staff_pay_statement_lines.paid_by', 'staff_pay_statement_lines.user_id',
        'staff_pay_statements.closed_by', 'staff_pay_statements.created_by', 'staff_work_sessions.edited_by',
        'staff_work_sessions.user_id', 'stock_count_lines.entered_by', 'stock_counts.cancelled_by',
        'stock_counts.created_by', 'stock_counts.posted_by', 'stock_counts.submitted_by', 'stock_movements.created_by',
        'stock_receipts.created_by', 'stock_receipts.voided_by', 'stock_thresholds.updated_by',
        'stock_writeoffs.created_by', 'stock_writeoffs.voided_by', 'stop_list_entries.created_by',
        'store_applications.assignee_id', 'store_applications.created_by', 'store_broadcasts.created_by',
        'store_crm_profiles.updated_by', 'store_notes.author_id', 'store_ratings.hidden_by',
        'store_status_logs.admin_id', 'store_subscriptions.created_by', 'store_tasks.assignee_id',
        'store_tasks.created_by', 'store_tasks.done_by', 'store_transactions.performed_by',
        'store_wallet_transactions.performed_by', 'subscription_invoices.void_requested_by',
        'subscription_invoices.voided_by', 'support_canned_replies.created_by', 'support_canned_replies.updated_by',
        'voucher_entries.user_id', 'vouchers.blocked_by', 'vouchers.sold_by',
    ];

    /** Why a system code stays: one sentence for all of SYSTEM_CODES */
    public const SYSTEM_CODE_REASON = 'a code or a number the system or a provider wrote (a status, a channel, a type, a version, a receipt or transaction number): it says nothing of the person, and the row it sits on is either deleted with the account or kept without its personal fields.';

    /**
     * Varchar columns of the customer tables that hold such a code (the inventory test looks at every varchar there;
     * one that can hold what a person typed, a card's digits or a contact belongs in ERASED or KEPT instead).
     *
     * @var list<string>
     */
    public const SYSTEM_CODES = [
        'account_deletion_requests.via', 'account_deletion_requests.state', 'erased_account_markers.applied_by', 'analytics_events.app_version', 'area_demand_requests.status',
        'client_error_reports.release', 'client_error_reports.platform', 'complaint_replies.channel', 'complaints.type', 'complaints.status', 'complaints.support_status',
        'devices.type', 'devices.platform', 'devices.app_version', 'devices.sync_prefix', 'devices.fiscal_kassa_id', 'devices.app', 'devices.sync_chain',
        'fiscal_receipts.type', 'fiscal_receipts.payment_form', 'fiscal_receipts.status', 'fiscal_receipts.driver', 'fiscal_receipts.provider', 'fiscal_receipts.idempotency_key',
        'fiscal_receipts.subject_type', 'fiscal_receipts.tax_regime', 'fiscal_receipts.fiscal_sign', 'fiscal_receipts.receipt_number', 'fiscal_receipts.qr_url', 'fiscal_receipts.terminal_id',
        'idempotency_keys.scope', 'idempotency_keys.actor_type', 'idempotency_keys.response_content_type', 'notification_logs.type', 'notification_logs.status',
        'ofd_marketplace_receipts.terminal_id', 'ofd_marketplace_receipts.status',
        'order_items.unit', 'order_items.kitchen_status', 'order_items.fire_mode', 'order_items.price_source', 'order_items.weight_status', 'order_items.weight_basis', 'order_items.mxik_code', 'order_items.package_code',
        'order_refund_requests.status', 'order_status_histories.status', 'order_status_histories.from_status', 'order_status_logs.from_status', 'order_status_logs.to_status',
        'orders.short_code', 'orders.status', 'orders.payment_status', 'orders.order_type', 'orders.currency', 'orders.payment_method', 'orders.payment_owner', 'orders.channel',
        'orders.external_id', 'orders.hall_ref', 'orders.table_ref', 'orders.local_number', 'orders.discount_kind', 'orders.commission_channel', 'orders.fiscalized_by', 'orders.pickup_status', 'orders.fiscal_route',
        'payments.provider', 'payments.provider_transaction_id', 'payments.status', 'payments.card_type', 'payments.transaction_id', 'payments.merchant_scope',
        'personal_access_tokens.tokenable_type',
    ];

    /**
     * ERASED tables whose statement is not in AccountEraser: another class clears them, called by the eraser.
     *
     * @var array<string, class-string>
     */
    public const DELEGATED = [
        'analytics_events' => \App\Domain\Analytics\AnalyticsErasure::class,
        'user_attributions' => \App\Domain\Analytics\AnalyticsErasure::class,
        'pending_attributions' => \App\Domain\Analytics\AnalyticsErasure::class,
        'client_error_reports' => \App\Domain\ClientErrors\ClientErrorErasure::class,
        'erased_account_markers' => ErasedAccountMarkers::class,
    ];
}
