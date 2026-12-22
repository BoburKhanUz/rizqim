// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'debt_reminders4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DebtReminders4 _$DebtReminders4FromJson(Map<String, dynamic> json) =>
    DebtReminders4(
      enabled: json['enabled'] as bool,
      cooldownDays: (json['cooldown_days'] as num).toInt(),
    );

Map<String, dynamic> _$DebtReminders4ToJson(DebtReminders4 instance) =>
    <String, dynamic>{
      'enabled': instance.enabled,
      'cooldown_days': instance.cooldownDays,
    };
