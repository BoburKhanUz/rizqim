// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data201.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data201 _$Data201FromJson(Map<String, dynamic> json) => Data201(
  enabled: json['enabled'] as bool,
  sendTime: json['send_time'] as String,
  recipients: json['recipients'] as String,
  branchIds: (json['branch_ids'] as List<dynamic>?)
      ?.map((e) => (e as num).toInt())
      .toList(),
  perBranch: json['per_branch'] as bool,
  timezone: json['timezone'] as String,
  nextDueAt: json['next_due_at'] as String?,
  sendTimes: (json['send_times'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
  storeChatLinked: json['store_chat_linked'] as bool,
  ownersWithTelegram: (json['owners_with_telegram'] as num).toInt(),
  paused: json['paused'] as String?,
  lastError: json['last_error'] as String?,
  lastRun: json['last_run'] == null
      ? null
      : LastRun2.fromJson(json['last_run'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data201ToJson(Data201 instance) => <String, dynamic>{
  'enabled': instance.enabled,
  'send_time': instance.sendTime,
  'recipients': instance.recipients,
  'branch_ids': instance.branchIds,
  'per_branch': instance.perBranch,
  'timezone': instance.timezone,
  'next_due_at': instance.nextDueAt,
  'send_times': instance.sendTimes,
  'store_chat_linked': instance.storeChatLinked,
  'owners_with_telegram': instance.ownersWithTelegram,
  'paused': instance.paused,
  'last_error': instance.lastError,
  'last_run': instance.lastRun,
};
