// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'debt_reminders2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DebtReminders2 _$DebtReminders2FromJson(Map<String, dynamic> json) =>
    DebtReminders2(
      enabled: json['enabled'] as bool,
      cooldownDays: (json['cooldown_days'] as num).toInt(),
    );

Map<String, dynamic> _$DebtReminders2ToJson(DebtReminders2 instance) =>
    <String, dynamic>{
      'enabled': instance.enabled,
      'cooldown_days': instance.cooldownDays,
    };
