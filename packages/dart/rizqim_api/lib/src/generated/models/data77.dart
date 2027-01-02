// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'offer_mode.dart';
import 'confirmation_mode.dart';
import 'end_shift_with_cash.dart';
import 'courier_pay_mode.dart';

part 'data77.g.dart';

@JsonSerializable()
class Data77 {
  const Data77({
    required this.offerMode,
    required this.offerTimeoutS,
    required this.declineEnabled,
    required this.confirmation,
    required this.pickupRequiresReady,
    required this.maxActive,
    required this.failWaitS,
    required this.failReturnAfterS,
    required this.arrivalRadiusM,
    required this.trackingRequired,
    required this.trackIdle,
    required this.endShiftWithCash,
    required this.payMode,
    required this.payAmount,
    required this.cashLimit,
    this.courierGps,
  });

  factory Data77.fromJson(Map<String, Object?> json) => _$Data77FromJson(json);

  @JsonKey(name: 'offer_mode')
  final OfferMode offerMode;
  @JsonKey(name: 'offer_timeout_s')
  final int offerTimeoutS;
  @JsonKey(name: 'decline_enabled')
  final bool declineEnabled;
  final ConfirmationMode confirmation;
  @JsonKey(name: 'pickup_requires_ready')
  final bool pickupRequiresReady;
  @JsonKey(name: 'max_active')
  final int maxActive;
  @JsonKey(name: 'fail_wait_s')
  final int failWaitS;
  @JsonKey(name: 'fail_return_after_s')
  final int failReturnAfterS;
  @JsonKey(name: 'arrival_radius_m')
  final int arrivalRadiusM;
  @JsonKey(name: 'tracking_required')
  final bool trackingRequired;
  @JsonKey(name: 'track_idle')
  final bool trackIdle;
  @JsonKey(name: 'end_shift_with_cash')
  final EndShiftWithCash endShiftWithCash;
  @JsonKey(name: 'pay_mode')
  final CourierPayMode payMode;
  @JsonKey(name: 'pay_amount')
  final String payAmount;
  @JsonKey(name: 'cash_limit')
  final String cashLimit;
  @JsonKey(name: 'courier_gps')
  final bool? courierGps;

  Map<String, Object?> toJson() => _$Data77ToJson(this);
}
