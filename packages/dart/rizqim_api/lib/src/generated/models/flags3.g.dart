// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'flags3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Flags3 _$Flags3FromJson(Map<String, dynamic> json) => Flags3(
  disputed: json['disputed'] as bool,
  farFromDropoff: json['far_from_dropoff'] as bool,
  handoverPending: json['handover_pending'] as bool,
  returnPending: json['return_pending'] as bool,
  unpaidOnline: json['unpaid_online'] as bool,
);

Map<String, dynamic> _$Flags3ToJson(Flags3 instance) => <String, dynamic>{
  'disputed': instance.disputed,
  'far_from_dropoff': instance.farFromDropoff,
  'handover_pending': instance.handoverPending,
  'return_pending': instance.returnPending,
  'unpaid_online': instance.unpaidOnline,
};
