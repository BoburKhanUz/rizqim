// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'alerts.dart';
import 'booking_confirmation.dart';
import 'debt_reminders.dart';

part 'pos_settings.g.dart';

@JsonSerializable()
class PosSettings {
  const PosSettings({
    required this.mode,
    required this.printingDeviceId,
    required this.screenLockMinutes,
    required this.queueNumbers,
    required this.cashierDiscountMaxPercent,
    required this.alerts,
    required this.holidays,
    required this.bookingSlotMinutes,
    required this.bookingConfirmation,
    required this.autoPrintBill,
    required this.billPrinter,
    required this.debtReminders,
    required this.splitStep,
  });

  factory PosSettings.fromJson(Map<String, Object?> json) =>
      _$PosSettingsFromJson(json);

  final String mode;
  @JsonKey(name: 'printing_device_id')
  final String? printingDeviceId;
  @JsonKey(name: 'screen_lock_minutes')
  final int screenLockMinutes;
  @JsonKey(name: 'queue_numbers')
  final bool queueNumbers;
  @JsonKey(name: 'cashier_discount_max_percent')
  final String? cashierDiscountMaxPercent;
  final Alerts alerts;
  final List<String> holidays;
  @JsonKey(name: 'booking_slot_minutes')
  final int? bookingSlotMinutes;
  @JsonKey(name: 'booking_confirmation')
  final BookingConfirmation bookingConfirmation;
  @JsonKey(name: 'auto_print_bill')
  final bool autoPrintBill;
  @JsonKey(name: 'bill_printer')
  final int? billPrinter;
  @JsonKey(name: 'debt_reminders')
  final DebtReminders debtReminders;
  @JsonKey(name: 'split_step')
  final int splitStep;

  Map<String, Object?> toJson() => _$PosSettingsToJson(this);
}
