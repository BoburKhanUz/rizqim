// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'last_run.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

LastRun _$LastRunFromJson(Map<String, dynamic> json) => LastRun(
  businessDate: json['business_date'] as String,
  status: json['status'] as String,
  dueAt: json['due_at'] as String?,
  sentAt: json['sent_at'] as String?,
  error: json['error'] as String?,
);

Map<String, dynamic> _$LastRunToJson(LastRun instance) => <String, dynamic>{
  'business_date': instance.businessDate,
  'status': instance.status,
  'due_at': instance.dueAt,
  'sent_at': instance.sentAt,
  'error': instance.error,
};
