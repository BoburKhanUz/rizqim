// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'settings2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Settings2 _$Settings2FromJson(Map<String, dynamic> json) => Settings2(
  offerMode: OfferMode.fromJson(json['offer_mode'] as String),
  offerTimeoutS: (json['offer_timeout_s'] as num).toInt(),
  declineEnabled: json['decline_enabled'] as bool,
  declineReasons: (json['decline_reasons'] as List<dynamic>)
      .map((e) => DeclineReason.fromJson(e as String))
      .toList(),
  confirmation: ConfirmationMode.fromJson(json['confirmation'] as String),
  failReasons: (json['fail_reasons'] as List<dynamic>)
      .map((e) => FailReason.fromJson(e as String))
      .toList(),
  failWaitS: (json['fail_wait_s'] as num).toInt(),
  failReturnAfterS: (json['fail_return_after_s'] as num).toInt(),
  arrivalRadiusM: (json['arrival_radius_m'] as num).toInt(),
  maxActive: (json['max_active'] as num).toInt(),
  trackingRequired: json['tracking_required'] as bool,
  endShiftWithCash: EndShiftWithCash.fromJson(
    json['end_shift_with_cash'] as String,
  ),
  payMode: CourierPayMode.fromJson(json['pay_mode'] as String),
);

Map<String, dynamic> _$Settings2ToJson(Settings2 instance) => <String, dynamic>{
  'offer_mode': instance.offerMode,
  'offer_timeout_s': instance.offerTimeoutS,
  'decline_enabled': instance.declineEnabled,
  'decline_reasons': instance.declineReasons,
  'confirmation': instance.confirmation,
  'fail_reasons': instance.failReasons,
  'fail_wait_s': instance.failWaitS,
  'fail_return_after_s': instance.failReturnAfterS,
  'arrival_radius_m': instance.arrivalRadiusM,
  'max_active': instance.maxActive,
  'tracking_required': instance.trackingRequired,
  'end_shift_with_cash': instance.endShiftWithCash,
  'pay_mode': instance.payMode,
};
