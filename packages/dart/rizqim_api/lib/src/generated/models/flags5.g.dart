// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'flags5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Flags5 _$Flags5FromJson(Map<String, dynamic> json) => Flags5(
  disputed: json['disputed'] as bool,
  farFromDropoff: json['far_from_dropoff'] as bool,
  handoverPending: json['handover_pending'] as bool,
  returnPending: json['return_pending'] as bool,
  unpaidOnline: json['unpaid_online'] as bool,
);

Map<String, dynamic> _$Flags5ToJson(Flags5 instance) => <String, dynamic>{
  'disputed': instance.disputed,
  'far_from_dropoff': instance.farFromDropoff,
  'handover_pending': instance.handoverPending,
  'return_pending': instance.returnPending,
  'unpaid_online': instance.unpaidOnline,
};
