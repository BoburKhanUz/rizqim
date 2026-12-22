// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'debt_reminders.g.dart';

@JsonSerializable()
class DebtReminders {
  const DebtReminders({required this.enabled, required this.cooldownDays});

  factory DebtReminders.fromJson(Map<String, Object?> json) =>
      _$DebtRemindersFromJson(json);

  final bool enabled;
  @JsonKey(name: 'cooldown_days')
  final int cooldownDays;

  Map<String, Object?> toJson() => _$DebtRemindersToJson(this);
}
