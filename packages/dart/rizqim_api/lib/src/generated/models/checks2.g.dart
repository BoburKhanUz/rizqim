// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'checks2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Checks2 _$Checks2FromJson(Map<String, dynamic> json) => Checks2(
  staffTrained: StaffTrained2.fromJson(
    json['staff_trained'] as Map<String, dynamic>,
  ),
  alarm: Alarm2.fromJson(json['alarm'] as Map<String, dynamic>),
  stand: Stand2.fromJson(json['stand'] as Map<String, dynamic>),
  testOrder: TestOrder2.fromJson(json['test_order'] as Map<String, dynamic>),
  canOpen: json['can_open'] as bool,
);

Map<String, dynamic> _$Checks2ToJson(Checks2 instance) => <String, dynamic>{
  'staff_trained': instance.staffTrained,
  'alarm': instance.alarm,
  'stand': instance.stand,
  'test_order': instance.testOrder,
  'can_open': instance.canOpen,
};
