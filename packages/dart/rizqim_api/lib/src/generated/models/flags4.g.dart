// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'flags4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Flags4 _$Flags4FromJson(Map<String, dynamic> json) => Flags4(
  disputed: json['disputed'] as bool,
  farFromDropoff: json['far_from_dropoff'] as bool,
  handoverPending: json['handover_pending'] as bool,
  returnPending: json['return_pending'] as bool,
  unpaidOnline: json['unpaid_online'] as bool,
);

Map<String, dynamic> _$Flags4ToJson(Flags4 instance) => <String, dynamic>{
  'disputed': instance.disputed,
  'far_from_dropoff': instance.farFromDropoff,
  'handover_pending': instance.handoverPending,
  'return_pending': instance.returnPending,
  'unpaid_online': instance.unpaidOnline,
};
