// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data343.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data343 _$Data343FromJson(Map<String, dynamic> json) => Data343(
  text: json['text'] as String?,
  channels: Channels5.fromJson(json['channels'] as Map<String, dynamic>),
  enabled: json['enabled'] as bool,
  cooldownDays: (json['cooldown_days'] as num).toInt(),
  canSend: json['can_send'] as bool,
  reason: json['reason'] == null
      ? null
      : DebtReminderRefusal.fromJson(json['reason'] as String),
  reasonText: json['reason_text'] as String?,
  lastRemindedAt: json['last_reminded_at'] as String?,
  nextAllowedAt: json['next_allowed_at'] as String?,
);

Map<String, dynamic> _$Data343ToJson(Data343 instance) => <String, dynamic>{
  'text': instance.text,
  'channels': instance.channels,
  'enabled': instance.enabled,
  'cooldown_days': instance.cooldownDays,
  'can_send': instance.canSend,
  'reason': instance.reason,
  'reason_text': instance.reasonText,
  'last_reminded_at': instance.lastRemindedAt,
  'next_allowed_at': instance.nextAllowedAt,
};
