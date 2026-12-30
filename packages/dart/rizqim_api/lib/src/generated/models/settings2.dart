// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'offer_mode.dart';
import 'decline_reason.dart';
import 'confirmation_mode.dart';
import 'fail_reason.dart';
import 'end_shift_with_cash.dart';
import 'courier_pay_mode.dart';

part 'settings2.g.dart';

@JsonSerializable()
class Settings2 {
  const Settings2({
    required this.offerMode,
    required this.offerTimeoutS,
    required this.declineEnabled,
    required this.declineReasons,
    required this.confirmation,
    required this.failReasons,
    required this.failWaitS,
    required this.failReturnAfterS,
    required this.arrivalRadiusM,
    required this.maxActive,
    required this.trackingRequired,
    required this.endShiftWithCash,
    required this.payMode,
  });

  factory Settings2.fromJson(Map<String, Object?> json) =>
      _$Settings2FromJson(json);

  @JsonKey(name: 'offer_mode')
  final OfferMode offerMode;
  @JsonKey(name: 'offer_timeout_s')
  final int offerTimeoutS;
  @JsonKey(name: 'decline_enabled')
  final bool declineEnabled;
  @JsonKey(name: 'decline_reasons')
  final List<DeclineReason> declineReasons;
  final ConfirmationMode confirmation;
  @JsonKey(name: 'fail_reasons')
  final List<FailReason> failReasons;
  @JsonKey(name: 'fail_wait_s')
  final int failWaitS;
  @JsonKey(name: 'fail_return_after_s')
  final int failReturnAfterS;
  @JsonKey(name: 'arrival_radius_m')
  final int arrivalRadiusM;
  @JsonKey(name: 'max_active')
  final int maxActive;
  @JsonKey(name: 'tracking_required')
  final bool trackingRequired;
  @JsonKey(name: 'end_shift_with_cash')
  final EndShiftWithCash endShiftWithCash;
  @JsonKey(name: 'pay_mode')
  final CourierPayMode payMode;

  Map<String, Object?> toJson() => _$Settings2ToJson(this);
}
