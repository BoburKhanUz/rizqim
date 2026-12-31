// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data90.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data90 _$Data90FromJson(Map<String, dynamic> json) => Data90(
  state: TrackingState.fromJson(json['state'] as String),
  courier: json['courier'] == null
      ? null
      : Courier9.fromJson(json['courier'] as Map<String, dynamic>),
  position: json['position'] == null
      ? null
      : Position2.fromJson(json['position'] as Map<String, dynamic>),
  pickup: json['pickup'] == null
      ? null
      : Pickup8.fromJson(json['pickup'] as Map<String, dynamic>),
  etaMinutes: (json['eta_minutes'] as num?)?.toInt(),
  nextPollS: (json['next_poll_s'] as num).toInt(),
);

Map<String, dynamic> _$Data90ToJson(Data90 instance) => <String, dynamic>{
  'state': instance.state,
  'courier': instance.courier,
  'position': instance.position,
  'pickup': instance.pickup,
  'eta_minutes': instance.etaMinutes,
  'next_poll_s': instance.nextPollS,
};
