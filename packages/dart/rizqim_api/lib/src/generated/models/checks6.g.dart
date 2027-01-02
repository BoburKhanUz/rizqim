// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'checks6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Checks6 _$Checks6FromJson(Map<String, dynamic> json) => Checks6(
  staffTrained: StaffTrained7.fromJson(
    json['staff_trained'] as Map<String, dynamic>,
  ),
  alarm: Alarm7.fromJson(json['alarm'] as Map<String, dynamic>),
  stand: Stand7.fromJson(json['stand'] as Map<String, dynamic>),
  testOrder: TestOrder7.fromJson(json['test_order'] as Map<String, dynamic>),
  canOpen: json['can_open'] as bool,
);

Map<String, dynamic> _$Checks6ToJson(Checks6 instance) => <String, dynamic>{
  'staff_trained': instance.staffTrained,
  'alarm': instance.alarm,
  'stand': instance.stand,
  'test_order': instance.testOrder,
  'can_open': instance.canOpen,
};
