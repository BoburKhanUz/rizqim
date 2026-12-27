// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'flags2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Flags2 _$Flags2FromJson(Map<String, dynamic> json) => Flags2(
  disputed: json['disputed'] as bool,
  farFromDropoff: json['far_from_dropoff'] as bool,
  handoverPending: json['handover_pending'] as bool,
  returnPending: json['return_pending'] as bool,
  unpaidOnline: json['unpaid_online'] as bool,
);

Map<String, dynamic> _$Flags2ToJson(Flags2 instance) => <String, dynamic>{
  'disputed': instance.disputed,
  'far_from_dropoff': instance.farFromDropoff,
  'handover_pending': instance.handoverPending,
  'return_pending': instance.returnPending,
  'unpaid_online': instance.unpaidOnline,
};
