// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'checks7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Checks7 _$Checks7FromJson(Map<String, dynamic> json) => Checks7(
  staffTrained: StaffTrained8.fromJson(
    json['staff_trained'] as Map<String, dynamic>,
  ),
  alarm: Alarm8.fromJson(json['alarm'] as Map<String, dynamic>),
  stand: Stand8.fromJson(json['stand'] as Map<String, dynamic>),
  testOrder: TestOrder8.fromJson(json['test_order'] as Map<String, dynamic>),
  canOpen: json['can_open'] as bool,
);

Map<String, dynamic> _$Checks7ToJson(Checks7 instance) => <String, dynamic>{
  'staff_trained': instance.staffTrained,
  'alarm': instance.alarm,
  'stand': instance.stand,
  'test_order': instance.testOrder,
  'can_open': instance.canOpen,
};
