// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'checks8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Checks8 _$Checks8FromJson(Map<String, dynamic> json) => Checks8(
  staffTrained: StaffTrained9.fromJson(
    json['staff_trained'] as Map<String, dynamic>,
  ),
  alarm: Alarm9.fromJson(json['alarm'] as Map<String, dynamic>),
  stand: Stand9.fromJson(json['stand'] as Map<String, dynamic>),
  testOrder: TestOrder9.fromJson(json['test_order'] as Map<String, dynamic>),
  canOpen: json['can_open'] as bool,
);

Map<String, dynamic> _$Checks8ToJson(Checks8 instance) => <String, dynamic>{
  'staff_trained': instance.staffTrained,
  'alarm': instance.alarm,
  'stand': instance.stand,
  'test_order': instance.testOrder,
  'can_open': instance.canOpen,
};
