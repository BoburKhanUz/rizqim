// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'checks4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Checks4 _$Checks4FromJson(Map<String, dynamic> json) => Checks4(
  staffTrained: StaffTrained5.fromJson(
    json['staff_trained'] as Map<String, dynamic>,
  ),
  alarm: Alarm5.fromJson(json['alarm'] as Map<String, dynamic>),
  stand: Stand5.fromJson(json['stand'] as Map<String, dynamic>),
  testOrder: TestOrder5.fromJson(json['test_order'] as Map<String, dynamic>),
  canOpen: json['can_open'] as bool,
);

Map<String, dynamic> _$Checks4ToJson(Checks4 instance) => <String, dynamic>{
  'staff_trained': instance.staffTrained,
  'alarm': instance.alarm,
  'stand': instance.stand,
  'test_order': instance.testOrder,
  'can_open': instance.canOpen,
};
