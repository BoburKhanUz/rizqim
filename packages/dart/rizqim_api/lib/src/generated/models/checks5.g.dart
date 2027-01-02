// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'checks5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Checks5 _$Checks5FromJson(Map<String, dynamic> json) => Checks5(
  staffTrained: StaffTrained6.fromJson(
    json['staff_trained'] as Map<String, dynamic>,
  ),
  alarm: Alarm6.fromJson(json['alarm'] as Map<String, dynamic>),
  stand: Stand6.fromJson(json['stand'] as Map<String, dynamic>),
  testOrder: TestOrder6.fromJson(json['test_order'] as Map<String, dynamic>),
  canOpen: json['can_open'] as bool,
);

Map<String, dynamic> _$Checks5ToJson(Checks5 instance) => <String, dynamic>{
  'staff_trained': instance.staffTrained,
  'alarm': instance.alarm,
  'stand': instance.stand,
  'test_order': instance.testOrder,
  'can_open': instance.canOpen,
};
