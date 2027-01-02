// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data6 _$Data6FromJson(Map<String, dynamic> json) => Data6(
  staffTrained: StaffTrained3.fromJson(
    json['staff_trained'] as Map<String, dynamic>,
  ),
  alarm: Alarm3.fromJson(json['alarm'] as Map<String, dynamic>),
  stand: Stand3.fromJson(json['stand'] as Map<String, dynamic>),
  testOrder: TestOrder3.fromJson(json['test_order'] as Map<String, dynamic>),
  canOpen: json['can_open'] as bool,
);

Map<String, dynamic> _$Data6ToJson(Data6 instance) => <String, dynamic>{
  'staff_trained': instance.staffTrained,
  'alarm': instance.alarm,
  'stand': instance.stand,
  'test_order': instance.testOrder,
  'can_open': instance.canOpen,
};
