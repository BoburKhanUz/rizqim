// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dispatch_settings_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DispatchSettingsRequest _$DispatchSettingsRequestFromJson(
  Map<String, dynamic> json,
) => DispatchSettingsRequest(
  offerMode: json['offer_mode'] == null
      ? null
      : OfferMode.fromJson(json['offer_mode'] as String),
  offerTimeoutS: (json['offer_timeout_s'] as num?)?.toInt(),
  declineEnabled: json['decline_enabled'] as bool?,
  confirmation: json['confirmation'] == null
      ? null
      : ConfirmationMode.fromJson(json['confirmation'] as String),
  pickupRequiresReady: json['pickup_requires_ready'] as bool?,
  maxActive: (json['max_active'] as num?)?.toInt(),
  failWaitS: (json['fail_wait_s'] as num?)?.toInt(),
  failReturnAfterS: (json['fail_return_after_s'] as num?)?.toInt(),
  arrivalRadiusM: (json['arrival_radius_m'] as num?)?.toInt(),
  trackingRequired: json['tracking_required'] as bool?,
  trackIdle: json['track_idle'] as bool?,
  endShiftWithCash: json['end_shift_with_cash'] == null
      ? null
      : EndShiftWithCash.fromJson(json['end_shift_with_cash'] as String),
  payMode: json['pay_mode'] == null
      ? null
      : CourierPayMode.fromJson(json['pay_mode'] as String),
  payAmount: json['pay_amount'] as num?,
  cashLimit: json['cash_limit'] as num?,
);

Map<String, dynamic> _$DispatchSettingsRequestToJson(
  DispatchSettingsRequest instance,
) => <String, dynamic>{
  'offer_mode': instance.offerMode,
  'offer_timeout_s': instance.offerTimeoutS,
  'decline_enabled': instance.declineEnabled,
  'confirmation': instance.confirmation,
  'pickup_requires_ready': instance.pickupRequiresReady,
  'max_active': instance.maxActive,
  'fail_wait_s': instance.failWaitS,
  'fail_return_after_s': instance.failReturnAfterS,
  'arrival_radius_m': instance.arrivalRadiusM,
  'tracking_required': instance.trackingRequired,
  'track_idle': instance.trackIdle,
  'end_shift_with_cash': instance.endShiftWithCash,
  'pay_mode': instance.payMode,
  'pay_amount': instance.payAmount,
  'cash_limit': instance.cashLimit,
};
