// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'schedule_template.dart';
import 'cancellation_rules.dart';

part 'data212.g.dart';

@JsonSerializable()
class Data212 {
  const Data212({
    required this.scheduleTemplate,
    required this.cancellationRules,
    required this.reminderDays,
    required this.overdueReminders,
    required this.version,
  });

  factory Data212.fromJson(Map<String, Object?> json) =>
      _$Data212FromJson(json);

  @JsonKey(name: 'schedule_template')
  final List<ScheduleTemplate> scheduleTemplate;
  @JsonKey(name: 'cancellation_rules')
  final List<CancellationRules> cancellationRules;
  @JsonKey(name: 'reminder_days')
  final List<int> reminderDays;
  @JsonKey(name: 'overdue_reminders')
  final bool overdueReminders;
  final int version;

  Map<String, Object?> toJson() => _$Data212ToJson(this);
}
