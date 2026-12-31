// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'schedule_template2.dart';
import 'cancellation_rules2.dart';

part 'data250.g.dart';

@JsonSerializable()
class Data250 {
  const Data250({
    required this.scheduleTemplate,
    required this.cancellationRules,
    required this.reminderDays,
    required this.overdueReminders,
    required this.version,
  });

  factory Data250.fromJson(Map<String, Object?> json) =>
      _$Data250FromJson(json);

  @JsonKey(name: 'schedule_template')
  final List<ScheduleTemplate2> scheduleTemplate;
  @JsonKey(name: 'cancellation_rules')
  final List<CancellationRules2> cancellationRules;
  @JsonKey(name: 'reminder_days')
  final List<int> reminderDays;
  @JsonKey(name: 'overdue_reminders')
  final bool overdueReminders;
  final int version;

  Map<String, Object?> toJson() => _$Data250ToJson(this);
}
