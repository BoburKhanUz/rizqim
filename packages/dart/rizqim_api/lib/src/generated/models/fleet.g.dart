// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'fleet.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Fleet _$FleetFromJson(Map<String, dynamic> json) => Fleet(
  state: json['state'] as String,
  text: json['text'] as String,
  name: json['name'] as String?,
  phone: json['phone'] as String?,
);

Map<String, dynamic> _$FleetToJson(Fleet instance) => <String, dynamic>{
  'state': instance.state,
  'text': instance.text,
  'name': instance.name,
  'phone': instance.phone,
};
