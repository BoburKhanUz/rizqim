// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Wave U-1: why a debt reminder cannot be sent right now (DebtReminderService). The preview carries the first one that applies so the apps can disable the button and say why; the send refuses with the same code as `reason`.
///
@JsonEnum()
enum DebtReminderRefusal {
  @JsonValue('debt_reminders_disabled')
  debtRemindersDisabled('debt_reminders_disabled'),
  @JsonValue('corporate_account')
  corporateAccount('corporate_account'),
  @JsonValue('no_debt')
  noDebt('no_debt'),
  @JsonValue('no_phone')
  noPhone('no_phone'),
  @JsonValue('no_telegram')
  noTelegram('no_telegram'),
  @JsonValue('reminder_cooldown')
  reminderCooldown('reminder_cooldown'),
  @JsonValue('quiet_hours')
  quietHours('quiet_hours'),
  @JsonValue('reminder_daily_limit')
  reminderDailyLimit('reminder_daily_limit'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const DebtReminderRefusal(this.json);

  factory DebtReminderRefusal.fromJson(String json) =>
      values.firstWhere((e) => e.json == json, orElse: () => $unknown);

  final String? json;
  String toJson() {
    final value = json;
    if (value == null) {
      throw StateError(
        'Cannot convert enum value with null JSON representation to String. '
        'This usually happens for \$unknown or @JsonValue(null) entries.',
      );
    }
    return value as String;
  }

  @override
  String toString() => json?.toString() ?? super.toString();

  /// Returns all defined enum values excluding the $unknown value.
  static List<DebtReminderRefusal> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
