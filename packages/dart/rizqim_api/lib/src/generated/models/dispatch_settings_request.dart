// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'confirmation_mode.dart';
import 'courier_pay_mode.dart';
import 'end_shift_with_cash.dart';
import 'offer_mode.dart';

part 'dispatch_settings_request.g.dart';

/// PUT /dispatch/settings (7.3): any subset of the store's courier settings; what is left out stays. The bounds are.
/// config/courier.php `bounds` (the table's CHECK holds the same).
@JsonSerializable()
class DispatchSettingsRequest {
  const DispatchSettingsRequest({
    this.offerMode,
    this.offerTimeoutS,
    this.declineEnabled,
    this.confirmation,
    this.pickupRequiresReady,
    this.maxActive,
    this.failWaitS,
    this.failReturnAfterS,
    this.arrivalRadiusM,
    this.trackingRequired,
    this.trackIdle,
    this.endShiftWithCash,
    this.payMode,
    this.payAmount,
    this.cashLimit,
  });

  factory DispatchSettingsRequest.fromJson(Map<String, Object?> json) =>
      _$DispatchSettingsRequestFromJson(json);

  /// assign: the order is the courier's at once; offer: the courier accepts or declines.
  ///
  /// | |.
  /// |---|.
  /// | `assign` <br/> As before the app: the order is the courier's at once (no accept, no decline) |.
  /// | `offer` <br/> The courier accepts within offer_timeout_s or the order goes on to the next one |.
  @JsonKey(name: 'offer_mode')
  final OfferMode? offerMode;

  /// Seconds an offer waits: 60–900.
  @JsonKey(name: 'offer_timeout_s')
  final int? offerTimeoutS;
  @JsonKey(name: 'decline_enabled')
  final bool? declineEnabled;

  /// none, or code: the customer's 4-digit code.
  ///
  /// | |.
  /// |---|.
  /// | `none` <br/> The button is enough; the point of the hand-over is recorded |.
  /// | `code` <br/> The customer's 4-digit code |.
  final ConfirmationMode? confirmation;

  /// A courier may pick up only an order the kitchen finished.
  @JsonKey(name: 'pickup_requires_ready')
  final bool? pickupRequiresReady;

  /// Orders a courier may carry at once: 1–10.
  @JsonKey(name: 'max_active')
  final int? maxActive;

  /// Seconds at the door before "could not deliver": 300–1200.
  @JsonKey(name: 'fail_wait_s')
  final int? failWaitS;

  /// Seconds after a failure before the courier may bring the food back: 300–3600.
  @JsonKey(name: 'fail_return_after_s')
  final int? failReturnAfterS;

  /// Metres from the address within which "I am there" needs no second confirmation: 50–1000.
  @JsonKey(name: 'arrival_radius_m')
  final int? arrivalRadiusM;
  @JsonKey(name: 'tracking_required')
  final bool? trackingRequired;
  @JsonKey(name: 'track_idle')
  final bool? trackIdle;
  @JsonKey(name: 'end_shift_with_cash')
  final EndShiftWithCash? endShiftWithCash;
  @JsonKey(name: 'pay_mode')
  final CourierPayMode? payMode;

  /// Whole so'm per delivery (pay_mode per_delivery).
  @JsonKey(name: 'pay_amount')
  final num? payAmount;

  /// K2: the store's money a courier may hold before paying in, whole so'm; 0 (the default): a cash order is paid for before the pickup.
  @JsonKey(name: 'cash_limit')
  final num? cashLimit;

  Map<String, Object?> toJson() => _$DispatchSettingsRequestToJson(this);
}
