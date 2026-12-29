// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data78.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data78 _$Data78FromJson(Map<String, dynamic> json) => Data78(
  state: TrackingState.fromJson(json['state'] as String),
  courier: json['courier'] == null
      ? null
      : Courier7.fromJson(json['courier'] as Map<String, dynamic>),
  position: json['position'] == null
      ? null
      : Position2.fromJson(json['position'] as Map<String, dynamic>),
  pickup: json['pickup'] == null
      ? null
      : Pickup5.fromJson(json['pickup'] as Map<String, dynamic>),
  etaMinutes: (json['eta_minutes'] as num?)?.toInt(),
  nextPollS: (json['next_poll_s'] as num).toInt(),
);

Map<String, dynamic> _$Data78ToJson(Data78 instance) => <String, dynamic>{
  'state': instance.state,
  'courier': instance.courier,
  'position': instance.position,
  'pickup': instance.pickup,
  'eta_minutes': instance.etaMinutes,
  'next_poll_s': instance.nextPollS,
};
