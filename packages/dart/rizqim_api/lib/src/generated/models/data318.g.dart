// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data318.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data318 _$Data318FromJson(Map<String, dynamic> json) => Data318(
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

Map<String, dynamic> _$Data318ToJson(Data318 instance) => <String, dynamic>{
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
