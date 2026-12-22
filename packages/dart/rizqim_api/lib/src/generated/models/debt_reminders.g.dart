// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'debt_reminders.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DebtReminders _$DebtRemindersFromJson(Map<String, dynamic> json) =>
    DebtReminders(
      enabled: json['enabled'] as bool,
      cooldownDays: (json['cooldown_days'] as num).toInt(),
    );

Map<String, dynamic> _$DebtRemindersToJson(DebtReminders instance) =>
    <String, dynamic>{
      'enabled': instance.enabled,
      'cooldown_days': instance.cooldownDays,
    };
