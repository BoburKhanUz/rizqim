// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'checks9.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Checks9 _$Checks9FromJson(Map<String, dynamic> json) => Checks9(
  staffTrained: StaffTrained10.fromJson(
    json['staff_trained'] as Map<String, dynamic>,
  ),
  alarm: Alarm10.fromJson(json['alarm'] as Map<String, dynamic>),
  stand: Stand10.fromJson(json['stand'] as Map<String, dynamic>),
  testOrder: TestOrder10.fromJson(json['test_order'] as Map<String, dynamic>),
  canOpen: json['can_open'] as bool,
);

Map<String, dynamic> _$Checks9ToJson(Checks9 instance) => <String, dynamic>{
  'staff_trained': instance.staffTrained,
  'alarm': instance.alarm,
  'stand': instance.stand,
  'test_order': instance.testOrder,
  'can_open': instance.canOpen,
};
