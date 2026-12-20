// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'last_run2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

LastRun2 _$LastRun2FromJson(Map<String, dynamic> json) => LastRun2(
  businessDate: json['business_date'] as String,
  status: json['status'] as String,
  dueAt: json['due_at'] as String?,
  sentAt: json['sent_at'] as String?,
  error: json['error'] as String?,
);

Map<String, dynamic> _$LastRun2ToJson(LastRun2 instance) => <String, dynamic>{
  'business_date': instance.businessDate,
  'status': instance.status,
  'due_at': instance.dueAt,
  'sent_at': instance.sentAt,
  'error': instance.error,
};
