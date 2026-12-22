// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'channels5.dart';
import 'debt_reminder_refusal.dart';

part 'data336.g.dart';

@JsonSerializable()
class Data336 {
  const Data336({
    required this.text,
    required this.channels,
    required this.enabled,
    required this.cooldownDays,
    required this.canSend,
    required this.reason,
    required this.reasonText,
    required this.lastRemindedAt,
    required this.nextAllowedAt,
  });

  factory Data336.fromJson(Map<String, Object?> json) =>
      _$Data336FromJson(json);

  final String? text;
  final Channels5 channels;
  final bool enabled;
  @JsonKey(name: 'cooldown_days')
  final int cooldownDays;
  @JsonKey(name: 'can_send')
  final bool canSend;
  final DebtReminderRefusal? reason;
  @JsonKey(name: 'reason_text')
  final String? reasonText;
  @JsonKey(name: 'last_reminded_at')
  final String? lastRemindedAt;
  @JsonKey(name: 'next_allowed_at')
  final String? nextAllowedAt;

  Map<String, Object?> toJson() => _$Data336ToJson(this);
}
