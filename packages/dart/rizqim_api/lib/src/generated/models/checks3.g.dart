// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'checks3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Checks3 _$Checks3FromJson(Map<String, dynamic> json) => Checks3(
  staffTrained: StaffTrained4.fromJson(
    json['staff_trained'] as Map<String, dynamic>,
  ),
  alarm: Alarm4.fromJson(json['alarm'] as Map<String, dynamic>),
  stand: Stand4.fromJson(json['stand'] as Map<String, dynamic>),
  testOrder: TestOrder4.fromJson(json['test_order'] as Map<String, dynamic>),
  canOpen: json['can_open'] as bool,
);

Map<String, dynamic> _$Checks3ToJson(Checks3 instance) => <String, dynamic>{
  'staff_trained': instance.staffTrained,
  'alarm': instance.alarm,
  'stand': instance.stand,
  'test_order': instance.testOrder,
  'can_open': instance.canOpen,
};
