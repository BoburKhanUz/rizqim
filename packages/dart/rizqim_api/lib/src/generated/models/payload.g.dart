// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'payload.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Payload _$PayloadFromJson(Map<String, dynamic> json) => Payload(
  code: json['code'] as String?,
  cashCollected: json['cash_collected'] as bool?,
  reason: json['reason'] == null
      ? null
      : FailReason.fromJson(json['reason'] as String),
  note: json['note'] as String?,
  callAttempts: (json['call_attempts'] as num?)?.toInt(),
  lat: json['lat'] as num?,
  lng: json['lng'] as num?,
  acc: json['acc'] as num?,
  far: json['far'] as bool?,
);

Map<String, dynamic> _$PayloadToJson(Payload instance) => <String, dynamic>{
  'code': instance.code,
  'cash_collected': instance.cashCollected,
  'reason': instance.reason,
  'note': instance.note,
  'call_attempts': instance.callAttempts,
  'lat': instance.lat,
  'lng': instance.lng,
  'acc': instance.acc,
  'far': instance.far,
};
