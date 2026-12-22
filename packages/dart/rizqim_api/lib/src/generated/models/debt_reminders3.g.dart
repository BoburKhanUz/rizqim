// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'debt_reminders3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DebtReminders3 _$DebtReminders3FromJson(Map<String, dynamic> json) =>
    DebtReminders3(
      enabled: json['enabled'] as bool?,
      cooldownDays: (json['cooldown_days'] as num?)?.toInt(),
    );

Map<String, dynamic> _$DebtReminders3ToJson(DebtReminders3 instance) =>
    <String, dynamic>{
      'enabled': instance.enabled,
      'cooldown_days': instance.cooldownDays,
    };
