// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items100.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items100 _$Items100FromJson(Map<String, dynamic> json) => Items100(
  alertId: (json['alert_id'] as num).toInt(),
  seq: (json['seq'] as num).toInt(),
  receivedAt: DateTime.parse(json['received_at'] as String),
  clock: OrderAlertClock.fromJson(json['clock'] as String),
  shown: json['shown'] as bool,
  priority: OrderAlertPriority.fromJson(json['priority'] as String),
  dnd: json['dnd'] as bool,
);

Map<String, dynamic> _$Items100ToJson(Items100 instance) => <String, dynamic>{
  'alert_id': instance.alertId,
  'seq': instance.seq,
  'received_at': instance.receivedAt.toIso8601String(),
  'clock': instance.clock,
  'shown': instance.shown,
  'priority': instance.priority,
  'dnd': instance.dnd,
};
