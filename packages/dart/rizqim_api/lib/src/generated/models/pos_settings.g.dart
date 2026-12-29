// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pos_settings.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PosSettings _$PosSettingsFromJson(Map<String, dynamic> json) => PosSettings(
  mode: json['mode'] as String,
  printingDeviceId: json['printing_device_id'] as String?,
  screenLockMinutes: (json['screen_lock_minutes'] as num).toInt(),
  queueNumbers: json['queue_numbers'] as bool,
  cashierDiscountMaxPercent: json['cashier_discount_max_percent'] as String?,
  alerts: Alerts.fromJson(json['alerts'] as Map<String, dynamic>),
  holidays: (json['holidays'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
  bookingSlotMinutes: (json['booking_slot_minutes'] as num?)?.toInt(),
  bookingConfirmation: BookingConfirmation.fromJson(
    json['booking_confirmation'] as Map<String, dynamic>,
  ),
  autoPrintBill: json['auto_print_bill'] as bool,
  billPrinter: (json['bill_printer'] as num?)?.toInt(),
  debtReminders: DebtReminders.fromJson(
    json['debt_reminders'] as Map<String, dynamic>,
  ),
  splitStep: (json['split_step'] as num).toInt(),
);

Map<String, dynamic> _$PosSettingsToJson(PosSettings instance) =>
    <String, dynamic>{
      'mode': instance.mode,
      'printing_device_id': instance.printingDeviceId,
      'screen_lock_minutes': instance.screenLockMinutes,
      'queue_numbers': instance.queueNumbers,
      'cashier_discount_max_percent': instance.cashierDiscountMaxPercent,
      'alerts': instance.alerts,
      'holidays': instance.holidays,
      'booking_slot_minutes': instance.bookingSlotMinutes,
      'booking_confirmation': instance.bookingConfirmation,
      'auto_print_bill': instance.autoPrintBill,
      'bill_printer': instance.billPrinter,
      'debt_reminders': instance.debtReminders,
      'split_step': instance.splitStep,
    };
