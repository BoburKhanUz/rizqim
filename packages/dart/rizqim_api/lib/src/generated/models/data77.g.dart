// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data77.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data77 _$Data77FromJson(Map<String, dynamic> json) => Data77(
  offerMode: OfferMode.fromJson(json['offer_mode'] as String),
  offerTimeoutS: (json['offer_timeout_s'] as num).toInt(),
  declineEnabled: json['decline_enabled'] as bool,
  confirmation: ConfirmationMode.fromJson(json['confirmation'] as String),
  pickupRequiresReady: json['pickup_requires_ready'] as bool,
  maxActive: (json['max_active'] as num).toInt(),
  failWaitS: (json['fail_wait_s'] as num).toInt(),
  failReturnAfterS: (json['fail_return_after_s'] as num).toInt(),
  arrivalRadiusM: (json['arrival_radius_m'] as num).toInt(),
  trackingRequired: json['tracking_required'] as bool,
  trackIdle: json['track_idle'] as bool,
  endShiftWithCash: EndShiftWithCash.fromJson(
    json['end_shift_with_cash'] as String,
  ),
  payMode: CourierPayMode.fromJson(json['pay_mode'] as String),
  payAmount: json['pay_amount'] as String,
  cashLimit: json['cash_limit'] as String,
  courierGps: json['courier_gps'] as bool?,
);

Map<String, dynamic> _$Data77ToJson(Data77 instance) => <String, dynamic>{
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
  'courier_gps': instance.courierGps,
};
