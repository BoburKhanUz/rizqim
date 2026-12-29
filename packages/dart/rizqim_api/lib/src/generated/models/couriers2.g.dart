// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'couriers2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Couriers2 _$Couriers2FromJson(Map<String, dynamic> json) => Couriers2(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  deliveredCount: (json['delivered_count'] as num).toInt(),
);

Map<String, dynamic> _$Couriers2ToJson(Couriers2 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'delivered_count': instance.deliveredCount,
};
