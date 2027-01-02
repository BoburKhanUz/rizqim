// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'checks.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Checks _$ChecksFromJson(Map<String, dynamic> json) => Checks(
  staffTrained: StaffTrained.fromJson(
    json['staff_trained'] as Map<String, dynamic>,
  ),
  alarm: Alarm.fromJson(json['alarm'] as Map<String, dynamic>),
  stand: Stand.fromJson(json['stand'] as Map<String, dynamic>),
  testOrder: TestOrder.fromJson(json['test_order'] as Map<String, dynamic>),
  canOpen: json['can_open'] as bool,
);

Map<String, dynamic> _$ChecksToJson(Checks instance) => <String, dynamic>{
  'staff_trained': instance.staffTrained,
  'alarm': instance.alarm,
  'stand': instance.stand,
  'test_order': instance.testOrder,
  'can_open': instance.canOpen,
};
